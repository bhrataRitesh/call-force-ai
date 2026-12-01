<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RbacTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_permissions_are_strictly_enforced_across_api_routes(): void
    {
        $superAdmin = User::create([
            'name' => 'Super',
            'email' => 'super@test.local',
            'password' => Hash::make('secret123'),
            'role' => User::ROLE_SUPER_ADMIN,
        ]);

        $finance = User::create([
            'name' => 'Finance',
            'email' => 'finance@test.local',
            'password' => Hash::make('secret123'),
            'role' => User::ROLE_FINANCE,
        ]);

        $support = User::create([
            'name' => 'Support',
            'email' => 'support@test.local',
            'password' => Hash::make('secret123'),
            'role' => User::ROLE_SUPPORT,
        ]);

        // Support cannot access finance or payment settings or audit logs
        $this->actingAs($support)->getJson('/api/finance/ledger')->assertStatus(403);
        $this->actingAs($support)->getJson('/api/payments/settings')->assertStatus(403);
        $this->actingAs($support)->getJson('/api/audit-logs')->assertStatus(403);

        // Finance can read finance & payment settings, but cannot update payment keys or access campaigns
        $this->actingAs($finance)->getJson('/api/finance/ledger')->assertStatus(200);
        $this->actingAs($finance)->getJson('/api/payments/settings')->assertStatus(200);
        $this->actingAs($finance)->putJson('/api/payments/settings', ['is_test_mode' => true])->assertStatus(403);
        $this->actingAs($finance)->getJson('/api/campaigns')->assertStatus(403);

        // Super admin has full access
        $this->actingAs($superAdmin)->getJson('/api/finance/ledger')->assertStatus(200);
        $this->actingAs($superAdmin)->getJson('/api/payments/settings')->assertStatus(200);
        $this->actingAs($superAdmin)->getJson('/api/campaigns')->assertStatus(200);
        $this->actingAs($superAdmin)->getJson('/api/audit-logs')->assertStatus(200);
    }

    public function test_admin_2fa_login_flow_works_with_configured_test_code(): void
    {
        User::create([
            'name' => '2FA Admin',
            'email' => '2fa@test.local',
            'password' => Hash::make('secret123'),
            'role' => User::ROLE_SUPER_ADMIN,
            'two_factor_enabled' => true,
        ]);

        $loginRes = $this->postJson('/api/auth/login', [
            'email' => '2fa@test.local',
            'password' => 'secret123',
        ])->assertStatus(200);

        $loginRes->assertJson(['requires_2fa' => true]);

        $verifyRes = $this->postJson('/api/auth/verify-2fa', [
            'email' => '2fa@test.local',
            'code' => config('callforce.test_2fa_code'),
        ])->assertStatus(200);

        $verifyRes->assertJsonStructure(['token', 'user' => ['id', 'email', 'role']]);
    }
}
