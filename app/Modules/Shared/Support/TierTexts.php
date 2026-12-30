<?php

namespace App\Modules\Shared\Support;

use App\Models\User;
use App\Modules\Shared\Enums\DistributorTier;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Tier texts written by the administrator, over the ones in config/commerce.php.
 *
 * Bound as scoped: a page reads them once, however many products it shows.
 */
final class TierTexts
{
    public const CACHE_KEY = 'commerce.tier-texts.v1';

    /** @var array<string, array{price_label: string, price_note: ?string, benefits_intro: ?string, benefits: list<string>}>|null */
    private ?array $texts = null;

    /**
     * @param  array<string, mixed>  $presentation
     * @return array<string, mixed>
     */
    public function applyTo(DistributorTier $tier, array $presentation): array
    {
        $texts = $this->all()[$tier->value] ?? null;

        if ($texts === null) {
            return $presentation;
        }

        data_set($presentation, 'kpis.discount.value_template', $texts['price_label']);
        data_set($presentation, 'kpis.discount.hint', $texts['price_note']);
        data_set($presentation, 'upgrade.modal_body', $texts['benefits_intro']);
        $presentation['benefits'] = $texts['benefits'];

        return $presentation;
    }

    /** @param  array{price_label: string, price_note: ?string, benefits_intro: ?string, benefits: list<string>}  $texts */
    public function save(DistributorTier $tier, array $texts, User $actor): void
    {
        DB::table('tier_texts')->upsert(
            [[
                'tier' => $tier->value,
                'price_label' => $texts['price_label'],
                'price_note' => $texts['price_note'],
                'benefits_intro' => $texts['benefits_intro'],
                'benefits' => json_encode($texts['benefits'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'updated_by_id' => $actor->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]],
            ['tier'],
            ['price_label', 'price_note', 'benefits_intro', 'benefits', 'updated_by_id', 'updated_at'],
        );

        Cache::forget(self::CACHE_KEY);
        $this->texts = null;
    }

    /** @return array<string, array{price_label: string, price_note: ?string, benefits_intro: ?string, benefits: list<string>}> */
    private function all(): array
    {
        if ($this->texts !== null) {
            return $this->texts;
        }

        $cached = Cache::get(self::CACHE_KEY);

        if (is_array($cached)) {
            return $this->texts = $cached;
        }

        try {
            // Between publishing the code and migrating, the table is not there yet.
            if (! Schema::hasTable('tier_texts')) {
                return $this->texts = [];
            }

            $texts = [];

            foreach (DB::table('tier_texts')->get() as $row) {
                $texts[(string) $row->tier] = [
                    'price_label' => (string) $row->price_label,
                    'price_note' => $row->price_note,
                    'benefits_intro' => $row->benefits_intro,
                    'benefits' => array_values((array) json_decode((string) $row->benefits, true)),
                ];
            }
        } catch (Throwable $exception) {
            report($exception);

            return $this->texts = [];
        }

        Cache::put(self::CACHE_KEY, $texts, now()->addDay());

        return $this->texts = $texts;
    }
}
