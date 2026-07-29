<?php

namespace App\Shared\Enums;

enum ProviderType: string
{
    case MOBILE_MONEY = 'mobile_money';
    case CARD = 'card';
    case BANK = 'bank';
}
