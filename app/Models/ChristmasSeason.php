<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChristmasSeason extends Model
{
    protected $fillable = [
        'enabled',
        'title',
        'subtitle',
        'menu_label',
        'home_limit',
        'category_ids',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'home_limit' => 'integer',
            'category_ids' => 'array',
        ];
    }

    public static function current(): self
    {
        return static::query()->firstOrCreate(
            ['id' => 1],
            [
                'enabled' => false,
                'title' => 'Christmas Special',
                'menu_label' => 'Christmas Special',
                'home_limit' => 12,
                'category_ids' => [],
            ]
        );
    }

    /** @return int[] */
    public function selectedCategoryIds(): array
    {
        return array_values(array_unique(array_map('intval', $this->category_ids ?? [])));
    }

    /**
     * Slugs of the selected active categories plus all their active descendants,
     * so choosing a parent category also includes products in its sub-categories.
     *
     * @return string[]
     */
    public function categorySlugsWithDescendants(): array
    {
        $selected = $this->selectedCategoryIds();
        if ($selected === []) {
            return [];
        }

        $activeSelected = Category::query()->active()->whereIn('id', $selected)->pluck('id')->all();

        return Category::query()
            ->whereIn('id', Category::idsWithDescendants($activeSelected))
            ->pluck('slug')
            ->unique()
            ->values()
            ->all();
    }
}
