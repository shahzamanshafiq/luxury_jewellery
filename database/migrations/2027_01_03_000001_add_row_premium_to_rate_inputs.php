<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A hidden premium (per cent) for each raw rate row: 24K, 22K, 21K, 18K, Rawa gold and Tezabi silver. Never shown to customers. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('rate_inputs', 'premium_percent')) {
            Schema::table('rate_inputs', function (Blueprint $table) {
                $table->decimal('premium_percent', 10, 4)->default(0)->after('raw_per_tola');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('rate_inputs', 'premium_percent')) {
            Schema::table('rate_inputs', fn (Blueprint $table) => $table->dropColumn('premium_percent'));
        }
    }
};