<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Opérations financières : recettes, dépenses, compte des chauffeurs (avances, prêts,
 * remboursements, retenues), rémunérations mensuelles, paiements et clôtures.
 *
 * Aucune opération validée n'est supprimée : elle est annulée (cancelled_at + motif).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_revenues', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->foreignId('vehicle_id')->constrained()->restrictOnDelete();
            $table->foreignId('driver_id')->constrained()->restrictOnDelete();
            // Recette brute générée par le chauffeur dans la journée.
            $table->unsignedBigInteger('amount');
            // Montant effectivement remis au propriétaire (≤ amount).
            $table->unsignedBigInteger('remitted_amount')->default(0);
            // Taux de commission du chauffeur au moment de la saisie (historisé).
            $table->decimal('commission_rate', 5, 2);
            $table->unsignedInteger('start_mileage')->nullable();
            $table->unsignedInteger('end_mileage')->nullable();
            $table->text('comment')->nullable();
            // declared (saisie chauffeur, à valider) ou validated
            $table->string('status', 20)->default('validated');
            // Reste non remis transféré en dette du chauffeur lors de la paie.
            $table->timestamp('shortfall_transferred_at')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('validated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('validated_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();

            $table->index(['date', 'vehicle_id']);
            $table->index(['driver_id', 'date']);
        });

        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            // fuel, maintenance, repair, daily, administrative, general
            $table->string('group', 20)->index();
            $table->string('name', 80);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['group', 'name']);
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->date('date')->index();
            // null = dépense générale non affectée à un véhicule
            $table->foreignId('vehicle_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('expense_category_id')->constrained()->restrictOnDelete();
            $table->string('label');
            $table->unsignedBigInteger('amount');
            $table->decimal('liters', 8, 2)->nullable();
            $table->unsignedInteger('unit_price')->nullable();
            $table->string('supplier', 120)->nullable();
            $table->string('receipt_path')->nullable();
            $table->text('comment')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();

            $table->index(['vehicle_id', 'date']);
        });

        Schema::create('driver_payrolls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('driver_id')->constrained()->restrictOnDelete();
            // Premier jour du mois concerné.
            $table->date('period')->index();
            $table->unsignedBigInteger('gross_revenue');
            $table->unsignedBigInteger('commission_amount');
            $table->unsignedBigInteger('deductions_amount');
            $table->unsignedBigInteger('net_amount');
            $table->unsignedBigInteger('paid_amount')->default(0);
            // Dette restante après la retenue, reportée sur le mois suivant.
            $table->unsignedBigInteger('carried_debt')->default(0);
            // validated, partially_paid, paid
            $table->string('status', 20)->default('validated');
            $table->json('details')->nullable();
            $table->foreignId('validated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('validated_at')->nullable();
            $table->timestamps();

            $table->unique(['driver_id', 'period']);
        });

        Schema::create('driver_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('driver_id')->constrained()->restrictOnDelete();
            $table->date('date');
            // advance, loan, shortfall, exceptional_deduction (débits : le chauffeur doit)
            // repayment, payroll_deduction (crédits : diminuent la dette)
            $table->string('type', 30);
            $table->unsignedBigInteger('amount');
            $table->string('reason')->nullable();
            $table->date('due_on')->nullable();
            // requested (demande du chauffeur), approved, rejected
            $table->string('status', 20)->default('approved');
            $table->foreignId('daily_revenue_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('driver_payroll_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('authorized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('authorized_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();

            $table->index(['driver_id', 'date']);
            $table->index(['type', 'status']);
        });

        Schema::create('driver_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('driver_payroll_id')->constrained()->restrictOnDelete();
            $table->foreignId('driver_id')->constrained()->restrictOnDelete();
            $table->date('paid_on');
            $table->unsignedBigInteger('amount');
            // cash, mtn_momo, airtel_money, bank_transfer
            $table->string('method', 30);
            $table->string('reference', 80)->nullable();
            $table->string('receipt_number', 30)->unique();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();

            $table->index(['driver_id', 'paid_on']);
        });

        Schema::create('monthly_closures', function (Blueprint $table) {
            $table->id();
            $table->date('period')->unique();
            $table->json('summary');
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monthly_closures');
        Schema::dropIfExists('driver_payments');
        Schema::dropIfExists('driver_transactions');
        Schema::dropIfExists('driver_payrolls');
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('expense_categories');
        Schema::dropIfExists('daily_revenues');
    }
};
