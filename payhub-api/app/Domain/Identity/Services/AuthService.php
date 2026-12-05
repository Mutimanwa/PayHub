<?php

/**
 * Service d'authentification
 * Gère l'inscription, la connexion et la déconnexion des utilisateurs
 */

namespace App\Domain\Identity\Services;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Repositories\UserRepository;
use App\Shared\Enums\UserStatus;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthService
{
    public function __construct(
        private readonly UserRepository $userRepository
    ) {}

    /**
     * Inscription d'un nouvel utilisateur
     */
    public function register(array $data): User
    {
        // Vérifier que l'email n'est pas déjà utilisé
        if ($this->userRepository->emailExists($data['email'])) {
            throw ValidationException::withMessages([
                'email' => ['Cet email est déjà utilisé.'],
            ]);
        }

        // Créer l'utilisateur
        $userData = [
            'first_name' => $data['first_name'] ?? null,
            'last_name' => $data['last_name'] ?? null,
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'phone' => $data['phone'] ?? null,
            'status' => UserStatus::ACTIVE->value,
            'role_id' => $data['role_id'] ?? null,
            'company_id' => $data['company_id'] ?? null,
        ];

        return $this->userRepository->create($userData);
    }

    /**
     * Authentifie un utilisateur
     */
    public function authenticate(array $credentials): User
    {
        $user = $this->userRepository->findByEmail($credentials['email']);

        if (! $user) {
            throw ValidationException::withMessages([
                'email' => ['Les identifiants sont incorrects.'],
            ]);
        }

        // Vérifier le mot de passe (message identique à l'email inconnu pour éviter l'énumération)
        if (! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Les identifiants sont incorrects.'],
            ]);
        }

        // Vérifier le statut
        if (! $user->canLogin()) {
            throw ValidationException::withMessages([
                'email' => ['Ce compte a été désactivé ou bloqué.'],
            ]);
        }

        // Mettre à jour la date de dernière connexion
        $this->userRepository->updateLastLogin($user);

        return $user;
    }

    /**
     * Vérifie le code 2FA (si activé)
     */
    public function verifyTwoFactor(User $user, string $code): bool
    {
        if (! $user->two_factor_enabled) {
            return true;
        }

        // TODO: Implémenter la vérification 2FA
        // Pour l'instant, on accepte tous les codes en développement
        return true;
    }

    /**
     * Génère un token de réinitialisation de mot de passe
     */
    public function generatePasswordResetToken(string $email): string
    {
        $user = $this->userRepository->findByEmail($email);

        if (! $user) {
            throw ValidationException::withMessages([
                'email' => ['Aucun utilisateur trouvé avec cet email.'],
            ]);
        }

        // Générer un token
        $token = bin2hex(random_bytes(32));

        // Sauvegarder dans la table password_reset_tokens
        \DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $email],
            ['token' => bcrypt($token), 'created_at' => now()]
        );

        return $token;
    }

    /**
     * Réinitialise le mot de passe
     */
    public function resetPassword(string $email, string $token, string $newPassword): void
    {
        $record = \DB::table('password_reset_tokens')
            ->where('email', $email)
            ->first();

        if (! $record || ! Hash::check($token, $record->token)) {
            throw ValidationException::withMessages([
                'token' => ['Le token de réinitialisation est invalide.'],
            ]);
        }

        // Vérifier l'expiration (24h)
        if (now()->diffInHours($record->created_at) > 24) {
            throw ValidationException::withMessages([
                'token' => ['Le token de réinitialisation a expiré.'],
            ]);
        }

        $user = $this->userRepository->findByEmail($email);

        if (! $user) {
            throw ValidationException::withMessages([
                'email' => ['Aucun utilisateur trouvé avec cet email.'],
            ]);
        }

        // Mettre à jour le mot de passe
        $this->userRepository->update($user, [
            'password' => Hash::make($newPassword),
        ]);

        // Supprimer le token
        \DB::table('password_reset_tokens')->where('email', $email)->delete();
    }
}
