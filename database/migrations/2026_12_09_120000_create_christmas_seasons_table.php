<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('christmas_seasons', function (Blueprint $table) {
            $table->id();
            $table->boolean('enabled')->default(false);
            $table->string('title')->default('Christmas Special');
            $table->string('subtitle')->nullable();
            $table->string('menu_label', 40)->default('Christmas Special');
            $table->unsignedSmallInteger('home_limit')->default(12);
            $table->json('category_ids')->nullable();
            $table->timestamps();
        });

        DB::table('christmas_seasons')->insert([
            'id' => 1,
            'enabled' => false,
            'title' => 'Christmas Special',
            'subtitle' => 'Festive gifts, decor and custom prints — made to order for the season.',
            'menu_label' => 'Christmas Special',
            'home_limit' => 12,
            'category_ids' => json_encode([]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('christmas_seasons');
    }
};
