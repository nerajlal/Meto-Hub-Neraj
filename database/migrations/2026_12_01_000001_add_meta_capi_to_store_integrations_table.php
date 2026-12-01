<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_integrations', function (Blueprint $table) {
            $table->text('meta_capi_token')->nullable()->after('meta_pixel_id');
            $table->string('meta_test_event_code', 64)->nullable()->after('meta_capi_token');
        });
    }

    public function down(): void
    {
        Schema::table('store_integrations', function (Blueprint $table) {
            $table->dropColumn(['meta_capi_token', 'meta_test_event_code']);
        });
    }
};
