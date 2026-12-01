<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('name');
            $table->string('phone_number', 24);
            $table->string('voice', 64)->default('alloy');
            $table->json('languages');
            $table->string('direction', 16)->default('outbound'); // inbound | outbound
            $table->string('call_type', 16)->default('sip'); // sip | web
            $table->string('status', 20)->default('active'); // active | inactive
            $table->json('call_transfer_settings')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status']);
            $table->index('direction');
            $table->index('call_type');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agents');
    }
};
