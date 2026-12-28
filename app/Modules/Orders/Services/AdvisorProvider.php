<?php

namespace App\Modules\Orders\Services;

use App\Models\User;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Orders\DTOs\AdvisorData;

/**
 * Current commercial advisor of a company. The tier plays no part in it.
 */
final class AdvisorProvider
{
    public function forUser(?User $user): ?AdvisorData
    {
        return $user?->isDistributor() ? $this->forDistributor($user->distributor) : null;
    }

    public function forDistributor(?Distributor $distributor): ?AdvisorData
    {
        $advisor = $distributor?->commercialAdvisor;

        if ($advisor === null || ! $advisor->is_active) {
            return null;
        }

        return new AdvisorData(
            name: $advisor->name,
            email: $advisor->email,
            whatsapp: $advisor->whatsapp,
        );
    }
}
