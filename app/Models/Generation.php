<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Generation extends Model
{
    public const QUEUED = 'queued';
    public const PROCESSING = 'processing';
    public const SUCCEEDED = 'succeeded';
    public const FAILED = 'failed';

    protected $fillable = [
        'uuid',
        'user_id',
        'pixelforge_id',
        'status',
        'prompt',
        'size',
        'quality',
        'reference_images',
        'rates',
        'usage',
        'estimated_cost_nano',
        'max_cost_nano',
        'estimated_charge_nano',
        'max_charge_nano',
        'reserved_nano',
        'provider_cost_nano',
        'charged_nano',
        'image_url',
        'image_url_expires_at',
        'error_code',
        'error_message',
        'last_checked_at',
        'pixelforge_created_at',
        'started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'reference_images' => 'array',
            'rates' => 'array',
            'usage' => 'array',
            'estimated_cost_nano' => 'integer',
            'max_cost_nano' => 'integer',
            'estimated_charge_nano' => 'integer',
            'max_charge_nano' => 'integer',
            'reserved_nano' => 'integer',
            'provider_cost_nano' => 'integer',
            'charged_nano' => 'integer',
            'image_url_expires_at' => 'datetime',
            'last_checked_at' => 'datetime',
            'pixelforge_created_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isFinished(): bool
    {
        return in_array($this->status, [self::SUCCEEDED, self::FAILED], true);
    }

    public static function statusRank(?string $status): int
    {
        return match ($status) {
            self::QUEUED => 0,
            self::PROCESSING => 1,
            self::SUCCEEDED, self::FAILED => 2,
            default => -1,
        };
    }
}
