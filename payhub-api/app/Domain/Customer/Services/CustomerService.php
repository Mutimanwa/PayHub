<?php

/**
 * Service de gestion des clients
 */

namespace App\Domain\Customer\Services;

use App\Domain\Customer\Models\Customer;
use App\Domain\Customer\Repositories\CustomerRepository;
use App\Domain\Merchant\Models\Company;
use App\Shared\Enums\CustomerStatus;
use App\Shared\Support\Money;
use Illuminate\Validation\ValidationException;

class CustomerService
{
    public function __construct(
        private readonly CustomerRepository $customerRepository
    ) {}

    /**
     * Crée un nouveau client
     */
    public function createCustomer(Company $company, array $data): Customer
    {
        // Vérifier si le client existe déjà
        if (isset($data['email'])) {
            $existing = $this->customerRepository->findByEmail($data['email'], $company->id);
            if ($existing) {
                throw ValidationException::withMessages([
                    'email' => ['Un client avec cet email existe déjà.'],
                ]);
            }
        }

        if (isset($data['phone'])) {
            $existing = $this->customerRepository->findByPhone($data['phone'], $company->id);
            if ($existing) {
                throw ValidationException::withMessages([
                    'phone' => ['Un client avec ce téléphone existe déjà.'],
                ]);
            }
        }

        $data['company_id'] = $company->id;
        $data['status'] = $data['status'] ?? CustomerStatus::ACTIVE->value;

        return $this->customerRepository->create($data);
    }

    /**
     * Met à jour un client
     */
    public function updateCustomer(Customer $customer, array $data): Customer
    {
        // Vérifier l'unicité de l'email
        if (isset($data['email']) && $data['email'] !== $customer->email) {
            $existing = $this->customerRepository->findByEmail($data['email'], $customer->company_id);
            if ($existing && $existing->id !== $customer->id) {
                throw ValidationException::withMessages([
                    'email' => ['Un client avec cet email existe déjà.'],
                ]);
            }
        }

        // Vérifier l'unicité du téléphone
        if (isset($data['phone']) && $data['phone'] !== $customer->phone) {
            $existing = $this->customerRepository->findByPhone($data['phone'], $customer->company_id);
            if ($existing && $existing->id !== $customer->id) {
                throw ValidationException::withMessages([
                    'phone' => ['Un client avec ce téléphone existe déjà.'],
                ]);
            }
        }

        return $this->customerRepository->update($customer, $data);
    }

    /**
     * Récupère un client avec ses statistiques
     */
    public function getCustomerWithStats(int $customerId): array
    {
        $customer = $this->customerRepository->findById($customerId);

        if (! $customer) {
            throw new \InvalidArgumentException('Client non trouvé.');
        }

        return [
            'customer' => $customer,
            'stats' => [
                'total_payments' => $customer->total_payments,
                'total_spent' => $customer->total_spent,
                'last_payment' => $customer->last_payment,
                'avg_payment' => $customer->total_payments > 0
                    ? Money::ofMinor($customer->total_spent, (string) ($customer->company->default_currency ?? 'EUR'))
                        ->divide($customer->total_payments)
                        ->minorAmount()
                    : 0,
                'total_spent_by_currency' => $customer->total_spent_by_currency,
            ],
        ];
    }

    /**
     * Récupère ou crée un client à partir d'un paiement
     */
    public function getOrCreateCustomerFromPayment(Company $company, array $paymentData): ?Customer
    {
        // Essayer de trouver par email
        if (isset($paymentData['customer_email'])) {
            $customer = $this->customerRepository->findByEmail(
                $paymentData['customer_email'],
                $company->id
            );

            if ($customer) {
                return $customer;
            }
        }

        // Essayer de trouver par téléphone
        if (isset($paymentData['customer_phone'])) {
            $customer = $this->customerRepository->findByPhone(
                $paymentData['customer_phone'],
                $company->id
            );

            if ($customer) {
                return $customer;
            }
        }

        // Créer un nouveau client
        if (isset($paymentData['customer_email']) || isset($paymentData['customer_phone'])) {
            return $this->createCustomer($company, [
                'first_name' => $paymentData['customer_name'] ?? null,
                'email' => $paymentData['customer_email'] ?? null,
                'phone' => $paymentData['customer_phone'] ?? null,
                'status' => CustomerStatus::ACTIVE->value,
            ]);
        }

        return null;
    }

    /**
     * Récupère les statistiques des clients
     */
    public function getStats(int $companyId): array
    {
        return $this->customerRepository->getStats($companyId);
    }

    /**
     * Récupère les meilleurs clients
     */
    public function getTopCustomers(int $companyId, int $limit = 10): array
    {
        return $this->customerRepository->getTopCustomers($companyId, $limit);
    }
}
