<?php

use App\Domain\Account\AccountOrderService;
use App\Domain\Catalog\CatalogImporter;
use App\Domain\Fulfilment\FulfilmentService;
use App\Domain\Ordering\OrderStatus;
use App\Domain\Payment\PaymentService;
use App\Integrations\ProviderRegistry;
use App\Models\Integration;
use App\Models\Order;
use App\Support\WebCron;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
| One cron line runs everything:  * * * * * php artisan schedule:run
| The queue is drained from here too, so shared hosting needs no worker daemon.
| Without that cron line, App\Support\WebCron runs the same work from web visits.
*/

Artisan::command('isiplay:orders-tick', function (PaymentService $payments, FulfilmentService $fulfilment, AccountOrderService $accountOrders) {
    $expired = $payments->expireOverdue();

    // Pending payments older than 2 minutes: ask the gateway (lost-webhook fallback).
    Order::where('status', OrderStatus::Pending->value)
        ->whereNotNull('payment_ref')
        ->where('created_at', '<', now()->subMinutes(2))
        ->orderBy('id')->limit(50)->get()
        ->each(fn (Order $o) => $payments->refresh($o));

    // Paid but never picked up (queue job lost): deliver now. The state machine
    // makes this safe even if the job turns up later.
    Order::where('status', OrderStatus::Paid->value)
        ->where('updated_at', '<', now()->subMinutes(3))
        ->orderBy('id')->limit(50)->get()
        ->each(fn (Order $o) => $o->isPurchase() ? $fulfilment->fulfil($o) : $accountOrders->complete($o));

    $polled = Order::where('status', OrderStatus::Processing->value)
        ->where('updated_at', '<', now()->subSeconds(45))
        ->orderBy('updated_at')->limit(50)->get()
        ->each(fn (Order $o) => $fulfilment->refresh($o))
        ->count();

    $this->info("expired={$expired} polled={$polled}");
})->purpose('Expire unpaid orders, poll payments and distributor status');

Artisan::command('isiplay:catalog-sync {distributor?}', function (CatalogImporter $importer, ProviderRegistry $registry) {
    $keys = $this->argument('distributor')
        ? [$this->argument('distributor')]
        : array_diff($registry->activeKeys(Integration::TYPE_DISTRIBUTOR), ['manual']);

    foreach ($keys as $key) {
        $log = $importer->sync($key);
        $this->line("{$key}: {$log->status} +{$log->created_count} ~{$log->updated_count} -{$log->disabled_count} {$log->error}");
    }
})->purpose('Refresh cost price & availability from distributors');

Artisan::command('isiplay:logs-prune', function () {
    $result = \App\Support\Logs\LogFiles::prune();
    $this->info('Dipangkas: '.(implode(', ', $result['trimmed']) ?: '-').' · dihapus: '.(implode(', ', $result['deleted']) ?: '-'));
})->purpose('Keep storage/logs small: trim big files, delete old daily files');

// Tells the store a real cron is running, so web visits stop doing this work.
Schedule::call(fn () => WebCron::beat())->everyMinute()->name('isiplay:cron-heartbeat');
Schedule::command('isiplay:orders-tick')->everyMinute()->withoutOverlapping(5);
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=1')->everyMinute()->withoutOverlapping(5);
Schedule::command('isiplay:catalog-sync')->hourly()->withoutOverlapping(30);
Schedule::command('isiplay:logs-prune')->daily();
