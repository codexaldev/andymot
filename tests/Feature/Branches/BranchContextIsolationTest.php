<?php

declare(strict_types=1);

use App\Enums\BranchContextMode;
use App\Exceptions\BranchContextException;
use App\Models\Branch;
use App\Models\CompanySetting;
use App\Models\Concerns\BelongsToBranch;
use App\Models\TaxRate;
use App\Models\User;
use App\Support\Branch\BranchContext;
use App\Support\Cache\BranchCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;

test('BelongsToBranch isolates reads, auto-assigns branch_id, blocks cross-branch writes, and BranchCache prefixes keys', function (): void {
    Schema::create('temp_branch_scoped_items', static function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('branch_id');
        $table->string('title');
        $table->timestamps();
    });

    try {
        $branchA = Branch::factory()->create(['code' => 'SUC-A']);
        $branchB = Branch::factory()->create(['code' => 'SUC-B']);

        $modelClass = new class extends Model
        {
            use BelongsToBranch;

            protected $table = 'temp_branch_scoped_items';

            protected $fillable = ['branch_id', 'title'];
        };

        $context = app(BranchContext::class);

        // Explicit branch context auto-assigns branch_id
        $itemA = $context->runForBranch($branchA->id, static fn (): Model => $modelClass::query()->create(['title' => 'Item A']));
        $itemB = $context->runForBranch($branchB->id, static fn (): Model => $modelClass::query()->create(['title' => 'Item B']));

        expect($itemA->getAttribute('branch_id'))->toBe($branchA->id)
            ->and($itemB->getAttribute('branch_id'))->toBe($branchB->id);

        // Scoped query inside Branch A only sees Item A
        $visibleInA = $context->runForBranch($branchA->id, static fn (): int => $modelClass::query()->count());
        expect($visibleInA)->toBe(1);

        // Cross-branch create attempt throws BranchContextException
        expect(static fn () => $context->runForBranch(
            $branchA->id,
            static fn (): Model => $modelClass::query()->create(['branch_id' => $branchB->id, 'title' => 'Cross']),
        ))->toThrow(BranchContextException::class);

        // Mutating branch_id on existing record throws BranchContextException
        expect(static function () use ($context, $branchA, $branchB, $itemA): void {
            $context->runForBranch($branchA->id, static function () use ($itemA, $branchB): void {
                $itemA->setAttribute('branch_id', $branchB->id);
                $itemA->save();
            });
        })->toThrow(BranchContextException::class);

        // Global Operational view reads across all branches but rejects writes
        $visibleGlobal = $context->runGlobalOperational(static fn (): int => $modelClass::query()->count());
        expect($visibleGlobal)->toBe(2);

        expect(static fn () => $context->runGlobalOperational(
            static fn (): Model => $modelClass::query()->create(['title' => 'Global Write']),
        ))->toThrow(BranchContextException::class);

        // BranchCache strictly prefixes keys with `branch:{id}:`
        $branchCache = app(BranchCache::class);
        expect($branchCache->key($branchA->id, 'dashboard:stats'))->toBe("branch:{$branchA->id}:dashboard:stats");

        $branchCache->put($branchA->id, 'metric', 'A-value', 60);
        $branchCache->put($branchB->id, 'metric', 'B-value', 60);

        expect($branchCache->get($branchA->id, 'metric'))->toBe('A-value')
            ->and($branchCache->get($branchB->id, 'metric'))->toBe('B-value');
    } finally {
        Schema::dropIfExists('temp_branch_scoped_items');
    }
});

