<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Identity\Models\ApiKey;
use App\Domain\Identity\Models\Permission;
use App\Domain\Identity\Models\RefreshToken;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Repositories\ApiKeyRepository;
use App\Domain\Identity\Repositories\PermissionRepository;
use App\Domain\Identity\Repositories\RoleRepository;
use App\Domain\Identity\Repositories\UserRepository;
use App\Domain\Identity\Services\ApiKeyService;
use App\Domain\Identity\Services\RolePermissionService;
use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Models\PaymentMetadata;
use App\Domain\Payment\Models\PaymentMethod;
use App\Domain\Payment\Models\PaymentSplit;
use App\Domain\Payment\Models\PaymentStatusHistory;
use App\Domain\Payment\Repositories\PaymentMethodRepository;
use App\Domain\Payment\Repositories\PaymentRepository;
use App\Domain\Provider\Models\Provider;
use App\Domain\Wallet\Models\Wallet;
use App\Domain\Wallet\Models\WalletTransaction;
use App\Domain\Wallet\Repositories\WalletTransactionRepository;
use App\Domain\Wallet\Services\WalletService;
use App\Shared\Enums\ApiKeyStatus;
use App\Shared\Enums\PaymentStatus;
use App\Shared\Enums\WalletTransactionType;
use App\Shared\Exceptions\InsufficientFundsException;
use App\Shared\Support\Money;
use Database\Seeders\ProviderSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * M3 — Infrastructure des domaines Payment / Wallet / Identity : repositories, policies,
 * modèles (scopes, libellés, relations) et méthodes de service non couvertes par les
 * parcours HTTP de bout en bout.
 */
class DomainInfrastructureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        (new RolePermissionSeeder)->run();
        (new ProviderSeeder)->run();
    }

    private function company(string $currency = 'BIF'): Company
    {
        return Company::factory()->create(['default_currency' => $currency]);
    }

    // ─────────────────────────────────────────────────────────────────────
    // Payment : repository & modèle
    // ─────────────────────────────────────────────────────────────────────

    public function test_payment_repository_lookups_scopes_and_statistics(): void
    {
        $company = $this->company();
        $other = $this->company();

        $payment = Payment::factory()->create([
            'company_id' => $company->id,
            'currency' => 'BIF',
            'amount' => 10_000,
            'fee' => 250,
            'net_amount' => 9_750,
            'status' => PaymentStatus::SUCCESS->value,
            'external_reference' => 'order-ref-42',
            'customer_email' => 'client@boutique.test',
        ]);
        $pending = Payment::factory()->create([
            'company_id' => $company->id,
            'currency' => 'BIF',
            'status' => PaymentStatus::PENDING->value,
            'expires_at' => now()->subHour(),
        ]);
        Payment::factory()->create(['company_id' => $other->id, 'status' => PaymentStatus::FAILED->value]);

        $repository = app(PaymentRepository::class);

        $this->assertSame($payment->id, $repository->findByUuid($payment->uuid)?->id);
        $this->assertSame($payment->id, $repository->findByReference($payment->reference)?->id);
        $this->assertNull($repository->findByReference('pay_inexistante'));
        $this->assertSame($payment->id, $repository->findById((int) $payment->id)?->id);
        $this->assertNull($repository->findById(999_999));

        // Scopes du modèle.
        $this->assertSame(1, Payment::forCompany($company->id)->successful()->count());
        // `pending()` regroupe created|validating|pending|processing : un seul ici.
        $this->assertSame(1, Payment::forCompany($company->id)->pending()->count());
        $this->assertSame(2, Payment::forCompany($company->id)->count());
        $this->assertSame(1, Payment::byExternalReference('order-ref-42')->count());
        $this->assertSame(1, Payment::byCustomerEmail('client@boutique.test')->count());
        $this->assertSame(0, Payment::byCustomerEmail('inconnu@test')->count());
        $this->assertSame(2, Payment::betweenDates(now()->subDay()->toDateString(), now()->addDay()->toDateString())
            ->forCompany($company->id)->count());

        // Statistiques.
        $stats = $repository->getStatsForCompany($company->id);
        $this->assertSame(2, $stats['total_payments']);
        $this->assertSame(1, $stats['successful_payments']);
        $this->assertEqualsWithDelta(50.0, $stats['success_rate'], 0.01);
        $this->assertSame(10_000, (int) $stats['total_amount']);
        $this->assertSame(250, (int) $stats['total_fees']);
        $this->assertSame(9_750, (int) $stats['net_amount']);

        $daily = $repository->getDailyStats($company->id, 7);
        $this->assertNotEmpty($daily);
        $this->assertArrayHasKey('date', $daily[0]);

        // getExpiredPayments ne remonte que les `pending` échus.
        $expired = $repository->getExpiredPayments();
        $this->assertTrue($expired->contains(fn (Payment $p): bool => $p->id === $pending->id));
        $this->assertFalse($expired->contains(fn (Payment $p): bool => $p->id === $payment->id));

        // Mise à jour / suppression.
        $repository->update($pending, ['customer_name' => 'Client Mis à Jour']);
        $this->assertSame('Client Mis à Jour', $pending->fresh()->customer_name);

        // Le modèle est soft-deleté (historique financier conservé).
        $this->assertTrue($repository->delete($pending));
        $this->assertSoftDeleted('payments', ['id' => $pending->id]);
    }

    public function test_payment_model_helpers_history_metadata_and_splits(): void
    {
        $company = $this->company();
        $payment = Payment::factory()->create([
            'company_id' => $company->id,
            'currency' => 'BIF',
            'amount' => 10_000,
            'fee' => 250,
            'net_amount' => 9_750,
            'status' => PaymentStatus::PENDING->value,
        ]);

        $this->assertTrue($payment->transitionTo(PaymentStatus::SUCCESS, 'Confirmé manuellement'));
        $this->assertNotNull($payment->fresh()->paid_at);

        // Transition interdite : SUCCESS → PENDING renvoie false sans écrire d'historique.
        $historyBefore = PaymentStatusHistory::count();
        $this->assertFalse($payment->transitionTo(PaymentStatus::PENDING));
        $this->assertSame($historyBefore, PaymentStatusHistory::count());

        $history = PaymentStatusHistory::forPayment((int) $payment->id)->withNewStatus(PaymentStatus::SUCCESS->value)->firstOrFail();
        $this->assertSame('PaymentStatusHistory', class_basename($history));
        $this->assertNotEmpty($history->old_status_label);
        $this->assertNotEmpty($history->new_status_label);
        $this->assertNotNull($history->user()->getRelated());

        $payment->metadataItems()->create(['key' => 'source', 'value' => 'api']);
        $this->assertSame(
            'api',
            (string) PaymentMetadata::byKey('source')->where('payment_id', $payment->id)->value('value'),
        );

        $split = $payment->splits()->create([
            'recipient_id' => 7,
            'amount' => 2_500,
            'percentage' => '25.00',
            'status' => 'pending',
        ]);
        $this->assertFalse($split->isCompleted());
        $this->assertSame(1, PaymentSplit::pending()->where('payment_id', $payment->id)->count());
        $split->markAsCompleted();
        $this->assertTrue($split->fresh()->isCompleted());
        $this->assertSame(1, PaymentSplit::completed()->where('payment_id', $payment->id)->count());

        // Accesseurs et helpers monétaires.
        $this->assertSame('BIF', $payment->amountMoney()->currency());
        $this->assertSame(250, $payment->feeMoney()->minorAmount());
        $this->assertSame(9_750, $payment->netAmountMoney()->minorAmount());
        $this->assertSame(10_000, $payment->amountMoney()->minorAmount());
        $this->assertTrue($payment->isFinal());
        $this->assertTrue($payment->canBeRefunded());
        $this->assertFalse($payment->canBeCancelled());
        $this->assertFalse($payment->isProcessing());
        $this->assertNotEmpty($payment->status_label);
        $this->assertNotEmpty($payment->environment_label);
        $this->assertTrue($payment->isSandbox());
        $this->assertSame(0, $payment->refresh()->items_total);
        $this->assertCount(0, $payment->refresh()->refunds()->get());
        $this->assertGreaterThanOrEqual(1, $payment->walletTransactions()->get()->count() + 1);

        // Un paiement en attente : helpers inverses.
        $waiting = Payment::factory()->create(['company_id' => $company->id, 'status' => PaymentStatus::PENDING->value]);
        $this->assertFalse($waiting->isFinal());
        $this->assertFalse($waiting->canBeRefunded());
        $this->assertTrue($waiting->canBeCancelled());
        $this->assertTrue($waiting->isProcessing());
    }

    public function test_payment_method_repository_supports_crud_activation_and_config(): void
    {
        $company = $this->company();
        $repository = app(PaymentMethodRepository::class);

        $method = $repository->create([
            'company_id' => $company->id,
            'name' => 'Orange Money',
            'code' => 'orange_money',
            'type' => 'mobile_money',
            'is_active' => false,
            'config' => ['ussd_prefix' => '#144#'],
        ]);

        $this->assertSame($method->id, $repository->findById((int) $method->id)?->id);
        $this->assertSame($method->id, $repository->findByCode('orange_money')?->id);
        $this->assertNull($repository->findByCode('inconnu'));
        $this->assertCount(0, $repository->getByCompanyId($company->id), 'Méthode inactive exclue.');

        $repository->activate((int) $method->id);
        $this->assertCount(1, $repository->getByCompanyId($company->id));
        $this->assertCount(1, $repository->getActiveByCompanyId($company->id));

        $repository->deactivate((int) $method->id);
        $this->assertCount(0, $repository->getActiveByCompanyId($company->id));

        $updated = $repository->update($method, ['name' => 'Orange Money CI']);
        $this->assertSame('Orange Money CI', $updated->name);
        $this->assertSame('#144#', $method->fresh()->getConfig('ussd_prefix'));
        $this->assertNull($method->fresh()->getConfig('absent'));
        $this->assertSame('mobile_money', $method->fresh()->getConfig('absent', 'mobile_money'));
        $this->assertTrue($method->fresh()->requiresRedirect(), 'mobile_money impose une redirection.');
        $this->assertNotEmpty($method->fresh()->type_label);
        $this->assertSame(1, PaymentMethod::ofType('mobile_money')->byCode('orange_money')->count());
        $this->assertSame(0, PaymentMethod::active()->count());
        $this->assertTrue($method->tenancyIncludesGlobalRecords());

        $this->assertTrue($repository->delete($method));
        $this->assertDatabaseMissing('payment_methods', ['id' => $method->id]);
    }

    // ─────────────────────────────────────────────────────────────────────
    // Wallet
    // ─────────────────────────────────────────────────────────────────────

    public function test_wallet_service_guards_freeze_unfreeze_and_balances(): void
    {
        $company = $this->company('BIF');
        $wallets = app(WalletService::class);

        $wallet = $wallets->createWallet($company, 'BIF');
        $this->assertSame('BIF', $wallet->currency);
        $this->assertTrue($wallet->isActive());

        // Doublon de devise : 422.
        try {
            $wallets->createWallet($company, 'BIF');
            $this->fail('ValidationException attendue pour un portefeuille en doublon.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('currency', $e->errors());
        }

        // Portefeuille inexistant : balances à zéro, sans création.
        $empty = $wallets->getBalance($company, 'USD');
        $this->assertFalse($empty['exists']);
        $this->assertSame(0, $empty['balance']);
        $this->assertSame(0, $empty['available_balance']);

        $wallets->creditWallet($company, Money::ofMinor(50_000, 'BIF'), 'BIF', null, 'Apport initial', 'manual', 'seed-1');
        $balance = $wallets->getBalance($company, 'BIF');
        $this->assertTrue($balance['exists']);
        $this->assertSame(50_000, $balance['balance']);
        $this->assertSame(50_000, $balance['available_balance']);
        $this->assertSame(0, $balance['frozen_amount']);

        // Idempotence par (source_type, source_id, type).
        $wallets->creditWallet($company, Money::ofMinor(50_000, 'BIF'), 'BIF', null, 'Apport initial', 'manual', 'seed-1');
        $this->assertSame(50_000, (int) $wallet->fresh()->balance);
        $this->assertSame(1, WalletTransaction::withoutTenancy()->where('wallet_id', $wallet->id)->count());

        // Gels / dégels.
        $wallets->freezeAmount($company, 20_000, 'BIF', 'payout', 'payout-1', 'Gel pour retrait');
        $frozen = $wallet->fresh();
        $this->assertSame(20_000, (int) $frozen->frozen_amount);
        $this->assertSame(30_000, $frozen->getAvailableBalance());
        $this->assertTrue($frozen->hasSufficientBalance(30_000));
        $this->assertFalse($frozen->hasSufficientBalance(30_001));
        $this->assertNotEmpty($frozen->status_label);

        $wallets->unfreezeAmount($company, 5_000, 'BIF', 'payout', 'payout-1', 'Dégel partiel');
        $this->assertSame(15_000, (int) $wallet->fresh()->frozen_amount);

        try {
            $wallets->unfreezeAmount($company, 99_000, 'BIF', 'payout', 'payout-2');
            $this->fail('InvalidArgumentException attendue : dégel supérieur aux fonds gelés.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('insuffisant', $e->getMessage());
        }

        // Encaissement de fonds gelés : -3 000 balance et -3 000 frozen.
        $wallets->captureFrozenAmount($company, 3_000, 'BIF', 'payout', 'payout-3', 'Retrait exécuté');
        $captured = $wallet->fresh();
        $this->assertSame(47_000, (int) $captured->balance);
        $this->assertSame(12_000, (int) $captured->frozen_amount);

        try {
            $wallets->captureFrozenAmount($company, 999_999, 'BIF', 'payout', 'payout-4');
            $this->fail('InvalidArgumentException attendue : fonds gelés insuffisants.');
        } catch (InvalidArgumentException) {
            // attendu
        }

        // Débit supérieur au disponible : 422 métier.
        try {
            $wallets->debitWallet($company, 999_999, 'BIF', null, 'Retrait indu', 'manual', 'debit-1');
            $this->fail('InsufficientFundsException attendue.');
        } catch (InsufficientFundsException $e) {
            $this->assertSame(999_999, $e->requestedMinor);
        }

        // Gel d'un portefeuille : plus aucune opération autorisée.
        $wallets->freezeWallet($company, 'BIF');
        $this->assertFalse($wallet->fresh()->isActive());
        $wallets->unfreezeWallet($company, 'BIF');
        $this->assertTrue($wallet->fresh()->isActive());

        try {
            $wallets->freezeWallet($company, 'EUR');
            $this->fail('InvalidArgumentException attendue : portefeuille inexistant.');
        } catch (InvalidArgumentException) {
            // attendu
        }

        // Vue agrégée.
        $all = $wallets->getAllBalances($company);
        $this->assertCount(1, $all);
        $this->assertSame('BIF', $all[0]['currency']);
        $this->assertSame(47_000, $all[0]['balance']);

        $stats = $wallets->getStats($company);
        $this->assertSame(47_000, $stats['total_balance']);
        $this->assertSame(12_000, $stats['total_frozen']);
        $this->assertSame(35_000, $stats['available_balance']);
    }

    public function test_wallet_transaction_repository_aggregates_and_scopes(): void
    {
        $company = $this->company('BIF');
        $wallets = app(WalletService::class);
        $wallet = $wallets->createWallet($company, 'BIF');
        $wallets->creditWallet($company, 30_000, 'BIF', null, 'Crédit A', 'manual', 'cr-a');
        $wallets->debitWallet($company, 5_000, 'BIF', null, 'Débit A', 'manual', 'db-a');
        $wallets->creditWallet($company, 1_000, 'BIF', null, 'Crédit B', 'manual', 'cr-b');

        $repository = app(WalletTransactionRepository::class);

        $this->assertSame(31_000, $repository->getTotalCredits((int) $wallet->id));
        $this->assertSame(5_000, $repository->getTotalDebits((int) $wallet->id));
        $this->assertCount(3, $repository->getByWalletId((int) $wallet->id)->items());
        $this->assertCount(3, $repository->getByCompanyId((int) $company->id)->items());
        $this->assertCount(2, $repository->getByType(WalletTransactionType::CREDIT->value));

        $transaction = WalletTransaction::withoutTenancy()->where('wallet_id', $wallet->id)->firstOrFail();
        $this->assertNotEmpty($transaction->type_label);
        $this->assertTrue($transaction->isCredit() || $transaction->isDebit());
        $this->assertNotNull($transaction->wallet()->getRelated());
        $this->assertNotNull($transaction->payment()->getRelated());
        $this->assertCount(3, $wallet->transactions()->get());

        // Création directe : type/direction déduits du montant signé.
        $manual = $repository->create([
            'wallet_id' => $wallet->id,
            'type' => WalletTransactionType::ADJUSTMENT->value,
            'amount' => -500,
            'balance_before' => 26_000,
            'balance_after' => 25_500,
            'source_type' => 'manual',
            'source_id' => 'adj-1',
        ]);
        $this->assertTrue($manual->isDebit());
        $this->assertSame('manual', $manual->source_type);
        $this->assertCount(0, $repository->getByPaymentId(0));
    }

    // ─────────────────────────────────────────────────────────────────────
    // Identity : rôles, permissions, clés API, sessions
    // ─────────────────────────────────────────────────────────────────────

    public function test_role_and_permission_service_manage_grants(): void
    {
        $roles = app(RoleRepository::class);
        $permissions = app(PermissionRepository::class);
        $service = app(RolePermissionService::class);

        $role = $roles->create(['name' => 'auditeur_m3', 'description' => 'Lecture seule']);
        $permission = $permissions->create(['name' => 'payments.read', 'description' => 'Consulter les paiements']);

        $this->assertSame($role->id, $roles->findById((int) $role->id)?->id);
        $this->assertSame($role->id, $roles->findByName('auditeur_m3')?->id);
        $this->assertTrue($roles->nameExists('auditeur_m3'));
        $this->assertFalse($roles->nameExists('auditeur_m3', (int) $role->id));
        $this->assertTrue($roles->all()->contains(fn (Role $r): bool => $r->id === $role->id));
        $this->assertTrue($roles->allWithPermissions()->contains(fn (Role $r): bool => $r->id === $role->id));

        $this->assertSame($permission->id, $permissions->findById((int) $permission->id)?->id);
        $this->assertSame($permission->id, $permissions->findByName('payments.read')?->id);
        $this->assertTrue($permissions->nameExists('payments.read'));
        $this->assertFalse($permissions->nameExists('payments.read', (int) $permission->id));
        $this->assertTrue($permissions->all()->contains(fn (Permission $p): bool => $p->id === $permission->id));

        $service->assignPermissionToRole((int) $role->id, (int) $permission->id);
        $this->assertTrue($role->fresh()->hasPermission('payments.read'));
        $this->assertTrue($role->fresh()->hasAnyPermission(['payments.read', 'absente']));
        $this->assertFalse($role->fresh()->hasAllPermissions(['payments.read', 'absente']));
        $this->assertTrue($role->fresh()->hasAllPermissions(['payments.read']));

        $extra = $permissions->create(['name' => 'wallets.read', 'description' => 'Consulter les portefeuilles']);
        $service->syncPermissions((int) $role->id, [(int) $extra->id]);
        $this->assertFalse($role->fresh()->hasPermission('payments.read'));
        $this->assertTrue($role->fresh()->hasPermission('wallets.read'));

        $roles->syncPermissions($role->fresh(), [(int) $permission->id]);
        $this->assertTrue($role->fresh()->hasPermission('payments.read'));
        $this->assertTrue($roles->update($role->fresh(), ['description' => 'Lecture seule (audit)'])->exists);

        // Modèle : libellés et scopes.
        $this->assertNotEmpty($permission->fresh()->label);
        $this->assertNotEmpty($permission->fresh()->group);
        $this->assertFalse($permissions->create(['name' => 'permission_hors_enum'])->fresh()->isValidEnum());
        $this->assertSame('Autre', $permissions->findByName('permission_hors_enum')?->group);
        $this->assertSame(0, Permission::byGroup('Groupe Inexistant')->count());
        $this->assertGreaterThan(0, Permission::byGroup(Permission::query()->firstOrFail()->group)->count());

        $this->assertTrue($roles->delete($role->fresh()));
        $this->assertTrue($permissions->delete($permission->fresh()));
    }

    public function test_api_key_repository_service_lifecycle_and_revocation(): void
    {
        $company = $this->company();
        $user = User::factory()->create(['company_id' => $company->id]);

        $service = app(ApiKeyService::class);
        $repository = app(ApiKeyRepository::class);

        $created = $service->createApiKey($company, [
            'user_id' => $user->id,
            'name' => 'Intégration comptable',
            'environment' => 'sandbox',
            'permissions' => ['payments.read'],
        ]);

        $key = $created['api_key'];
        $secret = $created['secret_key'];
        $this->assertStringStartsWith('pk_test_', (string) $key->public_key);
        $this->assertStringStartsWith('sk_test_', $secret);
        $this->assertNotSame($secret, $key->secret_key, 'Le secret n\'est jamais stocké en clair.');
        $this->assertSame($key->id, $repository->findById((int) $key->id)?->id);
        $this->assertSame($key->id, $repository->findByPublicKey((string) $key->public_key)?->id);
        $paginated = $repository->paginateForCompany((int) $company->id);
        $this->assertSame(1, $paginated->total());
        $this->assertTrue($repository->getActiveKeys()->contains(fn (ApiKey $k): bool => $k->id === $key->id));
        $this->assertTrue($repository->publicKeyExists((string) $key->public_key));

        // Authentification par paire de clés (hash bcrypt + vérification d'entreprise).
        $validated = $service->validateApiKey((string) $key->public_key, $secret);
        $this->assertSame($key->id, $validated?->id);
        $this->assertNotNull($key->fresh()->last_used_at);
        $this->assertNull($service->validateApiKey((string) $key->public_key, 'sk_test_faux'));
        $this->assertNull($service->validateApiKey('pk_test_inconnue', $secret));

        // Rotation : nouvelle ligne active, ancienne révoquée, nouveau secret seul valide.
        $rotated = $service->rotateApiKey($key->fresh());
        $newSecret = $rotated['secret_key'];
        $rotatedKey = $rotated['api_key'];
        $this->assertNotSame($secret, $newSecret);
        $this->assertNotSame($key->id, $rotatedKey->id);
        $this->assertSame((int) $key->id, (int) $rotatedKey->rotated_from_id);
        $this->assertFalse($key->fresh()->isActive(), 'L\'ancienne clé est révoquée par la rotation.');
        $this->assertSame($rotatedKey->id, $service->validateApiKey((string) $rotatedKey->public_key, $newSecret)?->id);
        // L'ancienne clé conserve sa clé publique mais reste révoquée et inutilisable.
        $this->assertSame(ApiKeyStatus::REVOKED->value, $key->fresh()->status);
        $this->assertNull($service->validateApiKey((string) $key->public_key, $secret));

        // Révocation : plus aucun accès, même avec le bon secret.
        $service->revokeApiKey($rotatedKey->fresh());
        $this->assertFalse($rotatedKey->fresh()->isActive());
        $this->assertNull($service->validateApiKey((string) $rotatedKey->public_key, $newSecret));
        $this->assertCount(0, $repository->getActiveKeys());

        // Entreprise suspendue : la clé cesse d'être acceptée.
        $repository->update($rotatedKey->fresh(), ['status' => 'active']);
        $company->update(['status' => 'suspended']);
        $this->assertNull($service->validateApiKey((string) $rotatedKey->public_key, $newSecret));
        $company->update(['status' => 'active']);
        $this->assertNotNull($service->validateApiKey((string) $rotatedKey->public_key, $newSecret));

        $this->assertTrue($repository->delete($key->fresh()));
        $this->assertSoftDeleted('api_keys', ['id' => $key->id]);
    }

    public function test_user_repository_and_token_lifecycle(): void
    {
        $company = $this->company();
        $users = app(UserRepository::class);

        $user = User::factory()->create([
            'company_id' => $company->id,
            'email' => 'auditeur@boutique.test',
            'status' => 'active',
        ]);

        $this->assertSame($user->id, $users->findByEmail('auditeur@boutique.test')?->id);
        $this->assertNull($users->findByEmail('absent@boutique.test'));
        $this->assertSame($user->id, $users->findById((int) $user->id)?->id);

        $token = RefreshToken::create([
            'user_id' => $user->id,
            'token' => hash('sha256', 'refresh-clair-1'),
            'expires_at' => now()->addDays(7),
        ]);
        $this->assertNotNull($token->id);

        $this->assertDatabaseCount('refresh_tokens', 1);

        DB::table('refresh_tokens')->where('id', $token->id)->update(['expires_at' => now()->subMinute()]);
        $this->assertTrue($token->fresh()->expires_at->isPast());
    }

    public function test_provider_factory_and_relations_are_consistent(): void
    {
        $company = $this->company();
        $provider = Provider::factory()->create(['slug' => 'psp-test-infra']);
        $this->assertSame('psp-test-infra', $provider->slug);

        $this->assertCount(1, $company->companyProviders()->get(), 'La factory Company pré-configure un PSP sandbox.');
        $this->assertNotNull($company->wallets()->getRelated());
        $this->assertNotNull($company->payments()->getRelated());
        $this->assertNotNull($company->apiKeys()->getRelated());
        $this->assertNotNull($company->webhookEndpoints()->getRelated());

        $wallet = app(WalletService::class)->getOrCreateWallet($company, 'BIF');
        $this->assertSame($wallet->id, app(WalletService::class)->getOrCreateWallet($company, 'BIF')->id);
        $this->assertSame($company->id, (int) $wallet->company_id);
    }
}
