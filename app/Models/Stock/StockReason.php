<?php

namespace App\Models\Stock;

use Illuminate\Database\Eloquent\Model;

/** A shop's own kind of stock change, like "Sample given" (out) or "Returned by customer" (in). */
class StockReason extends Model
{
    public const DIRECTIONS = ['in' => 'Adds stock', 'out' => 'Takes stock away'];

    protected $fillable = ['name', 'direction', 'note_required', 'active'];

    protected $casts = ['note_required' => 'boolean', 'active' => 'boolean'];
}
