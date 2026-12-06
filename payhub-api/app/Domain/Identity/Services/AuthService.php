<?php

/**
 * Service d'authentification et d'onboarding.
 *
 * - Inscription publique : crée toujours une Company (pending) + company_users
 *   (merchant_owner), OU accepte une invitation signée à usage unique.
 * - Aucun rôle global ni company_id n'est accepté depuis la requête publique.
 * - Mot de passe oublié / réinitialisation : anti-énumération + expiration fiable.
 */

namespace App\Domain\Identity\Services;

use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Repositories\UserRepository;
use App\Domain\Merchant\Models\Company;
use App\Domain\Merchant\Models\CompanyUser;
use App\Domain\Merchant\Services\CompanyService;
use App\Shared\Enums\CompanyStatus;
use App\Shared\Enums\UserStatus;
use App\Shared\Tenancy\TenantContext;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthService
{
    /**
     * Hash bcrypt factice pour égaliser le temps de réponse quand un compte n'existe pas.
     */
    private const DUMMY_HASH = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';

    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly CompanyService $companyService
    ) {}

    /**
     * Inscription publique : onboarding d'une nouvelle entreprise OU invitation signée.
     * Ignore structurellement tout role_id / company_id fourni par l'appelant.
     */
    public function register(array $data): User
    {
        if (! empty($data['invitation_token'])) {
            return $this->acceptInvitation($data['invitation_token'], $data);
        }

        $ownerRole = $this->merchantOwnerRole();

        return DB::transaction(function () use ($data, $ownerRole): User {
            if ($this->userRepository->emailExists($data['email'])) {
                throw ValidationException::withMessages([
                    'email' => ['Cet email est déjà utilisé.'],
                ]);
            }

            $companyEmail = strtolower(trim((string) ($data['company_email'] ?? $data['email'])));
            if (Company::withoutTenancy()->where('email', $companyEmail)->exists()) {
                throw ValidationException::withMessages([
                    'company_email' => ['Cet email est déjà utilisé par une autre entreprise. Renseignez un email d\'entreprise distinct.'],
                ]);
            }

            $companyName = trim((string) ($data['company_name'] ?? ''));
            if ($companyName === '') {
                $companyName = trim('Entreprise de '.($data['first_name'] ?? '').' '.($data['last_name'] ?? ''));
            }

            $company = $this->companyService->createCompany([
                'name' => $companyName,
                'email' => $companyEmail,
                'phone' => $data['phone'] ?? null,
                'country' => $data['country'] ?? 'BI',
                'default_currency' => $data['default_currency'] ?? 'EUR',
                'status' => CompanyStatus::PENDING->value,
            ]);

            /** @var User $user */
            $user = $this->userRepository->create([
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'email' => strtolower(trim((string) $data['email'])),
                'password' => Hash::make($data['password']),
                'phone' => $data['phone'] ?? null,
                'status' => UserStatus::ACTIVE->value,
                'role_id' => null,
                'company_id' => $company->id,
            ]);

            CompanyUser::withoutTenancy()->create([
                'company_id' => $company->id,
                'user_id' => $user->id,
                'role_id' => $ownerRole->id,
                'joined_at' => now(),
            ]);

            $user->setRelation('company', $company);
            $user->setRelation('role', null);

            return $user;
        });
    }

    /**
     * Génère une invitation signée (HMAC app.key) à usage unique pour rejoindre une entreprise.
     */
    public function createInvitation(Company $company, string $email, Role $role, int $ttlHours = 72): string
    {
        $this->assertAssignableCompanyRole($role);

        $jti = Str::random(32);
        $expiresAt = now()->addHours(max(1, min($ttlHours, 168)))->getTimestamp();

        $payload = [
            'company_id' => $company->id,
            'email' => strtolower(trim($email)),
            'role_id' => $role->id,
            'exp' => $expiresAt,
            'jti' => $jti,
        ];

        Cache::put($this->invitationCacheKey($jti), true, Carbon::createFromTimestamp($expiresAt));

        $encoded = $this->base64UrlEncode(json_encode($payload, JSON_THROW_ON_ERROR));
        $signature = hash_hmac('sha256', $encoded, (string) config('app.key'));

        return $encoded.'.'.$signature;
    }

    /**
     * Accepte une invitation signée à usage unique.
     */
    public function acceptInvitation(string $token, array $data): User
    {
        $payload = $this->decodeInvitation($token);

        if (strtolower(trim((string) $data['email'])) !== $payload['email']) {
            throw ValidationException::withMessages([
                'invitation_token' => ['Cette invitation est destinée à une autre adresse email.'],
            ]);
        }

        return DB::transaction(function () use ($payload, $data): User {
            // Consommation atomique du jeton : une seconde utilisation échoue.
            if (! Cache::pull($this->invitationCacheKey($payload['jti']))) {
                throw ValidationException::withMessages([
                    'invitation_token' => ['Cette invitation a déjà été utilisée ou a expiré.'],
                ]);
            }

            if ($this->userRepository->emailExists($data['email'])) {
                throw ValidationException::withMessages([
                    'email' => ['Un compte existe déjà avec cet email. Connectez-vous pour accepter l\'invitation.'],
                ]);
            }

            /** @var Company $company */
            $company = Company::withoutTenancy()->findOrFail($payload['company_id']);
            /** @var Role $role */
            $role = Role::findOrFail($payload['role_id']);
            $this->assertAssignableCompanyRole($role);

            /** @var User $user */
            $user = $this->userRepository->create([
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'email' => $payload['email'],
                'password' => Hash::make($data['password']),
                'phone' => $data['phone'] ?? null,
                'status' => UserStatus::ACTIVE->value,
                'role_id' => null,
                'company_id' => $company->id,
            ]);

            CompanyUser::withoutTenancy()->create([
                'company_id' => $company->id,
                'user_id' => $user->id,
                'role_id' => $role->id,
                'joined_at' => now(),
            ]);

            $user->setRelation('company', $company);

            return $user;
        });
    }

    /**
     * Crée directement un membre dans l'entreprise du gestionnaire authentifié.
     */
    public function createCompanyMember(Company $company, array $data, Role $role): User
    {
        $this->assertAssignableCompanyRole($role);

        return DB::transaction(function () use ($company, $data, $role): User {
            if ($this->userRepository->emailExists($data['email'])) {
                throw ValidationException::withMessages([
                    'email' => ['Cet email est déjà utilisé. Utilisez une invitation pour rattacher un compte existant.'],
                ]);
            }

            /** @var User $user */
            $user = $this->userRepository->create([
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'email' => strtolower(trim((string) $data['email'])),
                'password' => Hash::make($data['password']),
                'phone' => $data['phone'] ?? null,
                'status' => UserStatus::ACTIVE->value,
                'role_id' => null,
                'company_id' => $company->id,
            ]);

            CompanyUser::withoutTenancy()->create([
                'company_id' => $company->id,
                'user_id' => $user->id,
                'role_id' => $role->id,
                'joined_at' => now(),
            ]);

            $user->setRelation('company', $company);

            return $user;
        });
    }

    /**
     * Authentifie un utilisateur (message et coût bcrypt identiques en cas d'échec).
     */
    public function authenticate(array $credentials): User
    {
        $user = $this->userRepository->findByEmail($credentials['email']);

        if (! $user) {
            Hash::check($credentials['password'], self::DUMMY_HASH);

            throw ValidationException::withMessages([
                'email' => ['Les identifiants sont incorrects.'],
            ]);
        }

        if (! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Les identifiants sont incorrects.'],
            ]);
        }

        if (! $user->canLogin()) {
            throw ValidationException::withMessages([
                'email' => ['Ce compte a été désactivé ou bloqué.'],
            ]);
        }

        $this->userRepository->updateLastLogin($user);

        return $user;
    }

    /**
     * Vérification 2FA : fail-closed tant qu'aucun vérificateur TOTP réel n'est branché.
     */
    public function verifyTwoFactor(User $user, string $code): bool
    {
        if (! $user->two_factor_enabled) {
            return true;
        }

        return false;
    }

    /**
     * Génère un token de réinitialisation de mot de passe.
     * Retourne null si l'email est inconnu (réponse HTTP identique, coût CPU comparable).
     */
    public function generatePasswordResetToken(string $email): ?string
    {
        $user = $this->userRepository->findByEmail($email);

        if (! $user) {
            Hash::make(bin2hex(random_bytes(16)));

            return null;
        }

        $token = Str::random(64);

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $user->email],
            ['token' => Hash::make($token), 'created_at' => now()]
        );

        return $token;
    }

    /**
     * Réinitialise le mot de passe après validation du token et de son expiration.
     */
    public function resetPassword(string $email, string $token, string $newPassword): void
    {
        $record = DB::table('password_reset_tokens')
            ->where('email', $email)
            ->first();

        $hashedToken = $record->token ?? self::DUMMY_HASH;
        $tokenValid = Hash::check($token, $hashedToken);

        $expireMinutes = (int) config('auth.passwords.users.expire', 60);
        $createdAt = $record?->created_at ? Carbon::parse($record->created_at) : null;
        // Comparaison absolue (insensible au signe de diffInMinutes sous Carbon 3).
        $expired = $createdAt === null || $createdAt->lt(now()->subMinutes($expireMinutes));

        if (! $record || ! $tokenValid || $expired) {
            if ($record && $expired) {
                DB::table('password_reset_tokens')->where('email', $email)->delete();
            }

            throw ValidationException::withMessages([
                'token' => ['Le token de réinitialisation est invalide ou a expiré.'],
            ]);
        }

        $user = $this->userRepository->findByEmail($email);

        if (! $user) {
            throw ValidationException::withMessages([
                'token' => ['Le token de réinitialisation est invalide ou a expiré.'],
            ]);
        }

        DB::transaction(function () use ($user, $newPassword, $email): void {
            $this->userRepository->update($user, [
                'password' => Hash::make($newPassword),
            ]);

            DB::table('password_reset_tokens')->where('email', $email)->delete();
        });
    }

    public function assertAssignableCompanyRole(Role $role): void
    {
        if ($role->name === 'super_admin') {
            throw ValidationException::withMessages([
                'role_id' => ['Le rôle super_admin est réservé à la plateforme et ne peut pas être assigné à un membre.'],
            ]);
        }
    }

    private function merchantOwnerRole(): Role
    {
        $role = Role::where('name', 'merchant_owner')->first();

        if (! $role || ! $role->permissions()->exists()) {
            app(TenantContext::class)->withoutTenancy(
                fn () => (new RolePermissionSeeder)->run()
            );
            $role = Role::where('name', 'merchant_owner')->firstOrFail();
        }

        return $role;
    }

    /**
     * @return array{company_id: int, email: string, role_id: int, exp: int, jti: string}
     */
    private function decodeInvitation(string $token): array
    {
        $parts = explode('.', $token, 2);

        if (count($parts) !== 2) {
            throw ValidationException::withMessages(['invitation_token' => ['Invitation invalide.']]);
        }

        [$encoded, $signature] = $parts;
        $expected = hash_hmac('sha256', $encoded, (string) config('app.key'));

        if (! hash_equals($expected, $signature)) {
            throw ValidationException::withMessages(['invitation_token' => ['Signature de l\'invitation invalide.']]);
        }

        $padded = str_pad(strtr($encoded, '-_', '+/'), (int) (ceil(strlen($encoded) / 4) * 4), '=', STR_PAD_RIGHT);
        $decoded = base64_decode($padded, true);
        $payload = $decoded !== false ? json_decode($decoded, true) : null;

        if (! is_array($payload)
            || ! isset($payload['company_id'], $payload['email'], $payload['role_id'], $payload['exp'], $payload['jti'])
            || ! is_string($payload['jti'])
            || (int) $payload['exp'] < now()->getTimestamp()) {
            throw ValidationException::withMessages(['invitation_token' => ['Invitation invalide ou expirée.']]);
        }

        return [
            'company_id' => (int) $payload['company_id'],
            'email' => (string) $payload['email'],
            'role_id' => (int) $payload['role_id'],
            'exp' => (int) $payload['exp'],
            'jti' => $payload['jti'],
        ];
    }

    private function invitationCacheKey(string $jti): string
    {
        return 'payhub:invitation:'.hash('sha256', $jti);
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
