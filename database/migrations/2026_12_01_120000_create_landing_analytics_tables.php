<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('landing_analytics_requests', function (Blueprint $table) {
            $table->id();
            $table->string('request_uuid', 36)->unique();
            $table->string('landing_path', 300)->default('/');
            $table->string('source_category', 64)->index();
            $table->string('utm_source', 100)->nullable();
            $table->string('utm_medium', 100)->nullable();
            $table->string('utm_campaign', 100)->nullable()->index();
            $table->string('utm_content', 100)->nullable();
            $table->string('utm_term', 100)->nullable();
            $table->boolean('has_fbclid')->default(false);
            $table->string('referrer_host', 150)->nullable();
            $table->string('device', 32)->default('Unknown');
            $table->string('browser', 64)->default('Unknown');
            $table->string('classification', 32)->default('unclassified')->index();
            $table->timestamp('requested_at')->index();
        });

        Schema::create('landing_analytics_visitors', function (Blueprint $table) {
            $table->id();
            $table->string('browser_id', 64)->unique();
            $table->string('storage_mode', 16)->default('local');
            $table->string('first_source_category', 64)->default('Direct or unknown');
            $table->string('first_utm_source', 100)->nullable();
            $table->string('first_utm_medium', 100)->nullable();
            $table->string('first_utm_campaign', 100)->nullable();
            $table->string('first_utm_content', 100)->nullable();
            $table->string('first_referrer_host', 150)->nullable();
            $table->string('first_device', 32)->default('Unknown');
            $table->string('first_browser', 64)->default('Unknown');
            $table->timestamp('first_seen_at')->index();
            $table->timestamp('last_seen_at')->index();
        });

        Schema::create('landing_analytics_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('visitor_id')->constrained('landing_analytics_visitors')->cascadeOnDelete();
            $table->foreignId('request_id')->nullable()->constrained('landing_analytics_requests')->nullOnDelete();
            $table->string('source_category', 64)->index();
            $table->string('utm_source', 100)->nullable();
            $table->string('utm_medium', 100)->nullable();
            $table->string('utm_campaign', 100)->nullable()->index();
            $table->string('utm_content', 100)->nullable();
            $table->string('utm_term', 100)->nullable();
            $table->boolean('has_fbclid')->default(false);
            $table->string('referrer_host', 150)->nullable();
            $table->string('device', 32)->default('Unknown');
            $table->string('browser', 64)->default('Unknown');
            $table->string('classification', 32)->default('unclassified')->index();
            $table->boolean('loaded')->default(false);
            $table->boolean('visible')->default(false);
            $table->boolean('interacted')->default(false);
            $table->unsignedInteger('active_ms')->default(0);
            $table->unsignedTinyInteger('max_scroll_depth')->default(0);
            $table->boolean('get_started_clicked')->default(false);
            $table->string('first_cta_source', 64)->nullable();
            $table->boolean('wizard_opened')->default(false);
            $table->unsignedTinyInteger('wizard_step_reached')->default(0);
            $table->boolean('step1_completed')->default(false);
            $table->boolean('step2_completed')->default(false);
            $table->unsignedSmallInteger('fields_focused_count')->default(0);
            $table->unsignedSmallInteger('fields_filled_count')->default(0);
            $table->boolean('submission_attempted')->default(false);
            $table->boolean('converted')->default(false);
            $table->foreignId('converted_tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->timestamp('started_at')->index();
            $table->timestamp('last_seen_at')->index();
        });

        Schema::create('landing_analytics_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')->constrained('landing_analytics_sessions')->cascadeOnDelete();
            $table->string('event_id', 64)->unique();
            $table->string('kind', 48)->index();
            $table->string('target', 100)->nullable();
            $table->string('field_name', 64)->nullable()->index();
            $table->unsignedTinyInteger('step')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->unsignedTinyInteger('depth')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('occurred_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('landing_analytics_events');
        Schema::dropIfExists('landing_analytics_sessions');
        Schema::dropIfExists('landing_analytics_visitors');
        Schema::dropIfExists('landing_analytics_requests');
    }
};
