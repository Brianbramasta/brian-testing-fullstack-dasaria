<?php

namespace Tests\Feature\ApiContract;

use App\Models\User;

class AdminApiContractTest extends ApiContractTestCase
{
    public function test_admin_user_listing_returns_the_documented_paginated_shape(): void
    {
        $this->authenticateAs(['role' => 'admin']);
        $manager = User::factory()->create([
            'name' => 'John Smith (Approver)',
            'role' => 'approver',
        ]);
        User::factory()->create([
            'name' => 'Jane Doe',
            'email' => 'jane@dasaria.com',
            'role' => 'employee',
            'manager_id' => $manager->id,
        ]);

        $response = $this->getJson('/api/v1/admin/users?role=employee&per_page=1');

        $response->assertOk()->assertJsonStructure([
            'meta' => ['status', 'message'],
            'data' => [
                'current_page',
                'data' => [[
                    'id',
                    'name',
                    'email',
                    'role',
                    'manager_id',
                    'manager_name',
                    'created_at',
                ]],
                'per_page',
                'to',
                'total',
            ],
        ])->assertJsonPath('data.data.0.email', 'jane@dasaria.com')
            ->assertJsonPath('data.data.0.manager_name', 'John Smith (Approver)')
            ->assertJsonPath('data.total', 1);
        $this->assertApiMeta($response, 200, 'Daftar pengguna berhasil diambil');
    }

    public function test_admin_can_create_a_user_and_receives_the_documented_fields(): void
    {
        $this->authenticateAs(['role' => 'admin']);
        $manager = User::factory()->create(['role' => 'approver']);

        $response = $this->postJson('/api/v1/admin/users', [
            'name' => 'Michael Taylor',
            'email' => 'michael.t@dasaria.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'employee',
            'manager_id' => $manager->id,
        ]);

        $response->assertCreated()->assertJsonStructure([
            'meta' => ['status', 'message'],
            'data' => ['id', 'name', 'email', 'role', 'manager_id', 'created_at'],
        ])->assertJsonPath('data.name', 'Michael Taylor')
            ->assertJsonPath('data.email', 'michael.t@dasaria.com')
            ->assertJsonPath('data.role', 'employee')
            ->assertJsonPath('data.manager_id', $manager->id);
        $this->assertApiMeta($response, 201, 'Pengguna berhasil dibuat');
    }

    public function test_admin_user_validation_errors_follow_the_contract_envelope(): void
    {
        $admin = $this->authenticateAs(['role' => 'admin']);
        User::factory()->create(['email' => 'existing@dasaria.com']);

        $response = $this->postJson('/api/v1/admin/users', [
            'name' => 'Duplicate',
            'email' => 'existing@dasaria.com',
            'password' => 'password123',
            'password_confirmation' => 'not-the-same',
            'role' => 'invalid',
        ]);

        $response->assertUnprocessable()
            ->assertJsonStructure([
                'meta' => ['status', 'message'],
                'data' => ['email', 'password', 'role'],
            ]);
        $this->assertApiMeta($response, 422, 'Validasi gagal');
        $this->assertDatabaseHas('mt_users', ['id' => $admin->id]);
    }

    public function test_admin_can_update_a_user_and_receives_the_documented_fields(): void
    {
        $this->authenticateAs(['role' => 'admin']);
        $user = User::factory()->create([
            'name' => 'Jane Doe',
            'email' => 'jane@dasaria.com',
            'role' => 'employee',
        ]);

        $response = $this->putJson("/api/v1/admin/users/{$user->id}", [
            'name' => 'Jane Doe Updated',
            'email' => 'jane.updated@dasaria.com',
            'role' => 'approver',
            'manager_id' => null,
        ]);

        $response->assertOk()->assertJsonStructure([
            'meta' => ['status', 'message'],
            'data' => ['id', 'name', 'email', 'role', 'manager_id', 'updated_at'],
        ])->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.name', 'Jane Doe Updated')
            ->assertJsonPath('data.role', 'approver');
        $this->assertApiMeta($response, 200, 'Data pengguna berhasil diperbarui');
    }

    public function test_updating_a_missing_user_returns_the_documented_not_found_response(): void
    {
        $this->authenticateAs(['role' => 'admin']);

        $response = $this->putJson('/api/v1/admin/users/999999', ['name' => 'Missing']);

        $response->assertNotFound()->assertJsonPath('data', null);
        $this->assertApiMeta($response, 404, 'Data pengguna tidak ditemukan.');
    }

    public function test_non_admin_users_are_forbidden_from_user_management(): void
    {
        $this->authenticateAs(['role' => 'employee']);

        $response = $this->getJson('/api/v1/admin/users');

        $response->assertForbidden()->assertJsonPath('data', null);
        $this->assertApiMeta(
            $response,
            403,
            'Forbidden. Hanya Administrator yang dapat mengakses modul ini.'
        );
    }
}
