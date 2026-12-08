<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\ElectronicInvoicing\ElectronicVoidService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Asynchronous SUNAT void dispatch job (RA Comunicación de Baja / RC Resumen Diario) with explicit branch_id (R-BR-03).
 */
final class SendElectronicVoidJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public function __construct(
        public readonly int $branchId,
        public readonly int $voidRequestId,
    ) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    public function handle(ElectronicVoidService $voidService): void
    {
        $voidRequest = $voidService->processVoid($this->branchId, $this->voidRequestId);

        if (
            $voidRequest->status === 'pending'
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
