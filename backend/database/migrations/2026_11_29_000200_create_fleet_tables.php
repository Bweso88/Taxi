<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Flotte : véhicules, chauffeurs, historique des affectations et des immobilisations.
 * Les montants sont des entiers en FCFA (le franc CFA n'a pas de subdivision utilisée).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->string('plate_number', 20)->unique();
            $table->string('brand', 60);
            $table->string('model', 60);
            $table->string('color', 40)->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('vin', 40)->nullable()->unique();
            $table->date('acquired_on')->nullable();
            $table->unsignedBigInteger('purchase_price')->nullable();
            $table->string('fuel_type', 20);
            $table->unsignedInteger('mileage')->default(0);
            $table->string('status', 20)->default('active')->index();
            $table->string('photo_path')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('drivers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('first_name', 80);
            $table->string('last_name', 80);
            $table->string('phone', 30);
            $table->string('address')->nullable();
            $table->string('id_number', 40)->nullable();
            $table->string('license_number', 40)->nullable();
            $table->date('license_expires_on')->nullable();
            $table->date('hired_on')->nullable();
            // Taux propre au chauffeur ; null = taux par défaut (paramètres).
            $table->decimal('commission_rate', 5, 2)->nullable();
            $table->string('payment_method', 30)->nullable();
            $table->string('payment_account', 60)->nullable();
            $table->string('status', 20)->default('active')->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('vehicle_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->restrictOnDelete();
            $table->foreignId('driver_id')->constrained()->restrictOnDelete();
            $table->date('starts_on');
            // null = affectation en cours
            $table->date('ends_on')->nullable();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->index(['vehicle_id', 'ends_on']);
            $table->index(['driver_id', 'ends_on']);
        });

        Schema::create('vehicle_downtimes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('reason');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['vehicle_id', 'starts_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_downtimes');
        Schema::dropIfExists('vehicle_assignments');
        Schema::dropIfExists('drivers');
        Schema::dropIfExists('vehicles');
    }
};
