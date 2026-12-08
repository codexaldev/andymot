<?php

declare(strict_types=1);

namespace App\Services\ElectronicInvoicing\Data;

final readonly class ConnectionTestResult
{
    public function __construct(
        public bool $ok,
        public string $provider,
        public string $environment,
        public string $message,
        public ?int $httpStatus = null,
    ) {}
}
