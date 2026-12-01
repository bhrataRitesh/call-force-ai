<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('email')->index();
            $table->string('status', 20)->default('active')->index();
            $table->decimal('wallet_balance', 12, 4)->default(0);
            $table->boolean('has_sms')->default(false);
            $table->boolean('has_call_transfer')->default(false);
            $table->boolean('has_caller_memory')->default(false);
            $table->unsignedInteger('max_concurrent_calls')->default(5);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organizations');
    }
};
