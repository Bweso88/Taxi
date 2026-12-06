<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Alertes masquées par chaque utilisateur (les alertes elles-mêmes sont calculées, jamais stockées). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alert_dismissals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('alert_key', 64);
            $table->timestamp('dismissed_at');
            $table->unique(['user_id', 'alert_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_dismissals');
    }
};
