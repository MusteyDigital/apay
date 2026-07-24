<?php

namespace App\Exceptions;

use Exception;

class InsufficientFundsException extends Exception
{
    public function __construct(string $walletId, int $requestedMinor, int $availableMinor)
    {
        parent::__construct(
            "Wallet {$walletId} has insufficient funds: requested {$requestedMinor}, available {$availableMinor}"
        );
    }
}
