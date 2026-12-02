<?php

namespace App\Http\Controllers;

use App\Models\LedgerEntry;
use App\Services\Pixelforge\Ledger;
use App\Support\Money;
use Illuminate\Http\Request;
use Inertia\Inertia;

class BillingController extends Controller
{
    public function __construct(private readonly Ledger $ledger) {}

    public function index(Request $request)
    {
        $user = $request->user();

        $entries = $user->ledgerEntries()
            ->orderByDesc('id')
            ->paginate(20)
            ->through(fn (LedgerEntry $entry) => [
                'id' => $entry->id,
                'type' => $entry->type,
                'amount' => Money::format((int) $entry->amount_nano),
                'balance_after' => Money::format((int) $entry->balance_after_nano),
                'description' => $entry->description,
                'created_at' => $entry->created_at?->toIso8601String(),
            ]);

        return Inertia::render('Billing/Index', [
            'balance' => Money::format((int) $user->credit_balance_nano),
            'entries' => $entries,
            'presets' => [5, 10, 25, 50],
        ]);
    }

    /**
     * A pretend purchase: no money changes hands, credit is simply added.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'in:5,10,25,50'],
        ]);

        $amountNano = (int) $data['amount'] * Money::NANO_PER_USD;

        $this->ledger->topUp(
            $request->user(),
            $amountNano,
            'Credit purchase (test mode) - $'.number_format((int) $data['amount']),
        );

        return back()->with('success', 'Added '.Money::format($amountNano).' of credit.');
    }
}
