<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\InvoiceElectronicStatus;
use App\Services\ElectronicInvoicing\ElectronicDispatchService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Asynchronous SUNAT/PSE electronic document dispatch job receiving explicit branch_id (R-CONT-01 / R-BR-03).
 */
final class SendElectronicDocumentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public function __construct(
        public readonly int $branchId,
        public readonly int $invoiceId,
        public readonly string $action = 'send',
    ) {}

    /**
     * Exponential retry backoff in seconds.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    public function handle(ElectronicDispatchService $dispatchService): void
    {
        $document = $dispatchService->dispatchDocument($this->branchId, $this->invoiceId, $this->action);

        if (
            $document->status === InvoiceElectronicStatus::Pending
            && $this->job !== null
            && $this->job->getConnectionName() !== 'sync'
            && $this->attempts() < $this->tries
        ) {
            $delays = $this->backoff();
            $delay = $delays[min($this->attempts() - 1, count($delays) - 1)] ?? 300;
            $this->release($delay);
        }
    }
}
