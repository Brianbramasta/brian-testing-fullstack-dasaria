<?php

namespace Tests\Feature\ApiContract;

use App\Models\Employee\ApprovalHistory;

class HrApiContractTest extends ApiContractTestCase
{
    public function test_hr_can_list_leave_requests_with_documented_fields_and_filters(): void
    {
        $this->authenticateAs(['role' => 'hr']);
        $employee = \App\Models\User::factory()->create(['name' => 'Jane Doe']);
        $type = $this->createLeaveType(['name' => 'Cuti Tahunan']);
        $this->createLeaveRequest([
            'user_id' => $employee->id,
            'leave_type_id' => $type->id,
            'status' => 'APPROVED',
            'start_date' => '2026-10-10',
            'end_date' => '2026-10-12',
        ]);

        $response = $this->getJson('/api/v1/hr/leave-requests?status=APPROVED&search=Jane');

        $response->assertOk()->assertJsonStructure([
            'meta' => ['status', 'message'],
            'data' => [
                'current_page',
                'data' => [[
                    'id',
                    'employee_name',
                    'department',
                    'leave_type_name',
                    'start_date',
                    'end_date',
                    'status',
                    'created_at',
                ]],
                'per_page',
                'to',
                'total',
            ],
        ])->assertJsonPath('data.data.0.employee_name', 'Jane Doe')
            ->assertJsonPath('data.data.0.status', 'APPROVED');
        $this->assertApiMeta($response, 200, 'Daftar seluruh pengajuan cuti berhasil diambil');
    }

    public function test_hr_can_view_leave_request_detail_and_approval_history(): void
    {
        $this->authenticateAs(['role' => 'hr']);
        $employee = \App\Models\User::factory()->create(['name' => 'Jane Doe']);
        $type = $this->createLeaveType(['name' => 'Cuti Tahunan']);
        $request = $this->createLeaveRequest([
            'user_id' => $employee->id,
            'leave_type_id' => $type->id,
            'status' => 'APPROVED',
            'total_days' => 3,
            'start_date' => '2026-10-10',
            'end_date' => '2026-10-12',
        ]);
        ApprovalHistory::create([
            'leave_request_id' => $request->id,
            'actor_id' => $employee->id,
            'actor_name' => 'Jane Doe',
            'previous_status' => 'DRAFT',
            'next_status' => 'SUBMITTED',
            'notes' => null,
        ]);

        $response = $this->getJson("/api/v1/hr/leave-requests/{$request->id}");

        $response->assertOk()->assertJsonStructure([
            'meta' => ['status', 'message'],
            'data' => [
                'id',
                'employee_name',
                'leave_type_name',
                'start_date',
                'end_date',
                'total_days',
                'reason',
                'status',
                'approval_histories' => [[
                    'actor_name',
                    'previous_status',
                    'next_status',
                    'notes',
                    'created_at',
                ]],
            ],
        ])->assertJsonPath('data.employee_name', 'Jane Doe')
            ->assertJsonPath('data.total_days', 3)
            ->assertJsonPath('data.approval_histories.0.next_status', 'SUBMITTED');
        $this->assertApiMeta($response, 200, 'Detail pengajuan cuti berhasil diambil');
    }

    public function test_hr_receives_not_found_for_a_missing_leave_request(): void
    {
        $this->authenticateAs(['role' => 'hr']);

        $response = $this->getJson('/api/v1/hr/leave-requests/999999');

        $response->assertNotFound()->assertJsonPath('data', null);
        $this->assertApiMeta($response, 404, 'Data pengajuan cuti tidak ditemukan.');
    }

