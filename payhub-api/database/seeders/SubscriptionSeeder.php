<?php

namespace Database\Seeders;

use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Models\PaymentMethod;
use App\Domain\Provider\Models\Provider;
use App\Domain\Subscription\Models\Subscription;
use App\Domain\Subscription\Models\SubscriptionInvoice;
use App\Shared\Enums\SubscriptionInterval;
use App\Shared\Enums\SubscriptionStatus;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class SubscriptionSeeder extends Seeder
{
    public function run(): void
    {
        $company = Company::where('email', 'company@payhub.com')->first();
        if (! $company) {
            return;
        }
        $stripeId = Provider::where('slug', 'stripe')->value('id');
        $cardMethodId = PaymentMethod::where('code', 'card')->value('id');

        $plans = [
            ['id' => 'basic', 'name' => 'Basic Plan', 'amount' => 9.99],
            ['id' => 'pro', 'name' => 'Pro Plan', 'amount' => 29.99],
            ['id' => 'enterprise', 'name' => 'Enterprise Plan', 'amount' => 99.99],
        ];

        $intervals = [
            SubscriptionInterval::MONTHLY->value,
            SubscriptionInterval::MONTHLY->value,
            SubscriptionInterval::YEARLY->value,
        ];

        $statuses = [
            SubscriptionStatus::ACTIVE->value,
            SubscriptionStatus::ACTIVE->value,
            SubscriptionStatus::TRIAL->value,
            SubscriptionStatus::CANCELLED->value,
        ];

        for ($i = 1; $i <= 15; $i++) {
            $plan = $plans[array_rand($plans)];
            $interval = $intervals[array_rand($intervals)];
            $status = $statuses[array_rand($statuses)];

            $payment = Payment::create([
                'uuid' => (string) Str::uuid(),
                'company_id' => $company->id,
                'provider_id' => $stripeId,
                'payment_method_id' => $cardMethodId,
                'reference' => 'pay_sub_'.Str::upper(Str::random(10)).'_'.$i,
                'amount' => $plan['amount'],
                'fee' => round($plan['amount'] * 0.025 + 0.30, 2),
                'net_amount' => round($plan['amount'] - ($plan['amount'] * 0.025 + 0.30), 2),
                'currency' => 'EUR',
                'environment' => 'sandbox',
                'status' => 'success',
                'customer_name' => 'Client Abonné '.$i,
                'customer_email' => "subscriber{$i}@example.com",
                'paid_at' => now()->subDays(rand(1, 60)),
                'created_at' => now()->subDays(rand(1, 60)),
            ]);

            $subscription = Subscription::create([
                'company_id' => $company->id,
                'payment_id' => $payment->id,
                'customer_id' => 'cust_'.Str::random(16),
                'plan_id' => $plan['id'],
                'plan_name' => $plan['name'],
                'amount' => $plan['amount'],
                'currency' => 'EUR',
                'interval' => $interval,
                'interval_count' => 1,
                'status' => $status,
                'starts_at' => now()->subDays(rand(10, 60)),
                'expires_at' => $status === SubscriptionStatus::ACTIVE->value
                    ? now()->addMonths(rand(1, 12))
                    : null,
                'cancelled_at' => $status === SubscriptionStatus::CANCELLED->value
                    ? now()->subDays(rand(1, 10))
                    : null,
                'trial_ends_at' => $status === SubscriptionStatus::TRIAL->value
                    ? now()->addDays(rand(1, 14))
                    : null,
                'metadata' => ['seeded' => true],
            ]);

            // Créer des factures
            for ($j = 0; $j < rand(1, 3); $j++) {
                SubscriptionInvoice::create([
                    'subscription_id' => $subscription->id,
                    'payment_id' => null,
                    'invoice_number' => 'INV-'.date('Y').'-'.Str::upper(Str::random(8)).'-'.$i.$j,
                    'amount' => $plan['amount'],
                    'currency' => 'EUR',
                    'status' => $j === 0 ? 'paid' : 'sent',
                    'period_start' => now()->subMonths($j + 1),
                    'period_end' => now()->subMonths($j),
                    'due_date' => now()->subMonths($j)->addDays(7),
                    'paid_at' => $j === 0 ? now()->subMonths($j) : null,
                ]);
            }
        }

        $this->command->info('Abonnements créés avec succès.');
    }
}
