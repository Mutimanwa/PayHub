<?php

namespace Database\Seeders;

use App\Domain\Identity\Models\User;
use App\Domain\Merchant\Models\Company;
use App\Domain\Notification\Models\Notification;
use App\Domain\Notification\Models\NotificationTemplate;
use App\Domain\Payment\Models\Payment;
use App\Shared\Enums\NotificationChannel;
use App\Shared\Enums\NotificationType;
use Illuminate\Database\Seeder;

class NotificationSeeder extends Seeder
{
    public function run(): void
    {
        $company = Company::where('email', 'company@payhub.com')->first();
        if (! $company) {
            return;
        }
        $userIds = User::where('company_id', $company->id)->pluck('id')->all();
        $paymentIds = Payment::where('company_id', $company->id)->pluck('id')->all();

        // Templates
        $templates = [
            [
                'company_id' => $company->id,
                'name' => 'payment_success',
                'type' => 'payment.succeeded',
                'channel' => 'email',
                'subject' => 'Paiement réussi',
                'body' => "Bonjour {{customer_name}},\n\nVotre paiement de {{amount}} {{currency}} a été effectué avec succès.\n\nRéférence: {{reference}}\n\nMerci de votre confiance.",
                'is_default' => true,
            ],
            [
                'company_id' => $company->id,
                'name' => 'payment_failed',
                'type' => 'payment.failed',
                'channel' => 'email',
                'subject' => 'Échec de paiement',
                'body' => "Bonjour {{customer_name}},\n\nVotre paiement de {{amount}} {{currency}} a échoué.\n\nRéférence: {{reference}}\n\nVeuillez réessayer.",
                'is_default' => true,
            ],
            [
                'company_id' => $company->id,
                'name' => 'refund_success',
                'type' => 'refund.succeeded',
                'channel' => 'email',
                'subject' => 'Remboursement effectué',
                'body' => "Bonjour {{customer_name}},\n\nVotre remboursement de {{amount}} {{currency}} a été effectué.\n\nRéférence: {{reference}}\n\nMerci de votre confiance.",
                'is_default' => true,
            ],
        ];

        foreach ($templates as $template) {
            NotificationTemplate::firstOrCreate(
                [
                    'company_id' => $template['company_id'],
                    'name' => $template['name'],
                ],
                $template
            );
        }

        // Notifications
        for ($i = 1; $i <= 30; $i++) {
            Notification::create([
                'company_id' => $company->id,
                'user_id' => $userIds ? $userIds[array_rand($userIds)] : null,
                'payment_id' => $paymentIds ? $paymentIds[array_rand($paymentIds)] : null,
                'type' => [NotificationType::PAYMENT_SUCCEEDED->value, NotificationType::PAYMENT_FAILED->value, NotificationType::REFUND_SUCCEEDED->value][array_rand([0, 1, 2])],
                'channel' => [NotificationChannel::EMAIL->value, NotificationChannel::SMS->value][array_rand([0, 1])],
                'recipient' => "test{$i}@example.com",
                'subject' => 'Notification '.$i,
                'message' => 'Contenu de la notification '.$i,
                'status' => ['sent', 'delivered', 'failed'][array_rand([0, 1, 2])],
                'sent_at' => now()->subMinutes(rand(1, 120)),
                'delivered_at' => now()->subMinutes(rand(1, 60)),
                'attempts' => rand(1, 3),
                'max_attempts' => 3,
                'created_at' => now()->subMinutes(rand(1, 120)),
            ]);
        }

        $this->command->info('Notifications créées avec succès.');
    }
}
