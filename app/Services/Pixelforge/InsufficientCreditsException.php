<?php

namespace App\Services\Pixelforge;

use RuntimeException;

class InsufficientCreditsException extends RuntimeException
{
    public function __construct(public readonly int $neededNano, public readonly int $availableNano)
    {
        parent::__construct('Not enough credit for this generation.');
    }
}
