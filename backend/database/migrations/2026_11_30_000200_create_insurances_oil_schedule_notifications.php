<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Assurances des véhicules, vidange mensuelle à jour fixe et notifications de rappel.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            // Jour du mois de la vidange (1 à 28) ; null = pas de calendrier.
            $table->unsignedTinyInteger('oil_change_day')->nullable()->after('mileage');
            // Date de mise en place du calendrier : aucune vidange antérieure n'est considérée en retard.
            $table->date('oil_schedule_since')->nullable()->after('oil_change_day');
        });

        Schema::create('vehicle_insurances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->restrictOnDelete();
            $table->string('insurer', 120);
            $table->string('policy_number', 60)->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedBigInteger('amount')->nullable();
            // Le coût de la prime est enregistré une seule fois, comme dépense liée.
            $table->foreignId('expense_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['vehicle_id', 'ends_on']);
        });

        Schema::create('app_notifications', function (Blueprint $table) {
            $table->id();
            // insurance_expiry, insurance_expired, oil_change_due, oil_change_overdue
            $table->string('type', 40);
            $table->string('severity', 20);
            $table->string('title');
            $table->string('body')->nullable();
            $table->foreignId('vehicle_id')->nullable()->constrained()->cascadeOnDelete();
            $table->date('due_on')->nullable();
            // Clé d'unicité : un même rappel n'est jamais envoyé deux fois.
            $table->string('key', 120)->unique();
            $table->timestamps();
        });

        Schema::create('app_notification_reads', function (Blueprint $table) {
            $table->foreignId('app_notification_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('read_at');
            $table->primary(['app_notification_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_notification_reads');
        Schema::dropIfExists('app_notifications');
        Schema::dropIfExists('vehicle_insurances');
        Schema::table('vehicles', fn (Blueprint $table) => $table->dropColumn(['oil_change_day', 'oil_schedule_since']));
    }
};
