<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_a_user_with_a_confirmed_password(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('users.index'))
            ->assertOk()
            ->assertSee('Buat akun baru')
            ->assertSee('Kata sandi sementara');

        $response = $this->actingAs($admin)
            ->post(route('users.store'), [
                'name' => 'Operator Tambang',
                'email' => 'OPERATOR@EXAMPLE.COM',
                'role' => 'operator',
                'password' => 'strong-password-123',
                'password_confirmation' => 'strong-password-123',
            ]);

        $response->assertRedirect(route('users.index'));
        $this->assertDatabaseHas('users', [
            'name' => 'Operator Tambang',
            'email' => 'operator@example.com',
            'role' => 'operator',
            'is_active' => true,
        ]);
        $this->assertTrue(Hash::check(
            'strong-password-123',
            User::query()->where('email', 'operator@example.com')->sole()->password,
        ));
    }

    public function test_admin_can_change_a_users_role_and_reset_their_password(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($admin)
            ->patch(route('users.update', $operator), [
                'role' => 'finance',
                'is_active' => '1',
                'password' => 'replacement-password-123',
                'password_confirmation' => 'replacement-password-123',
            ])
            ->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', [
            'id' => $operator->id,
            'role' => 'finance',
            'is_active' => true,
        ]);
        $this->assertTrue(Hash::check('replacement-password-123', $operator->fresh()->password));
    }

    public function test_admin_cannot_create_an_account_with_a_short_password(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('users.store'), [
                'name' => 'Operator Tambang',
                'email' => 'operator@example.com',
                'role' => 'operator',
                'password' => 'too-short',
                'password_confirmation' => 'too-short',
            ])
            ->assertSessionHasErrors('password');

        $this->assertDatabaseCount('users', 1);
    }

    public function test_non_admin_cannot_manage_user_accounts(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)
            ->get(route('users.index'))
            ->assertForbidden();

        $this->post(route('users.store'), [
            'name' => 'Unauthorized User',
            'email' => 'unauthorized@example.com',
            'role' => 'admin',
            'password' => 'strong-password-123',
            'password_confirmation' => 'strong-password-123',
        ])->assertForbidden();

        $this->assertDatabaseCount('users', 1);
    }

    public function test_finance_user_cannot_manage_user_accounts(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);

        $this->actingAs($finance)
            ->get(route('users.index'))
            ->assertForbidden();
    }

    public function test_admin_cannot_disable_or_demote_the_last_active_admin(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->patch(route('users.update', $admin), [
                'role' => 'operator',
                'is_active' => '0',
            ])
            ->assertSessionHasErrors('role');

        $this->assertDatabaseHas('users', [
            'id' => $admin->id,
            'role' => 'admin',
            'is_active' => true,
        ]);
    }

    public function test_inactive_user_cannot_sign_in_or_continue_an_existing_session(): void
    {
        $inactiveUser = User::factory()->create([
            'email' => 'inactive@example.com',
            'is_active' => false,
        ]);

        $this->post(route('login.store'), [
            'email' => $inactiveUser->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->actingAs($inactiveUser)
            ->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }
}
