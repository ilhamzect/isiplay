<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\ConfirmsPassword;
use App\Http\Controllers\Controller;
use App\Support\Updates\Updater;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/**
 * Admin → Sistem → Pembaruan. The owner downloads a release zip from the
 * Isiplay update page and uploads it here; this install never calls out.
 */
class UpdateController extends Controller
{
    use ConfirmsPassword;

    public function index(Updater $updater): View
    {
        return view('admin.update.index', [
            'version' => $updater->installedVersion(),
            'checkUrl' => $updater->checkUrl(),
            'pending' => $updater->pending(),
            'backup' => $updater->backup(),
            'uploads' => (bool) config('isiplay.package_upload'),
            // 512 KB: Nginx's default client_max_body_size is 1 MB, and a 1 MB
            // piece plus the form around it goes over (HTTP 413).
            'chunk' => 512 * 1024,
        ]);
    }

    /** One ~1 MB piece of the zip (fits the default 2 MB upload limit). */
    public function chunk(Request $request, Updater $updater): JsonResponse
    {
        $this->uploadsAllowed();
        $data = $request->validate([
            'upload_id' => ['required', 'string'],
            'index' => ['required', 'integer', 'min:0'],
            'chunk' => ['required', 'file', 'max:2048'],
        ]);

        try {
            $size = $updater->receive($data['upload_id'], (int) $data['index'], $request->file('chunk')->getRealPath());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['received' => $size]);
    }

    public function prepare(Request $request, Updater $updater): RedirectResponse
    {
        $this->uploadsAllowed();
        $request->validate(['upload_id' => ['required', 'string'], 'current_password' => ['required', 'string']]);
        $this->confirmPassword($request);

        try {
            $pending = $updater->prepare($request->string('upload_id'));
        } catch (RuntimeException $e) {
            return back()->withErrors(['package' => $e->getMessage()]);
        }

        return back()->with('ok', "Zip Isiplay {$pending['version']} siap dipasang. Periksa ringkasannya, lalu klik Pasang pembaruan.");
    }

    public function cancel(Updater $updater): RedirectResponse
    {
        $updater->cancel();

        return back()->with('ok', 'Zip pembaruan dibuang.');
    }

    public function apply(Request $request, Updater $updater): RedirectResponse
    {
        $request->validate(['current_password' => ['required', 'string']]);
        $this->confirmPassword($request);

        try {
            $updater->apply();
        } catch (RuntimeException $e) {
            report($e);

            return back()->withErrors(['update' => 'Pembaruan dibatalkan, file lama dikembalikan: '.$e->getMessage()]);
        }

        // A fresh request runs the new code; the page then finishes (migrate) by itself.
        return redirect()->route('admin.update.index');
    }

    public function finish(Updater $updater): RedirectResponse
    {
        try {
            $updater->finish();
        } catch (RuntimeException $e) {
            return redirect()->route('admin.update.index')->withErrors(['update' => $e->getMessage()]);
        }

        return redirect()->route('admin.update.index')->with('ok', 'Isiplay sudah diperbarui ke versi '.config('isiplay.version').'.');
    }

    public function rollback(Request $request, Updater $updater): RedirectResponse
    {
        $request->validate(['current_password' => ['required', 'string']]);
        $this->confirmPassword($request);

        try {
            $backup = $updater->rollback();
        } catch (RuntimeException $e) {
            return back()->withErrors(['update' => $e->getMessage()]);
        }

        return redirect()->route('admin.update.index')->with('ok', "File Isiplay {$backup['from']} dikembalikan. Perubahan database dari migrasi versi baru tidak ikut dibatalkan.");
    }
}
