<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\Controller;
use App\Models\Purchasing\PurchaseOrder;
use App\Models\Purchasing\Supplier;
use Illuminate\Http\Request;

/** Admins and managers. */
class SupplierController extends Controller
{
    public function index(Request $request)
    {
        $search = trim($request->validate(['search' => 'nullable|string|max:100'])['search'] ?? '');
        $open = array_keys(array_filter(PurchaseOrder::STATUSES, fn ($s) => $s[1]));

        return view('suppliers.index', [
            'search' => $search,
            'suppliers' => Supplier::with('finishedOrders:id,supplier_id,status,ordered_at,received_at,expected_on')->withCount(['products' => fn ($query) => $query->withoutTrashed(), 'purchaseOrders as open_orders_count' => fn ($query) => $query->whereIn('status', $open)])
                ->when($search !== '', fn ($query) => $query->whereAny(['name', 'contact_name', 'phone', 'email'], 'like', "%{$search}%"))
                ->orderBy('name')->paginate(20)->withQueryString(),
        ]);
    }

    public function create()
    {
        return view('suppliers.form', ['supplier' => new Supplier]);
    }

    public function store(Request $request)
    {
        $supplier = Supplier::create($this->validated($request));

        return redirect()->route('suppliers.index')->with('status', "{$supplier->name} added.");
    }

    public function edit(Supplier $supplier)
    {
        return view('suppliers.form', [
            'supplier' => $supplier->load('finishedOrders'),
            'orders' => $supplier->purchaseOrders()->with('branch', 'lines')->latest('id')->limit(10)->get(),
        ]);
    }

    public function update(Request $request, Supplier $supplier)
    {
        $supplier->update($this->validated($request, $supplier));

        return redirect()->route('suppliers.index')->with('status', "{$supplier->name} saved.");
    }

    /** Hidden, not erased: past orders still name it. Refused while goods are still expected. */
    public function destroy(Supplier $supplier)
    {
        $open = array_keys(array_filter(PurchaseOrder::STATUSES, fn ($s) => $s[1]));
        if ($supplier->purchaseOrders()->whereIn('status', [...$open, 'draft'])->exists()) {
            return back()->withErrors(['supplier' => "{$supplier->name} still has orders that are not finished. Receive, close or cancel them first."]);
        }
        $supplier->products()->update(['supplier_id' => null]);
        $supplier->delete();

        return redirect()->route('suppliers.index')->with('status', "{$supplier->name} removed. Its past orders are kept.");
    }

    private function validated(Request $request, ?Supplier $supplier = null): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', function ($attribute, $value, $fail) use ($supplier) {
                // "Ali Trading" and "ali trading " would be two suppliers to the system but one to people.
                $taken = Supplier::whereRaw('lower(name) = ?', [mb_strtolower(trim($value))])
                    ->when($supplier, fn ($query) => $query->whereKeyNot($supplier->id))->exists();
                if ($taken) {
                    $fail('There is already a supplier with this name.');
                }
            }],
            'contact_name' => 'nullable|string|max:100',
            // Digits with the usual separators, like "+60 12-345 6789".
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9][0-9 ()-]{5,}$/'],
            'email' => 'nullable|email|max:255',
            'notes' => 'nullable|string|max:1000',
        ], ['phone.regex' => 'Use digits, spaces or dashes, like +60 12-345 6789.']);

        return array_map(fn ($value) => is_string($value) ? (trim($value) ?: null) : $value, $validated);
    }
}
