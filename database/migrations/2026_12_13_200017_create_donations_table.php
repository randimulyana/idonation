<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('donations', function (Blueprint $table) {
            $table->id();
            $table->string('order_id', 50)->nullable()->unique()->after('id');
            $table->string('donor_name', 100);
            $table->string('donor_email', 150);
            $table->string('donation_type', 50);
            $table->unsignedBigInteger('amount');
            $table->string('note')->nullable();
            $table->string('status', 20)->default('pending');
            $table->string('snap_token')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('donations');
    }
};
