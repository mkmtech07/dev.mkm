<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            if (! Schema::hasColumn('menu_items', 'status')) {
                $table->boolean('status')->default(true)->after('sort_order');
            }

            if (! Schema::hasColumn('menu_items', 'show_in_header')) {
                $table->boolean('show_in_header')->default(true)->after('status');
            }

            if (! Schema::hasColumn('menu_items', 'show_in_footer')) {
                $table->boolean('show_in_footer')->default(false)->after('show_in_header');
            }
        });

        if (
            Schema::hasColumn('menu_items', 'show_in_header')
            && Schema::hasColumn('menu_items', 'show_in_footer')
            && Schema::hasTable('menus')
        ) {
            DB::table('menu_items')
                ->join('menus', 'menu_items.menu_id', '=', 'menus.id')
                ->where('menus.location', 'header')
                ->update(['menu_items.show_in_header' => true]);

            DB::table('menu_items')
                ->join('menus', 'menu_items.menu_id', '=', 'menus.id')
                ->where('menus.location', 'footer')
                ->update(['menu_items.show_in_footer' => true]);
        }
    }

    public function down(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            if (Schema::hasColumn('menu_items', 'show_in_footer')) {
                $table->dropColumn('show_in_footer');
            }

            if (Schema::hasColumn('menu_items', 'show_in_header')) {
                $table->dropColumn('show_in_header');
            }
        });
    }
};
