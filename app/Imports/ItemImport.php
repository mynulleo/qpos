<?php

namespace App\Imports;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Color;
use App\Models\Item;
use App\Models\ItemPrice;
use App\Models\Series;
use App\Models\Size;
use App\Models\StockTransaction;
use App\Models\Unit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class ItemImport implements ToCollection, WithHeadingRow
{
    public bool $upsert;
    public bool $dryRun;

    public array $failures = [];
    public array $warnings = [];
    public array $previewRows = [];
    public int $importedCount = 0;
    public int $updatedCount = 0;
    public int $variantsCount = 0;
    public int $skippedCount = 0;

    public function __construct(bool $upsert = false, bool $dryRun = false)
    {
        $this->upsert = $upsert;
        $this->dryRun = $dryRun;
    }

    /**
     * Process collection of Excel/CSV rows for Mode A (Items + Retail & Wholesale Prices + Variants).
     */
    public function collection(Collection $rows)
    {
        $categories = Category::all()->keyBy(fn($c) => $this->norm($c->title));
        $brands = Brand::all()->keyBy(fn($b) => $this->norm($b->title));
        $seriesList = Series::all()->keyBy(fn($s) => $this->norm($s->title));
        $units = Unit::all()->keyBy(fn($u) => $this->norm($u->title));
        $colors = Color::all()->keyBy(fn($c) => $this->norm($c->title));
        $sizes = Size::all()->keyBy(fn($s) => $this->norm($s->title));

        $defaultCategory = Category::first();
        $defaultUnit = Unit::first();

        // Cache items created or updated during this file batch so multi-variant rows attach to one parent Item
        $batchItemsByKey = [];
        $countedItemIds = [];

        foreach ($rows as $index => $row) {
            $rowNumber = $index + 2;
            $raw = $row->toArray();

            $nonEmpty = array_filter($raw, fn($v) => $v !== null && trim((string) $v) !== '');
            if (empty($nonEmpty)) {
                continue;
            }

            $title = $this->pickStr($raw, ['title', 'name', 'item_name', 'product_name']);
            $categoryVal = $this->pickStr($raw, ['category', 'category_id', 'category_name']);
            $brandVal = $this->pickStr($raw, ['brand', 'brand_id', 'brand_name']);
            $seriesVal = $this->pickStr($raw, ['series', 'series_id', 'series_name']);
            $barcodeVal = $this->pickStr($raw, ['barcode', 'item_barcode', 'ean']);
            $skuVal = $this->pickStr($raw, ['sku', 'item_sku', 'code']);
            $modelNo = $this->pickStr($raw, ['model_no', 'model']);
            $unitVal = $this->pickStr($raw, ['unit', 'unit_id', 'unit_name']);
            $colorVal = $this->pickStr($raw, ['color', 'color_id', 'color_name']);
            $sizeVal = $this->pickStr($raw, ['size', 'size_id', 'size_name']);

            $purchaseRaw = $this->pickRaw($raw, ['purchase_price', 'opening_rate', 'cost_price', 'rate']);
            $retailRaw = $this->pickRaw($raw, ['retail_price', 'selling_price', 'sales_price']);
            $wholesaleRaw = $this->pickRaw($raw, ['wholesale_price', 'whole_sale_price']);
            $mrpRaw = $this->pickRaw($raw, ['mrp_price', 'mrp']);
            $qtyRaw = $this->pickRaw($raw, ['opening_qty', 'opening_stock', 'qty', 'stock']);
            $reorderRaw = $this->pickRaw($raw, ['reorder_level', 'alert_qty', 'min_stock']);

            $purchasePrice = $this->parseNumber($purchaseRaw);
            $retailPrice = $this->parseNumber($retailRaw);
            $wholesalePrice = $this->parseNumber($wholesaleRaw);
            $mrpPrice = $this->parseNumber($mrpRaw);
            $openingQty = (int) round($this->parseNumber($qtyRaw));
            $reorderLevel = $this->parseNumber($reorderRaw);

            $isSerializedRaw = strtolower($this->pickStr($raw, ['is_serialized', 'serialized']));
            $isSerialized = in_array($isSerializedRaw, ['1', 'yes', 'true', 'y'], true) ? 1 : 0;

            $warrantyType = strtolower($this->pickStr($raw, ['warranty_type'], 'none'));
            $warrantyPeriod = $this->pickStr($raw, ['warranty_period']);
            $description = $this->pickStr($raw, ['description', 'details', 'specification']);

            // 1. Validate Required Title
            if ($title === '') {
                $this->addFailure($rowNumber, 'title', 'EMPTY', 'Product title is required and cannot be empty.');
                continue;
            }

            // 2. Validate Numeric Fields Non-Negative
            $priceChecks = [
                'purchase_price'  => $purchasePrice,
                'retail_price'    => $retailPrice,
                'wholesale_price' => $wholesalePrice,
                'mrp_price'       => $mrpPrice,
                'opening_qty'     => $openingQty,
            ];
            $invalidNumField = null;
            foreach ($priceChecks as $col => $numVal) {
                if ($numVal < 0) {
                    $invalidNumField = [$col, $numVal];
                    break;
                }
            }
            if ($invalidNumField !== null) {
                $this->addFailure($rowNumber, $invalidNumField[0], (string) $invalidNumField[1], 'Price/quantity cannot be negative.');
                continue;
            }

            // Price fallbacks matching ItemController::store()
            if ($retailPrice <= 0 && $mrpPrice > 0) {
                $retailPrice = $mrpPrice;
            }
            if ($wholesalePrice <= 0 && $retailPrice > 0) {
                $wholesalePrice = $retailPrice;
            }

            if ($wholesalePrice > 0 && $retailPrice > 0 && $wholesalePrice > $retailPrice) {
                $this->warnings[] = [
                    'row'     => $rowNumber,
                    'title'   => $title,
                    'message' => "Row {$rowNumber} ({$title}): Wholesale price ({$wholesalePrice}) is higher than Retail price ({$retailPrice}).",
                ];
            }

            // 3. Resolve / Auto-create Lookups
            $categoryId = $this->resolveCategory($categoryVal, $categories, $defaultCategory);
            $brandId = $this->resolveBrand($brandVal, $categoryId, $brands);
            $seriesId = $this->resolveSeries($seriesVal, $categoryId, $brandId, $seriesList);
            $unitId = $this->resolveUnit($unitVal, $units, $defaultUnit);
            $colorId = $this->resolveColor($colorVal, $colors);
            $sizeId = $this->resolveSize($sizeVal, $sizes);

            // Normalize Warranty Type
            if (!in_array($warrantyType, ['none', 'warranty', 'guarantee'], true)) {
                if (str_contains($warrantyType, 'guar')) {
                    $warrantyType = 'guarantee';
                } elseif (str_contains($warrantyType, 'warr')) {
                    $warrantyType = 'warranty';
                } else {
                    $warrantyType = 'none';
                }
            }

            // 4. Parse Barcode vs SKU (items.barcode is signed INT32; item_prices.barcode & items.sku are VARCHAR)
            $numericIntBarcode = null;
            $variantBarcode = $barcodeVal !== '' ? $barcodeVal : null;
            if ($barcodeVal !== '') {
                if (ctype_digit($barcodeVal) && intval($barcodeVal) > 0 && bccomp($barcodeVal, '2147483647') <= 0) {
                    $numericIntBarcode = (string) intval($barcodeVal);
                } else {
                    // Long EAN-13 or alphanumeric barcode goes cleanly into sku & item_prices.barcode
                    if ($skuVal === '') {
                        $skuVal = $barcodeVal;
                    }
                }
            }

            // 5. Find matching parent Item (first within current batch for multi-variant rows, then DB)
            $batchKey = $this->buildBatchKey($numericIntBarcode, $skuVal, $title);
            $item = $batchItemsByKey[$batchKey] ?? null;
            $isBatchVariantContinuation = ($item !== null);
            $isExistingDbUpdate = false;

            if (!$item) {
                $existing = $this->findExistingItem($numericIntBarcode, $skuVal, $variantBarcode, $title);
                if ($existing) {
                    if (!$this->upsert) {
                        $conflictCol = $numericIntBarcode ? 'barcode' : ($skuVal !== '' ? 'sku' : 'title');
                        $conflictVal = $numericIntBarcode ?: ($skuVal !== '' ? $skuVal : $title);
                        $this->addFailure(
                            $rowNumber,
                            $conflictCol,
                            $conflictVal,
                            "Item already exists ({$existing->title}, Barcode: {$existing->barcode}). Enable 'Update Existing (Upsert)' to update prices."
                        );
                        continue;
                    }
                    $item = $existing;
                    $isExistingDbUpdate = true;
                }
            }

            try {
                DB::beginTransaction();

                if (!$item) {
                    $finalBarcode = $numericIntBarcode ?: Item::generateBarcode();
                    $item = Item::create([
                        'title'           => $title,
                        'category_id'     => $categoryId,
                        'brand_id'        => $brandId,
                        'series_id'       => $seriesId,
                        'color_id'        => $colorId,
                        'size_id'         => $sizeId,
                        'unit_id'         => $unitId,
                        'barcode'         => $finalBarcode,
                        'sku'             => $skuVal !== '' ? $skuVal : null,
                        'model_no'        => $modelNo !== '' ? $modelNo : null,
                        'opening_rate'    => min($purchasePrice, 999999.99),
                        'opening_qty'     => $openingQty,
                        'reorder_level'   => $reorderLevel,
                        'is_serialized'   => $isSerialized,
                        'retail_price'    => $retailPrice,
                        'wholesale_price' => $wholesalePrice,
                        'warranty_type'   => $warrantyType,
                        'warranty_period' => $warrantyPeriod,
                        'description'     => $description,
                        'status'          => 'active',
                    ]);
                    $actionLabel = 'Created';
                    if (!isset($countedItemIds[$item->id])) {
                        $this->importedCount++;
                        $countedItemIds[$item->id] = true;
                    }
                } elseif ($isExistingDbUpdate && !$isBatchVariantContinuation) {
                    $updatePayload = [];
                    if ($title !== '') $updatePayload['title'] = $title;
                    if ($categoryVal !== '') $updatePayload['category_id'] = $categoryId;
                    if ($brandId !== null) $updatePayload['brand_id'] = $brandId;
                    if ($seriesId !== null) $updatePayload['series_id'] = $seriesId;
                    if ($unitVal !== '') $updatePayload['unit_id'] = $unitId;
                    if ($skuVal !== '') $updatePayload['sku'] = $skuVal;
                    if ($modelNo !== '') $updatePayload['model_no'] = $modelNo;
                    if ($purchaseRaw !== null && $purchaseRaw !== '') $updatePayload['opening_rate'] = min($purchasePrice, 999999.99);
                    if ($retailPrice > 0 || ($retailRaw !== null && $retailRaw !== '')) $updatePayload['retail_price'] = $retailPrice;
                    if ($wholesalePrice > 0 || ($wholesaleRaw !== null && $wholesaleRaw !== '')) $updatePayload['wholesale_price'] = $wholesalePrice;
                    if ($reorderRaw !== null && $reorderRaw !== '') $updatePayload['reorder_level'] = $reorderLevel;
                    if ($warrantyPeriod !== '') $updatePayload['warranty_period'] = $warrantyPeriod;
                    if ($warrantyType !== 'none') $updatePayload['warranty_type'] = $warrantyType;
                    if ($description !== '') $updatePayload['description'] = $description;

                    if (!empty($updatePayload)) {
                        $item->update($updatePayload);
                    }
                    $actionLabel = 'Updated';
                    if (!isset($countedItemIds[$item->id])) {
                        $this->updatedCount++;
                        $countedItemIds[$item->id] = true;
                    }
                } else {
                    // Multi-variant continuation row for an item already handled in this upload
                    $actionLabel = 'Variant Added';
                }

                $batchItemsByKey[$batchKey] = $item;

                // 6. Save / Update ItemPrice (base or variant-specific retail & wholesale price)
                $hasAnyPriceOrVariant = ($colorId || $sizeId || $purchasePrice > 0 || $retailPrice > 0 || $wholesalePrice > 0 || $mrpPrice > 0);
                if ($hasAnyPriceOrVariant) {
                    $safePurchase = min($purchasePrice, 999999.99);
                    $safeSelling = min($retailPrice ?: $wholesalePrice, 999999.99);

                    ItemPrice::updateOrCreate(
                        [
                            'item_id'  => $item->id,
                            'color_id' => $colorId,
                            'size_id'  => $sizeId,
                        ],
                        [
                            'barcode'          => $variantBarcode ?: (string) $item->barcode,
                            'purchase_price'   => $safePurchase,
                            'selling_price'    => $safeSelling,
                            'sales_price'      => $retailPrice ?: $wholesalePrice,
                            'retail_price'     => $retailPrice,
                            'wholesale_price'  => $wholesalePrice,
                            'whole_sale_price' => $wholesalePrice,
                            'mrp_price'        => $mrpPrice,
                            'opening_stock'    => $openingQty,
                            'status'           => 'active',
                        ]
                    );
                    $this->variantsCount++;
                }

                // 7. Create Opening Stock Transaction if opening_qty > 0 (updates item_stock_summaries view automatically)
                if ($openingQty > 0) {
                    $openingQuery = StockTransaction::where('item_id', $item->id)
                        ->where('transaction_type', 'Opening')
                        ->where('status', 'active');
                    $openingQuery = $colorId ? $openingQuery->where('color_id', $colorId) : $openingQuery->whereNull('color_id');
                    $openingQuery = $sizeId ? $openingQuery->where('size_id', $sizeId) : $openingQuery->whereNull('size_id');

                    if (!$isExistingDbUpdate || !$openingQuery->exists()) {
                        StockTransaction::create([
                            'item_id'          => $item->id,
                            'color_id'         => $colorId,
                            'size_id'          => $sizeId,
                            'transaction_date' => date('Y-m-d'),
                            'transaction_type' => 'Opening',
                            'reference_type'   => 'Opening',
                            'qty_in'           => $openingQty,
                            'qty_out'          => 0,
                            'status'           => 'active',
                        ]);
                    }
                }

                DB::commit();

                if (count($this->previewRows) < 100) {
                    $this->previewRows[] = [
                        'row'             => $rowNumber,
                        'action'          => $actionLabel,
                        'title'           => $item->title,
                        'barcode'         => (string) $item->barcode,
                        'sku'             => $item->sku,
                        'variant'         => trim(($colorVal ?: '') . ($colorVal && $sizeVal ? ' / ' : '') . ($sizeVal ?: '')) ?: 'Standard',
                        'purchase_price'  => $purchasePrice,
                        'retail_price'    => $retailPrice,
                        'wholesale_price' => $wholesalePrice,
                        'opening_qty'     => $openingQty,
                    ];
                }
            } catch (\Throwable $e) {
                DB::rollBack();
                $this->addFailure($rowNumber, 'database', $title, 'Database error: ' . $e->getMessage());
            }
        }
    }

    private function addFailure(int $row, string $column, string $value, string $error): void
    {
        $this->failures[] = [
            'row'    => $row,
            'column' => $column,
            'value'  => $value,
            'error'  => $error,
        ];
        $this->skippedCount++;
    }

    private function norm(?string $v): string
    {
        return strtolower(trim((string) $v));
    }

    private function pickStr(array $row, array $keys, string $default = ''): string
    {
        foreach ($keys as $k) {
            if (array_key_exists($k, $row) && $row[$k] !== null && trim((string) $row[$k]) !== '') {
                return trim((string) $row[$k]);
            }
        }
        return $default;
    }

    private function pickRaw(array $row, array $keys)
    {
        foreach ($keys as $k) {
            if (array_key_exists($k, $row) && $row[$k] !== null && trim((string) $row[$k]) !== '') {
                return $row[$k];
            }
        }
        return null;
    }

    private function parseNumber($val): float
    {
        if ($val === null || $val === '') {
            return 0.0;
        }
        if (is_numeric($val)) {
            return (float) $val;
        }
        $clean = str_replace([',', '৳', '$', 'Tk', 'tk', 'BDT', 'bdt', ' '], '', trim((string) $val));
        return is_numeric($clean) ? (float) $clean : 0.0;
    }

    private function resolveCategory(string $val, Collection &$map, ?Category $defaultCat): int
    {
        if (is_numeric($val)) {
            $found = Category::find(intval($val));
            if ($found) return $found->id;
        } elseif ($val !== '') {
            $key = $this->norm($val);
            if (isset($map[$key])) {
                return $map[$key]->id;
            }
            $title = ucwords($val);
            $slug = Str::slug($title) ?: ('cat-' . time());
            $baseSlug = $slug;
            $n = 1;
            while (Category::where('slug', $slug)->exists()) {
                $slug = $baseSlug . '-' . $n++;
            }
            $created = Category::create([
                'title'  => $title,
                'slug'   => $slug,
                'status' => 'active',
            ]);
            $map[$key] = $created;
            return $created->id;
        }

        if ($defaultCat) return $defaultCat->id;

        $created = Category::create([
            'title'  => 'General',
            'slug'   => 'general-' . time(),
            'status' => 'active',
        ]);
        return $created->id;
    }

    private function resolveBrand(string $val, int $categoryId, Collection &$map): ?int
    {
        if ($val === '') return null;
        if (is_numeric($val)) {
            $found = Brand::find(intval($val));
            if ($found) return $found->id;
        }
        $key = $this->norm($val);
        if (isset($map[$key])) {
            return $map[$key]->id;
        }
        $created = Brand::create([
            'category_id' => $categoryId,
            'title'       => ucwords($val),
            'status'      => 'active',
        ]);
        $map[$key] = $created;
        return $created->id;
    }

    private function resolveSeries(string $val, int $categoryId, ?int $brandId, Collection &$map): ?int
    {
        if ($val === '') return null;
        if (is_numeric($val)) {
            $found = Series::find(intval($val));
            if ($found) return $found->id;
        }
        $key = $this->norm($val);
        if (isset($map[$key])) {
            return $map[$key]->id;
        }
        $created = Series::create([
            'category_id' => $categoryId,
            'brand_id'    => $brandId ?? 0,
            'title'       => ucwords($val),
            'status'      => 'active',
        ]);
        $map[$key] = $created;
        return $created->id;
    }

    private function resolveUnit(string $val, Collection &$map, ?Unit $defaultUnit): int
    {
        if (is_numeric($val)) {
            $found = Unit::find(intval($val));
            if ($found) return $found->id;
        } elseif ($val !== '') {
            $key = $this->norm($val);
            if (isset($map[$key])) {
                return $map[$key]->id;
            }
            $created = Unit::create([
                'title'  => strtoupper($val),
                'module' => $defaultUnit?->module ?? 'Item',
                'status' => 'active',
            ]);
            $map[$key] = $created;
            return $created->id;
        }
        return $defaultUnit ? $defaultUnit->id : 1;
    }

    private function resolveColor(string $val, Collection &$map): ?int
    {
        if ($val === '') return null;
        if (is_numeric($val)) {
            $found = Color::find(intval($val));
            if ($found) return $found->id;
        }
        $key = $this->norm($val);
        if (isset($map[$key])) {
            return $map[$key]->id;
        }
        $created = Color::create([
            'title'  => ucwords($val),
            'sort'   => 0,
            'status' => 'active',
        ]);
        $map[$key] = $created;
        return $created->id;
    }

    private function resolveSize(string $val, Collection &$map): ?int
    {
        if ($val === '') return null;
        if (is_numeric($val)) {
            $found = Size::find(intval($val));
            if ($found) return $found->id;
        }
        $key = $this->norm($val);
        if (isset($map[$key])) {
            return $map[$key]->id;
        }
        $created = Size::create([
            'title'  => strtoupper($val),
            'sort'   => 0,
            'status' => 'active',
        ]);
        $map[$key] = $created;
        return $created->id;
    }

    private function buildBatchKey(?string $numericBarcode, string $sku, string $title): string
    {
        if ($numericBarcode) return 'bc:' . $numericBarcode;
        if ($sku !== '') return 'sku:' . strtolower($sku);
        return 'title:' . $this->norm($title);
    }

    private function findExistingItem(?string $numericBarcode, string $sku, ?string $rawBarcode, string $title): ?Item
    {
        if ($numericBarcode) {
            $byBc = Item::where('barcode', intval($numericBarcode))->first();
            if ($byBc) return $byBc;
        }
        if ($sku !== '') {
            $bySku = Item::where('sku', $sku)->first();
            if ($bySku) return $bySku;
        }
        if ($rawBarcode) {
            $priceMatch = ItemPrice::where('barcode', $rawBarcode)->first();
            if ($priceMatch && $priceMatch->item_id) {
                return Item::find($priceMatch->item_id);
            }
        }
        return Item::whereRaw('LOWER(TRIM(title)) = ?', [$this->norm($title)])->first();
    }
}
