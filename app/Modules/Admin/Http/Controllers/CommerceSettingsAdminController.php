<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Admin\Http\Requests\UpdateCommerceSettingsRequest;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Orders\Models\CommercePricingRule;
use App\Modules\Orders\Pricing\CommercePricingRules;
use App\Modules\Orders\Pricing\CommercePricingRulesDiff;
use App\Modules\Orders\Pricing\CommercePricingRulesProvider;
use App\Modules\Orders\Pricing\CommercePricingRulesService;
use App\Modules\Shared\Enums\DistributorStatus;
use App\Modules\Shared\Enums\DistributorTier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class CommerceSettingsAdminController extends Controller
{
    private const HISTORY_LENGTH = 10;

    public function edit(CommercePricingRulesProvider $provider): View
    {
        $current = $provider->current();
        $history = $this->history($provider, $current);

        return view('admin.settings.commerce', [
            'current' => $current,
            'history' => $history,
            'activeCompanies' => [
                'silver' => $this->activeCompanies(DistributorTier::Silver),
                'gold' => $this->activeCompanies(DistributorTier::Gold),
            ],
        ]);
    }

    public function update(
        UpdateCommerceSettingsRequest $request,
        CommercePricingRulesProvider $provider,
        CommercePricingRulesService $service,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $current = $provider->current();

        $result = $service->publish(
            // These fields remain persisted for compatibility with historical rules and
            // integrations, but they are no longer used by the active price calculator.
            silverMarkupBasisPoints: $request->silverMarkupBasisPoints($current->silverMarkupBasisPoints),
            silverRoundingMultiple: $request->silverRoundingMultiple($current->silverRoundingMultiple),
            actor: $actor,
            silverMinOrderEnabled: $request->silverMinOrderEnabled(),
            silverMinOrderAmount: $request->silverMinOrderAmount(),
            goldMinOrderEnabled: $request->goldMinOrderEnabled(),
            goldMinOrderAmount: $request->goldMinOrderAmount(),
            goldPricingThresholdEnabled: $request->goldPricingThresholdEnabled(),
            goldPricingThresholdAmount: $request->goldPricingThresholdAmount(),
            goldPricingThresholdBasis: $request->goldPricingThresholdBasis(),
        );

        return redirect()
            ->route('admin.settings.commerce.edit')
            ->with('status', $result->changed
                ? 'Reglas guardadas. Ya aplican para los clientes.'
                : 'No había nada que cambiar.');
    }

    /**
     * Each version with what it changed and what going back to it would change.
     *
     * @return Collection<int, array{rule: CommercePricingRule, rules: CommercePricingRules, changes: list<array{label: string, from: string, to: string}>|null, restores: list<array{label: string, from: string, to: string}>}>
     */
    private function history(CommercePricingRulesProvider $provider, CommercePricingRules $current): Collection
    {
        // One more than shown, to know what the oldest one changed.
        $versions = CommercePricingRule::query()
            ->with('createdBy:id,name')
            ->orderByDesc('id')
            ->limit(self::HISTORY_LENGTH + 1)
            ->get();

        return $versions
            ->take(self::HISTORY_LENGTH)
            ->map(function (CommercePricingRule $rule, int $index) use ($versions, $provider, $current): array {
                $rules = $provider->fromModel($rule);
                $previous = $versions->get($index + 1);

                return [
                    'rule' => $rule,
                    'rules' => $rules,
                    'changes' => $previous ? CommercePricingRulesDiff::between($provider->fromModel($previous), $rules) : null,
                    'restores' => CommercePricingRulesDiff::between($current, $rules),
                ];
            });
    }

    private function activeCompanies(DistributorTier $tier): int
    {
        return Distributor::query()
            ->where('status', DistributorStatus::Active)
            ->where('tier', $tier)
            ->count();
    }
}
