<?php

namespace Tests\Unit;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AuthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AuthServiceTest extends TestCase
{
    use RefreshDatabase;

    private AuthService $authService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->authService = app(AuthService::class);
    }

    public function test_it_can_register_a_user(): void
    {
        $data = [
            'first_name' => 'John',
            'last_name' => 'Doe',
            'email' => 'john@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ];

        $user = $this->authService->register($data);

        $this->assertInstanceOf(User::class, $user);
        $this->assertEquals('john@example.com', $user->email);
        $this->assertEquals('John', $user->first_name);
        $this->assertEquals('Doe', $user->last_name);
        $this->assertDatabaseHas('users', ['email' => 'john@example.com']);
    }

    public function test_it_throws_exception_when_email_is_already_taken(): void
    {
        // Créer un utilisateur existant
        User::factory()->create(['email' => 'john@example.com']);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Cet email est déjà utilisé.');

        $data = [
            'first_name' => 'John',
            'last_name' => 'Doe',
            'email' => 'john@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ];

        $this->authService->register($data);
    }

    public function test_it_can_authenticate_a_user(): void
    {
        $user = User::factory()->create([
            'email' => 'john@example.com',
            'password' => bcrypt('password123'),
        ]);

        $authenticatedUser = $this->authService->authenticate([
            'email' => 'john@example.com',
            'password' => 'password123',
        ]);

        $this->assertEquals($user->id, $authenticatedUser->id);
    }

    public function test_it_throws_exception_for_invalid_credentials(): void
    {
        User::factory()->create([
            'email' => 'john@example.com',
            'password' => bcrypt('password123'),
        ]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Les identifiants sont incorrects.');

        $this->authService->authenticate([
            'email' => 'john@example.com',
            'password' => 'wrongpassword',
        ]);
    }

    public function test_it_throws_exception_when_user_is_blocked(): void
    {
        $user = User::factory()->blocked()->create([
            'email' => 'john@example.com',
            'password' => bcrypt('password123'),
        ]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Ce compte a été désactivé ou bloqué.');

        $this->authService->authenticate([
            'email' => 'john@example.com',
            'password' => 'password123',
        ]);
    }
}
