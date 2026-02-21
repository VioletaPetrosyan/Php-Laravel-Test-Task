<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('risk_holds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')->constrained()->onDelete('cascade');
            $table->foreignId('wallet_id')->constrained()->onDelete('cascade');
            $table->decimal('amount', 36, 18);
            $table->string('reason');
            $table->string('risk_level', 20);
            $table->boolean('is_released')->default(false);
            $table->timestamp('hold_until')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->string('released_by')->nullable();
            $table->timestamps();

            $table->index(['wallet_id', 'is_released']);
            $table->index(['hold_until', 'is_released']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_holds');
    }
};
