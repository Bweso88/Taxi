<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Suivi technique. Le coût d'une intervention est enregistré une seule fois, sous forme
 * de dépense liée (expense_id) : il n'est jamais additionné une seconde fois.
 * Les alertes sont calculées à partir des échéances (date / kilométrage).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenance_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->restrictOnDelete();
            // oil_change, repair, part_replacement, tires, battery, technical_inspection, other
            $table->string('type', 30);
            $table->date('performed_on');
            $table->unsignedInteger('mileage')->nullable();
            $table->string('description');
            $table->string('garage', 120)->nullable();
            $table->foreignId('expense_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->date('next_due_on')->nullable();
            $table->unsignedInteger('next_due_mileage')->nullable();
            // Une échéance est « traitée » quand une intervention plus récente du même type existe.
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['vehicle_id', 'type', 'performed_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_records');
    }
};
