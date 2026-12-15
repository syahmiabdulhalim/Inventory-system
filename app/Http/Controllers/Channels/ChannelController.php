<?php

namespace App\Http\Controllers\Channels;

use App\Http\Controllers\Controller;
use App\Models\Branches\Branch;
use App\Models\Channels\ChannelConnection;
use App\Models\Channels\ChannelListing;
use App\Models\Channels\ChannelOrderLine;
use App\Services\Channels\ChannelSync;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Connects Shopee and Lazada shops: the seller logs in there and allows SmartBox, no keys to copy. */
class ChannelController extends Controller
{
    public function index()
    {
        $connections = ChannelConnection::with('branch')->withCount('listings')->get()->keyBy('channel');

        return view('channels.index', [
            'channels' => collect(ChannelConnection::CHANNELS)->map(fn ($label, $channel) => [
                'label' => $label,
                'enabled' => ChannelConnection::client($channel)->enabled(),
                'connection' => $connections[$channel] ?? null,
            ]),
            'branches' => Branch::orderBy('name')->get(),
            'problems' => ChannelOrderLine::whereNull('stock_movement_id')->latest('ordered_at')->limit(50)->get(),
            'failedListings' => ChannelListing::whereNotNull('error')->with('product', 'connection')->get(),
        ]);
    }

    public function connect(Request $request, string $channel)
    {
        $client = ChannelConnection::client($channel);
        abort_unless($client->enabled(), 404);

        // state proves the seller who comes back is the admin who left from here.
        $state = Str::random(40);
        $request->session()->put("channel_state.{$channel}", $state);

        return redirect()->away($client->authorizeUrl(route('channels.callback', $channel), $state));
    }

    public function callback(Request $request, string $channel, ChannelSync $sync)
    {
        $expected = $request->session()->pull("channel_state.{$channel}");
        if (! $expected || ! hash_equals($expected, (string) $request->query('state')) || ! $request->filled('code')) {
            return redirect()->route('channels.index')->withErrors(['channel' => 'That connection link was not started here or has expired. Press Connect again.']);
        }

        try {
            $tokens = ChannelConnection::client($channel)->connect($request->query());
        } catch (\Throwable $e) {
            Log::warning("Could not connect {$channel}: ".$e->getMessage());

            return redirect()->route('channels.index')->withErrors(['channel' => ChannelConnection::CHANNELS[$channel].' did not accept the connection. Try again.']);
        }

        $connection = ChannelConnection::updateOrCreate(['channel' => $channel], $tokens + [
            'branch_id' => ChannelConnection::firstWhere('channel', $channel)?->branch_id ?? Branch::orderBy('id')->value('id'),
            'last_error' => null,
        ]);
        $matched = rescue(fn () => $sync->matchListings($connection), null);

        return redirect()->route('channels.index')->with('status', "{$connection->label()} connected."
            .($matched === null ? ' Listings are matched on the next sync.' : " {$matched} listings matched to products by SKU."));
    }

    public function update(Request $request, ChannelConnection $connection)
    {
        $validated = $request->validate(['branch_id' => ['required', 'integer', Rule::exists('branches', 'id')]]);
        $connection->update($validated);

        return redirect()->route('channels.index')->with('status', "{$connection->label()} now sells {$connection->fresh()->branch->name}'s stock.");
    }

    public function destroy(ChannelConnection $connection)
    {
        $connection->delete();

        return redirect()->route('channels.index')->with('status', "{$connection->label()} disconnected. Its tokens were deleted from SmartBox.");
    }
}
