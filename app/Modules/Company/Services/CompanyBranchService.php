<?php

namespace App\Modules\Company\Services;

use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Company\Models\CompanyBranch;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Delivery addresses of a company. At most one is the default; without a
 * default, orders start with the address of the company itself.
 */
final class CompanyBranchService
{
    /**
     * The same branch sent twice (double click) is saved once.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(Distributor $distributor, array $data): CompanyBranch
    {
        return $this->locked($distributor, function () use ($distributor, $data): CompanyBranch {
            $same = $this->atAddress($distributor, (string) $data['address'], (string) $data['city']);

            if ($same !== null && Str::lower($same->name) === Str::lower((string) $data['name'])) {
                return $same;
            }

            $branch = $distributor->branches()->create($data);
            $this->keepOneDefault($branch);

            return $branch;
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(CompanyBranch $branch, array $data): void
    {
        $this->locked($branch->distributor, function () use ($branch, $data): void {
            $branch->update($data);
            $this->keepOneDefault($branch);
        });
    }

    /**
     * Address typed in the checkout. It becomes the default only when the company
     * had no address at all; otherwise later orders keep going where they went.
     *
     * @param  array<string, mixed>  $delivery  validated checkout fields
     */
    public function saveFromCheckout(Distributor $distributor, string $name, array $delivery): void
    {
        $this->locked($distributor, function () use ($distributor, $name, $delivery): void {
            if ($this->atAddress($distributor, (string) $delivery['company_address'], (string) $delivery['city']) !== null) {
                return;
            }

            $distributor->branches()->create([
                'name' => $name,
                'address' => $delivery['company_address'],
                'city' => $delivery['city'],
                'department' => $delivery['department'],
                'contact_name' => $delivery['contact_name'] === $distributor->contact_name ? null : $delivery['contact_name'],
                'phone' => $delivery['phone'] === $distributor->phone ? null : $delivery['phone'],
                'is_default' => blank($distributor->address) && $distributor->branches()->doesntExist(),
            ]);
        });
    }

    private function keepOneDefault(CompanyBranch $branch): void
    {
        if ($branch->is_default) {
            CompanyBranch::query()
                ->where('distributor_id', $branch->distributor_id)
                ->whereKeyNot($branch->id)
                ->update(['is_default' => false]);
        }
    }

    private function atAddress(Distributor $distributor, string $address, string $city): ?CompanyBranch
    {
        $key = fn (?string $value): string => Str::lower(Str::squish((string) $value));

        return $distributor->branches()->get()->first(
            fn (CompanyBranch $branch): bool => $key($branch->address) === $key($address) && $key($branch->city) === $key($city)
        );
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $change
     * @return T
     */
    private function locked(Distributor $distributor, Closure $change): mixed
    {
        return DB::transaction(function () use ($distributor, $change): mixed {
            Distributor::query()->whereKey($distributor->id)->lockForUpdate()->first();

            return $change();
        });
    }
}
