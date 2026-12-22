<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Models\GameCategory;
use App\Models\MembershipLevel;
use App\Models\PriceRule;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PriceRuleController extends Controller
{
    public function index(): View
    {
        $rules = PriceRule::with('membershipLevel')->orderByRaw("CASE scope WHEN 'global' THEN 0 WHEN 'category' THEN 1 WHEN 'game' THEN 2 ELSE 3 END")->orderBy('id')->get();

        $names = [
            PriceRule::SCOPE_CATEGORY => GameCategory::pluck('name', 'id'),
            PriceRule::SCOPE_GAME => Game::pluck('name', 'id'),
            PriceRule::SCOPE_PRODUCT => Product::whereIn('id', $rules->where('scope', 'product')->pluck('scope_id'))->pluck('name', 'id'),
        ];

        return view('admin.pricing.index', [
            'rules' => $rules,
            'names' => $names,
            'categories' => $names[PriceRule::SCOPE_CATEGORY],
            'games' => Game::orderBy('name')->pluck('name', 'id'),
            'levels' => MembershipLevel::orderBy('rank')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'scope' => ['required', Rule::in(['global', 'category', 'game', 'product'])],
            'category_id' => ['required_if:scope,category', 'nullable', 'exists:game_categories,id'],
            'game_id' => ['required_if:scope,game', 'nullable', 'exists:games,id'],
            'product_sku' => ['required_if:scope,product', 'nullable', 'exists:products,sku'],
            'membership_level_id' => ['nullable', 'exists:membership_levels,id'],
            'type' => ['required', Rule::in(['percent', 'flat', 'fixed'])],
            'value' => ['required', 'numeric', 'min:0'],
            'min_profit' => ['nullable', 'numeric', 'min:0'],
        ]);

        $scopeId = match ($data['scope']) {
            'category' => $data['category_id'],
            'game' => $data['game_id'],
            'product' => Product::where('sku', $data['product_sku'])->value('id'),
            default => null,
        };

        if ($data['type'] === 'fixed' && $data['scope'] !== 'product') {
            return back()->withInput()->withErrors(['type' => 'Harga tetap hanya untuk aturan per produk.']);
        }

        // One rule per scope target + level: replace instead of stacking duplicates.
        PriceRule::updateOrCreate(
            ['scope' => $data['scope'], 'scope_id' => $scopeId, 'membership_level_id' => $data['membership_level_id'] ?? null],
            ['type' => $data['type'], 'value' => $data['value'], 'min_profit' => $data['min_profit'] ?? null, 'is_active' => true],
        );

        return back()->with('ok', 'Aturan harga disimpan.');
    }

    public function destroy(PriceRule $rule): RedirectResponse
    {
        $rule->delete();

        return back()->with('ok', 'Aturan dihapus.');
    }
}
