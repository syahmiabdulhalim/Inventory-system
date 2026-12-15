<?php

namespace App\Http\Controllers\Products;

use App\Http\Controllers\Controller;
use App\Models\Branches\Branch;
use App\Services\Products\ProductImport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Upload a CSV, see what will change, then save it all at once. */
class ProductImportController extends Controller
{
    public function create()
    {
        return view('products.import', ['branch' => Branch::currentOrFail()]);
    }

    /** An example file with every column, to fill in. */
    public function template()
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Name', 'SKU', 'Barcode', 'Price', 'Cost', 'Quantity', 'Reorder point', 'Supplier', 'Description']);
            fputcsv($out, ['Blue pen', 'PEN-BLU', '', '2.50', '1.20', '40', '10', '', 'Box of 12']);
            fclose($out);
        }, 'products-template.csv', ['Content-Type' => 'text/csv']);
    }

    /** Checks the file and shows what would change; nothing is saved yet. */
    public function check(Request $request, ProductImport $import)
    {
        $request->validate(['file' => 'required|file|mimes:csv,txt|max:2048'], [
            'file.mimes' => 'Choose a CSV file. In Excel: File, Save as, CSV UTF-8.',
            'file.max' => 'The file can be up to 2 MB. Split it into smaller files.',
        ]);
        $branch = Branch::currentOrFail();
        $result = $import->check($request->file('file'), $branch);
        // The checked rows wait for the person who checked them, for half an hour.
        $token = Str::random(32);
        if (! $result['problems'] && $result['rows']) {
            Cache::put($this->key($request, $token), ['rows' => $result['rows'], 'branch' => $branch->id], now()->addMinutes(30));
        }

        return view('products.import', ['branch' => $branch, 'token' => $token, 'fileName' => $request->file('file')->getClientOriginalName()] + $result);
    }

    public function store(Request $request, ProductImport $import)
    {
        $request->validate(['token' => 'required|string|size:32']);
        $checked = Cache::pull($this->key($request, $request->input('token')));
        $branch = Branch::currentOrFail();
        if (! $checked || $checked['branch'] !== $branch->id) {
            return redirect()->route('products.import')->withErrors(['file' => 'That check has expired, or the branch changed. Upload the file again.']);
        }
        $done = $import->apply($checked['rows'], $branch, $request->user());

        return redirect()->route('products.index')->with('status', "Import done: {$done['new']} added, {$done['update']} changed.");
    }

    private function key(Request $request, string $token): string
    {
        return 'product-import:'.$request->user()->id.':'.$token;
    }
}
