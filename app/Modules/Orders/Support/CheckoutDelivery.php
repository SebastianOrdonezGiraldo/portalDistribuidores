<?php

namespace App\Modules\Orders\Support;

use App\Models\User;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Company\Models\CompanyBranch;
use App\Modules\Orders\Http\Requests\StoreOrderRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Delivery data the checkout starts with.
 *
 * Legal name and NIT are always the company's own. For the rest, what the buyer
 * already typed (old input) wins, then the default branch, then the
 * company profile. When the department is missing it comes from the profile or the
 * latest order to the same city; another city never lends its department.
 */
final class CheckoutDelivery
{
    private const RECENT_ORDERS = 50;

    /**
     * @param  array<string, string>  $values  form field => value
     * @param  array<int, array{name: string, phone: string}>  $receivers  branch id => who receives there
     * @param  array<int, string>  $branchDepartments  branch id => department ('' when unknown)
     */
    private function __construct(
        public readonly array $values,
        public readonly array $branchDepartments,
        public readonly ?int $selectedBranchId,
        public readonly array $receivers,
        public readonly bool $complete,
    ) {}

    /**
     * @param  Collection<int, CompanyBranch>  $branches
     * @param  array<string, mixed>  $oldInput
     */
    public static function resolve(?User $user, ?Distributor $distributor, Collection $branches, array $oldInput): self
    {
        $departments = self::departmentsByCity($distributor);
        $departmentFor = fn (?string $city): string => $departments[self::cityKey($city)] ?? '';
        $default = $branches->firstWhere('is_default', true);

        $city = $default?->city ?: $distributor?->city;
        $companyContact = $distributor?->contact_name ?: $user?->name;
        $values = [
            'company_name' => $distributor?->name,
            'company_nit' => $distributor?->nit,
            'contact_name' => $default?->contact_name ?: $companyContact,
            'contact_email' => $distributor?->contact_email ?: $user?->email,
            'phone' => $default?->phone ?: $distributor?->phone,
            'company_address' => $default?->address ?: $distributor?->address,
            'city' => $city,
            'department' => $default?->department ?: $departmentFor($city),
        ];

        $oldInput = Arr::except($oldInput, array_keys(array_filter([
            'company_name' => $distributor?->name,
            'company_nit' => $distributor?->nit,
        ], filled(...))));

        foreach (array_keys($values) as $field) {
            $value = array_key_exists($field, $oldInput) ? $oldInput[$field] : $values[$field];
            $values[$field] = is_scalar($value) ? (string) $value : '';
        }

        $selected = $branches->first(
            fn (CompanyBranch $branch): bool => (string) $branch->address === $values['company_address']
                && (string) $branch->city === $values['city']
        );

        return new self(
            values: $values,
            branchDepartments: $branches->mapWithKeys(fn (CompanyBranch $branch): array => [
                (int) $branch->id => $branch->department ?: $departmentFor($branch->city),
            ])->all(),
            selectedBranchId: $selected?->id,
            receivers: $branches->mapWithKeys(fn (CompanyBranch $branch): array => [
                (int) $branch->id => [
                    'name' => (string) ($branch->contact_name ?: $companyContact),
                    'phone' => (string) ($branch->phone ?: $distributor?->phone),
                ],
            ])->all(),
            complete: Validator::make($values, StoreOrderRequest::deliveryRules(filled($distributor?->nit)))->passes(),
        );
    }

    /** @return array<string, string> */
    private static function departmentsByCity(?Distributor $distributor): array
    {
        if ($distributor === null) {
            return [];
        }

        $known = config('locations.colombia_departments', []);
        $departments = [];
        $profileCity = self::cityKey($distributor->city);

        if ($profileCity !== '' && filled($distributor->department)) {
            $departments[$profileCity] = (string) $distributor->department;
        }

        $orders = $distributor->orders()
            ->whereNotNull('department')
            ->latest('id')
            ->limit(self::RECENT_ORDERS)
            ->get(['id', 'city', 'department']);

        foreach ($orders as $order) {
            $key = self::cityKey($order->city);

            if ($key !== '' && in_array($order->department, $known, true)) {
                $departments[$key] ??= (string) $order->department;
            }
        }

        return $departments;
    }

    private static function cityKey(?string $city): string
    {
        return Str::lower(Str::ascii(trim((string) $city)));
    }
}
