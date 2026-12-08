<?php

namespace Database\Seeders;

use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Models\PaymentItem;
use App\Domain\Payment\Models\PaymentMethod;
use App\Domain\Provider\Models\CompanyProvider;
use App\Shared\Enums\PaymentStatus;
use App\Shared\Support\Money;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class PaymentSeeder extends Seeder
{
    public function run(): void
    {
        $company = Company::where('email', 'company@payhub.com')->first();
        if (! $company) {
            return;
        }

        $providerIds = CompanyProvider::where('company_id', $company->id)->pluck('provider_id')->all();
        $methodIds = PaymentMethod::pluck('id')->all();

        $statuses = [
            PaymentStatus::SUCCESS->value,
            PaymentStatus::SUCCESS->value,
            PaymentStatus::SUCCESS->value,
            PaymentStatus::PENDING->value,
            PaymentStatus::FAILED->value,
            PaymentStatus::CANCELLED->value,
            PaymentStatus::REFUNDED->value,
        ];

        for ($i = 1; $i <= 50; $i++) {
            $currency = 'EUR';
            $gross = Money::ofMinor(random_int(1_000, 50_000), $currency);
            $feeMoney = $gross->percentage('2.5')->add(Money::ofMinor(30, $currency));
            $amount = $gross->minorAmount();
            $fee = $feeMoney->minorAmount();
            $status = $statuses[array_rand($statuses)];

            $payment = Payment::create([
                'uuid' => (string) Str::uuid(),
                'company_id' => $company->id,
                'provider_id' => $providerIds ? $providerIds[array_rand($providerIds)] : null,
                'payment_method_id' => $methodIds ? $methodIds[array_rand($methodIds)] : null,
                'reference' => 'pay_'.Str::upper(Str::random(8)).'_'.time().$i,
                'external_reference' => 'order_'.Str::random(8),
                'provider_transaction_id' => 'txn_'.Str::random(16),
                'amount' => $amount,
                'fee' => $fee,
                'net_amount' => $amount - $fee,
                'currency' => 'EUR',
                'environment' => 'sandbox',
                'status' => $status,
                'customer_name' => 'Client '.$i,
                'customer_email' => "client{$i}@example.com",
                'customer_phone' => '+123456789'.$i,
                'idempotency_key' => 'idemp_'.Str::random(16),
                'metadata' => ['source' => 'seeder', 'test' => true],
                'redirect_url' => 'https://example.com/success',
                'callback_url' => 'https://example.com/callback',
                'user_agent' => 'Seeder Agent',
                'ip_address' => '127.0.0.1',
                'paid_at' => $status === PaymentStatus::SUCCESS->value ? now()->subDays(rand(1, 30)) : null,
                'created_at' => now()->subDays(rand(1, 30))->subHours(rand(1, 24)),
            ]);

            // Articles du paiement
            $itemCount = rand(1, 5);
            for ($j = 1; $j <= $itemCount; $j++) {
                $unitPrice = random_int(500, 10_000);
                $quantity = rand(1, 3);
                PaymentItem::create([
                    'payment_id' => $payment->id,
                    'name' => 'Produit '.$j,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'total_price' => $unitPrice * $quantity,
                ]);
            }
        }

        $this->command->info('Paiements créés avec succès.');
    }
}
