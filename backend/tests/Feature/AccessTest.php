<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccessTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'test-only-password';

    protected function setUp(): void
    {
        parent::setUp();

        config(['sanctum.stateful' => ['127.0.0.1:5173']]);
        $this->withHeader('Referer', 'http://127.0.0.1:5173/');
    }

    private function login(User $user, string $password = self::PASSWORD)
    {
        return $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => $password]);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Administrator]);
    }

    private function asUser(User $user): static
    {
        Auth::forgetGuards();

        return $this->actingAs($user, 'web')->withSession(['user_version' => $user->session_version]);
    }

    private function fields(User $user, array $changes = []): array
    {
        return array_replace([
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role->value,
            'active' => $user->active,
        ], $changes);
    }

    public function test_login_and_authenticated_user(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $this->login($user)->assertOk()->assertJsonPath('data.id', $user->id)->assertJsonMissingPath('data.password');
        $this->assertAuthenticatedAs($user, 'web');
        $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('data.role', 'VENDEDOR');
    }

    public function test_wrong_credentials_and_rate_limit(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->login($user, 'incorrecta')->assertUnprocessable()->assertJsonValidationErrors('email');
        }
        $this->login($user)->assertTooManyRequests()->assertHeader('Retry-After');
        $this->assertGuest('web');
    }

    public function test_inactive_user_cannot_sign_in(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD, 'active' => false]);
        $this->login($user)->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertGuest('web');
    }

    public function test_deactivation_and_reactivation_do_not_restore_existing_sessions(): void
    {
        $admin = $this->admin();
        $seller = User::factory()->create();
        $staleSession = $seller->session_version;
        $this->asUser($admin)->patchJson("/api/users/{$seller->id}", $this->fields($seller, ['active' => false]))->assertOk();
        $this->asUser($seller->refresh())->getJson('/api/auth/me')->assertUnauthorized();

        $this->asUser($admin)->patchJson("/api/users/{$seller->id}", $this->fields($seller, ['active' => true]))->assertOk();
        $this->asUser($seller->refresh())->withSession(['user_version' => $staleSession])
            ->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_guest_cannot_use_protected_routes(): void
    {
        $this->getJson('/api/auth/me')->assertUnauthorized();
        $this->getJson('/api/users')->assertUnauthorized();
        $this->postJson('/api/users')->assertUnauthorized();
    }

    public function test_administrator_can_create_edit_and_list_accounts(): void
    {
        $this->asUser($this->admin());
        $created = $this->postJson('/api/users', [
            'name' => 'Operador',
            'email' => 'OPERADOR@example.test',
            'password' => self::PASSWORD,
            'role' => 'VENDEDOR',
            'active' => true,
        ])->assertCreated()->assertJsonPath('data.email', 'operador@example.test')
            ->assertJsonMissingPath('data.password')->json('data');

        $seller = User::findOrFail($created['id']);
        $this->assertTrue(Hash::check(self::PASSWORD, $seller->password));
        $this->patchJson("/api/users/{$seller->id}", $this->fields($seller, ['name' => 'Nuevo nombre', 'active' => false]))
            ->assertOk()->assertJsonPath('data.active', false);
        $this->getJson('/api/users')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_seller_cannot_manage_users(): void
    {
        $seller = User::factory()->create();
        $this->asUser($seller)->getJson('/api/users')->assertForbidden();
        $this->postJson('/api/users')->assertForbidden();
        $this->patchJson("/api/users/{$seller->id}", $this->fields($seller, ['role' => 'ADMINISTRADOR']))->assertForbidden();
    }

    public function test_last_active_administrator_cannot_be_disabled_demoted_or_deleted(): void
    {
        $user = $this->admin();
        $this->asUser($user);
        $this->patchJson("/api/users/{$user->id}", $this->fields($user, ['active' => false]))
            ->assertUnprocessable()->assertJsonValidationErrors('active');
        $this->patchJson("/api/users/{$user->id}", $this->fields($user, ['role' => 'VENDEDOR']))
            ->assertUnprocessable()->assertJsonValidationErrors('active');
        $this->deleteJson("/api/users/{$user->id}")->assertMethodNotAllowed();
        $this->assertTrue($user->refresh()->active);

        $this->admin();
        $this->patchJson("/api/users/{$user->id}", $this->fields($user, ['active' => false]))->assertOk();
    }

    public function test_logout_invalidates_session(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $this->login($user)->assertOk();
        $this->postJson('/api/auth/logout')->assertNoContent();
        $this->assertGuest('web');
        Auth::forgetGuards();
        $this->getJson('/api/auth/me')->assertUnauthorized();
    }
}
