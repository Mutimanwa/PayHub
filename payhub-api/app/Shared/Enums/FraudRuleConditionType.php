<?php

/**
 * Types de conditions pour les règles de fraude
 */

namespace App\Shared\Enums;

enum FraudRuleConditionType: string
{
    case AMOUNT_THRESHOLD = 'amount_threshold';
    case IP_BLACKLIST = 'ip_blacklist';
    case EMAIL_BLACKLIST = 'email_blacklist';
    case PHONE_BLACKLIST = 'phone_blacklist';
    case HIGH_VELOCITY = 'high_velocity';
    case GEOGRAPHIC_ANOMALY = 'geographic_anomaly';
    case MULTIPLE_ATTEMPTS = 'multiple_attempts';
    case UNUSUAL_PATTERN = 'unusual_pattern';
    case CARD_BIN = 'card_bin';
    case DEVICE_FINGERPRINT = 'device_fingerprint';

    /**
     * Retourne le libellé en français
     */
    public function label(): string
    {
        return match ($this) {
            self::AMOUNT_THRESHOLD => 'Seuil de montant',
            self::IP_BLACKLIST => 'Liste noire IP',
            self::EMAIL_BLACKLIST => 'Liste noire email',
            self::PHONE_BLACKLIST => 'Liste noire téléphone',
            self::HIGH_VELOCITY => 'Fréquence élevée',
            self::GEOGRAPHIC_ANOMALY => 'Anomalie géographique',
            self::MULTIPLE_ATTEMPTS => 'Tentatives multiples',
            self::UNUSUAL_PATTERN => 'Comportement inhabituel',
            self::CARD_BIN => 'BIN de carte',
            self::DEVICE_FINGERPRINT => 'Empreinte appareil',
        };
    }

    /**
     * Retourne le type de données attendu
     */
    public function valueType(): string
    {
        return match ($this) {
            self::AMOUNT_THRESHOLD, self::HIGH_VELOCITY => 'numeric',
            self::IP_BLACKLIST, self::EMAIL_BLACKLIST,
            self::PHONE_BLACKLIST, self::CARD_BIN => 'array',
            self::GEOGRAPHIC_ANOMALY, self::DEVICE_FINGERPRINT => 'string',
            self::MULTIPLE_ATTEMPTS, self::UNUSUAL_PATTERN => 'object',
        };
    }
}
