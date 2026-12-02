<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Operator + demo account, so the deployed app can be reviewed straight
        // away. Both are ordinary rows: nothing here fakes generations or costs.
        $operator = User::updateOrCreate(
            ['email' => 'admin@pixelforge.test'],
            [
                'name' => 'Operator',
                'password' => 'password',
                'is_admin' => true,
                'credit_balance_nano' => Money::fromUsdString('25.00'),
            ],
        );

        $demo = User::updateOrCreate(
            ['email' => 'demo@pixelforge.test'],
            [
                'name' => 'Demo User',
                'password' => 'password',
                'is_admin' => false,
                'credit_balance_nano' => Money::fromUsdString('25.00'),
            ],
        );

        foreach ([$operator, $demo] as $user) {
            if ($user->ledgerEntries()->where('type', 'topup')->doesntExist()) {
                $user->ledgerEntries()->create([
                    'type' => 'topup',
                    'amount_nano' => Money::fromUsdString('25.00'),
                    'balance_after_nano' => Money::fromUsdString('25.00'),
                    'description' => 'Starting credit (seeded)',
                ]);
            }
        }
    }
}
