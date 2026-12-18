<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->index('slugs'); // route-model binding on every detail page
            $table->index('order'); // default listing order
        });

        Schema::table('attributes', function (Blueprint $table) {
            $table->index(['product_id', 'status', 'size']); // one-variant-per-size lookup
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['slugs']);
            $table->dropIndex(['order']);
        });

        Schema::table('attributes', function (Blueprint $table) {
            $table->dropIndex(['product_id', 'status', 'size']);
        });
    }
};
