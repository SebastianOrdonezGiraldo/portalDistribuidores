<?php

namespace App\Modules\AuthAccess\Services;

use App\Models\User;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\AuthAccess\Models\DistributorChange;
use App\Modules\Orders\Models\CommercialAdvisor;
use App\Modules\Shared\Enums\DistributorStatus;
use App\Modules\Shared\Enums\DistributorTier;
use Illuminate\Support\Facades\Auth;

/**
 * Records company changes from the Distributor model event, so every screen is covered.
 */
final class DistributorHistory
{
    private const FIELDS = [
        'status' => 'status',
        'tier' => 'tier',
        'commercial_advisor_id' => 'advisor',
        'name' => 'name',
        'nit' => 'nit',
    ];

    public static function record(Distributor $distributor): void
    {
        $user = Auth::user();

        foreach (self::FIELDS as $attribute => $field) {
            if (! $distributor->wasChanged($attribute)) {
                continue;
            }

            DistributorChange::query()->create([
                'distributor_id' => $distributor->id,
                'user_id' => $user instanceof User ? $user->id : null,
                'user_name' => $user instanceof User ? $user->name : null,
                'field' => $field,
                'previous_value' => self::readable($field, $distributor->getOriginal($attribute)),
                'new_value' => self::readable($field, $distributor->getAttribute($attribute)),
                'note' => $field === 'status' ? $distributor->statusNote : null,
            ]);
        }
    }

    private static function readable(string $field, mixed $value): ?string
    {
        return match (true) {
            $value === null || $value === '' => null,
            $value instanceof DistributorStatus, $value instanceof DistributorTier => $value->label(),
            $field === 'advisor' => CommercialAdvisor::query()->whereKey($value)->value('name'),
            default => (string) $value,
        };
    }
}
