<?php

namespace Database\Seeders;

use App\Models\MembershipLevel;
use App\Support\Settings;
use Illuminate\Database\Seeder;

/**
 * Baseline data every fresh install needs. The installer (Fase 7) runs this
 * after migrating; the owner account and providers come from the wizard.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        MembershipLevel::firstOrCreate(
            ['slug' => 'reguler'],
            ['name' => 'Reguler', 'rank' => 0, 'is_default' => true],
        );

        $settings = app(Settings::class);
        foreach ([
            'order.invoice_prefix' => 'IP',
            'order.payment_expiry_minutes' => 60,
            'pricing.default_markup_percent' => 0,
            'pricing.round_to' => 1,
            'catalog.supplier_strategy' => 'priority',
        ] as $key => $value) {
            if ($settings->get($key) === null) {
                $settings->set($key, $value);
            }
        }
    }
}
