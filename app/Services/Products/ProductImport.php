<?php

namespace App\Services\Products;

use App\Http\Controllers\Products\ProductController;
use App\Models\AuditLog;
use App\Models\Branches\Branch;
use App\Models\Products\Product;
use App\Models\Purchasing\Supplier;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Products from a CSV file (Excel: Save as, CSV UTF-8). A known SKU updates that product with the
 * cells that are filled in; a new SKU adds a product. Nothing is saved until every row is right.
 */
class ProductImport
{
    public const MAX_ROWS = 2000;

    /** Column => what people may call it in their file. */
    public const COLUMNS = [
        'name' => ['name', 'product', 'product name', 'item', 'nama'],
        'sku' => ['sku', 'code', 'item code', 'kod'],
        'barcode' => ['barcode', 'ean', 'upc'],
        'price' => ['price', 'selling price', 'harga'],
        'cost_price' => ['cost', 'cost price', 'kos'],
        'quantity' => ['quantity', 'qty', 'stock', 'in stock', 'kuantiti'],
        'low_stock_threshold' => ['reorder point', 'reorder at', 'reorder', 'min'],
        'supplier' => ['supplier', 'pembekal'],
        'description' => ['description', 'keterangan'],
    ];

    public function __construct(private ProductController $products) {}

    /**
     * @return array{rows: list<array>, problems: list<string>} each row: line, action (new, update or same), sku, name, data, changes
     */
    public function check(UploadedFile $file, Branch $branch): array
    {
        $lines = $this->read($file);
        $header = array_map(fn ($cell) => strtolower(trim($cell)), array_shift($lines) ?? []);
        $map = [];
        foreach (self::COLUMNS as $column => $names) {
            $index = collect($header)->search(fn ($cell) => in_array($cell, $names, true));
            if ($index !== false) {
                $map[$column] = $index;
            }
        }
        if (! isset($map['sku'])) {
            return ['rows' => [], 'problems' => ['The first row must name the columns, with one called SKU. Download the template to see how.']];
        }
        $lines = array_values(array_filter($lines, fn ($line) => implode('', array_map('trim', $line)) !== ''));
        if (count($lines) > self::MAX_ROWS) {
            return ['rows' => [], 'problems' => ['At most '.number_format(self::MAX_ROWS).' products at a time. Split the file.']];
        }

        $suppliers = Supplier::pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [mb_strtolower(trim($name)) => $id]);
        $existing = Product::withTrashed()->whereIn(DB::raw('lower(sku)'), collect($lines)->map(fn ($line) => mb_strtolower(trim($line[$map['sku']] ?? '')))->all())
            ->get()->keyBy(fn ($product) => mb_strtolower($product->sku));
        $stocks = $branch->stocks()->whereIn('product_id', $existing->pluck('id'))->get()->keyBy('product_id');
        $seen = [];
        $rows = [];
        $errors = [];

