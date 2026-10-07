<?php

namespace App\Enums;

enum PayoutMethod: string
{
    case BankTransfer = 'bank_transfer';
    case Nequi = 'nequi';
}
