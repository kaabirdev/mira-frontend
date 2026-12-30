<?php

namespace App\Support\Payments;

use RuntimeException;

class GatewayException extends RuntimeException
{
    public function __construct(string $message, public readonly ?array $context = null)
    {
        parent::__construct($message);
    }
}
