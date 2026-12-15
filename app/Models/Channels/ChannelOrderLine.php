<?php

namespace App\Models\Channels;

use Illuminate\Database\Eloquent\Model;

/** One line of a marketplace order, kept so it is counted once. */
class ChannelOrderLine extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['ordered_at' => 'datetime'];
}
