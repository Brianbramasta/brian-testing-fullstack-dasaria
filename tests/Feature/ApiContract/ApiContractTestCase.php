<?php

namespace Tests\Feature\ApiContract;

use App\Models\Employee\LeaveBalance;
use App\Models\Employee\LeaveRequest;
use App\Models\Employee\LeaveType;
use App\Models\User;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

abstract class ApiContractTestCase extends TestCase
{
    protected function authenticateAs(array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $token = JWTAuth::fromUser($user);

        $this->withHeader('Authorization', "Bearer {$token}");

        return $user;
    }

    protected function assertApiMeta($response, int $status, string $message): void
    {
        $response->assertJson([
            'meta' => [
                'status' => $status,
                'message' => $message,
            ],
        ]);
    }

    protected function createLeaveType(array $attributes = []): LeaveType
    {
        return LeaveType::create(array_replace([
            'code' => 'TEST-' . uniqid(),
            'name' => 'Cuti Test',
            'is_deduct_balance' => true,
        ], $attributes));
    }

    protected function createLeaveRequest(array $attributes = []): LeaveRequest
    {
        $attributes += [
            'user_id' => User::factory()->create()->id,
            'leave_type_id' => $this->createLeaveType()->id,
            'start_date' => '2026-10-10',
            'end_date' => '2026-10-10',
            'total_days' => 1,
            'reason' => 'Keperluan keluarga',
            'status' => 'SUBMITTED',
        ];

        return LeaveRequest::create($attributes);
    }

    protected function createLeaveBalance(array $attributes = []): LeaveBalance
    {
        $attributes += [
            'user_id' => User::factory()->create()->id,
            'leave_type_id' => $this->createLeaveType()->id,
            'year' => 2026,
            'total_quota' => 12,
            'used_quota' => 0,
            'remaining_balance' => 12,
        ];

        return LeaveBalance::create($attributes);
    }
}
