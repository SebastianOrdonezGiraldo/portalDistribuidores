<?php

namespace App\Modules\Orders\Pricing;

/** What changes for customers between two versions of the rules, in the words of the admin page. */
final class CommercePricingRulesDiff
{
    /** @return list<array{label: string, from: string, to: string}> */
    public static function between(CommercePricingRules $before, CommercePricingRules $after): array
    {
        $previous = self::describe($before);
        $changes = [];

        foreach (self::describe($after) as $label => $value) {
            if ($value !== null && $previous[$label] !== null && $value !== $previous[$label]) {
                $changes[] = ['label' => $label, 'from' => $previous[$label], 'to' => $value];
            }
        }

        return $changes;
    }

    /** @return array<string, string|null> null when the rule is off and the value has no effect */
    public static function describe(CommercePricingRules $rules): array
    {
        $money = static fn (int $amount): string => '$'.number_format($amount, 0, ',', '.');

        return [
            'Pedido mínimo Plata' => $rules->silverMinOrderEnabled ? $money($rules->silverMinOrderAmount) : 'sin mínimo',
            'Pedido mínimo Oro' => $rules->goldMinOrderEnabled ? $money($rules->goldMinOrderAmount) : 'sin mínimo',
            'Precios Oro' => $rules->goldPricingThresholdEnabled ? 'desde '.$money($rules->goldPricingThresholdAmount) : 'siempre',
            'El pedido se suma' => $rules->goldPricingThresholdEnabled ? lcfirst($rules->goldPricingThresholdBasis->label()) : null,
        ];
    }
}
