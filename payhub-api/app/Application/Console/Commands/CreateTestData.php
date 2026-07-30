<?php

namespace App\Application\Console\Commands;

use App\Domain\Identity\Models\User;
use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class CreateTestData extends Command
{
    protected $signature = 'payhub:test-data {--count=10} {--company=1}';
    protected $description = 'Create test data for development';

    public function handle(): void
    {
        $count = (int) $this->option('count');
        $companyId = (int) $this->option('company');

        $this->info('Creating ' . $count . ' test payments...');

        for ($i = 0; $i < $count; $i++) {
            $amount = rand(10, 500) + (rand(0, 99) / 100);
            $fee = round($amount * 0.025 + 0.30, 2);

            Payment::create([
                'uuid' => (string) Str::uuid(),
                'company_id' => $companyId,
                'provider_id' => rand(1, 5),
                'reference' => 'pay_' . Str::upper(Str::random(8)) . '_' . time() . $i,
                'amount' => $amount,
                'fee' => $fee,
                'net_amount' => $amount - $fee,
                'currency' => 'EUR',
                'environment' => 'sandbox',
                'status' => ['created', 'pending', 'processing', 'success', 'failed'][array_rand([0, 1, 2, 3, 4])],
                'customer_name' => 'Test User ' . $i,
                'customer_email' => "test{$i}@example.com",
                'customer_phone' => "+123456789" . $i,
                'created_at' => now()->subDays(rand(1, 30))->subHours(rand(1, 24)),
            ]);

            $this->output->write('.');
        }

        $this->newLine();
        $this->info('Test data created successfully!');
    }
}