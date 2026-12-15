<?php

namespace App\Models\Purchasing;

use App\Models\Concerns\Audited;
use App\Models\Products\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Supplier extends Model
{
    use Audited, SoftDeletes;

    protected $fillable = ['name', 'contact_name', 'phone', 'email', 'notes'];

    /**
     * From finished orders: average days from ordered to all arrived, share on time (orders with an expected date),
     * and share closed short. Null where there is nothing to go on yet. Needs finished_orders loaded.
     */
    public function performance(): array
    {
        $orders = $this->finishedOrders;
        $received = $orders->where('status', 'received')->whereNotNull('received_at');
        $dated = $received->whereNotNull('expected_on');
        $tz = config('app.shop_timezone');

        return [
            'orders' => $orders->count(),
            'days' => $received->isEmpty() ? null : round($received->avg(fn ($o) => $o->ordered_at->diffInHours($o->received_at) / 24), 1),
            'on_time' => $dated->isEmpty() ? null : (int) round($dated->filter(fn ($o) => $o->received_at->tz($tz)->toDateString() <= $o->expected_on->toDateString())->count() / $dated->count() * 100),
            'short' => $orders->isEmpty() ? null : (int) round($orders->where('status', 'closed')->count() / $orders->count() * 100),
        ];
    }

    public function finishedOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class)->whereIn('status', ['received', 'closed'])->whereNotNull('ordered_at');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    /** @return list<string> */
    public function auditFields(): array
    {
        return ['name', 'contact_name', 'email', 'phone'];
    }

    public function auditName(): string
    {
        return $this->name;
    }
}
