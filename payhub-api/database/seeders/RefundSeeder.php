<?php

namespace Database\Seeders;

use App\Domain\Payment\Models\Payment;
use App\Domain\Refund\Models\Refund;
use App\Shared\Enums\PaymentStatus;
use App\Shared\Enums\RefundStatus;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class RefundSeeder extends Seeder
{
    public function run(): void
    {
        $payments = Payment::where('status', PaymentStatus::SUCCESS->value)
            ->limit(10)
            ->get();

        $statuses = [
            RefundStatus::SUCCESS->value,
            RefundStatus::SUCCESS->value,
            RefundStatus::PENDING->value,
            RefundStatus::FAILED->value,
        ];

        foreach ($payments as $payment) {
            $refundAmount = $payment->amount * (rand(20, 100) / 100);

            Refund::create([
                'uuid' => (string) Str::uuid(),
                'payment_id' => $payment->id,
                'reference' => 'ref_'.Str::upper(Str::random(8)).'_'.time(),
                'amount' => round($refundAmount, 2),
                'reason' => 'Remboursement test #'.rand(1, 100),
                'status' => $statuses[array_rand($statuses)],
                'provider_refund_id' => 'refund_'.Str::random(16),
                'created_at' => ($payment->created_at ?? now())->copy()->addHours(rand(1, 48)),
            ]);
        }

        $this->command->info('Remboursements créés avec succès.');
    }
}
