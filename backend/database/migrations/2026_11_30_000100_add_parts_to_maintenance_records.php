<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Analyse des réparations : système concerné (mécanique, électrique…), pièce achetée et quantité.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('maintenance_records', function (Blueprint $table) {
            // mechanical, electrical, bodywork, tires, other
            $table->string('system', 20)->default('mechanical')->after('type');
            $table->string('part_name', 120)->nullable()->after('description');
            $table->unsignedSmallInteger('quantity')->default(1)->after('part_name');
            $table->index(['vehicle_id', 'part_name']);
        });
    }

    public function down(): void
    {
        Schema::table('maintenance_records', function (Blueprint $table) {
            $table->dropIndex(['vehicle_id', 'part_name']);
            $table->dropColumn(['system', 'part_name', 'quantity']);
        });
    }
};
