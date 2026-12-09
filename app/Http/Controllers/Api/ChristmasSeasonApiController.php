<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChristmasSeason;
use Illuminate\Http\JsonResponse;

class ChristmasSeasonApiController extends Controller
{
    /**
     * GET /api/christmas-season
     * Storefront reads this to show the home frame, the menu item and /christmas-special.
     * The season counts as live only when it is enabled and has at least one category.
     */
    public function show(): JsonResponse
    {
        $season = ChristmasSeason::current();
        $slugs = $season->categorySlugsWithDescendants();

        return response()
            ->json([
                'enabled' => (bool) $season->enabled && $slugs !== [],
                'title' => $season->title,
                'subtitle' => $season->subtitle,
                'menu_label' => $season->menu_label,
                'home_limit' => (int) $season->home_limit,
                'category_slugs' => $slugs,
            ])
            ->header('Cache-Control', 'no-store');
    }
}
