<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lets a product appear in more than one category. products.category_id stays the
 * product's main category (breadcrumb, SEO, feeds); this table holds every category
 * the product is listed in, the main one included.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('category_product', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['category_id', 'product_id']);
        });

        $now = now();
        DB::table('products')
            ->whereNotNull('category_id')
            ->whereIn('category_id', DB::table('categories')->select('id'))
            ->orderBy('id')
            ->select(['id', 'category_id'])
            ->chunk(500, function ($rows) use ($now) {
                DB::table('category_product')->insertOrIgnore(
                    $rows->map(fn ($r) => [
                        'category_id' => $r->category_id,
                        'product_id' => $r->id,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ])->all()
                );
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('category_product');
    }
};
