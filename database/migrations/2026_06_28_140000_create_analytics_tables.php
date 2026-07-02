<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visitor_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->string('session_id', 120)->nullable()->index();
            $table->string('visitor_hash', 64)->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->string('browser', 100)->nullable()->index();
            $table->string('os', 100)->nullable()->index();
            $table->string('device', 50)->nullable()->index();
            $table->string('country', 100)->nullable();
            $table->string('city', 100)->nullable();
            $table->text('referrer')->nullable();
            $table->text('landing_page')->nullable();
            $table->text('last_page')->nullable();
            $table->timestamp('started_at')->nullable()->index();
            $table->timestamp('last_activity_at')->nullable()->index();
            $table->unsignedInteger('page_views')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tenant_id', 'started_at']);
            $table->index(['tenant_id', 'last_activity_at']);
        });

        Schema::create('page_views', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->foreignId('visitor_session_id')->nullable()->constrained('visitor_sessions')->nullOnDelete();
            $table->string('session_id', 120)->nullable()->index();
            $table->string('visitor_hash', 64)->nullable()->index();
            $table->text('url')->nullable();
            $table->string('path', 500)->nullable()->index();
            $table->string('page_title')->nullable();
            $table->text('referrer')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->string('browser', 100)->nullable()->index();
            $table->string('os', 100)->nullable()->index();
            $table->string('device', 50)->nullable()->index();
            $table->timestamp('viewed_at')->nullable()->index();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tenant_id', 'viewed_at']);
            $table->index(['visitor_session_id', 'viewed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('page_views');
        Schema::dropIfExists('visitor_sessions');
    }
};
