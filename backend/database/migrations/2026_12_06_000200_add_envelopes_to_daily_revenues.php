<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Remise d'enveloppes : une enveloppe par jour travaillé, remises en fin de semaine.
 * Une recette couvre la période [period_start, date] ; date = dernier jour (rattachement au mois).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('daily_revenues', function (Blueprint $table) {
            $table->date('period_start')->nullable()->after('date');
            $table->unsignedSmallInteger('envelopes')->default(1)->after('remitted_amount');
        });
    }

    public function down(): void
    {
        Schema::table('daily_revenues', fn (Blueprint $table) => $table->dropColumn(['period_start', 'envelopes']));
    }
};
