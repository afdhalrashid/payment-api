<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('order_number')->unique();
            $table->enum('status', ['PENDING', 'CONFIRMED', 'FULFILLED', 'CANCELLED'])->default('PENDING');
            $table->unsignedBigInteger('total_amount'); // Minor units
            $table->string('currency', 3)->default('MYR');
            $table->timestamps();
            
            $table->index('user_id');
            $table->index('order_number');
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
