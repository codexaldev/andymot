<?php

declare(strict_types=1);

namespace App\Http\Controllers\Navigation;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Navigation\BlockNavigationService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class BlockNavigationController extends Controller
{
    public function __construct(
        private readonly BlockNavigationService $navigationService,
    ) {}

    public function index(): Response
    {
        return Inertia::render('blocks/index');
    }

    public function show(Request $request, string $slug): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $this->navigationService->hasAuthorizedAccessToBlock($actor, $slug)) {
            abort(404);
        }

        return Inertia::render('blocks/show', [
            'slug' => $slug,
        ]);
    }
}
