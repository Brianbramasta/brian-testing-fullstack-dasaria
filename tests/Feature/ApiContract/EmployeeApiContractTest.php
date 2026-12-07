<?php

namespace Tests\Feature\ApiContract;

use App\Models\User;

class EmployeeApiContractTest extends ApiContractTestCase
{
    public function test_leave_types_return_the_documented_paginated_shape(): void
    {
        $this->authenticateAs(['role' => 'employee']);
        $this->createLeaveType([
            'code' => 'ANNUAL',
            'name' => 'Cuti Tahunan',
            'is_deduct_balance' => true,
        ]);

        $response = $this->getJson('/api/v1/leave-types');

        $response->assertOk()->assertJsonStructure([
            'meta' => ['status', 'message'],
            'data' => [
                'current_page',
                'data' => [['id', 'code', 'name', 'is_deduct_balance']],
                'per_page',
                'to',
                'total',
            ],
        ])->assertJsonPath('data.data.0.code', 'ANNUAL')
            ->assertJsonPath('data.data.0.is_deduct_balance', true);
        $this->assertApiMeta($response, 200, 'Daftar jenis cuti berhasil diambil');
    }

    public function test_leave_balances_are_limited_to_the_authenticated_employee(): void
    {
        $employee = $this->authenticateAs(['role' => 'employee']);
        $otherEmployee = User::factory()->create(['role' => 'employee']);
        $type = $this->createLeaveType(['name' => 'Cuti Tahunan']);

        $this->createLeaveBalance([
            'user_id' => $employee->id,
            'leave_type_id' => $type->id,
            'year' => 2026,
            'total_quota' => 12,
            'used_quota' => 2,
            'remaining_balance' => 10,
        ]);
        $this->createLeaveBalance([
            'user_id' => $otherEmployee->id,
            'leave_type_id' => $type->id,
        ]);

        $response = $this->getJson('/api/v1/my-leave-balances');

        $response->assertOk()->assertJsonStructure([
            'meta' => ['status', 'message'],
            'data' => [
                'current_page',
                'data' => [[
                    'leave_type_id',
                    'leave_type_name',
                    'year',
                    'total_quota',
                    'used_quota',
                    'remaining_balance',
                ]],
                'per_page',
                'to',
                'total',
            ],
        ])->assertJsonPath('data.data.0.leave_type_name', 'Cuti Tahunan')
            ->assertJsonPath('data.data.0.remaining_balance', 10)
            ->assertJsonPath('data.total', 1);
        $this->assertApiMeta($response, 200, 'Saldo cuti berhasil diambil');
    }

    public function test_leave_requests_return_the_authenticated_employees_paginated_records(): void
    {
        $employee = $this->authenticateAs(['role' => 'employee']);
        $otherEmployee = User::factory()->create(['role' => 'employee']);
        $type = $this->createLeaveType(['name' => 'Cuti Tahunan']);

        $this->createLeaveRequest([
            'user_id' => $employee->id,
            'leave_type_id' => $type->id,
            'start_date' => '2026-10-10',
            'end_date' => '2026-10-12',
            'total_days' => 3,
            'status' => 'APPROVED',
        ]);
        $this->createLeaveRequest([
            'user_id' => $otherEmployee->id,
            'leave_type_id' => $type->id,
        ]);

        $response = $this->getJson('/api/v1/my-leave-requests');

        $response->assertOk()->assertJsonStructure([
            'meta' => ['status', 'message'],
            'data' => [
                'current_page',
                'data' => [[
                    'id',
                    'leave_type_name',
                    'start_date',
                    'end_date',
                    'total_days',
                    'status',
                    'created_at',
                ]],
                'per_page',
                'to',
                'total',
            ],
        ])->assertJsonPath('data.data.0.leave_type_name', 'Cuti Tahunan')
            ->assertJsonPath('data.data.0.status', 'APPROVED')
            ->assertJsonPath('data.total', 1);
        $this->assertApiMeta($response, 200, 'Daftar pengajuan cuti berhasil diambil');
    }

    public function test_employee_can_submit_a_leave_request_with_the_contract_response(): void
    {
        $employee = $this->authenticateAs(['role' => 'employee']);
        $type = $this->createLeaveType();
        $this->createLeaveBalance([
            'user_id' => $employee->id,
            'leave_type_id' => $type->id,
            'year' => 2026,
            'remaining_balance' => 12,
        ]);

        $response = $this->postJson('/api/v1/my-leave-requests', [
            'leave_type_id' => $type->id,
            'start_date' => '2026-10-10',
            'end_date' => '2026-10-12',
            'reason' => 'Acara keluarga di luar kota',
        ]);

        $response->assertCreated()->assertJsonStructure([
            'meta' => ['status', 'message'],
            'data' => [
                'id',
                'leave_type_id',
                'start_date',
                'end_date',
                'total_days',
                'reason',
                'status',
            ],
        ])->assertJsonPath('data.total_days', 3)
            ->assertJsonPath('data.status', 'SUBMITTED')
            ->assertJsonPath('data.reason', 'Acara keluarga di luar kota');
        $this->assertApiMeta($response, 201, 'Pengajuan cuti berhasil disubmit');
    }

    public function test_leave_request_validation_errors_follow_the_contract_envelope(): void
    {
        $this->authenticateAs(['role' => 'employee']);

        $response = $this->postJson('/api/v1/my-leave-requests', [
            'start_date' => '2026-10-12',
            'end_date' => '2026-10-10',
        ]);

        $response->assertUnprocessable()
            ->assertJsonStructure([
                'meta' => ['status', 'message'],
                'data' => ['leave_type_id', 'start_date', 'end_date', 'reason'],
            ]);
        $this->assertApiMeta($response, 422, 'Validasi gagal');
    }

    public function test_employee_can_cancel_a_submitted_request(): void
    {
        $employee = $this->authenticateAs(['role' => 'employee']);
        $request = $this->createLeaveRequest([
            'user_id' => $employee->id,
            'status' => 'SUBMITTED',
        ]);

        $response = $this->patchJson("/api/v1/my-leave-requests/{$request->id}/cancel");

        $response->assertOk()->assertJsonPath('data.id', $request->id)
            ->assertJsonPath('data.status', 'CANCELLED');
        $this->assertApiMeta($response, 200, 'Pengajuan cuti berhasil dibatalkan');
        $this->assertDatabaseHas('tr_leave_requests', [
            'id' => $request->id,
            'status' => 'CANCELLED',
        ]);
    }

    public function test_employee_cannot_cancel_another_employees_request(): void
    {
        $this->authenticateAs(['role' => 'employee']);
        $request = $this->createLeaveRequest(['status' => 'SUBMITTED']);

        $response = $this->patchJson("/api/v1/my-leave-requests/{$request->id}/cancel");

        $response->assertNotFound()->assertJsonPath('data', null);
        $this->assertApiMeta($response, 404, 'Data pengajuan cuti tidak ditemukan.');
    }
}
