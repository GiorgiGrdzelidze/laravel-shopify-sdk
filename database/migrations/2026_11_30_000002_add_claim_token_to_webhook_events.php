<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $table = config('shopify.tables.webhook_events', 'shopify_webhook_events');

        if (Schema::hasColumn($table, 'claim_token')) {
            return;
        }

        Schema::table($table, function (Blueprint $table) {
            $table->string('claim_token', 36)->nullable()->after('status');
        });
    }

    public function down(): void
    {
        $table = config('shopify.tables.webhook_events', 'shopify_webhook_events');

        if (! Schema::hasColumn($table, 'claim_token')) {
            return;
        }

        Schema::table($table, function (Blueprint $table) {
            $table->dropColumn('claim_token');
        });
    }
};
