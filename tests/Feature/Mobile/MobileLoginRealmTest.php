<?php

namespace Tests\Feature\Mobile;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Traits\CreatesTestTenant;
use Tests\TestCase;

/**
 * Users are unique per (mobile_number, realm), so one number can hold an ERP account and an account of the
 * retired gold-loan realm. The web signs in within the ERP realm; the app looked the number up across all
 * realms and could pick the retired account, answering "Invalid mobile number or password" to a correct
 * ERP password (production, 2026-12-02). The app now signs in within the ERP realm too.
 */
class MobileLoginRealmTest extends TestCase
{
    use CreatesTestTenant, RefreshDatabase;

    public function test_app_signs_in_the_erp_account_when_the_number_also_has_a_retired_realm_account(): void
    {
        [$owner, $shop] = $this->createRetailerTenant();
        $owner->forceFill(['mobile_number' => '9811100001', 'password' => Hash::make('erp-secret-1')])->save();
        // The retired account is created first, so an unscoped lookup finds it before the ERP one.
        User::query()->whereKey($owner->id)->update(['realm' => 'dhiran']);
        $erp = User::factory()->create([
            'shop_id' => $shop->id, 'role_id' => $owner->role_id, 'is_active' => true,
            'mobile_number' => '9811100001', 'password' => Hash::make('erp-secret-2'),
        ]);

        $this->postJson('/api/mobile/auth/login', ['mobile_number' => '9811100001', 'password' => 'erp-secret-2'])
            ->assertOk()
            ->assertJsonPath('user.id', $erp->id);
    }

    public function test_the_retired_realm_account_cannot_sign_in_to_the_app(): void
    {
        [$owner] = $this->createRetailerTenant();
        $owner->forceFill(['mobile_number' => '9811100002', 'password' => Hash::make('old-secret')])->save();
        User::query()->whereKey($owner->id)->update(['realm' => 'dhiran']);

        $this->postJson('/api/mobile/auth/login', ['mobile_number' => '9811100002', 'password' => 'old-secret'])
            ->assertStatus(401);
    }
}