        foreach ($lines as $i => $line) {
            $number = $i + 2; // the line in their spreadsheet, after the header
            $cell = fn (string $column) => isset($map[$column]) ? trim((string) ($line[$map[$column]] ?? '')) : '';
            $sku = $cell('sku');
            $key = mb_strtolower($sku);
            if (isset($seen[$key]) && $sku !== '') {
                $errors[] = "Row {$number}: SKU {$sku} is also on row {$seen[$key]}. Each product once.";

                continue;
            }
            $seen[$key] = $number;
            $product = $existing[$key] ?? null;
            if ($product?->trashed()) {
                $errors[] = "Row {$number}: SKU {$sku} belongs to {$product->name}, which was deleted. Use another SKU.";

                continue;
            }

            // Money as people type it: "RM 1,200.50" is 1200.50.
            // Only the currency and thousands commas go; other typos stay so the check can name them.
            $money = fn (string $value) => preg_replace('/^(rm|myr|usd|us\$|\$|s\$|sgd)\s*|[,\s]/i', '', $value);
            $given = array_filter([
                'name' => $cell('name'), 'barcode' => $cell('barcode'), 'description' => $cell('description'),
                'price' => $money($cell('price')), 'cost_price' => $money($cell('cost_price')),
                'quantity' => $cell('quantity'), 'low_stock_threshold' => $cell('low_stock_threshold'),
            ], fn ($value) => $value !== '');
            if (($supplier = $cell('supplier')) !== '') {
                if (! isset($suppliers[mb_strtolower($supplier)])) {
                    $errors[] = "Row {$number}: no supplier called \"{$supplier}\". Add it on Suppliers first, or leave the cell empty.";

                    continue;
                }
                $given['supplier_id'] = $suppliers[mb_strtolower($supplier)];
            }

            // Blank cells keep what the product has; a new product needs the basics.
            $stock = $product ? $stocks[$product->id] ?? null : null;
            $current = $product ? [
                'name' => $product->name, 'sku' => $product->sku, 'barcode' => $product->barcode, 'description' => $product->description,
                'price' => $product->price, 'cost_price' => $product->cost_price, 'supplier_id' => $product->supplier_id,
                'quantity' => $stock?->quantity ?? 0, 'low_stock_threshold' => $stock?->low_stock_threshold ?? 0,
            ] : ['sku' => $sku, 'quantity' => 0, 'low_stock_threshold' => 0];
            $data = $given + $current + ['sku' => $sku];

            $validator = Validator::make($data, $this->products->rules($product) + ['quantity' => 'required|integer|min:0|max:1000000'],
                $this->products->messages(), ['low_stock_threshold' => 'reorder point', 'cost_price' => 'cost']);
            if ($validator->fails()) {
                $errors[] = "Row {$number}".($sku !== '' ? " ({$sku})" : '').': '.implode(' ', $validator->errors()->all());

                continue;
            }
            $changes = $product ? collect($given)->filter(fn ($value, $field) => (string) $value !== (string) ($current[$field] ?? ''))
                ->filter(fn ($value, $field) => ! is_numeric($value) || ! is_numeric($current[$field] ?? null) || (float) $value !== (float) $current[$field])
                ->keys()->all() : array_keys($given);
            $rows[] = ['line' => $number, 'action' => $product ? ($changes ? 'update' : 'same') : 'new', 'sku' => $sku,
                'name' => $data['name'], 'data' => $data, 'changes' => $changes, 'product_id' => $product?->id];
        }

        return ['rows' => $rows, 'problems' => $errors];
    }

    /** Saves checked rows in one go. @return array{new: int, update: int} */
    public function apply(array $rows, Branch $branch, User $user): array
    {
        $fields = ['name', 'sku', 'barcode', 'description', 'price', 'cost_price', 'supplier_id'];
        $done = DB::transaction(function () use ($rows, $branch, $user, $fields) {
            $done = ['new' => 0, 'update' => 0];
            foreach ($rows as $row) {
                $data = $row['data'];
                if ($row['action'] === 'new') {
                    $product = Product::create(array_intersect_key($data, array_flip($fields)));
                    $product->stocks()->update(['low_stock_threshold' => (int) $data['low_stock_threshold']]);
                    $product->stockAt($branch)->record('opening', (int) $data['quantity'], $user, 'Imported');
                    $done['new']++;
                } elseif ($row['action'] === 'update') {
                    $product = Product::findOrFail($row['product_id']);
                    $product->update(array_intersect_key($data, array_flip(array_intersect($fields, $row['changes']))));
                    $stock = $product->stockAt($branch);
                    if (in_array('low_stock_threshold', $row['changes'], true)) {
                        $stock->update(['low_stock_threshold' => (int) $data['low_stock_threshold']]);
                    }
                    // A new number on the shelf is a stock count, so the history says why it changed.
                    if (in_array('quantity', $row['changes'], true)) {
                        $stock->record('count', (int) $data['quantity'], $user, 'Imported');
                    }
                    $done['update']++;
                }
            }

            return $done;
        });
        AuditLog::record('product.import', "{$done['new']} added, {$done['update']} changed at {$branch->name}");

        return $done;
    }

    /** @return list<list<string>> */
    private function read(UploadedFile $file): array
    {
        $text = file_get_contents($file->getRealPath());
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text); // Excel's UTF-8 mark
        if (! mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252'); // older Excel "CSV"
        }
        $first = strtok($text, "\n");
        // Excel in some regions saves with ; or tabs.
        $delimiter = collect([',', ';', "\t"])->sortByDesc(fn ($d) => substr_count((string) $first, $d))->first();
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $text);
        rewind($handle);
        $lines = [];
        while (($line = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
            $lines[] = $line;
        }
        fclose($handle);

        return $lines;
    }
}
