<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->boolean('pos_tax_enabled')->default(false)->after('tax_rate');
            $table->decimal('pos_gst_rate', 5, 2)->default(0.00)->after('pos_tax_enabled');
            $table->decimal('pos_sgst_rate', 5, 2)->default(0.00)->after('pos_gst_rate');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['pos_tax_enabled', 'pos_gst_rate', 'pos_sgst_rate']);
        });
    }
};
