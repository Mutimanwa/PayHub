<?php

namespace Tests\Feature;

use App\Domain\Identity\Models\RefreshToken;
use App\Domain\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_can_register_a_user(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'first_name' => 'John',
            'last_name' => 'Doe',
            'email' => 'john@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => ['id', 'uuid', 'email', 'first_name', 'last_name', 'status'],
            ])
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('users', ['email' => 'john@example.com']);
    }

    public function test_it_validates_registration_data(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'email' => 'invalid-email',
            'password' => '123',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['first_name', 'last_name', 'email', 'password']);
    }

    public function test_it_can_login_a_user(): void
    {
        User::factory()->create([
            'email' => 'john@example.com',
            'password' => Hash::make('password123'),
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'john@example.com',
            'password' => 'password123',
        ]);

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'user',
                    'tokens' => ['access_token', 'token_type', 'expires_in', 'refresh_token'],
                ],
            ])
            ->assertJson(['success' => true, 'message' => 'Connexion réussie.']);
    }

    public function test_it_can_refresh_an_access_token_with_plain_refresh_token(): void
    {
        User::factory()->create([
            'email' => 'john@example.com',
            'password' => Hash::make('password123'),
        ]);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'john@example.com',
            'password' => 'password123',
        ])->assertStatus(200);

        $plainRefreshToken = $login->json('data.tokens.refresh_token');
        $this->assertSame(64, strlen($plainRefreshToken));

        $refresh = $this->postJson('/api/v1/auth/refresh', [
            'refresh_token' => $plainRefreshToken,
        ]);

        $refresh->assertStatus(200)
            ->assertJsonStructure(['success', 'data' => ['access_token', 'refresh_token']]);

        // Rotation : l'ancien refresh token est révoqué.
        $this->assertSame(1, RefreshToken::where('revoked', true)->count());

        $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $plainRefreshToken])
            ->assertStatus(422);
    }

    public function test_it_can_logout_a_user(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;

        $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->postJson('/api/v1/auth/logout')
            ->assertStatus(200)
            ->assertJson(['success' => true, 'message' => 'Déconnexion réussie.']);

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_it_returns_current_user_profile(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;

        $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->getJson('/api/v1/auth/me')
            ->assertStatus(200)
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.email', $user->email)
            ->assertJsonStructure([
                'success',
                'data' => ['id', 'uuid', 'email', 'first_name', 'last_name', 'full_name', 'status', 'role'],
            ]);
    }

    public function test_it_resets_password_and_revokes_existing_tokens(): void
    {
        $user = User::factory()->create(['email' => 'john@example.com']);
        $accessToken = $user->createToken('test')->plainTextToken;

        $forgot = $this->postJson('/api/v1/auth/password/forgot', ['email' => 'john@example.com'])
            ->assertStatus(200);

        $resetToken = $forgot->json('data.reset_token');
        $this->assertNotEmpty($resetToken);

        $this->postJson('/api/v1/auth/password/reset', [
            'email' => 'john@example.com',
            'token' => $resetToken,
            'password' => 'newpassword456',
            'password_confirmation' => 'newpassword456',
        ])->assertStatus(200);

        $this->withHeaders(['Authorization' => 'Bearer '.$accessToken])
            ->getJson('/api/v1/auth/me')
            ->assertStatus(401);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'john@example.com',
            'password' => 'newpassword456',
        ])->assertStatus(200);
    }
}
