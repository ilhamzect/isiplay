<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\ConfirmsPassword;
use App\Http\Controllers\Controller;
use App\Support\Themes\ThemeManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/** Admin → Tampilan → Tema: pick, install (zip) and remove storefront themes. */
class StoreThemeController extends Controller
{
    use ConfirmsPassword;

    public function index(ThemeManager $themes): View
    {
        return view('admin.themes.index', [
            'themes' => $themes->all(),
            'active' => $themes->active()->slug,
            'manager' => $themes,
            'uploads' => (bool) config('isiplay.package_upload'),
        ]);
    }

    public function activate(ThemeManager $themes, string $slug): RedirectResponse
    {
        try {
            $theme = $themes->activate($slug);
        } catch (RuntimeException $e) {
            return back()->withErrors(['theme' => $e->getMessage()]);
        }

        return back()->with('ok', "Tema {$theme->name} aktif.");
    }

    public function store(Request $request, ThemeManager $themes): RedirectResponse
    {
        $this->uploadsAllowed();
        $request->validate([
            'package' => ['required', 'file', 'mimes:zip', 'max:30720'],
            'current_password' => ['required', 'string'],
        ], ['package.mimes' => 'File tema harus .zip.', 'package.max' => 'Zip tema maksimal 30 MB.']);
        $this->confirmPassword($request);

        try {
            $theme = $themes->installZip($request->file('package')->getRealPath());
        } catch (RuntimeException $e) {
            return back()->withErrors(['package' => $e->getMessage()]);
        }

        return back()->with('ok', "Tema {$theme->name} {$theme->version} terpasang.".($themes->active()->slug === $theme->slug ? '' : ' Klik Aktifkan untuk memakainya.'));
    }

    public function destroy(ThemeManager $themes, string $slug): RedirectResponse
    {
        try {
            $themes->delete($slug);
        } catch (RuntimeException $e) {
            return back()->withErrors(['theme' => $e->getMessage()]);
        }

        return back()->with('ok', 'Tema dihapus.');
    }
}
