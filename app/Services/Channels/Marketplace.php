<?php

namespace App\Services\Channels;

use App\Models\Channels\ChannelConnection;
use App\Models\Channels\ChannelListing;

/** What SmartBox needs from a marketplace. Shopee and Lazada each implement it. */
interface Marketplace
{
    public function enabled(): bool;

    /** Where to send the seller to allow access. $callback must be registered in the marketplace's app console. */
    public function authorizeUrl(string $callback, string $state): string;

    /**
     * Swaps the callback's code for tokens.
     *
     * @return array{shop_id: string, shop_name: ?string, access_token: string, refresh_token: string, access_expires_at: \DateTimeInterface, refresh_expires_at: ?\DateTimeInterface}
     */
    public function connect(array $callback): array;

    /** @return array same keys as connect(), without shop_id and shop_name */
    public function refresh(ChannelConnection $connection): array;

    /** @return iterable<array{item_id: string, variant_id: ?string, sku: string}> every listing with a seller SKU */
    public function listings(ChannelConnection $connection): iterable;

    public function setStock(ChannelConnection $connection, ChannelListing $listing, int $quantity): void;

    /** @return iterable<array{order_id: string, line_key: string, sku: string, quantity: int, ordered_at: \DateTimeInterface}> paid, not cancelled lines updated since */
    public function orderLinesSince(ChannelConnection $connection, \DateTimeInterface $since): iterable;
}
