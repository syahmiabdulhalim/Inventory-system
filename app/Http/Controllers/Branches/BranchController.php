<?php

namespace App\Http\Controllers\Branches;

use App\Http\Controllers\Controller;
use App\Jobs\PushStockToShopify;
use App\Models\Branches\Branch;
use App\Models\User;
use App\Services\Shopify\ShopifyClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class BranchController extends Controller
{
    /** Branches, and who works where. */
    public function index(ShopifyClient $shopify)
    {
        // null: Shopify is not set up. false: it is, but could not be reached.
        $locations = null;
        if (ShopifyClient::enabled()) {
            try {
                $locations = $shopify->locations();
            } catch (\Throwable $e) {
                Log::warning('Could not load Shopify locations: '.$e->getMessage());
                $locations = false;
            }
        }

        return view('branches.index', [
            'branches' => Branch::withCount('users')->orderBy('name')->get(),
            'people' => User::with('roles')->orderBy('name')->get(),
            'locations' => $locations,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate(['name' => 'required|string|max:255|unique:branches']);
        $branch = Branch::create($validated);

        return redirect()->route('branches.index')->with('status', "{$branch->name} added. Every product starts at 0 there.");
    }

    /** Puts a person in a branch, or takes them out of all branches. */
    public function assign(Request $request, User $user)
    {
        $validated = $request->validate(['branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')]]);
        $user->forceFill(['branch_id' => $validated['branch_id'] ?? null])->save();

        return redirect()->route('branches.index')->with('status', "{$user->name} updated.");
    }

    /**
     * Links a branch to a Shopify location, or unlinks it.
     * On linking, this branch's numbers are sent to Shopify and replace what the location had.
     */
    public function linkShopify(Request $request, Branch $branch)
    {
        $validated = $request->validate([
            'shopify_location_id' => ['nullable', 'string', 'starts_with:gid://shopify/Location/', Rule::unique('branches')->ignore($branch)],
        ], ['shopify_location_id.unique' => 'Another branch is already linked to that Shopify location.']);
        $branch->update(['shopify_location_id' => $validated['shopify_location_id'] ?? null]);

        if (! $branch->shopify_location_id) {
            return redirect()->route('branches.index')->with('status', "{$branch->name} is no longer linked to Shopify.");
        }

        $branch->stocks()->pluck('id')->each(fn ($id) => PushStockToShopify::dispatch($id));

        return redirect()->route('branches.index')->with('status', "{$branch->name} is linked. Its stock is being sent to Shopify.");
    }

    /** Admins and managers choose which branch they are looking at. */
    public function switch(Request $request)
    {
        $validated = $request->validate(['branch_id' => ['required', 'integer', Rule::exists('branches', 'id')]]);
        $request->session()->put('branch_id', (int) $validated['branch_id']);

        return back();
    }
}
