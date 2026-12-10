<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\ChristmasSeason;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ChristmasSeasonController extends Controller
{
    public function index(): View
    {
        $categories = Category::query()
            ->withCount('listedProducts as products_count')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'parent_id', 'name', 'slug', 'is_active']);

        return view('admin.christmas-season.index', [
            'season' => ChristmasSeason::current(),
            'parents' => $categories->whereNull('parent_id')->values(),
            'childrenOf' => $categories->whereNotNull('parent_id')->groupBy('parent_id'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => 'required|string|max:120',
            'subtitle' => 'nullable|string|max:255',
            'menu_label' => 'required|string|max:40',
            'home_limit' => 'required|integer|min:4|max:40',
            'category_ids' => 'nullable|array',
            'category_ids.*' => 'integer|exists:categories,id',
        ]);

        $season = ChristmasSeason::current();
        $season->enabled = $request->boolean('enabled');
        $season->title = $data['title'];
        $season->subtitle = $data['subtitle'] ?? null;
        $season->menu_label = $data['menu_label'];
        $season->home_limit = (int) $data['home_limit'];
        $season->category_ids = array_values(array_unique(array_map('intval', $data['category_ids'] ?? [])));
        $season->save();

        return back()->with('success', 'Christmas season settings saved.');
    }
}
