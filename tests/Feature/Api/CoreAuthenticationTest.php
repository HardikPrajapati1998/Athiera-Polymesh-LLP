<?php

namespace Tests\Feature\Api;

use App\Models\Permission;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CoreAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_user_can_sign_in_with_an_api_token_and_login_is_recorded(): void
    {
        $user = User::factory()->create(['password' => 'Correct-Horse-Battery-1']);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'Correct-Horse-Battery-1',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('token_type', 'Bearer');
        $this->assertDatabaseHas('user_login_events', [
            'user_id' => $user->id,
            'email' => $user->email,
            'successful' => true,
        ]);
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'name' => 'erp-api',
        ]);
    }

    public function test_invalid_password_is_rejected_and_failed_login_is_recorded(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'incorrect-password',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertDatabaseHas('user_login_events', [
            'user_id' => $user->id,
            'email' => $user->email,
            'successful' => false,
        ]);
    }

    public function test_inactive_account_cannot_sign_in(): void
    {
        $user = User::factory()->create(['is_active' => false]);

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertSame(0, $user->tokens()->count());
        $this->assertDatabaseHas('user_login_events', [
            'user_id' => $user->id,
            'successful' => false,
        ]);
    }

    public function test_logout_revokes_the_current_api_token(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test-token');

        $this->withToken($token->plainTextToken)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $this->assertSame(0, $user->tokens()->count());
        $this->withToken($token->plainTextToken)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();
    }

    public function test_first_party_spa_login_uses_the_session_guard(): void
    {
        $user = User::factory()->create();

        $this->withHeader('Origin', 'http://localhost:8000')
            ->postJson('/api/v1/auth/login', [
                'email' => $user->email,
                'password' => 'password',
            ])
            ->assertOk()
            ->assertJsonMissingPath('token');

        $this->withHeader('Origin', 'http://localhost:8000')
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);
    }

    public function test_forgot_password_sends_a_reset_notification_without_disclosing_account_state(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->postJson('/api/v1/auth/password/forgot', ['email' => $user->email])
            ->assertAccepted()
            ->assertJsonPath('message', 'If the account exists, a password reset link has been sent.');

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_user_can_change_password_and_existing_api_tokens_are_revoked(): void
    {
        $user = User::factory()->create(['password' => 'Initial-Password-2040']);
        $token = $user->createToken('current-device');

        $this->withToken($token->plainTextToken)
            ->putJson('/api/v1/auth/password', [
                'current_password' => 'Initial-Password-2040',
                'password' => 'Updated-Password-2040',
                'password_confirmation' => 'Updated-Password-2040',
            ])
            ->assertOk();

        $this->assertSame(0, $user->tokens()->count());
        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'Updated-Password-2040',
        ])->assertOk();
    }

    public function test_user_can_create_and_revoke_a_limited_api_token(): void
    {
        $user = User::factory()->create();
        $permission = Permission::factory()->create(['code' => 'core.dashboard.view']);
        $user->permissions()->attach($permission, ['is_granted' => true]);

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/tokens', [
                'name' => 'reporting-client',
                'abilities' => ['core.dashboard.view'],
            ])
            ->assertCreated();

        $tokenId = $response->json('data.id');
        $this->assertSame(['core.dashboard.view'], $user->tokens()->findOrFail($tokenId)->abilities);

        $this->actingAs($user, 'sanctum')
            ->deleteJson("/api/v1/tokens/{$tokenId}")
            ->assertNoContent();

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $tokenId]);
    }

    public function test_user_can_list_their_own_sessions_when_database_sessions_are_not_enabled(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/sessions')
            ->assertOk()
            ->assertJsonPath('data', []);
    }
}