test('operational writes return 403 in Global View while Global Administration stays allowed for general_admin', function (): void {
    CompanySetting::factory()->create();
    $branchA = Branch::factory()->main()->create();
    $admin = User::factory()->generalAdmin()->create();

    Route::middleware(['web', 'auth', 'active', 'branch.context', 'branch.operational'])
        ->match(['get', 'post', 'put', 'patch', 'delete'], '/_test/operational-probe', static function (BranchContext $ctx) {
            return response()->json(['branch_id' => $ctx->branchId(), 'mode' => $ctx->mode()->value]);
        });

    // Switch general_admin to Global Operational View
    $this->actingAs($admin)
        ->put(route('branch-context.update'), [
            'mode' => BranchContextMode::GlobalOperational->value,
            'branch_id' => null,
        ])
        ->assertRedirect();

    // GET succeeds in Global View (read-only)
    $this->actingAs($admin)
        ->get('/_test/operational-probe')
        ->assertOk()
        ->assertJson(['branch_id' => null, 'mode' => 'global_operational']);

    // POST/PUT/PATCH/DELETE operational writes return 403 in Global View (CA-02-02)
    $this->actingAs($admin)->post('/_test/operational-probe')->assertForbidden();
    $this->actingAs($admin)->put('/_test/operational-probe')->assertForbidden();
    $this->actingAs($admin)->patch('/_test/operational-probe')->assertForbidden();
    $this->actingAs($admin)->delete('/_test/operational-probe')->assertForbidden();

    // Global Administration writes (e.g. creating a branch) remain permitted for general_admin
    $this->actingAs($admin)
        ->post(route('settings.branches.store'), [
            'code' => 'SUC-02',
            'name' => 'Sucursal Norte',
            'address' => 'Av. Norte 200',
            'sunat_establishment_code' => '0001',
        ])
        ->assertRedirect(route('settings.branches.index'));

    // Switching to concrete branch restores operational writes
    $this->actingAs($admin)
        ->put(route('branch-context.update'), [
            'mode' => BranchContextMode::Branch->value,
            'branch_id' => $branchA->id,
        ])
        ->assertRedirect();

    $this->actingAs($admin)
        ->post('/_test/operational-probe')
        ->assertOk()
        ->assertJson(['branch_id' => $branchA->id, 'mode' => 'branch']);
});

test('global accountant accesses Global Fiscal View while branch-bound accountant is restricted strictly to own branch', function (): void {
    CompanySetting::factory()->create();
    TaxRate::factory()->defaultIgv()->create();

    $branchA = Branch::factory()->main()->create(['code' => 'SUC-A', 'name' => 'Sede A']);
    $branchB = Branch::factory()->create(['code' => 'SUC-B', 'name' => 'Sede B']);

    $globalAccountant = User::factory()->accountant(null)->create();
    $branchAccountant = User::factory()->accountant($branchA)->create();
    $operator = User::factory()->operator($branchA)->create();

    // Global accountant sees ALL branches in Global Fiscal View
    $this->actingAs($globalAccountant)
        ->get(route('fiscal.overview'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('fiscal/overview')
            ->where('isGlobalFiscalScope', true)
            ->has('branches', 2),
        );

    // Global accountant CANNOT activate Global Operational View
    $this->actingAs($globalAccountant)
        ->put(route('branch-context.update'), [
            'mode' => BranchContextMode::GlobalOperational->value,
            'branch_id' => null,
        ])
        ->assertForbidden();

    // Branch-bound accountant sees ONLY their assigned branch
    $this->actingAs($branchAccountant)
        ->get(route('fiscal.overview'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('fiscal/overview')
            ->where('isGlobalFiscalScope', false)
            ->has('branches', 1)
            ->where('branches.0.id', $branchA->id),
        );

    // Branch-bound accountant CANNOT switch branch context or request global/other branch fiscal scope
    $this->actingAs($branchAccountant)
        ->put(route('branch-context.update'), [
            'mode' => BranchContextMode::GlobalFiscal->value,
            'branch_id' => null,
        ])
        ->assertForbidden();

    $this->actingAs($branchAccountant)
        ->get(route('fiscal.overview', ['branch_id' => $branchB->id]))
        ->assertForbidden();

    $this->actingAs($branchAccountant)
        ->get(route('fiscal.overview', ['scope' => 'global']))
        ->assertForbidden();

    // Operator has no fiscal access
    $this->actingAs($operator)
        ->get(route('fiscal.overview'))
        ->assertForbidden();
});

test('deactivating a branch immediately cuts access on the next request and blocks login for its users', function (): void {
    CompanySetting::factory()->create();
    $main = Branch::factory()->main()->create();
    $secondary = Branch::factory()->create(['code' => 'SUC-SEC', 'is_active' => true]);

    $operator = User::factory()->operator($secondary)->create([
        'email' => 'op-sec@andymotors.pe',
        'password' => bcrypt('OperatorPass123!'),
    ]);

    // Operator accesses dashboard while branch is active
    $this->actingAs($operator)->get(route('dashboard'))->assertOk();

    // Branch is deactivated
    $secondary->update(['is_active' => false]);

    // Very next request cuts access and terminates session (CA-02-03)
    $this->actingAs($operator)
        ->get(route('dashboard'))
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors('email');

    $this->assertGuest();

    // Attempting to sign in again is blocked while branch stays inactive
    $this->from('/login')
        ->post('/login', [
            'email' => 'op-sec@andymotors.pe',
            'password' => 'OperatorPass123!',
        ])
        ->assertRedirect('/login')
        ->assertSessionHasErrors('email');

    expect($main->is_active)->toBeTrue();
});
