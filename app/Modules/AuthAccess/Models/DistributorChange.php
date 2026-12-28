<?php

namespace App\Modules\AuthAccess\Models;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Who changed the tier, advisor, status, legal name or NIT of a company, and when.
 *
 * Values are kept as they were read that day, so a renamed advisor does not rewrite history.
 *
 * @property string $field
 * @property string|null $previous_value
 * @property string|null $new_value
 * @property string|null $note
 * @property string|null $user_name
 * @property CarbonInterface $created_at
 */
class DistributorChange extends Model
{
    public const UPDATED_AT = null;

    public const LABELS = [
        'status' => 'Estado',
        'tier' => 'Nivel',
        'advisor' => 'Asesor',
        'name' => 'Razón Social',
        'nit' => 'NIT',
    ];

    protected $fillable = ['distributor_id', 'user_id', 'user_name', 'field', 'previous_value', 'new_value', 'note'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function label(): string
    {
        return self::LABELS[$this->field] ?? $this->field;
    }

    /** @return BelongsTo<Distributor, $this> */
    public function distributor(): BelongsTo
    {
        return $this->belongsTo(Distributor::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
