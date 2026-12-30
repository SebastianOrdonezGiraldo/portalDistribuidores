<?php

namespace App\Modules\Catalog\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductDocument;
use App\Modules\Catalog\Queries\AlternativeProductsQuery;
use App\Modules\Catalog\Support\PriceVisibility;
use App\Modules\Catalog\Support\ProductDescription;
use App\Modules\Catalog\Support\StockLevel;
use App\Modules\Documents\Services\DocumentFileFinder;
use App\Modules\Documents\Services\TechSheetDownloadService;
use App\Modules\Orders\Pricing\DistributorPriceCalculator;
use App\Modules\Orders\Pricing\DistributorTierResolver;
use App\Modules\Orders\Pricing\SalePrice;
use App\Modules\Orders\Support\OrderLineVat;
use App\Modules\Shared\Enums\DistributorTier;
use App\Modules\Shared\Enums\DocumentType;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProductController extends Controller
{
    /**
     * Ver detalle de producto.
     *
     * Devuelve la ficha comercial del producto o listas parciales AJAX de relacionados/alternativas.
     *
     * @group Catalogo publico
     *
     * @unauthenticated
     *
     * @urlParam product integer required ID del producto activo. Example: 10
     *
     * @queryParam list string Lista AJAX a cargar: related o alternatives. Example: related
     * @queryParam related_page integer Pagina de relacionados. Example: 1
     * @queryParam alternatives_page integer Pagina de alternativas. Example: 1
     *
     * @response 200 {"content":"Vista HTML de producto o payload JSON AJAX"}
     * @response 404 {"message":"Producto no encontrado o inactivo"}
     * @response 422 {"message":"Parametros invalidos"}
     */
    public function show(
        Request $request,
        Product $product,
        TechSheetDownloadService $downloadService,
        DocumentFileFinder $fileFinder,
        DistributorTierResolver $tierResolver,
        DistributorPriceCalculator $priceCalculator,
    ): View|JsonResponse {
        $queryState = $this->resolveQueryState($request);

        $product->loadMissing('category.synonyms', 'photos', 'primaryPhoto', 'videos', 'documents', 'variantAttribute', 'variants.attributeValue.attribute');

        if (! $product->is_active) {
            abort(404);
        }

        // The related lists loaded by AJAX do not show documents.
        if (! $request->ajax()) {
            $product->setRelation('documents', $product->documents->filter(
                fn (ProductDocument $document): bool => ! $document->isProtected() || $fileFinder->isAvailable($document)
            )->values());
        }

        $user = $request->user();
        $tier = $tierResolver->resolve($user);
        $isDistributor = (bool) $user?->isDistributor();
        $pricingMode = $isDistributor ? $tier->pricingMode() : 'single';

        $techSheet = $product->documents->firstWhere('type', DocumentType::TechSheet->value);
        $remainingDownloads = null;
        $techSheetMonthlyLimit = $downloadService->monthlyLimit();
        $commercialSnapshot = $this->buildCommercialSnapshot($product);
        $relatedProducts = $this->relatedProducts($product, $queryState);
        $alternativeProducts = $this->alternativeProducts($product, $queryState);

        if ($techSheet && $user?->distributor) {
            $remainingDownloads = $downloadService->remainingDownloads(
                $user->distributor,
                $techSheet,
                CarbonImmutable::now(),
            );
        }

        $viewData = $this->buildViewData(
            $product,
            $commercialSnapshot,
            $techSheet,
            $tier,
            $isDistributor,
            $priceCalculator,
        );

        $canViewPrices = PriceVisibility::canView($user);

        if (! $canViewPrices) {
            $viewData = $this->withoutPrices($viewData);
        }

        if ($request->ajax()) {
            return match ((string) ($queryState['list'] ?? '')) {
                'related' => response()->json($this->buildProductListPayload(
                    $product,
                    $relatedProducts,
                    'related',
                    $queryState,
                    $pricingMode,
                    $tier,
                )),
                'alternatives' => response()->json($this->buildProductListPayload(
                    $product,
                    $alternativeProducts,
                    'alternatives',
                    $queryState,
                    $pricingMode,
                    $tier,
                )),
                default => abort(404),
            };
        }

        return view('product.show', array_merge($viewData, [
            'product' => $product,
            'techSheet' => $techSheet,
            'techSheetMonthlyLimit' => $techSheetMonthlyLimit,
            'remainingDownloads' => $remainingDownloads,
            'relatedProducts' => $relatedProducts,
            'alternativeProducts' => $alternativeProducts,
            'sections' => [
                ['id' => 'descripcion', 'label' => 'Descripción'],
                ...($alternativeProducts->total() > 0 ? [['id' => 'alternativas', 'label' => 'Alternativas']] : []),
            ],
            'canonicalUrl' => route('products.show', $product),
            'distributorTier' => $tier,
            'showTierPricing' => $isDistributor,
            'pricingMode' => $pricingMode,
            'canViewPrices' => $canViewPrices,
        ]));
    }

    /**
     * Guests must never receive prices, not even in hidden markup: blank every
     * price value so a template branch that forgets the check cannot leak one.
     *
     * @param  array<string, mixed>  $viewData
     * @return array<string, mixed>
     */
    private function withoutPrices(array $viewData): array
    {
        foreach ([
            'minVariantPrice', 'maxVariantPrice', 'price',
            'minGold', 'maxGold', 'minSilver', 'maxSilver', 'minEffective', 'maxEffective',
        ] as $key) {
            $viewData[$key] = null;
        }

        foreach (['formattedPrice', 'formattedGold', 'formattedSilver', 'formattedEffective', 'savingsText'] as $key) {
            $viewData[$key] = '';
        }

        $viewData['variantPriceMap'] = [];
        $viewData['displaySavings'] = 0;
        $viewData['showDualPricing'] = false;
        $viewData['isLockedDiscount'] = false;
        $viewData['isRangePrice'] = false;

        return $viewData;
    }

    /**
     * Prepares all display variables so that the Blade view contains no business logic.
     */
    private function buildViewData(
        Product $product,
        array $commercial,
        mixed $techSheet,
        DistributorTier $tier,
        bool $isDistributor,
        DistributorPriceCalculator $priceCalculator,
    ): array {
        $formatQty = static fn (float|int $value): string => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
        $formatMoney = static fn (float $amount): string => '$'.number_format($amount, 0, ',', '.');

        $mainPhoto = $product->primaryPhoto ?? $product->photos->first();
        $galleryPhotos = $product->photos->take(10);
        $categoryName = $product->category?->name ?? 'Sin categoría';
        $brand = $commercial['brand'] ?? 'Marca no especificada';
        $unitLabel = $commercial['unit'] ?? 'unidades';
        $unitLabelLower = Str::lower($unitLabel);
        $leadTimeLabel = $commercial['leadTimeLabel'] ?? null;
        $etaLabel = $commercial['etaLabel'] ?? null;
        $minMultiple = max(1, (int) ceil((float) ($commercial['minMultiple'] ?? 1)));
        $stepValue = (string) $minMultiple;
        $discountPercent = $commercial['discountPercent'] ?? null;
        $promoLabel = $commercial['promoLabel'] ?? null;
        $stockSyncedAt = $commercial['stockSyncedAt'] ?? null;
        $stockFreshnessLabel = $commercial['stockFreshnessLabel'] ?? 'Aún no sincronizado';

        $activeVariants = $product->activeVariantsCollection();
        $hasVariants = $activeVariants->isNotEmpty();
        $variantAttributeName = $product->variantAttribute?->name ?? 'Variante';

        $pricing = $this->buildPricingSnapshot(
            $product,
            $activeVariants,
            $hasVariants,
            $tier,
            $isDistributor,
            $priceCalculator,
            $formatMoney,
        );

        $minVariantPrice = $pricing['minEffective'];
        $maxVariantPrice = $pricing['maxEffective'];
        $price = $pricing['minEffective'];
        $isRangePrice = $pricing['isRangePrice'];
        $formattedPrice = $pricing['formattedEffective'];
        $vatLabel = OrderLineVat::label((bool) $product->is_vat_excluded);

        $stock = $hasVariants ? null : ($commercial['stock'] ?? null);
        $canBuy = $hasVariants
            ? $activeVariants->isNotEmpty()
            : ! in_array($commercial['availability']['key'] ?? '', ['out', 'inactive'], true);

        // Resolve final availability: override to "requires selection" when product has variants.
        $availability = $hasVariants
            ? [
                'key' => 'variant',
                'label' => 'Requiere selección',
                'badge' => 'brand',
                'helper' => 'Selecciona '.Str::lower($variantAttributeName).' para definir precio y disponibilidad.',
            ]
            : ($commercial['availability'] ?? [
                'key' => 'check',
                'label' => 'Disponibilidad a confirmar',
                'badge' => 'warning',
                'helper' => 'Consulta disponibilidad en tiempo real.',
            ]);

        $unitsLabel = $unitLabelLower === 'unidad' ? 'unidades' : $unitLabelLower;
        $stockLabel = match (true) {
            $hasVariants => 'Selecciona '.Str::lower($variantAttributeName).' para ver el stock',
            $stock === null || $availability['key'] === 'inactive' => $availability['label'],
            $stock <= 0 => 'Sin stock',
            $stock === 1.0 => "1 {$unitLabelLower} disponible",
            default => number_format($stock, fmod($stock, 1.0) === 0.0 ? 0 : 2, ',', '.')." {$unitsLabel} disponibles",
        };
        // Same colors as the catalog cards; unknown stock stays neutral.
        $stockLevel = $hasVariants || $stock === null ? 'check' : StockLevel::fromQuantity($stock)->key;

        $documents = $product->documents;
        $manual = $documents->firstWhere('type', DocumentType::Manual->value);
        $invima = $documents->firstWhere('type', DocumentType::Invima->value);
        $quickGuide = $documents->firstWhere('type', DocumentType::QuickGuide->value);
        $calibrationDocument = $documents->firstWhere('type', DocumentType::CalibrationDocument->value);
        $productVideo = $product->videos->first();
        $primaryDocumentTypes = [
            DocumentType::TechSheet->value,
            DocumentType::Manual->value,
            DocumentType::Invima->value,
            DocumentType::QuickGuide->value,
            DocumentType::CalibrationDocument->value,
        ];
        $secondaryDocuments = $documents->filter(
            fn ($doc) => ! in_array($doc->type, $primaryDocumentTypes, true)
                && (! $techSheet || $doc->id !== $techSheet->id)
                && (! $manual || $doc->id !== $manual->id)
                && (! $invima || $doc->id !== $invima->id)
                && (! $quickGuide || $doc->id !== $quickGuide->id)
                && (! $calibrationDocument || $doc->id !== $calibrationDocument->id)
        );

        $documentTypeLabels = [
            'tech_sheet' => 'Ficha técnica',
            'catalog' => 'Catálogo',
            'certificate' => 'Certificado',
            'manual' => 'Manual de usuario',
            'invima' => 'Registro INVIMA',
            'quick_guide' => 'Guía rápida del producto',
            'calibration_document' => 'Documento de calibracion',
        ];

        $descriptionSections = ProductDescription::sections($product->description, (string) $product->name);
        [$documentLinks, $documentsOnRequest] = $this->documentLinks(
            $techSheet, $manual, $invima, $quickGuide, $productVideo, $secondaryDocuments, $documentTypeLabels,
        );

        return array_merge(compact(
            'formatQty', 'formatMoney', 'mainPhoto', 'galleryPhotos', 'categoryName', 'brand',
            'unitLabel', 'unitLabelLower', 'leadTimeLabel', 'etaLabel',
            'minMultiple', 'stepValue',
            'discountPercent', 'promoLabel', 'activeVariants', 'hasVariants',
            'variantAttributeName', 'minVariantPrice', 'maxVariantPrice',
            'price', 'isRangePrice', 'formattedPrice', 'vatLabel', 'stock', 'canBuy',
            'availability', 'stockLabel', 'stockLevel', 'unitsLabel',
            'stockSyncedAt', 'stockFreshnessLabel',
            'documentLinks', 'documentsOnRequest', 'descriptionSections',
        ), $pricing);
    }

    /**
     * @param  Collection<int, mixed>  $activeVariants
     * @param  callable(float): string  $formatMoney
     * @return array{
     *   needsQuote: bool,
     *   showDualPricing: bool,
     *   isLockedDiscount: bool,
     *   priceBadge: string,
     *   standardLabel: string,
     *   tierPriceLabel: string,
     *   savingsText: string,
     *   savingsTemplate: string,
     *   displaySavings: float,
     *   minGold: float,
     *   maxGold: float,
     *   minSilver: float,
     *   maxSilver: float,
     *   minEffective: float,
     *   maxEffective: float,
     *   isRangePrice: bool,
     *   formattedGold: string,
     *   formattedSilver: string,
     *   formattedEffective: string,
     *   variantPriceMap: array<int, array{gold: float, silver: float, effective: float, priced: bool}>
     * }
     */
    private function buildPricingSnapshot(
        Product $product,
        Collection $activeVariants,
        bool $hasVariants,
        DistributorTier $tier,
        bool $isDistributor,
        DistributorPriceCalculator $priceCalculator,
        callable $formatMoney,
    ): array {
        $priceTier = $isDistributor ? $tier : null;
        $pricedVariants = $activeVariants->filter(fn ($variant): bool => SalePrice::isSet($variant, $priceTier));
        $needsQuote = $hasVariants ? $pricedVariants->isEmpty() : ! SalePrice::isSet($product, $priceTier);
        $basePrices = $hasVariants
            ? ($pricedVariants->isEmpty() ? $activeVariants : $pricedVariants)->map(fn ($variant) => [
                'gold' => (string) $variant->price,
                'silver' => (string) $variant->silver_price,
            ])->all()
            : [[
                'gold' => (string) $product->price,
                'silver' => (string) $product->silver_price,
            ]];

        $priced = collect($basePrices)->map(
            fn (array $prices) => $priceCalculator->calculateFromDecimal($prices['gold'], $prices['silver'], $tier)
        );

        $minGold = (float) $priced->min(fn ($p) => (float) $p->basePriceDecimal());
        $maxGold = (float) $priced->max(fn ($p) => (float) $p->basePriceDecimal());
        $minSilver = (float) $priced->min(fn ($p) => (float) $p->silverPriceDecimal());
        $maxSilver = (float) $priced->max(fn ($p) => (float) $p->silverPriceDecimal());

        if ($isDistributor) {
            $minEffective = (float) $priced->min(fn ($p) => (float) $p->effectivePriceDecimal());
            $maxEffective = (float) $priced->max(fn ($p) => (float) $p->effectivePriceDecimal());
            $mode = $tier->pricingMode();
        } else {
            // Guests/admins: list price 2026 (Silver), never the Gold discount.
            $minEffective = $minSilver;
            $maxEffective = $maxSilver;
            $mode = 'single';
        }

        $displaySavings = max(0, $minSilver - $minGold);
        $isRangePrice = $maxEffective > $minEffective || $maxSilver > $minSilver || $maxGold > $minGold;
        $cardCopy = $tier->productCardCopy();
        $savingsTemplate = (string) ($cardCopy['savings_template'] ?? 'Ahorras :amount');
        $priceBadge = (string) ($cardCopy['price_badge'] ?? 'Precio Oro');
        $standardLabel = (string) ($cardCopy['standard_label'] ?? 'Precio estándar');
        $tierPriceLabel = (string) ($cardCopy['tier_price_label'] ?? 'Precio Oro');
        $savingsText = str_replace(':amount', $formatMoney($displaySavings), $savingsTemplate);
        $showDualPricing = $isDistributor
            && in_array($mode, ['active-discount', 'locked-discount'], true)
            && $displaySavings > 0
            && $minGold > 0;
        $isLockedDiscount = $mode === 'locked-discount';

        $formatRange = static function (float $min, float $max) use ($formatMoney, $isRangePrice): string {
            if ($isRangePrice && $min !== $max) {
                return $formatMoney($min).' – '.$formatMoney($max);
            }

            return $formatMoney($min);
        };

        $variantPriceMap = [];

        if ($hasVariants) {
            foreach ($activeVariants as $variant) {
                $tierPrice = $priceCalculator->calculateFromDecimal(
                    (string) $variant->price,
                    (string) $variant->silver_price,
                    $tier,
                );
                $gold = (float) $tierPrice->basePriceDecimal();
                $silver = (float) $tierPrice->silverPriceDecimal();
                $effective = $isDistributor
                    ? (float) $tierPrice->effectivePriceDecimal()
                    : $silver;

                $variantPriceMap[(int) $variant->id] = [
                    'gold' => $gold,
                    'silver' => $silver,
                    'effective' => $effective,
                    'priced' => SalePrice::isSet($variant, $priceTier),
                ];
            }
        }

        return [
            'needsQuote' => $needsQuote,
            'showDualPricing' => $showDualPricing,
            'isLockedDiscount' => $isLockedDiscount,
            'priceBadge' => $priceBadge,
            'standardLabel' => $standardLabel,
            'tierPriceLabel' => $tierPriceLabel,
            'savingsText' => $savingsText,
            'savingsTemplate' => $savingsTemplate,
            'displaySavings' => $displaySavings,
            'minGold' => $minGold,
            'maxGold' => $maxGold,
            'minSilver' => $minSilver,
            'maxSilver' => $maxSilver,
            'minEffective' => $minEffective,
            'maxEffective' => $maxEffective,
            'isRangePrice' => $isRangePrice,
            'formattedGold' => $formatRange($minGold, $maxGold),
            'formattedSilver' => $formatRange($minSilver, $maxSilver),
            'formattedEffective' => $formatRange($minEffective, $maxEffective),
            'variantPriceMap' => $variantPriceMap,
        ];
    }

    /**
     * @return array{
     *   brand:string,
     *   unit:string,
     *   minMultiple:int,
     *   stock:float|null,
     *   stockSyncedAt:CarbonInterface|null,
     *   stockFreshnessLabel:string,
     *   leadTimeLabel:string|null,
     *   etaLabel:string|null,
     *   promoLabel:string|null,
     *   discountPercent:float|null,
     *   availability:array{key:string,label:string,badge:string,helper:string}
     * }
     */
    private function buildCommercialSnapshot(Product $product): array
    {
        $stockRaw = $product->available_stock;
        $stock = is_numeric($stockRaw) ? max(0, (float) $stockRaw) : null;

        $minMultipleRaw = data_get($product, 'min_multiple')
            ?? data_get($product, 'min_order_qty')
            ?? data_get($product, 'minimum_order_qty')
            ?? 1;

        $minMultiple = is_numeric($minMultipleRaw) && (float) $minMultipleRaw > 0
            ? max(1, (int) ceil((float) $minMultipleRaw))
            : 1;

        $leadTimeRaw = data_get($product, 'lead_time_days') ?? data_get($product, 'eta_days');
        $leadTimeDays = is_numeric($leadTimeRaw) && (int) $leadTimeRaw >= 0
            ? (int) $leadTimeRaw
            : null;

        $discountRaw = data_get($product, 'discount_percent');
        $discountPercent = is_numeric($discountRaw) && (float) $discountRaw > 0
            ? round((float) $discountRaw, 2)
            : null;

        $availability = $this->availabilityStatus(
            $product->is_active,
            $stock,
            $minMultiple,
        );

        $stockSyncedAtRaw = $product->getAttribute('stock_synced_at');
        $stockSyncedAt = $stockSyncedAtRaw !== null
            ? CarbonImmutable::parse((string) $stockSyncedAtRaw)
            : null;

        return [
            'brand' => (string) (data_get($product, 'brand') ?: 'Marca no especificada'),
            'unit' => (string) (data_get($product, 'unit') ?: data_get($product, 'unit_label') ?: 'unidad'),
            'minMultiple' => $minMultiple,
            'stock' => $stock,
            'stockSyncedAt' => $stockSyncedAt,
            'stockFreshnessLabel' => $stockSyncedAt
                ? 'Actualizado '.$stockSyncedAt->diffForHumans()
                : 'Aún no sincronizado',
            'leadTimeLabel' => $this->leadTimeLabel($leadTimeDays),
            'etaLabel' => data_get($product, 'eta_label'),
            'promoLabel' => data_get($product, 'promo_label'),
            'discountPercent' => $discountPercent,
            'availability' => $availability,
        ];
    }

    /**
     * Only files the buyer can open now; the rest are named so they can be requested.
     *
     * @param  Collection<int, ProductDocument>  $secondaryDocuments
     * @param  array<string, string>  $typeLabels
     * @return array{0: list<array{label: string, action: string, url: string, external: bool}>, 1: list<string>}
     */
    private function documentLinks(
        ?ProductDocument $techSheet,
        ?ProductDocument $manual,
        ?ProductDocument $invima,
        ?ProductDocument $quickGuide,
        mixed $video,
        Collection $secondaryDocuments,
        array $typeLabels,
    ): array {
        $links = [];
        $add = static function (?ProductDocument $document, string $label, string $action, string $route) use (&$links): void {
            if ($document !== null) {
                $links[] = ['label' => $label, 'action' => $action, 'url' => route($route, $document), 'external' => false];
            }
        };

        $add($techSheet, 'Ficha técnica', 'Descargar ficha técnica', 'documents.tech-sheet.download');
        $add($manual, 'Manual de usuario', 'Descargar manual', 'documents.manual.download');
        $add($invima, 'INVIMA', 'Descargar INVIMA', 'documents.invima.download');
        $add($quickGuide, 'Guía rápida', 'Descargar guía rápida', 'documents.quick-guide.download');

        if ($video !== null) {
            $links[] = ['label' => 'Video', 'action' => 'Ver video (abre otra pestaña)', 'url' => (string) $video->url, 'external' => true];
        }

        $onRequest = $secondaryDocuments
            ->map(static fn (ProductDocument $document): string => Str::lcfirst($typeLabels[$document->type] ?? $document->type))
            ->unique()->values()->all();

        return [$links, $onRequest];
    }

    /**
     * @return array{key:string,label:string,badge:string,helper:string}
     */
    private function availabilityStatus(bool $isActive, ?float $stock, int $minMultiple): array
    {
        if (! $isActive) {
            return [
                'key' => 'inactive',
                'label' => 'No disponible',
                'badge' => 'danger',
                'helper' => 'Producto inactivo temporalmente para distribuidores.',
            ];
        }

        if ($stock === null) {
            return [
                'key' => 'check',
                'label' => 'Disponibilidad a confirmar',
                'badge' => 'warning',
                'helper' => 'Consulta inventario actualizado antes de confirmar.',
            ];
        }

        if ($stock <= 0.0) {
            return [
                'key' => 'out',
                'label' => 'Sin stock',
                'badge' => 'danger',
                'helper' => 'Sin stock inmediato. Revisa alternativas sugeridas.',
            ];
        }

        if ($stock <= max(1.0, $minMultiple * 2)) {
            return [
                'key' => 'low',
                'label' => 'Stock limitado',
                'badge' => 'warning',
                'helper' => 'Quedan pocas unidades disponibles.',
            ];
        }

        return [
            'key' => 'in',
            'label' => 'Disponible',
            'badge' => 'success',
            'helper' => 'Inventario disponible para despacho.',
        ];
    }

    private function leadTimeLabel(?int $leadTimeDays): ?string
    {
        if ($leadTimeDays === null) {
            return null;
        }

        if ($leadTimeDays === 0) {
            return 'Despacho inmediato';
        }

        if ($leadTimeDays === 1) {
            return 'Entrega estimada en 1 día';
        }

        return "Entrega estimada en {$leadTimeDays} días";
    }

    /**
     * @param  array{list:?string, related_page:int, alternatives_page:int}  $queryState
     */
    private function relatedProducts(Product $product, array $queryState): LengthAwarePaginator
    {
        if (! $product->category_id) {
            return $this->emptyPaginator($product, 'related_page', $queryState);
        }

        $paginator = Product::query()
            ->where('is_active', true)
            ->where('category_id', $product->category_id)
            ->whereKeyNot($product->id)
            ->with(['category', 'primaryPhoto', 'photos', 'variantAttribute', 'variants.attributeValue'])
            ->latest('id')
            ->paginate(20, ['*'], 'related_page', (int) ($queryState['related_page'] ?? 1));

        $paginator->appends($this->basePaginationQuery($queryState));

        return $paginator;
    }

    /**
     * @param  array{list:?string, related_page:int, alternatives_page:int}  $queryState
     */
    private function alternativeProducts(Product $product, array $queryState): LengthAwarePaginator
    {
        $ids = app(AlternativeProductsQuery::class)->ids($product);
        $page = (int) ($queryState['alternatives_page'] ?? 1);
        $pageIds = array_slice($ids, ($page - 1) * 20, 20);

        $products = Product::query()
            ->whereKey($pageIds)
            ->with(['category', 'primaryPhoto', 'photos', 'variantAttribute', 'variants.attributeValue'])
            ->get()
            ->sortBy(static fn (Product $item): int|false => array_search($item->id, $pageIds, true))
            ->values();

        return new \Illuminate\Pagination\LengthAwarePaginator($products, count($ids), 20, $page, [
            'path' => route('products.show', $product),
            'pageName' => 'alternatives_page',
            'query' => $this->basePaginationQuery($queryState),
        ]);
    }

    /**
     * @param  array{list:?string, related_page:int, alternatives_page:int}  $queryState
     */
    private function buildProductListPayload(
        Product $product,
        LengthAwarePaginator $products,
        string $listKey,
        array $queryState,
        string $pricingMode = 'single',
        ?DistributorTier $tier = null,
    ): array {
        return [
            'html' => view('catalog._products-partial', [
                'products' => $products,
                'listKey' => $listKey,
                'pricingMode' => $pricingMode,
                'tier' => $tier,
            ])->render(),
            'controlsHtml' => view('catalog._product-list-controls', compact('products'))->render(),
            'hasMore' => $products->hasMorePages(),
            'currentPage' => $products->currentPage(),
            'nextPage' => $products->currentPage() + 1,
            'pushUrl' => $this->pushUrl($product, $products, $queryState),
        ];
    }

    /**
     * @param  array{list:?string, related_page:int, alternatives_page:int}  $queryState
     */
    private function pushUrl(Product $product, LengthAwarePaginator $products, array $queryState): string
    {
        $query = $this->basePaginationQuery($queryState);

        if ($products->currentPage() <= 1) {
            unset($query[$products->getPageName()]);
        } else {
            $query[$products->getPageName()] = $products->currentPage();
        }

        $queryString = http_build_query($query);

        return $queryString === ''
            ? route('products.show', $product)
            : route('products.show', $product).'?'.$queryString;
    }

    /**
     * @param  array{list:?string, related_page:int, alternatives_page:int}  $queryState
     */
    private function emptyPaginator(Product $product, string $pageName, array $queryState): LengthAwarePaginator
    {
        return new \Illuminate\Pagination\LengthAwarePaginator(
            [],
            0,
            20,
            max(1, (int) ($queryState[$pageName] ?? 1)),
            [
                'path' => route('products.show', $product),
                'pageName' => $pageName,
                'query' => $this->basePaginationQuery($queryState),
            ],
        );
    }

    /**
     * @return array{list:?string, related_page:int, alternatives_page:int}
     */
    private function resolveQueryState(Request $request): array
    {
        $validated = $request->validate([
            'list' => ['nullable', 'string', Rule::in(['related', 'alternatives'])],
            'related_page' => ['nullable', 'integer', 'min:1'],
            'alternatives_page' => ['nullable', 'integer', 'min:1'],
        ]);

        return [
            'list' => $validated['list'] ?? null,
            'related_page' => max(1, (int) ($validated['related_page'] ?? 1)),
            'alternatives_page' => max(1, (int) ($validated['alternatives_page'] ?? 1)),
        ];
    }

    /**
     * @param  array{list:?string, related_page:int, alternatives_page:int}  $queryState
     * @return array<string, int>
     */
    private function basePaginationQuery(array $queryState): array
    {
        $query = [];

        if ((int) ($queryState['related_page'] ?? 1) > 1) {
            $query['related_page'] = (int) $queryState['related_page'];
        }

        if ((int) ($queryState['alternatives_page'] ?? 1) > 1) {
            $query['alternatives_page'] = (int) $queryState['alternatives_page'];
        }

        return $query;
    }
}
