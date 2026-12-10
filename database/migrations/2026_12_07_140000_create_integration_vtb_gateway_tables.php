<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_vtb_gateways', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('connector_id');
            $table->string('token_hash', 64)->unique();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'connector_id']);
            $table->index(['tenant_id', 'last_seen_at']);
        });

        Schema::create('integration_gateway_jobs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('connector_id');
            $table->string('type', 64);
            $table->json('payload')->nullable();
            $table->string('status', 32)->default('pending');
            $table->string('lease_token', 64)->nullable();
            $table->timestamp('leased_at')->nullable();
            $table->json('result')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'connector_id', 'status']);
            $table->index(['status', 'leased_at']);
        });

        Schema::create('integration_sync_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('connector_id');
            $table->string('adapter_key', 64);
            $table->string('status', 32)->default('queued');
            $table->string('triggered_by', 64)->nullable();
            $table->unsignedInteger('lines_created')->default(0);
            $table->unsignedInteger('lines_skipped')->default(0);
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'connector_id', 'created_at']);
            $table->index(['tenant_id', 'adapter_key', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_sync_runs');
        Schema::dropIfExists('integration_gateway_jobs');
        Schema::dropIfExists('integration_vtb_gateways');
    }
};
