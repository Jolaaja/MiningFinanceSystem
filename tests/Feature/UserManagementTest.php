<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\FundRequest;
use App\Models\User;
use App\Models\WorkLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_finance_user_index_guides_and_filters_by_status_and_role(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        User::factory()->create(['role' => 'operator', 'is_active' => true]);
        User::factory()->create(['role' => 'owner', 'is_active' => false]);

        $this->actingAs($finance)
            ->get(route('users.index'))
            ->assertOk()
            ->assertSeeText('Cara memakai Pengaturan')
            ->assertSeeText('Shortcut pengguna')
            ->assertViewHas('userCounts', [
                'all' => 3,
                'active' => 2,
                'inactive' => 1,
                'finance' => 1,
                'owner' => 1,
                'operator' => 1,
            ]);

        $this->get(route('users.index', ['status' => 'inactive']))
            ->assertOk()
            ->assertViewHas('users', fn ($users): bool => $users->total() === 1);

        $this->get(route('users.index', ['role' => 'operator']))
            ->assertOk()
            ->assertViewHas('users', fn ($users): bool => $users->total() === 1);

        $this->get(route('users.index', ['status' => 'invalid']))
            ->assertSessionHasErrors('status');
    }

    public function test_finance_can_create_a_user_with_a_confirmed_password(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);

        $this->actingAs($finance)
            ->get(route('users.index'))
            ->assertOk()
            ->assertSee('Buat akun baru')
            ->assertSee('Kata sandi sementara')
            ->assertDontSee('<option value="admin"', false);

        $response = $this->actingAs($finance)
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

    public function test_finance_can_change_a_users_role_and_reset_their_password(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($finance)
            ->get(route('users.index'))
            ->assertOk()
            ->assertSee('Nama pengguna')
            ->assertSee('Email login')
            ->assertSee(route('users.destroy', $operator));

        $this->actingAs($finance)
            ->patch(route('users.update', $operator), [
                'name' => 'Manager Lapangan Baru',
                'email' => 'MANAGER-BARU@EXAMPLE.COM',
                'role' => 'finance',
                'is_active' => '1',
                'password' => 'replacement-password-123',
                'password_confirmation' => 'replacement-password-123',
            ])
            ->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', [
            'id' => $operator->id,
            'name' => 'Manager Lapangan Baru',
            'email' => 'manager-baru@example.com',
            'role' => 'finance',
            'is_active' => true,
        ]);
        $this->assertTrue(Hash::check('replacement-password-123', $operator->fresh()->password));
    }

    public function test_finance_cannot_assign_an_email_already_used_by_another_account(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $operator = User::factory()->create(['role' => 'operator']);
        User::factory()->create(['email' => 'existing@example.com']);

        $this->actingAs($finance)
            ->patch(route('users.update', $operator), [
                'name' => $operator->name,
                'email' => 'existing@example.com',
                'role' => $operator->role,
                'is_active' => '1',
            ])
            ->assertSessionHasErrors('email');

        $this->assertSame($operator->email, $operator->fresh()->email);
    }

    public function test_finance_cannot_change_identity_of_an_account_with_history(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $operator = User::factory()->create(['role' => 'operator']);
        Expense::factory()->create(['user_id' => $operator->id]);

        $this->actingAs($finance)
            ->patch(route('users.update', $operator), [
                'name' => 'Manager Pengganti',
                'email' => 'pengganti@example.com',
                'role' => 'operator',
                'is_active' => '1',
            ])
            ->assertSessionHasErrors([
                'name' => 'Nama atau email akun yang sudah memiliki riwayat tidak dapat diubah. Nonaktifkan akun lama dan buat akun baru agar riwayat tetap akurat.',
                'email' => 'Nama atau email akun yang sudah memiliki riwayat tidak dapat diubah. Nonaktifkan akun lama dan buat akun baru agar riwayat tetap akurat.',
            ]);

        $this->assertDatabaseHas('users', [
            'id' => $operator->id,
            'name' => $operator->name,
            'email' => $operator->email,
        ]);
    }

    public function test_finance_can_change_access_for_an_account_with_history_without_changing_its_identity(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $operator = User::factory()->create(['role' => 'operator']);
        Expense::factory()->create(['user_id' => $operator->id]);

        $this->actingAs($finance)
            ->patch(route('users.update', $operator), [
                'name' => $operator->name,
                'email' => $operator->email,
                'role' => 'finance',
                'is_active' => '1',
            ])
            ->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', [
            'id' => $operator->id,
            'name' => $operator->name,
            'email' => $operator->email,
            'role' => 'finance',
        ]);
    }

    public function test_finance_cannot_create_an_account_with_a_short_password(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);

        $this->actingAs($finance)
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

    public function test_non_finance_cannot_manage_user_accounts(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)
            ->get(route('users.index'))
            ->assertForbidden();

        $this->post(route('users.store'), [
            'name' => 'Unauthorized User',
            'email' => 'unauthorized@example.com',
            'role' => 'finance',
            'password' => 'strong-password-123',
            'password_confirmation' => 'strong-password-123',
        ])->assertForbidden();

        $this->delete(route('users.destroy', $operator))->assertForbidden();

        $this->assertDatabaseCount('users', 1);
    }

    public function test_finance_cannot_assign_the_removed_admin_role(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($finance)
            ->post(route('users.store'), [
                'name' => 'Akun Admin',
                'email' => 'admin@example.com',
                'role' => 'admin',
                'password' => 'strong-password-123',
                'password_confirmation' => 'strong-password-123',
            ])
            ->assertSessionHasErrors('role');

        $this->patch(route('users.update', $operator), [
            'name' => $operator->name,
            'email' => $operator->email,
            'role' => 'admin',
            'is_active' => '1',
        ])->assertSessionHasErrors('role');

        $this->assertDatabaseCount('users', 2);
        $this->assertSame('operator', $operator->fresh()->role);
    }

    public function test_migration_converts_existing_admin_accounts_without_removing_them(): void
    {
        $admin = User::factory()->create([
            'email' => 'former-admin@example.com',
            'role' => 'admin',
        ]);
        $migration = require database_path('migrations/2026_12_05_233159_convert_admin_users_to_finance_role.php');

        $migration->up();

        $this->assertDatabaseHas('users', [
            'id' => $admin->id,
            'email' => 'former-admin@example.com',
            'role' => 'finance',
        ]);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_finance_cannot_disable_or_demote_its_own_account(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);

        $this->actingAs($finance)
            ->patch(route('users.update', $finance), [
                'name' => $finance->name,
                'email' => $finance->email,
                'role' => 'operator',
                'is_active' => '0',
            ])
            ->assertSessionHasErrors('role');

        $this->assertDatabaseHas('users', [
            'id' => $finance->id,
            'role' => 'finance',
            'is_active' => true,
        ]);
    }

    public function test_finance_can_delete_a_user_without_activity_and_audit_the_deletion(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $operator = User::factory()->create([
            'name' => 'Akun Baru',
            'email' => 'akun-baru@example.com',
            'role' => 'operator',
        ]);

        $this->actingAs($finance)
            ->delete(route('users.destroy', $operator))
            ->assertRedirect(route('users.index'))
            ->assertSessionHas('success', 'Akun pengguna berhasil dihapus.');

        $this->assertDatabaseMissing('users', ['id' => $operator->id]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $finance->id,
            'event' => 'user.deleted',
            'auditable_type' => User::class,
            'auditable_id' => $operator->id,
            'summary' => 'Akun pengguna dihapus: Akun Baru (akun-baru@example.com)',
        ]);
    }

    public function test_finance_cannot_delete_a_user_with_expense_history(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $operator = User::factory()->create(['role' => 'operator']);
        Expense::factory()->create(['user_id' => $operator->id]);

        $this->actingAs($finance)
            ->delete(route('users.destroy', $operator))
            ->assertSessionHasErrors([
                'user' => 'Akun dengan riwayat keuangan atau operasional tidak dapat dihapus. Nonaktifkan akun agar riwayat tetap tersimpan.',
            ]);

        $this->assertDatabaseHas('users', ['id' => $operator->id]);
    }

    public function test_finance_cannot_delete_a_user_with_work_log_history(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $operator = User::factory()->create(['role' => 'operator']);
        WorkLog::factory()->create(['user_id' => $operator->id]);

        $this->actingAs($finance)
            ->delete(route('users.destroy', $operator))
            ->assertSessionHasErrors('user');

        $this->assertDatabaseHas('users', ['id' => $operator->id]);
    }

    public function test_finance_cannot_delete_a_user_with_fund_request_history(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $operator = User::factory()->create(['role' => 'operator']);
        FundRequest::factory()->create(['user_id' => $operator->id]);

        $this->actingAs($finance)
            ->delete(route('users.destroy', $operator))
            ->assertSessionHasErrors('user');

        $this->assertDatabaseHas('users', ['id' => $operator->id]);
    }

    public function test_user_with_audit_activity_cannot_be_deleted(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $operator = User::factory()->create(['role' => 'operator']);
        AuditLog::query()->create([
            'actor_id' => $operator->id,
            'event' => 'work_log.submitted',
            'auditable_type' => User::class,
            'auditable_id' => $operator->id,
            'summary' => 'Aktivitas pengguna dicatat',
        ]);

        $this->actingAs($finance)
            ->delete(route('users.destroy', $operator))
            ->assertSessionHasErrors('user');

        $this->assertDatabaseHas('users', ['id' => $operator->id]);
    }

    public function test_finance_cannot_delete_its_own_account(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);

        $this->actingAs($finance)
            ->delete(route('users.destroy', $finance))
            ->assertSessionHasErrors([
                'user' => 'Anda tidak dapat menghapus akun yang sedang digunakan.',
            ]);

        $this->assertDatabaseHas('users', ['id' => $finance->id]);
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
