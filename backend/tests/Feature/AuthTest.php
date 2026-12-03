<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_visitor_can_register_as_patient_and_receive_token(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Ana Torres',
            'email' => 'Ana@Example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'document_number' => '0912345678',
            'birth_date' => '1995-04-10',
            'phone' => '0991234567',
        ]);

        $response
            ->assertCreated()
            ->assertJsonStructure(['token', 'user' => ['id', 'name', 'email', 'role', 'patient']])
            ->assertJsonPath('user.email', 'ana@example.com')
            ->assertJsonPath('user.role', Role::Patient->value)
            ->assertJsonPath('user.patient.document_number', '0912345678');

        $this->assertDatabaseHas('users', [
            'email' => 'ana@example.com',
            'role' => Role::Patient->value,
        ]);
        $this->assertDatabaseHas('patients', [
            'document_number' => '0912345678',
        ]);
    }

    public function test_register_rejects_duplicate_email_case_insensitively(): void
    {
        User::factory()->create(['email' => 'ana@example.com']);

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Otra Ana',
            'email' => 'ANA@EXAMPLE.COM',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'document_number' => '0999999999',
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_ERROR')
            ->assertJsonValidationErrors(['email']);
    }

    public function test_active_user_can_login_and_logout_revokes_token(): void
    {
        $patient = Patient::factory()->create();
        $user = $patient->user;

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $login
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.role', Role::Patient->value);

        $token = $login->json('token');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('id', $user->id);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/auth/logout')
            ->assertNoContent();

        // Reset auth guard cache to simulate a brand new HTTP request with the revoked token.
        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/me')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_login_fails_with_invalid_credentials(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])
            ->assertUnauthorized()
            ->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_inactive_user_cannot_login(): void
    {
        $user = User::factory()->inactive()->create();

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password',
        ])
            ->assertForbidden()
            ->assertJsonPath('code', 'USER_INACTIVE');
    }

    public function test_login_is_rate_limited_after_five_attempts(): void
    {
        $user = User::factory()->create(['email' => 'throttle-target@example.com']);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => $user->email,
                'password' => 'bad-pass',
            ])->assertUnauthorized();
        }

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'bad-pass',
        ])
            ->assertStatus(429)
            ->assertJsonPath('code', 'TOO_MANY_REQUESTS');
    }

    public function test_profile_update_ignores_role_escalation_and_updates_password(): void
    {
        $patient = Patient::factory()->create();
        $user = $patient->user;

        $response = $this->actingAs($user, 'sanctum')->putJson('/api/v1/me', [
            'name' => 'Ana Actualizada',
            'phone' => '0980000000',
            'role' => Role::Admin->value,
            'is_active' => false,
            'current_password' => 'password',
            'password' => 'newsecret123',
            'password_confirmation' => 'newsecret123',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('name', 'Ana Actualizada')
            ->assertJsonPath('role', Role::Patient->value)
            ->assertJsonPath('is_active', true)
            ->assertJsonPath('patient.phone', '0980000000');

        $user->refresh();
        $this->assertSame(Role::Patient, $user->role);
        $this->assertTrue(Hash::check('newsecret123', $user->password));
    }

    public function test_unauthenticated_request_to_protected_route_returns_401(): void
    {
        $this->getJson('/api/v1/me')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'UNAUTHENTICATED');
    }
}
