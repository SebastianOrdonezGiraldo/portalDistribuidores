<?php

namespace App\Modules\Orders\Models;

use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Shared\Enums\DistributorStatus;
use Database\Factories\CommercialAdvisorFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Commercial advisor assigned by hand to each distributor company.
 *
 * Order history never points back to this model; orders store nullable snapshots.
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $whatsapp
 * @property string|null $whatsapp_phone_number_id
 * @property bool $is_active
 * @property-read int|null $active_distributors_count
 */
class CommercialAdvisor extends Model
{
    /** @use HasFactory<CommercialAdvisorFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'email',
        'whatsapp',
        'whatsapp_phone_number_id',
        'is_active',
    ];

    protected $attributes = [
        'is_active' => true,
    ];

    protected static function newFactory(): CommercialAdvisorFactory
    {
        return CommercialAdvisorFactory::new();
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<Distributor, $this> */
    public function distributors(): HasMany
    {
        return $this->hasMany(Distributor::class);
    }

    /** @return HasMany<Distributor, $this> */
    public function activeDistributors(): HasMany
    {
        return $this->distributors()->where('status', DistributorStatus::Active->value);
    }
}
