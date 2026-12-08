<?php

declare(strict_types=1);

namespace App\Shared\DTO;

use Carbon\CarbonImmutable;

/**
 * Événement entrant d'un PSP, normalisé après vérification cryptographique.
 */
final readonly class WebhookEventData
{
    /**
     * @param  array<string, mixed>  $payload  Charge utile brute décodée.
     */
    public function __construct(
        public string $eventId,
        public string $type,
        public ?int $paymentId = null,
        public ?string $paymentReference = null,
        public ?string $providerTransactionId = null,
        public ?int $amount = null,
        public ?int $amountRefunded = null,
        public ?string $currency = null,
        public ?string $failureReason = null,
        public ?string $providerRefundId = null,
        public ?string $refundReference = null,
        public array $payload = [],
        public ?CarbonImmutable $occurredAt = null,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromGenericPayload(string $rawPayload, array $payload, string $event): self
    {
        $eventId = $payload['event_id'] ?? $payload['id'] ?? $payload['data']['id'] ?? $payload['payload']['event_id'] ?? null;
        $eventId = is_string($eventId) && $eventId !== ''
            ? substr($eventId, 0, 191)
            : 'sha256:'.hash('sha256', $rawPayload);

        $paymentId = $payload['payment_id']
            ?? $payload['payload']['payment_id']
            ?? $payload['data']['object']['metadata']['payment_id']
            ?? null;

        $reference = $payload['payment_reference']
            ?? $payload['reference']
            ?? $payload['payload']['payment_reference']
            ?? $payload['payload']['reference']
            ?? $payload['data']['object']['metadata']['payment_reference']
            ?? null;

        $object = is_array($payload['data']['object'] ?? null) ? $payload['data']['object'] : [];
        $inner = is_array($payload['payload'] ?? null) ? $payload['payload'] : [];

        $transactionId = $payload['transaction_id']
            ?? $inner['transaction_id']
            ?? $object['payment_intent']
            ?? $object['id']
            ?? null;

        $amount = $payload['amount'] ?? $object['amount'] ?? $object['amount_total'] ?? null;
        $amountRefunded = $payload['amount_refunded'] ?? $object['amount_refunded'] ?? null;
        $currency = $payload['currency'] ?? $object['currency'] ?? null;
        $reason = $payload['error_message'] ?? $inner['error_message'] ?? $object['last_payment_error']['message'] ?? null;
        $refundId = $payload['refund_id'] ?? $object['refund_id'] ?? null;

        return new self(
            eventId: $eventId,
            type: self::normalizeType($event !== '' ? $event : (string) ($payload['event'] ?? $payload['type'] ?? '')),
            paymentId: is_numeric($paymentId) && (int) $paymentId > 0 ? (int) $paymentId : null,
            paymentReference: is_string($reference) && $reference !== '' ? $reference : null,
            providerTransactionId: is_string($transactionId) && $transactionId !== '' ? $transactionId : null,
            amount: is_numeric($amount) ? (int) $amount : null,
            amountRefunded: is_numeric($amountRefunded) ? (int) $amountRefunded : null,
            currency: is_string($currency) && $currency !== '' ? strtoupper($currency) : null,
            failureReason: is_string($reason) && $reason !== '' ? $reason : null,
            providerRefundId: is_string($refundId) && $refundId !== '' ? $refundId : null,
            payload: $payload,
        );
    }

    public static function normalizeType(string $type): string
    {
        return match ($type) {
            'payment_intent.succeeded',
            'charge.succeeded',
            'checkout.session.completed',
            'checkout.session.async_payment_succeeded' => 'payment.succeeded',

            'payment_intent.payment_failed',
            'charge.failed',
            'checkout.session.async_payment_failed' => 'payment.failed',

            'checkout.session.expired', 'payment_intent.canceled' => 'payment.expired',

            'charge.refunded', 'refund.succeeded' => 'payment.refunded',

            'refund.failed' => 'refund.failed',

            default => $type,
        };
    }
}
