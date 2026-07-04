<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('redirects', function (Blueprint $table): void {
            $table->id();
            $table->string('source_path')->unique();
            $table->string('target_url', 500);
            $table->unsignedSmallInteger('status_code')->default(301)->index();
            $table->string('type', 100)->nullable()->default('manual')->index();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedBigInteger('hits_count')->default(0);
            $table->timestamp('last_hit_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('broken_links', function (Blueprint $table): void {
            $table->id();
            $table->string('path');
            $table->text('full_url')->nullable();
            $table->text('referrer')->nullable();
            $table->text('user_agent')->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->unsignedBigInteger('hits_count')->default(1);
            $table->enum('status', ['open', 'ignored', 'fixed'])->default('open')->index();
            $table->timestamp('last_seen_at')->nullable()->index();
            $table->foreignId('fixed_redirect_id')->nullable()->constrained('redirects')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index('path');
            $table->index(['status', 'last_seen_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('broken_links');
        Schema::dropIfExists('redirects');
    }
};
