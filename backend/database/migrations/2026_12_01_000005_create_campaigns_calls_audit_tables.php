<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('agent_id')->constrained('agents')->cascadeOnDelete();
            $table->string('name');
            $table->string('outbound_number', 24);
            $table->string('status', 24)->default('draft'); // draft | running | paused | completed | stopped
            $table->unsignedInteger('total_contacts')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status']);
            $table->index(['agent_id', 'status']);
            $table->index('created_at');
        });

        Schema::create('campaign_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained('campaigns')->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('phone', 24);
            $table->string('name')->nullable();
            $table->text('context')->nullable();
            $table->json('custom_fields')->nullable();
            $table->string('status', 24)->default('pending'); // pending | dialing | in_progress | ended | declined | unanswered | failed | cancelled
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->timestamp('last_attempted_at')->nullable();
            $table->timestamps();

            $table->index(['campaign_id', 'status']);
            $table->index(['organization_id', 'phone', 'status']);
        });

        Schema::create('call_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('agent_id')->constrained('agents')->cascadeOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained('campaigns')->nullOnDelete();
            $table->string('direction', 16)->default('outbound');
            $table->string('call_type', 16)->default('sip');
            $table->string('from_number', 24)->nullable();
            $table->string('to_number', 24)->nullable();
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->decimal('cost', 10, 4)->default(0);
            $table->decimal('revenue', 10, 4)->default(0);
            $table->string('status', 24)->default('ended');
            $table->timestamps();

            $table->index(['organization_id', 'created_at']);
            $table->index(['agent_id', 'created_at']);
            $table->index('created_at');
            $table->index('status');
            $table->index('direction');
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 64);
            $table->string('auditable_type', 128)->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['auditable_type', 'auditable_id']);
            $table->index('admin_id');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('call_transactions');
        Schema::dropIfExists('campaign_contacts');
        Schema::dropIfExists('campaigns');
    }
};
