<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;

/**
 * Base Eloquent model for strictly branch-isolated records (R-BR-01).
 *
 * @property int $branch_id
 */
abstract class BranchScopedModel extends Model
{
    use BelongsToBranch;
}
