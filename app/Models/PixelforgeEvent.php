<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PixelforgeEvent extends Model
{
    protected $fillable = [
        'event_id',
        'type',
        'pixelforge_generation_id',
        'delivery_attempt',
        'payload',
        'applied',
        'received_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'applied' => 'boolean',
            'received_at' => 'datetime',
        ];
    }
}
