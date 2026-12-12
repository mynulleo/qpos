<?php

namespace App\Http\Controllers\Admin;

use App\Exports\ItemModeAExport;
use App\Http\Controllers\Base\BaseController;
use App\Imports\ClientImport;
use App\Imports\EmployeesImport;
use App\Imports\ItemImport;
use App\Models\Category;
use App\Models\Item;
use App\Models\Unit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Validators\ValidationException;

class BulkDataImportController extends BaseController
{

    public function employee()
    {
        return view('layouts.backend_app');
    }


    public function client()
    {
        return view('layouts.backend_app');
    }

    public function item()
    {
        return view('layouts.backend_app');
    }

    public function itemimport(Request $request)
    {
        $request->validate([
            'itemfile' => 'required|file|mimes:xls,xlsx,csv,txt',
        ]);

        $file = $request->file('itemfile');
        $upsert = filter_var($request->input('upsert', false), FILTER_VALIDATE_BOOLEAN);
        $dryRun = filter_var($request->input('dry_run', false), FILTER_VALIDATE_BOOLEAN);

        try {
            $importer = new ItemImport($upsert, $dryRun);

            if ($dryRun) {
                DB::beginTransaction();
                try {
                    Excel::import($importer, $file);
                } finally {
                    DB::rollBack();
                }
            } else {
                Excel::import($importer, $file);
            }

            $hasFailures = count($importer->failures) > 0;
            $successCount = $importer->importedCount + $importer->updatedCount + $importer->variantsCount;

            $parts = [];
            if ($importer->importedCount > 0) $parts[] = "{$importer->importedCount} new item(s)";
            if ($importer->updatedCount > 0) $parts[] = "{$importer->updatedCount} updated item(s)";
            if ($importer->variantsCount > 0) $parts[] = "{$importer->variantsCount} price/variant row(s)";
            $summaryText = !empty($parts) ? implode(', ', $parts) : '0 items';

            return response()->json([
                'success'        => !$hasFailures || $successCount > 0,
                'dry_run'        => $dryRun,
                'message'        => ($dryRun ? '[Preview] ' : '') . "{$summaryText} processed." . ($hasFailures ? " {$importer->skippedCount} rows had errors." : ""),
                'imported_count' => $importer->importedCount,
                'updated_count'  => $importer->updatedCount,
                'variants_count' => $importer->variantsCount,
                'skipped_count'  => $importer->skippedCount,
                'failures'       => $importer->failures,
                'warnings'       => $importer->warnings,
                'preview_rows'   => $importer->previewRows,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to process import file: ' . $e->getMessage(),
                'failures' => [
                    [
                        'row'    => 'General',
                        'column' => 'File',
                        'value'  => $file->getClientOriginalName(),
                        'error'  => $e->getMessage()
                    ]
                ]
            ], 422);
        }
    }

    /**
     * Mode A CSV Column Headers (Items + Retail & Wholesale Prices + Variants)
     */
    private function getItemCsvColumns(): array
    {
        return [
            'title',
            'category',
            'brand',
            'series',
            'barcode',
            'sku',
            'model_no',
            'unit',
            'color',
            'size',
            'purchase_price',
            'retail_price',
            'wholesale_price',
            'mrp_price',
            'opening_qty',
            'reorder_level',
            'is_serialized',
            'warranty_type',
            'warranty_period',
            'description',
        ];
    }

