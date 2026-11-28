<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('is_platform_admin')->default(false);
        });

        // A single persistent row serializes administrator changes on databases
        // supporting row locks, including the check for the last administrator.
        Schema::create('platform_admin_lock', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
        });
        DB::table('platform_admin_lock')->insert(['id' => 1]);
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_admin_lock');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('is_platform_admin');
        });
    }
};
