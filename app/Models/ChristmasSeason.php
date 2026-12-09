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

        $all = Category::query()->active()->get(['id', 'parent_id', 'slug']);
        $childrenOf = $all->groupBy('parent_id');
        $byId = $all->keyBy('id');

        $slugs = [];
        $queue = $selected;
        $seen = [];
        while ($queue !== []) {
            $id = array_shift($queue);
            if (isset($seen[$id]) || ! $byId->has($id)) {
                continue;
            }
            $seen[$id] = true;
            $slugs[] = $byId[$id]->slug;
            foreach ($childrenOf->get($id, collect()) as $child) {
                $queue[] = $child->id;
            }
        }

        return array_values(array_unique($slugs));
    }
}
