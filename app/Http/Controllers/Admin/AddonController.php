<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\ConfirmsPassword;
use App\Http\Controllers\Controller;
use App\Support\Addons\AddonManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

/** Admin → Sistem → Add-on: install (zip), switch on/off and remove add-ons. Owner only. */
class AddonController extends Controller
{
    use ConfirmsPassword;

    public function index(AddonManager $addons): View
    {
        return view('admin.addons.index', [
            'addons' => $addons->all(),
            'manager' => $addons,
            'uploads' => (bool) config('isiplay.package_upload'),
        ]);
    }

    public function store(Request $request, AddonManager $addons): RedirectResponse
    {
        $this->uploadsAllowed();
        $request->validate([
            'package' => ['required', 'file', 'mimes:zip', 'max:30720'],
            'current_password' => ['required', 'string'],
        ], ['package.mimes' => 'File add-on harus .zip.', 'package.max' => 'Zip add-on maksimal 30 MB.']);
        $this->confirmPassword($request);

        try {
            $addon = $addons->installZip($request->file('package')->getRealPath());
        } catch (RuntimeException $e) {
            return back()->withErrors(['package' => $e->getMessage()]);
        }

        return back()->with('ok', "Add-on {$addon->name} {$addon->version} terpasang. Klik Aktifkan untuk memakainya.");
    }

    public function enable(AddonManager $addons, string $slug): RedirectResponse
    {
        if ($addons->safeMode()) {
            return back()->withErrors(['addon' => 'Safe mode aktif (ISIPLAY_SAFE_MODE=true): add-on tidak bisa diaktifkan.']);
        }

        try {
            $addon = $addons->enable(app(), $slug);
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['addon' => 'Gagal mengaktifkan: '.$e->getMessage()]);
        }

        return back()->with('ok', "Add-on {$addon->name} aktif.");
    }

    public function disable(AddonManager $addons, string $slug): RedirectResponse
    {
        $addons->disable($slug);

        return back()->with('ok', 'Add-on dimatikan. Datanya tetap disimpan.');
    }

    public function destroy(AddonManager $addons, string $slug): RedirectResponse
    {
        try {
            $addons->delete($slug);
        } catch (RuntimeException $e) {
            return back()->withErrors(['addon' => $e->getMessage()]);
        }

        return back()->with('ok', 'Add-on dihapus.');
    }
}