    /**
     * Download Sample CSV for Combined Item & Price Import (Mode A)
     */
    public function downloadItemSampleCsv()
    {
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="item_price_import_sample.csv"',
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        $columns = $this->getItemCsvColumns();

        $firstCat = Category::first();
        $catName = $firstCat ? $firstCat->title : 'Electronics';

        $firstUnit = Unit::first();
        $unitName = $firstUnit ? $firstUnit->title : 'Pcs';

        $sampleData = [
            [
                'Dell Inspiron 15 Core i5 Laptop',
                $catName,
                'Dell',
                'Inspiron',
                '10009001',
                'DL-INS-15',
                '3520',
                $unitName,
                'Black',
                '',
                '58000',
                '65000',
                '61500',
                '67000',
                '10',
                '3',
                '1',
                'warranty',
                '2 Years',
                '15.6 inch FHD, 8GB RAM, 512GB SSD',
            ],
            [
                'Samsung 24 Inch IPS Borderless Monitor',
                $catName,
                'Samsung',
                'Essential',
                '10009002',
                'SM-MON-24',
                'LF24T350',
                $unitName,
                '',
                '',
                '13500',
                '16200',
                '15000',
                '16800',
                '15',
                '5',
                '0',
                'warranty',
                '3 Years',
                '75Hz Refresh Rate, HDMI/VGA',
            ],
            [
                'Cotton Casual Polo Shirt',
                'Apparel',
                'ApexWear',
                '',
                '10009003',
                'POLO-01',
                'AW-P01',
                $unitName,
                'Navy',
                'L',
                '450',
                '850',
                '680',
                '900',
                '30',
                '10',
                '0',
                'none',
                '',
                '100% Cotton Pique Polo (Variant L)',
            ],
            [
                'Cotton Casual Polo Shirt',
                'Apparel',
                'ApexWear',
                '',
                '10009003',
                'POLO-01',
                'AW-P01',
                $unitName,
                'Red',
                'XL',
                '470',
                '890',
                '710',
                '950',
                '20',
                '10',
                '0',
                'none',
                '',
                '100% Cotton Pique Polo (Variant XL)',
            ],
        ];

        $callback = function () use ($columns, $sampleData) {
            $file = fopen('php://output', 'w');
            fputcsv($file, $columns);

            foreach ($sampleData as $row) {
                fputcsv($file, $row);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Build shared filtered Item query for Search & Custom Export.
     */
    private function buildFilteredItemsQuery(Request $request)
    {
        $query = Item::with([
            'category:id,title',
            'brand:id,title',
            'series:id,title',
            'unit:id,title',
            'itemPrices' => function ($q) {
                $q->with(['color:id,title', 'size:id,title']);
            },
            'stockSummaries',
        ])->where('status', 'active');

        $rawIds = $request->input('item_ids');
        if (!empty($rawIds)) {
            $ids = is_array($rawIds) ? $rawIds : explode(',', (string) $rawIds);
            $ids = array_values(array_filter(array_map('intval', $ids), fn($id) => $id > 0));
            if (!empty($ids)) {
                return $query->whereIn('id', $ids);
            }
        }

        if ($request->filled('category_id')) {
            $query->where('category_id', intval($request->category_id));
        }
        if ($request->filled('brand_id')) {
            $query->where('brand_id', intval($request->brand_id));
        }
        if ($request->filled('series_id')) {
            $query->where('series_id', intval($request->series_id));
        }
        if ($request->filled('keyword')) {
            $kw = trim((string) $request->keyword);
            $query->where(function ($q) use ($kw) {
                $q->where('title', 'like', "%{$kw}%")
                    ->orWhere('barcode', 'like', "%{$kw}%")
                    ->orWhere('sku', 'like', "%{$kw}%")
                    ->orWhere('model_no', 'like', "%{$kw}%")
                    ->orWhereHas('category', fn($cq) => $cq->where('title', 'like', "%{$kw}%"))
                    ->orWhereHas('brand', fn($bq) => $bq->where('title', 'like', "%{$kw}%"));
            });
        }

        $priceFilter = $request->input('price_filter', 'all');
        if ($priceFilter === 'zero_price') {
            $query->where(function ($q) {
                $q->whereNull('retail_price')
                    ->orWhere('retail_price', '<=', 0)
                    ->orWhereNull('wholesale_price')
                    ->orWhere('wholesale_price', '<=', 0);
            });
        } elseif ($priceFilter === 'has_stock') {
            $query->whereHas('stockSummaries', fn($sq) => $sq->where('current_stock', '>', 0));
        }

        return $query;
    }

    /**
     * Format Item summary row for UI search table & export queue.
     */
    private function formatItemSummary(Item $item): array
    {
        $brandObj = $item->relationLoaded('brand') ? $item->getRelation('brand') : null;
        $firstPrice = ($item->itemPrices && $item->itemPrices->isNotEmpty()) ? $item->itemPrices->first() : null;

        $retail = (float) ($item->retail_price ?: ($firstPrice?->retail_price ?? $firstPrice?->selling_price ?? 0));
        $wholesale = (float) ($item->wholesale_price ?: ($firstPrice?->wholesale_price ?? $firstPrice?->whole_sale_price ?? $retail));
        $purchase = (float) ($item->opening_rate ?: ($firstPrice?->purchase_price ?? 0));
        $stock = (float) ($item->stockSummaries ? $item->stockSummaries->sum('current_stock') : 0);

        return [
            'id'              => $item->id,
            'title'           => $item->title,
            'barcode'         => (string) $item->barcode,
            'sku'             => $item->sku,
            'model_no'        => $item->model_no,
            'category_title'  => $item->category?->title ?? '-',
            'brand_title'     => $brandObj?->title ?? ($item->brand ?: '-'),
            'series_title'    => $item->series?->title ?? '-',
            'unit_title'      => $item->unit?->title ?? 'Pcs',
            'purchase_price'  => $purchase,
            'retail_price'    => $retail,
            'wholesale_price' => $wholesale,
            'variants_count'  => $item->itemPrices ? $item->itemPrices->count() : 0,
            'current_stock'   => $stock,
        ];
    }

    /**
     * Search & filter items for Custom Excel Export & Queue Builder.
     */
    public function searchItemsForExport(Request $request)
    {
        $query = $this->buildFilteredItemsQuery($request)->orderBy('title');

        if ($request->boolean('all_matching')) {
            $items = $query->limit(500)->get()->map(fn($it) => $this->formatItemSummary($it))->values();
            return response()->json([
                'items' => $items,
                'total' => $items->count(),
            ]);
        }

        $perPage = min(100, max(10, intval($request->input('per_page', 25))));
        $paginated = $query->paginate($perPage);

        return response()->json([
            'items'        => collect($paginated->items())->map(fn($it) => $this->formatItemSummary($it))->values(),
            'total'        => $paginated->total(),
            'current_page' => $paginated->currentPage(),
            'last_page'    => $paginated->lastPage(),
        ]);
    }

    /**
     * Convert Items + Variants into Mode A 20-column export array.
     */
    private function buildItemExportRows($items): array
    {
        $rows = [];
        foreach ($items as $item) {
            $brandObj = $item->relationLoaded('brand') ? $item->getRelation('brand') : null;
            $baseRow = [
                $item->title,
                $item->category?->title ?? '',
                $brandObj?->title ?? ($item->brand ?: ''),
                $item->series?->title ?? '',
                (string) $item->barcode,
                (string) ($item->sku ?? ''),
                (string) ($item->model_no ?? ''),
                $item->unit?->title ?? 'Pcs',
            ];

            if ($item->itemPrices && $item->itemPrices->isNotEmpty()) {
                foreach ($item->itemPrices as $ip) {
                    $stockMatch = $item->stockSummaries->first(function ($s) use ($ip) {
                        return ($s->color_id ?: null) == ($ip->color_id ?: null)
                            && ($s->size_id ?: null) == ($ip->size_id ?: null);
                    });
                    $rows[] = array_merge($baseRow, [
                        $ip->color?->title ?? '',
                        $ip->size?->title ?? '',
                        (float) ($ip->purchase_price ?? $item->opening_rate ?? 0),
                        (float) ($ip->retail_price ?: $ip->selling_price ?: $item->retail_price ?: 0),
                        (float) ($ip->wholesale_price ?: $ip->whole_sale_price ?: $item->wholesale_price ?: 0),
                        (float) ($ip->mrp_price ?? 0),
                        (float) ($stockMatch?->current_stock ?? $ip->opening_stock ?? 0),
                        (float) ($item->reorder_level ?? 0),
                        $item->is_serialized ? '1' : '0',
                        $item->warranty_type ?? 'none',
                        $item->warranty_period ?? '',
                        $item->description ?? '',
                    ]);
                }
            } else {
                $stock = (float) ($item->stockSummaries->sum('current_stock') ?: $item->opening_qty ?: 0);
                $rows[] = array_merge($baseRow, [
                    '',
                    '',
                    (float) ($item->opening_rate ?? 0),
                    (float) ($item->retail_price ?? 0),
                    (float) ($item->wholesale_price ?? $item->retail_price ?? 0),
                    0,
                    $stock,
                    (float) ($item->reorder_level ?? 0),
                    $item->is_serialized ? '1' : '0',
                    $item->warranty_type ?? 'none',
                    $item->warranty_period ?? '',
                    $item->description ?? '',
                ]);
            }
        }
        return $rows;
    }

    /**
     * Export Queued / Filtered Items OR Sample Template as .XLSX or .CSV.
     */
    public function exportItems(Request $request)
    {
        $format = strtolower((string) $request->input('format', 'xlsx')) === 'csv' ? 'csv' : 'xlsx';
        $columns = $this->getItemCsvColumns();

        if ($request->input('mode') === 'sample') {
            $firstCat = Category::first();
            $catName = $firstCat ? $firstCat->title : 'Electronics';
            $firstUnit = Unit::first();
            $unitName = $firstUnit ? $firstUnit->title : 'Pcs';

            $rows = [
                ['Dell Inspiron 15 Core i5 Laptop', $catName, 'Dell', 'Inspiron', '10009001', 'DL-INS-15', '3520', $unitName, 'Black', '', 58000, 65000, 61500, 67000, 10, 3, '1', 'warranty', '2 Years', '15.6 inch FHD, 8GB RAM, 512GB SSD'],
                ['Samsung 24 Inch IPS Borderless Monitor', $catName, 'Samsung', 'Essential', '10009002', 'SM-MON-24', 'LF24T350', $unitName, '', '', 13500, 16200, 15000, 16800, 15, 5, '0', 'warranty', '3 Years', '75Hz Refresh Rate, HDMI/VGA'],
                ['Cotton Casual Polo Shirt', 'Apparel', 'ApexWear', '', '10009003', 'POLO-01', 'AW-P01', $unitName, 'Navy', 'L', 450, 850, 680, 900, 30, 10, '0', 'none', '', '100% Cotton Pique Polo (Variant L)'],
                ['Cotton Casual Polo Shirt', 'Apparel', 'ApexWear', '', '10009003', 'POLO-01', 'AW-P01', $unitName, 'Red', 'XL', 470, 890, 710, 950, 20, 10, '0', 'none', '', '100% Cotton Pique Polo (Variant XL)'],
            ];
            $filename = 'item_price_import_sample.' . $format;
        } else {
            $items = $this->buildFilteredItemsQuery($request)->orderBy('id')->get();
            $rows = $this->buildItemExportRows($items);
            $filename = 'qpos_custom_items_prices_' . date('Ymd_His') . '.' . $format;
        }

        $writerType = $format === 'csv'
            ? \Maatwebsite\Excel\Excel::CSV
            : \Maatwebsite\Excel\Excel::XLSX;

        return Excel::download(new ItemModeAExport($rows, $columns), $filename, $writerType);
    }

    /**
     * Legacy CSV export alias.
     */
    public function exportItemsCsv(Request $request)
    {
        $request->merge(['format' => 'csv']);
        return $this->exportItems($request);
    }

    public function empimport(Request $request)
    {
        $request->validate([
            'empexcel' => 'required|file|mimes:xls,xlsx,csv',
        ]);

        $file = $request->file('empexcel');

        try {
            Excel::import(new EmployeesImport, $file);

            return response()->json([
                'success' => true,
                'message' => 'Employees imported successfully!'
            ]);
        } catch (ValidationException $e) {

            $errors = [];

            foreach ($e->failures() as $failure) {
                $row = $failure->row(); // row number
                foreach ($failure->errors() as $error) {
                    $errors[] = "Row {$row}: {$error}";
                }
            }

            return response()->json([
                'success' => false,
                'exception_errors' => $errors
            ], 422);
        }
    }

    public function clientimport(Request $request)
    {
        $request->validate([
            'clientexcel' => 'required|file|mimes:xls,xlsx,csv',
        ]);

        try {
            Excel::import(new ClientImport, $request->file('clientexcel'));

            return response()->json([
                'success' => true,
                'message' => 'Clients imported successfully!'
            ]);
        } catch (ValidationException $e) {

            $errors = [];

            foreach ($e->failures() as $failure) {
                $row = $failure->row(); // row number
                foreach ($failure->errors() as $error) {
                    $errors[] = "Row {$row}: {$error}";
                }
            }

            return response()->json([
                'success' => false,
                'exception_errors' => $errors
            ], 422);
        }
    }
}
