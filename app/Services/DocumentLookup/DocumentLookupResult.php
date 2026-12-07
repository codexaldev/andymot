<?php

declare(strict_types=1);

namespace App\Services\DocumentLookup;

final readonly class DocumentLookupResult
{
    public function __construct(
        public bool $found,
        public string $source,
        public ?string $fullName = null,
        public ?string $address = null,
        public ?string $status = null,
        public ?string $message = null,
    ) {}

    public static function found(
        string $fullName,
        ?string $address = null,
        ?string $status = null,
        string $source = 'provider',
    ): self {
        return new self(
            found: true,
            source: $source,
            fullName: $fullName,
            address: $address,
            status: $status,
            message: 'Datos consultados correctamente.',
        );
    }

    public static function fallback(string $message): self
    {
        return new self(
            found: false,
            source: 'manual_fallback',
            message: $message,
        );
    }

    /**
     * @return array{
     *     found: bool,
     *     source: string,
     *     full_name: ?string,
     *     address: ?string,
     *     status: ?string,
     *     message: ?string
     * }
     */
    public function toArray(): array
    {
        return [
            'found' => $this->found,
            'source' => $this->source,
            'full_name' => $this->fullName,
            'address' => $this->address,
            'status' => $this->status,
            'message' => $this->message,
        ];
    }
}
