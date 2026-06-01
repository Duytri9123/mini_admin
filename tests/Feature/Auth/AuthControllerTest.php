<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Feature coverage for the Sanctum auth endpoints (design 6.1).
 *
 * Verifies token issue/revoke, the {data,...} response shape, 422 on invalid
 * input (no token issued), the baseline `user` role assignment, and the
 * fcm-token store.
 *
 * Requirements: 1.1, 1.2, 1.3, 1.6, 9.4, 16.5
 */
class AuthControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Roles must exist so register can assignRole('user') (design 8).
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    /** Req 1.1 — valid registration creates an account and issues a token. */
    public function test_register_creates_user_and_issues_token(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'name' => 'Ada Lovelace',
            'username' => 'ada',
            'email' => 'ada@example.com',
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
        ]);

        $response->assertCreated()
            ->assertJsonStructure([
                'data' => [
                    'token',
                    'tokenType',
                    'user' => ['id', 'email', 'role', 'roles'],
                ],
            ])
            ->assertJsonPath('data.tokenType', 'Bearer')
            ->assertJsonPath('data.user.role', 'user');

        $this->assertNotEmpty($response->json('data.token'));

        $user = User::where('email', 'ada@example.com')->first();
        $this->assertNotNull($user);
        $this->assertTrue($user->hasRole('user'));
        // Token persisted (issued) for the new user.
        $this->assertCount(1, $user->tokens);
    }

    /** Req 1.3 / 16.5 — invalid registration returns 422 and issues no token. */
    public function test_register_invalid_input_returns_422_without_token(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'name' => '',
            'email' => 'not-an-email',
            'password' => 'short',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'email', 'password']);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    /** Req 1.2 — valid login returns a token and the user profile. */
    public function test_login_with_valid_credentials_returns_token_and_user(): void
    {
        $user = User::factory()->create([
            'email' => 'grace@example.com',
            'password' => Hash::make('correct-password'),
            'status' => 'active',
        ]);
        $user->assignRole('user');

        $response = $this->postJson('/api/auth/login', [
            'email' => 'grace@example.com',
            'password' => 'correct-password',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.tokenType', 'Bearer')
            ->assertJsonPath('data.user.email', 'grace@example.com');

        $this->assertNotEmpty($response->json('data.token'));
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    /** Req 1.3 — wrong password returns 422 and issues no token. */
    public function test_login_with_wrong_password_returns_422_without_token(): void
    {
        $user = User::factory()->create([
            'email' => 'grace@example.com',
            'password' => Hash::make('correct-password'),
        ]);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'grace@example.com',
            'password' => 'wrong-password',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    /** Req 1.x — /auth/me requires a token and returns the user + role. */
    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_me_returns_current_user_with_role(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->assignRole('user');

        Sanctum::actingAs($user);

        $this->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.role', 'user')
            ->assertJsonPath('data.roles.0', 'user');
    }

    /** Req 1.6 — logout revokes the current access token. */
    public function test_logout_revokes_current_token(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('app-mini')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/auth/logout')
            ->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    /** Req 9.4 — fcm-token stores the device push token for the user. */
    public function test_fcm_token_is_stored_for_authenticated_user(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/auth/fcm-token', [
            'fcm_token' => 'device-token-abc-123',
        ])->assertOk();

        $this->assertSame('device-token-abc-123', $user->fresh()->fcm_token);
    }

    /** Req 9.4 / 16.5 — fcm-token requires the field (422 on missing). */
    public function test_fcm_token_requires_a_token_value(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/auth/fcm-token', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['fcm_token']);
    }
}
