<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Notification\Notifier;
use App\Http\Controllers\Controller;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function edit(Settings $settings): View
    {
        $stored = $settings->get('notify.templates', []);

        return view('admin.notifications.edit', [
            'templates' => collect(config('isiplay.notifications.templates'))->map(fn ($default, $event) => [
                'label' => config("isiplay.notifications.labels.{$event}"),
                'enabled' => $stored[$event]['enabled'] ?? true,
                'body' => ($stored[$event]['body'] ?? '') !== '' ? $stored[$event]['body'] : $default,
            ]),
            'adminWhatsapp' => $settings->get('notify.admin_whatsapp', ''),
            'adminEmail' => $settings->get('notify.admin_email', ''),
        ]);
    }

    public function update(Request $request, Settings $settings): RedirectResponse
    {
        $data = $request->validate([
            'admin_whatsapp' => ['nullable', 'string', 'max:30'],
            'admin_email' => ['nullable', 'email', 'max:150'],
            'templates' => ['array'],
            'templates.*.body' => ['nullable', 'string', 'max:2000'],
        ]);

        $templates = [];
        foreach (config('isiplay.notifications.templates') as $event => $default) {
            $body = trim((string) ($data['templates'][$event]['body'] ?? ''));
            $templates[$event] = [
                'enabled' => $request->boolean("templates.{$event}.enabled"),
                // Unchanged text isn't stored, so later improvements to the default still apply.
                'body' => $body === trim($default) ? '' : $body,
            ];
        }

        $settings->setMany([
            'notify.templates' => $templates,
            'notify.admin_whatsapp' => $data['admin_whatsapp'] ?? '',
            'notify.admin_email' => $data['admin_email'] ?? '',
        ]);

        return back()->with('ok', 'Notifikasi disimpan.');
    }

    public function test(Settings $settings, Notifier $notifier): RedirectResponse
    {
        $sent = $notifier->deliver(
            $settings->get('notify.admin_whatsapp') ?: null,
            $settings->get('notify.admin_email') ?: null,
            'Tes notifikasi',
            'Tes notifikasi dari '.setting('store.name', config('app.name')).'. Kalau pesan ini sampai, pengaturan sudah benar.',
        );

        return $sent === []
            ? back()->with('error', 'Tidak ada pesan terkirim. Isi nomor/email admin dan aktifkan minimal satu provider.')
            : back()->with('ok', 'Pesan tes dikirim lewat: '.implode(', ', $sent).'.');
    }
}
