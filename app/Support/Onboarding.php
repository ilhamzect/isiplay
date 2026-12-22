<?php

namespace App\Support;

use App\Domain\Ordering\OrderStatus;
use App\Models\Game;
use App\Models\Integration;
use App\Models\Order;

/**
 * "Mulai jualan" checklist on the dashboard for a new store. Every step is
 * read from the real state of the store, so it ticks itself off; the owner
 * can hide it (setting admin.onboarding_hidden).
 */
class Onboarding
{
    public const HIDDEN = 'admin.onboarding_hidden';

    public function __construct(private Settings $settings) {}

    /** @return list<array{key: string, label: string, help: string, done: bool, url: string, action: string, icon: string}> */
    public function steps(): array
    {
        $distributor = Integration::ofType(Integration::TYPE_DISTRIBUTOR)->active()->where('provider', '!=', 'manual')->exists();
        $payment = Integration::ofType(Integration::TYPE_PAYMENT)->active()->whereNotIn('provider', ['wallet'])->exists();

        return [
            [
                'key' => 'profile', 'label' => 'Lengkapi profil toko',
                'help' => 'Logo dan nomor WhatsApp CS tampil di toko dan di notifikasi.',
                'done' => (bool) $this->settings->get('store.logo') && (bool) $this->settings->get('store.whatsapp'),
                'url' => route('admin.settings.edit'), 'action' => 'Buka Pengaturan', 'icon' => 'settings',
            ],
            [
                'key' => 'distributor', 'label' => 'Hubungkan distributor',
                'help' => 'Supaya pesanan diproses otomatis (Digiflazz, VCGamers). Toko jasa manual boleh lewati.',
                'done' => $distributor,
                'url' => route('admin.integrations.index', 'distributor'), 'action' => 'Pilih distributor', 'icon' => 'truck',
            ],
            [
                'key' => 'payment', 'label' => 'Aktifkan pembayaran',
                'help' => 'Payment gateway (QRIS, VA, e-wallet) atau transfer manual.',
                'done' => $payment,
                'url' => route('admin.integrations.index', 'payment'), 'action' => 'Atur pembayaran', 'icon' => 'credit-card',
            ],
            [
                'key' => 'notification', 'label' => 'Aktifkan notifikasi',
                'help' => 'Kirim invoice dan status pesanan ke pembeli lewat WhatsApp (Fonnte) atau email (Gmail, SMTP).',
                'done' => Integration::ofType(Integration::TYPE_NOTIFICATION)->active()->exists(),
                'url' => route('admin.integrations.index', 'notification'), 'action' => 'Atur notifikasi', 'icon' => 'bell',
            ],
            [
                'key' => 'games', 'label' => 'Tambah game ke Etalase',
                'help' => 'Tarik daftar game dan harga dari distributor, atau buat item sendiri.',
                'done' => Game::where('is_active', true)->exists(),
                'url' => route('admin.games.index'), 'action' => 'Buka Etalase', 'icon' => 'gamepad-2',
            ],
            [
                'key' => 'look', 'label' => 'Atur tampilan toko',
                'help' => 'Warna, slider, dan susunan beranda.',
                'done' => $this->settings->get('theme.colors') !== null || ! empty($this->settings->get('store.sliders')) || $this->settings->get(HomeSections::SETTING) !== null,
                'url' => route('admin.theme.edit'), 'action' => 'Tampilan Toko', 'icon' => 'palette',
            ],
            [
                'key' => 'order', 'label' => 'Coba satu pesanan',
                'help' => 'Beli item termurah dari toko sendiri untuk memastikan alurnya jalan dari bayar sampai terkirim.',
                'done' => Order::where('status', OrderStatus::Success->value)->exists(),
                'url' => route('home'), 'action' => 'Buka toko', 'icon' => 'store',
            ],
        ];
    }

    /** Steps to show, or null when the checklist is done or hidden. */
    public function pending(): ?array
    {
        if ($this->settings->get(self::HIDDEN)) {
            return null;
        }
        $steps = $this->steps();

        return collect($steps)->every('done') ? null : $steps;
    }
}
