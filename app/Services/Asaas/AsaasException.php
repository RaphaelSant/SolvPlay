<?php

namespace App\Services\Asaas;

use App\Exceptions\DomainRuleException;

class AsaasException extends DomainRuleException
{
    public function __construct(string $message, public readonly int $status = 0, public readonly array $errors = [])
    {
        parent::__construct($message);
    }
}
