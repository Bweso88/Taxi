<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dettes de l'entreprise envers ses créanciers (prêt pour acheter ou réparer un taxi…),
 * avec leur plan de remboursement (échéances) et les remboursements effectués.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_debts', function (Blueprint $table) {
            $table->id();
            $table->string('creditor', 120);
            $table->string('creditor_phone', 30)->nullable();
            $table->string('purpose');
            $table->foreignId('vehicle_id')->nullable()->constrained()->nullOnDelete();
            // Montant emprunté et total à rembourser (intérêts et frais compris).
            $table->unsignedBigInteger('principal');
            $table->unsignedBigInteger('total_to_repay');
            $table->date('started_on');
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('debt_installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_debt_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->date('due_on');
            $table->unsignedBigInteger('amount');
            $table->timestamps();

            $table->index(['business_debt_id', 'due_on']);
        });

        Schema::create('debt_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_debt_id')->constrained()->restrictOnDelete();
            $table->date('paid_on')->index();
            $table->unsignedBigInteger('amount');
            $table->string('method', 30);
            $table->string('reference', 80)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('debt_payments');
        Schema::dropIfExists('debt_installments');
        Schema::dropIfExists('business_debts');
    }
};
