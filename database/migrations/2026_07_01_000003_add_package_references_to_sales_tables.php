<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('proposal_items') && ! Schema::hasColumn('proposal_items', 'package_id')) {
            Schema::table('proposal_items', function (Blueprint $table): void {
                $table->foreignId('package_id')->nullable()->after('proposal_id')->constrained('service_packages')->nullOnDelete();
            });
        }

        if (Schema::hasTable('leads') && ! Schema::hasColumn('leads', 'package_id')) {
            Schema::table('leads', function (Blueprint $table): void {
                $table->foreignId('package_id')->nullable()->after('service_id')->constrained('service_packages')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('leads') && Schema::hasColumn('leads', 'package_id')) {
            Schema::table('leads', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('package_id');
            });
        }

        if (Schema::hasTable('proposal_items') && Schema::hasColumn('proposal_items', 'package_id')) {
            Schema::table('proposal_items', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('package_id');
            });
        }
    }
};
