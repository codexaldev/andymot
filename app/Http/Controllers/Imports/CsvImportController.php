<?php

declare(strict_types=1);

namespace App\Http\Controllers\Imports;

use App\Enums\CsvImportEntity;
use App\Http\Controllers\Controller;
use App\Http\Requests\Imports\ConfirmCsvImportRequest;
use App\Http\Requests\Imports\PreviewCsvImportRequest;
use App\Models\User;
use App\Services\Imports\CsvImportService;
use App\Support\Branch\BranchContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;
use Inertia\Response;

final class CsvImportController extends Controller
{
    public function __construct(
        private readonly CsvImportService $csvImportService,
        private readonly BranchContext $branchContext,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('imports.execute')) {
            abort(403, 'No tienes permisos para acceder al importador CSV.');
        }

        return Inertia::render('imports/index', [
            'isGlobalReadOnly' => $this->branchContext->isGlobal(),
            'preview' => $request->session()->get('csv_import_preview'),
        ]);
    }

    public function template(Request $request, string $entity): HttpResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('imports.execute')) {
            abort(403, 'No tienes permisos para descargar plantillas CSV.');
        }

        $resolvedEntity = CsvImportEntity::tryFrom($entity);
        if (! $resolvedEntity instanceof CsvImportEntity) {
            abort(404);
        }

        $csv = $this->csvImportService->templateCsv($resolvedEntity);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"plantilla-{$resolvedEntity->value}.csv\"",
            'Cache-Control' => 'no-store',
        ]);
    }

    public function preview(PreviewCsvImportRequest $request): RedirectResponse|JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $entity = CsvImportEntity::from($request->string('entity')->toString());

        /** @var UploadedFile $file */
        $file = $request->file('file');

        $preview = $this->csvImportService->preview($actor, $entity, $file);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json($preview);
        }

        return redirect()
            ->route('imports.index')
            ->with('csv_import_preview', $preview);
    }

    public function confirm(ConfirmCsvImportRequest $request): RedirectResponse|JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $token = $request->string('batch_token')->toString();

        $result = $this->csvImportService->confirm($actor, $token);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json($result);
        }

        $stockNote = $result['opening_balance_movements'] > 0
            ? " y {$result['opening_balance_movements']} saldo(s) inicial(es) registrados en Kardex"
            : '';

        return redirect()
            ->route('imports.index')
            ->with('success', "Importación confirmada correctamente: {$result['imported_count']} registro(s) creados{$stockNote}.");
    }
}