    public function test_leave_summary_report_returns_period_and_all_status_totals(): void
    {
        $this->authenticateAs(['role' => 'hr']);
        $employee = \App\Models\User::factory()->create();
        $type = $this->createLeaveType();

        foreach (['APPROVED', 'REJECTED', 'CANCELLED', 'SUBMITTED'] as $status) {
            $this->createLeaveRequest([
                'user_id' => $employee->id,
                'leave_type_id' => $type->id,
                'status' => $status,
                'created_at' => '2026-06-15 10:00:00',
            ]);
        }

        $response = $this->getJson('/api/v1/hr/reports/leave-summary?start_date=2026-01-01&end_date=2026-12-31');

        $response->assertOk()->assertJsonStructure([
            'meta' => ['status', 'message'],
            'data' => [
                'period_start',
                'period_end',
                'total_requests',
                'total_approved',
                'total_rejected',
                'total_cancelled',
            ],
        ])->assertJsonPath('data.period_start', '2026-01-01')
            ->assertJsonPath('data.period_end', '2026-12-31')
            ->assertJsonPath('data.total_requests', 4)
            ->assertJsonPath('data.total_approved', 1)
            ->assertJsonPath('data.total_rejected', 1)
            ->assertJsonPath('data.total_cancelled', 1);
        $this->assertApiMeta($response, 200, 'Laporan rekapitulasi cuti berhasil diambil');
    }

    public function test_usage_by_type_report_returns_aggregated_contract_fields(): void
    {
        $this->authenticateAs(['role' => 'hr']);
        $employee = \App\Models\User::factory()->create();
        $annual = $this->createLeaveType(['name' => 'Cuti Tahunan']);

        $this->createLeaveRequest([
            'user_id' => $employee->id,
            'leave_type_id' => $annual->id,
            'status' => 'APPROVED',
            'total_days' => 3,
            'created_at' => '2026-06-15 10:00:00',
        ]);
        $this->createLeaveRequest([
            'user_id' => $employee->id,
            'leave_type_id' => $annual->id,
            'status' => 'REJECTED',
            'total_days' => 5,
            'created_at' => '2026-06-15 10:00:00',
        ]);

        $response = $this->getJson('/api/v1/hr/reports/usage-by-type?year=2026');

        $response->assertOk()->assertJsonStructure([
            'meta' => ['status', 'message'],
            'data' => [[
                'leave_type_name',
                'total_requests',
                'total_days_used',
            ]],
        ])->assertJsonPath('data.0.leave_type_name', 'Cuti Tahunan')
            ->assertJsonPath('data.0.total_requests', 1)
            ->assertJsonPath('data.0.total_days_used', 3);
        $this->assertApiMeta($response, 200, 'Laporan penggunaan berdasarkan jenis cuti berhasil diambil');
    }

    public function test_usage_by_employee_report_returns_documented_paginated_fields(): void
    {
        $this->authenticateAs(['role' => 'hr']);
        $employee = \App\Models\User::factory()->create(['name' => 'Jane Doe']);
        $type = $this->createLeaveType(['name' => 'Cuti Tahunan']);
        $this->createLeaveRequest([
            'user_id' => $employee->id,
            'leave_type_id' => $type->id,
            'status' => 'APPROVED',
            'total_days' => 3,
            'created_at' => '2026-06-15 10:00:00',
        ]);

        $response = $this->getJson('/api/v1/hr/reports/usage-by-employee?year=2026&search=Jane');

        $response->assertOk()->assertJsonStructure([
            'meta' => ['status', 'message'],
            'data' => [
                'current_page',
                'data' => [[
                    'employee_id',
                    'employee_name',
                    'department',
                    'total_requests',
                    'total_days_used',
                    'leave_details' => [[
                        'leave_type_name',
                        'days_used',
                    ]],
                ]],
                'per_page',
                'to',
                'total',
            ],
        ])->assertJsonPath('data.data.0.employee_id', $employee->id)
            ->assertJsonPath('data.data.0.employee_name', 'Jane Doe')
            ->assertJsonPath('data.data.0.total_days_used', 3)
            ->assertJsonPath('data.data.0.leave_details.0.days_used', 3);
        $this->assertApiMeta(
            $response,
            200,
            'Laporan penggunaan cuti berdasarkan karyawan berhasil diambil'
        );
    }

    public function test_non_hr_users_are_forbidden_from_hr_reports(): void
    {
        $this->authenticateAs(['role' => 'employee']);

        $response = $this->getJson('/api/v1/hr/reports/leave-summary');

        $response->assertForbidden()->assertJsonPath('data', null);
        $this->assertApiMeta(
            $response,
            403,
            'Forbidden. Anda tidak memiliki akses ke modul ini.'
        );
    }
}
