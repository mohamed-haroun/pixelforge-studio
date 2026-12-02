<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LedgerEntry extends Model
{
    protected $fillable = [
        'user_id',
        'generation_id',
        'type',
        'amount_nano',
        'balance_after_nano',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'amount_nano' => 'integer',
            'balance_after_nano' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
