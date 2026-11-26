<?php

namespace App\Enums;

enum TransactionType: string
{
    case CREDIT_GIVEN = 'credit_given';
    case PAYMENT_RECEIVED = 'payment_received';
}
