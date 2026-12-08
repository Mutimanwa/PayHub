<?php

namespace Tests\Feature;

use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AuthService;
use App\Domain\Merchant\Models\Company;
use App\Domain\Merchant\Models\CompanyUser;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OnboardingSecurityTest extends TestCase
{
    use RefreshDatabase;

    private int $actorId;

    protected function setUp(): void
    {
        parent::setUp();
        (new RolePermissionSeeder)->run();
    }

    private function validRegistration(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Aline',
            'last_name' => 'Niyonzima',
            'email' => 'aline@example.com',
            'password' => 'StrongPassword!42',
            'password_confirmation' => 'StrongPassword!42',
            'company_name' => 'Boutique Aline',
        ], $overrides);
    }

    private function actingAsMember(Company $company, string $roleName): static
    {
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();

        $role = Role::where('name', $roleName)->firstOrFail();
        $user = User::factory()->create(['company_id' => $company->id, 'role_id' => null]);
        CompanyUser::where('company_id', $company->id)->where('user_id', $user->id)->delete();
        CompanyUser::create([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'role_id' => $role->id,
            'joined_at' => now(),
        ]);

        $this->actorId = $user->id;

        return $this->withHeaders([
            'Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken,
        ]);
    }

    public function test_public_registration_rejects_any_privilege_escalation_field(): void
    {
        $superAdmin = Role::where('name', 'super_admin')->firstOrFail();
        $company = Company::factory()->create();

        $forbiddenPayloads = [
            ['role_id' => $superAdmin->id],
            ['role' => 'super_admin'],
            ['company_id' => $company->id],
            ['status' => 'active'],
            ['is_admin' => true],
        ];

        foreach ($forbiddenPayloads as $index => $forbidden) {
            $this->postJson('/api/v1/auth/register', $this->validRegistration([
                'email' => "attacker{$index}@example.com",
                ...$forbidden,
            ]))->assertUnprocessable();
        }

        $this->assertSame(0, User::withoutTenancy()->count());
        $this->assertDatabaseMissing('users', ['email' => 'attacker0@example.com']);
        $this->assertSame(0, CompanyUser::withoutTenancy()->whereHas('role', fn ($q) => $q->where('name', 'super_admin'))->count());
    }

    public function test_public_registration_creates_pending_company_and_merchant_owner_membership(): void
    {
        $this->postJson('/api/v1/auth/register', $this->validRegistration())->assertCreated();

        $user = User::withoutTenancy()->where('email', 'aline@example.com')->firstOrFail();
        $company = Company::withoutTenancy()->findOrFail($user->company_id);

        $this->assertSame('pending', $company->status->value);
        $this->assertNull($user->role_id, 'Un marchand ne doit pas recevoir de rôle global.');
        $this->assertFalse($user->isPlatformAdmin());

        $membership = CompanyUser::withoutTenancy()
            ->where('company_id', $company->id)
            ->where('user_id', $user->id)
            ->firstOrFail();

        $this->assertSame('merchant_owner', $membership->role->name);
    }

    public function test_signed_invitation_is_single_use_bound_to_email_and_assigns_invited_role(): void
    {
        $company = Company::factory()->create();
        $viewer = Role::where('name', 'viewer')->firstOrFail();
        $token = app(AuthService::class)->createInvitation($company, 'invite@example.com', $viewer);

        // Un autre email ne peut pas détourner l'invitation.
        $this->postJson('/api/v1/auth/register', $this->validRegistration([
            'email' => 'detournement@example.com',
            'invitation_token' => $token,
        ]))->assertUnprocessable();

        // Le destinataire rejoint l'entreprise existante avec le rôle de l'invitation.
        $this->postJson('/api/v1/auth/register', $this->validRegistration([
            'email' => 'invite@example.com',
            'company_name' => 'Entreprise Pirate Ignorée',
            'invitation_token' => $token,
        ]))->assertCreated();

        $user = User::withoutTenancy()->where('email', 'invite@example.com')->firstOrFail();
        $membership = CompanyUser::withoutTenancy()
            ->where('company_id', $company->id)
            ->where('user_id', $user->id)
            ->firstOrFail();
        $this->assertSame('viewer', $membership->role->name);
        $this->assertDatabaseMissing('companies', ['name' => 'Entreprise Pirate Ignorée']);

        // Le jeton est à usage unique (Cache::pull).
        $this->postJson('/api/v1/auth/register', $this->validRegistration([
            'email' => 'invite2@example.com',
            'invitation_token' => $token,
        ]))->assertUnprocessable();

        // Jeton falsifié : rejeté.
        $this->postJson('/api/v1/auth/register', $this->validRegistration([
            'email' => 'forge@example.com',
            'invitation_token' => $token.'x',
        ]))->assertUnprocessable();
    }

    public function test_company_admin_cannot_create_promote_or_demote_merchant_owner_or_super_admin(): void
    {
        $company = Company::factory()->create();
        $ownerRole = Role::where('name', 'merchant_owner')->firstOrFail();
        $superAdminRole = Role::where('name', 'super_admin')->firstOrFail();
        $viewerRole = Role::where('name', 'viewer')->firstOrFail();

        $owner = User::factory()->create(['company_id' => $company->id, 'role_id' => null]);
        CompanyUser::where('company_id', $company->id)->where('user_id', $owner->id)->delete();
        CompanyUser::create([
            'company_id' => $company->id, 'user_id' => $owner->id, 'role_id' => $ownerRole->id, 'joined_at' => now(),
        ]);

        $admin = $this->actingAsMember($company, 'admin');

        // Créer un merchant_owner ou super_admin : interdit (422 role_id).
        foreach ([$ownerRole, $superAdminRole] as $index => $role) {
            $response = $admin->postJson('/api/v1/users', [
                'first_name' => 'Test',
                'last_name' => 'Escalade',
                'email' => "escalade{$index}@example.com",
                'password' => 'Password!123',
                'role_id' => $role->id,
            ]);
            $this->assertContains($response->status(), [403, 422], $response->getContent());
        }

        // Rétrograder le merchant_owner : interdit (cible hors hiérarchie de l'admin).
        $demote = $admin->putJson('/api/v1/users/'.$owner->id, ['role_id' => $viewerRole->id]);
        $this->assertContains($demote->status(), [403, 404, 422], $demote->getContent());

        // Bloquer ou supprimer le merchant_owner : interdit.
        $block = $admin->postJson('/api/v1/users/'.$owner->id.'/block');
        $this->assertContains($block->status(), [403, 404, 422], $block->getContent());
        $delete = $admin->deleteJson('/api/v1/users/'.$owner->id);
        $this->assertContains($delete->status(), [403, 404, 422], $delete->getContent());

        // S'auto-promouvoir : interdit.
        $self = $admin->putJson('/api/v1/users/'.$this->actorId, ['role_id' => $ownerRole->id]);
        $this->assertContains($self->status(), [403, 422], $self->getContent());

        // En revanche un admin d'entreprise PEUT créer un accountant (priorité inférieure).
        $admin->postJson('/api/v1/users', [
            'first_name' => 'Compta',
            'last_name' => 'Junior',
            'email' => 'compta@example.com',
            'password' => 'Password!123',
            'role_id' => Role::where('name', 'accountant')->value('id'),
        ])->assertCreated();

        // Un simple manager n'a même pas la permission create_user (403 RBAC).
        $this->actingAsMember($company, 'manager')->postJson('/api/v1/users', [
            'first_name' => 'No', 'last_name' => 'Right', 'email' => 'noright@example.com',
            'password' => 'Password!123', 'role_id' => Role::where('name', 'viewer')->value('id'),
        ])->assertForbidden();

        // Le merchant_owner reste intact.
        $this->assertSame('merchant_owner', CompanyUser::withoutTenancy()
            ->where('company_id', $company->id)->where('user_id', $owner->id)->firstOrFail()->role->name);
    }

    public function test_merchant_owner_invitations_are_scoped_and_never_grant_super_admin(): void
    {
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();
        $owner = $this->actingAsMember($companyA, 'merchant_owner');
        $superAdminRole = Role::where('name', 'super_admin')->firstOrFail();
        $accountantRole = Role::where('name', 'accountant')->firstOrFail();

        // Invitation pour B : 403/404.
        $cross = $owner->postJson('/api/v1/companies/'.$companyB->id.'/invitations', [
            'email' => 'cible@example.com',
            'role_id' => $accountantRole->id,
        ]);
        $this->assertContains($cross->status(), [403, 404], $cross->getContent());

        // Invitation super_admin : 422.
        $owner->postJson('/api/v1/companies/'.$companyA->id.'/invitations', [
            'email' => 'cible@example.com',
            'role_id' => $superAdminRole->id,
        ])->assertUnprocessable();

        // Invitation légitime accountant dans A : 200/201 + token opérationnel.
        $invite = $owner->postJson('/api/v1/companies/'.$companyA->id.'/invitations', [
            'email' => 'cible@example.com',
            'role_id' => $accountantRole->id,
        ]);
        $this->assertContains($invite->status(), [200, 201], $invite->getContent());

        $token = $invite->json('data.invitation_token') ?? $invite->json('data.token');
        $this->assertIsString($token);

        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/register', $this->validRegistration([
            'email' => 'cible@example.com',
            'invitation_token' => $token,
        ]))->assertCreated();

        $invited = User::withoutTenancy()->where('email', 'cible@example.com')->firstOrFail();
        $this->assertSame($companyA->id, $invited->company_id);
        $this->assertSame('accountant', CompanyUser::withoutTenancy()
            ->where('company_id', $companyA->id)->where('user_id', $invited->id)->firstOrFail()->role->name);
    }

    public function test_owner_cannot_change_own_role_or_assign_super_admin(): void
    {
        $company = Company::factory()->create();
        $viewerRole = Role::where('name', 'viewer')->firstOrFail();
        $superAdminRole = Role::where('name', 'super_admin')->firstOrFail();

        $owner = $this->actingAsMember($company, 'merchant_owner');
        $selfId = (int) $this->actorId;

        $owner->putJson('/api/v1/users/'.$selfId, ['role_id' => $viewerRole->id])->assertUnprocessable();
        $owner->putJson('/api/v1/users/'.$selfId, ['role_id' => $superAdminRole->id])->assertUnprocessable();

        // Les routes rôles/permissions globales sont réservées à la plateforme.
        $owner->postJson('/api/v1/roles-permissions/roles', ['name' => 'pseudo_admin'])->assertForbidden();
        $owner->getJson('/api/v1/roles-permissions/roles')->assertOk()
            ->assertJsonMissing(['name' => 'super_admin']);
    }
}
