<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who opened an order, in Meta's terms (App\Support\MetaAds): the buyer's _fbp and _fbc cookies, IP, user agent and the
 * page, kept as JSON. The purchase is told to Meta when the order is approved, later and often from the team's browser,
 * and has to land on the buyer who came from the ad.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('as_orders') && ! Schema::hasColumn('as_orders', 'metaClient')) {
            Schema::table('as_orders', function (Blueprint $table) {
                $table->text('metaClient')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('as_orders', 'metaClient')) {
            Schema::table('as_orders', function (Blueprint $table) {
                $table->dropColumn('metaClient');
            });
        }
    }
};
