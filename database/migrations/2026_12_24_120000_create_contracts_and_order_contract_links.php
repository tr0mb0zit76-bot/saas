<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('contracts')) {
            Schema::create('contracts', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('tenant_id')->nullable()->constrained('tenants')->cascadeOnDelete();
                $table->foreignId('contractor_id')->constrained('contractors')->cascadeOnDelete();
                $table->foreignId('own_company_id')->constrained('contractors')->cascadeOnDelete();
                $table->string('party', 16);
                $table->string('kind', 16)->default('framework');
                $table->string('number', 120)->nullable();
                $table->date('contract_date')->nullable();
                $table->string('numbering', 16)->default('ours');
                $table->string('our_number', 120)->nullable();
                $table->date('our_date')->nullable();
                $table->string('status', 16)->default('active');
                $table->date('valid_from')->nullable();
                $table->date('valid_to')->nullable();
                $table->boolean('is_default')->default(false);
                $table->foreignId('parent_id')->nullable()->constrained('contracts')->nullOnDelete();
                $table->string('amendment_number', 120)->nullable();
                $table->date('amendment_date')->nullable();
                $table->string('previous_number', 120)->nullable();
                $table->timestamp('number_changed_at')->nullable();
                $table->string('file_path')->nullable();
                $table->string('original_name')->nullable();
                $table->string('mime_type')->nullable();
                $table->unsignedBigInteger('file_size')->nullable();
                $table->string('storage_driver', 32)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['tenant_id', 'contractor_id', 'party']);
                $table->index(['tenant_id', 'own_company_id']);
            });
        }

        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table): void {
                if (! Schema::hasColumn('orders', 'customer_contract_id')) {
                    $table->foreignId('customer_contract_id')->nullable()->after('customer_id')->constrained('contracts')->nullOnDelete();
                }
                if (! Schema::hasColumn('orders', 'carrier_contract_id')) {
                    $table->foreignId('carrier_contract_id')->nullable()->after('carrier_id')->constrained('contracts')->nullOnDelete();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table): void {
                if (Schema::hasColumn('orders', 'customer_contract_id')) {
                    $table->dropConstrainedForeignId('customer_contract_id');
                }
                if (Schema::hasColumn('orders', 'carrier_contract_id')) {
                    $table->dropConstrainedForeignId('carrier_contract_id');
                }
            });
        }

        Schema::dropIfExists('contracts');
    }
};
