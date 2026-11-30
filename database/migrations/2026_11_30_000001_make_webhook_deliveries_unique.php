<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $table = config('shopify.tables.webhook_events', 'shopify_webhook_events');

        if (Schema::hasIndex($table, 'shopify_webhook_events_delivery_unique')) {
            return;
        }

        // Rows an earlier version stored twice for one delivery are kept. The
        // first stays the delivery; the others get their own row id added and
        // are closed, so no retry runs the delivery a second time. When any
        // of them was processed, the delivery counts as processed.
        $repeated = DB::table($table)
            ->select('store_id', 'topic', 'webhook_id', DB::raw('MIN(id) as first_id'))
            ->whereNotNull('webhook_id')
            ->groupBy('store_id', 'topic', 'webhook_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($repeated as $delivery) {
            $copies = DB::table($table)
                ->where('store_id', $delivery->store_id)
                ->where('topic', $delivery->topic)
                ->where('webhook_id', $delivery->webhook_id)
                ->where('id', '!=', $delivery->first_id)
                ->get(['id', 'status']);

            $processed = $copies->firstWhere('status', 'processed');

            if ($processed !== null) {
                DB::table($table)
                    ->where('id', $delivery->first_id)
                    ->where('status', '!=', 'processed')
                    ->update(['status' => 'processed', 'error' => "Processed as event {$processed->id}"]);
            }

            foreach ($copies as $copy) {
                $values = ['webhook_id' => $delivery->webhook_id.'#'.$copy->id];

                if ($copy->status !== 'processed') {
                    $values += ['status' => 'processed', 'error' => "Duplicate of event {$delivery->first_id}"];
                }

                DB::table($table)->where('id', $copy->id)->update($values);
            }
        }

        Schema::table($table, function (Blueprint $table) {
            $table->unique(['store_id', 'topic', 'webhook_id'], 'shopify_webhook_events_delivery_unique');
        });
    }

    public function down(): void
    {
        Schema::table(config('shopify.tables.webhook_events', 'shopify_webhook_events'), function (Blueprint $table) {
            $table->dropUnique('shopify_webhook_events_delivery_unique');
        });
    }
};
