<?php

namespace Tests\Feature\ApiContract;

use App\Models\User;

class ApproverApiContractTest extends ApiContractTestCase
{
    public function test_approver_can_list_subordinate_leave_requests(): void
    {
        $approver = $this->authenticateAs(['role' => 'approver']);
        $employee = User::factory()->create([
            'name' => 'Jane Doe',
            'manager_id' => $approver->id,
        ]);
        $type = $this->createLeaveType(['name' => 'Cuti Tahunan']);
        $this->createLeaveRequest([
            'user_id' => $employee->id,
            'leave_type_id' => $type->id,
            'status' => 'SUBMITTED',
            'total_days' => 3,
        ]);

        $response = $this->getJson('/api/v1/approvals/leave-requests?status=SUBMITTED');

        $response->assertOk()->assertJsonStructure([
            'meta' => ['status', 'message'],
            'data' => [
                'current_page',
                'data' => [[
                    'id',
                    'employee_name',
                    'leave_type_name',
                    'start_date',
                    'end_date',
                    'total_days',
                    'reason',
                    'status',
                    'created_at',
                ]],
                'per_page',
                'to',
                'total',
            ],
        ])->assertJsonPath('data.data.0.employee_name', 'Jane Doe')
            ->assertJsonPath('data.data.0.status', 'SUBMITTED');
        $this->assertApiMeta($response, 200, 'Daftar pengajuan cuti bawahan berhasil diambil');
    }

    public function test_approver_can_approve_a_subordinate_request(): void
    {
        $approver = $this->authenticateAs(['name' => 'John Smith', 'role' => 'approver']);
        $employee = User::factory()->create(['manager_id' => $approver->id]);
        $type = $this->createLeaveType();
        $request = $this->createLeaveRequest([
            'user_id' => $employee->id,
            'leave_type_id' => $type->id,
            'status' => 'SUBMITTED',
            'total_days' => 3,
            'start_date' => '2026-10-10',
            'end_date' => '2026-10-12',
        ]);
        $balance = $this->createLeaveBalance([
            'user_id' => $employee->id,
            'leave_type_id' => $type->id,
            'year' => 2026,
            'total_quota' => 12,
            'used_quota' => 0,
            'remaining_balance' => 12,
        ]);

        $response = $this->patchJson("/api/v1/approvals/leave-requests/{$request->id}/approve", [
            'notes' => 'Pekerjaan sudah di-handover dengan baik, silakan cuti.',
        ]);

        $response->assertOk()->assertJsonPath('data.id', $request->id)
            ->assertJsonPath('data.status', 'APPROVED');
        $this->assertApiMeta($response, 200, 'Pengajuan cuti berhasil disetujui');
        $this->assertDatabaseHas('tr_leave_balances', [
            'id' => $balance->id,
            'remaining_balance' => 9,
        ]);
    }

    public function test_approver_can_reject_a_subordinate_request(): void
    {
        $approver = $this->authenticateAs(['role' => 'approver']);
        $employee = User::factory()->create(['manager_id' => $approver->id]);
        $request = $this->createLeaveRequest([
            'user_id' => $employee->id,
            'status' => 'SUBMITTED',
        ]);

        $response = $this->patchJson("/api/v1/approvals/leave-requests/{$request->id}/reject", [
            'notes' => 'Tim sedang kekurangan orang, mohon reschedule.',
        ]);

        $response->assertOk()->assertJsonPath('data.id', $request->id)
            ->assertJsonPath('data.status', 'REJECTED');
        $this->assertApiMeta($response, 200, 'Pengajuan cuti berhasil ditolak');
    }

    public function test_rejection_requires_notes_in_the_contract_validation_envelope(): void
    {
        $approver = $this->authenticateAs(['role' => 'approver']);
        $employee = User::factory()->create(['manager_id' => $approver->id]);
        $request = $this->createLeaveRequest([
            'user_id' => $employee->id,
            'status' => 'SUBMITTED',
        ]);

        $response = $this->patchJson("/api/v1/approvals/leave-requests/{$request->id}/reject", []);

        $response->assertUnprocessable()
            ->assertJsonStructure([
                'meta' => ['status', 'message'],
                'data' => ['notes'],
            ]);
        $this->assertApiMeta($response, 422, 'Validasi gagal');
    }

    public function test_approver_cannot_approve_a_request_owned_by_another_manager(): void
    {
        $this->authenticateAs(['role' => 'approver']);
        $request = $this->createLeaveRequest(['status' => 'SUBMITTED']);

        $response = $this->patchJson("/api/v1/approvals/leave-requests/{$request->id}/approve", []);

        $response->assertNotFound()->assertJsonPath('data', null);
        $this->assertApiMeta(
            $response,
            404,
            'Data pengajuan cuti tidak ditemukan atau Anda tidak memiliki akses.'
        );
    }

    public function test_employee_role_is_forbidden_from_approval_endpoints(): void
    {
        $this->authenticateAs(['role' => 'employee']);

        $response = $this->getJson('/api/v1/approvals/leave-requests');

        $response->assertForbidden()->assertJsonPath('data', null);
        $this->assertApiMeta($response, 403, 'Anda tidak memiliki akses untuk menyetujui cuti.');
    }
}
