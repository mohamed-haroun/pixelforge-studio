<?php

namespace App\Services\Pixelforge;

use App\Models\Generation;
use App\Models\LedgerEntry;
use App\Models\User;

/**
 * Every movement of a user's credit is an append-only ledger row, and the
 * user's balance is the sum of those rows. Nothing is edited in place, so the
 * balance can always be re-derived and audited.
 */
class Ledger
{
    public function record(User $user, ?Generation $generation, string $type, int $amountNano, string $description): LedgerEntry
    {
        $locked = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
        $locked->credit_balance_nano = (int) $locked->credit_balance_nano + $amountNano;
        $locked->save();

        $user->credit_balance_nano = $locked->credit_balance_nano;

        return LedgerEntry::create([
            'user_id' => $user->getKey(),
            'generation_id' => $generation?->getKey(),
            'type' => $type,
            'amount_nano' => $amountNano,
            'balance_after_nano' => $locked->credit_balance_nano,
            'description' => $description,
        ]);
    }

    public function topUp(User $user, int $amountNano, string $description = 'Credit purchase'): LedgerEntry
    {
        return $this->record($user, null, 'topup', $amountNano, $description);
    }

    public function hold(Generation $generation, int $amountNano): void
    {
        $this->record(
            $generation->user,
            $generation,
            'hold',
            -$amountNano,
            'Reserved for generation #'.$generation->id,
        );
    }

    public function releaseHold(Generation $generation): void
    {
        if ((int) $generation->reserved_nano <= 0) {
            return;
        }

        $this->record(
            $generation->user,
            $generation,
            'hold_released',
            (int) $generation->reserved_nano,
            'Reservation released for generation #'.$generation->id,
        );

        $generation->reserved_nano = 0;
    }

    public function charge(Generation $generation, int $amountNano): void
    {
        $this->record(
            $generation->user,
            $generation,
            'charge',
            -$amountNano,
            'Charged for generation #'.$generation->id,
        );
    }
}
