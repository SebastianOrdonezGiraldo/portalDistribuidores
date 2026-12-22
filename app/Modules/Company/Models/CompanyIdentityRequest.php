<?php

namespace App\Modules\Company\Models;

use App\Models\User;
use App\Modules\AuthAccess\Models\Distributor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A company asking an admin to change its legal name or NIT.
 *
 * @property int $id
 * @property int $distributor_id
 * @property string $previous_name
 * @property string|null $previous_nit
 * @property string $name
 * @property string $nit
 * @property string $reason
 * @property string $status
 * @property string|null $review_note
 * @property Carbon|null $reviewed_at
 * @property Carbon $created_at
 */
class CompanyIdentityRequest extends Model
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    protected $fillable = [
        'distributor_id', 'requested_by_user_id', 'previous_name', 'previous_nit', 'name', 'nit',
        'reason', 'status', 'reviewed_by_user_id', 'review_note', 'reviewed_at',
    ];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    /** @param Builder<CompanyIdentityRequest> $query */
    public function scopePending(Builder $query): void
    {
        $query->where('status', self::PENDING);
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    /** @return BelongsTo<Distributor, $this> */
    public function distributor(): BelongsTo
    {
        return $this->belongsTo(Distributor::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }
}
