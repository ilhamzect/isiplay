<?php

namespace App\Domain\Ordering;

use App\Models\Order;
use App\Support\Settings;
use Illuminate\Support\Str;

class InvoiceNumber
{
    public function __construct(private Settings $settings) {}

    /** e.g. IP2610071A2B3C4D — prefix + yymmdd + 8 random alphanumeric chars. */
    public function next(): string
    {
        $prefix = strtoupper((string) $this->settings->get('order.invoice_prefix', 'IP'));

        do {
            $invoice = $prefix.now()->format('ymd').strtoupper(Str::random(8));
        } while (Order::where('invoice', $invoice)->exists());

        return $invoice;
    }
}
