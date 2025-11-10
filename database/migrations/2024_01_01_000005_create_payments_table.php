<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->onDelete('cascade');
            $table->string('payment_number')->unique();
            $table->enum('status', ['AUTHORIZED', 'CAPTURED', 'VOIDED', 'REFUNDED', 'FAILED'])->default('AUTHORIZED');
            $table->unsignedBigInteger('amount'); // Minor units
            $table->string('currency', 3)->default('MYR');
            $table->string('idempotency_key')->unique();
            $table->timestamp('authorized_at')->nullable();
            $table->timestamp('captured_at')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            
            $table->index('order_id');
            $table->index('payment_number');
            $table->index('idempotency_key');
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
