<?php

/**
 * Lab-only stubs so showcase Playwright shots do not 503 on missing legacy tables.
 *
 *   php scripts/ensure-lab-shot-tables.php
 */
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

if (! Schema::hasTable('cities')) {
    Schema::create('cities', function (Blueprint $table): void {
        $table->id();
        $table->string('name')->index();
        $table->string('normalized_name')->nullable()->index();
        $table->string('kladr_id')->nullable()->index();
        $table->timestamps();
    });
    echo "created cities\n";
} else {
    echo "cities ok\n";
}

if (! Schema::hasTable('addresses')) {
    Schema::create('addresses', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('city_id')->nullable()->index();
        $table->string('address_line', 500)->nullable();
        $table->string('normalized_address', 500)->nullable();
        $table->string('kladr_id')->nullable()->index();
        $table->decimal('latitude', 10, 8)->nullable();
        $table->decimal('longitude', 11, 8)->nullable();
        $table->timestamps();
    });
    echo "created addresses\n";
} else {
    echo "addresses ok\n";
}

if (! Schema::hasTable('salary_coefficients')) {
    Schema::create('salary_coefficients', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('manager_id')->nullable()->index();
        $table->integer('base_salary')->default(0);
        $table->integer('bonus_percent')->default(0);
        $table->date('effective_from')->nullable();
        $table->date('effective_to')->nullable();
        $table->boolean('is_active')->default(true);
        $table->timestamps();
    });
    echo "created salary_coefficients\n";
} else {
    echo "salary_coefficients ok\n";
}

if (! Schema::hasTable('cargo_leg')) {
    Schema::create('cargo_leg', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('cargo_id')->index();
        $table->unsignedBigInteger('order_leg_id')->index();
        $table->timestamps();
        $table->unique(['cargo_id', 'order_leg_id']);
    });
    echo "created cargo_leg\n";
} else {
    echo "cargo_leg ok\n";
}

if (! Schema::hasTable('cargos')) {
    Schema::create('cargos', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('tenant_id')->nullable()->index();
        $table->unsignedBigInteger('order_id')->nullable()->index();
        $table->string('title')->nullable();
        $table->text('description')->nullable();
        $table->string('name')->nullable();
        $table->decimal('weight', 12, 3)->nullable();
        $table->decimal('volume', 12, 3)->nullable();
        $table->timestamps();
    });
    echo "created cargos\n";
} else {
    echo "cargos ok\n";
}

if (! Schema::hasTable('leg_contractor_assignments')) {
    Schema::create('leg_contractor_assignments', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('tenant_id')->nullable()->index();
        $table->unsignedBigInteger('order_leg_id')->index();
        $table->unsignedBigInteger('contractor_id')->nullable()->index();
        $table->unsignedInteger('carrier_slot')->default(1);
        $table->timestamps();
    });
    echo "created leg_contractor_assignments\n";
} else {
    echo "leg_contractor_assignments ok\n";
}

if (Schema::hasTable('budget_opex_articles') && ! Schema::hasColumn('budget_opex_articles', 'amount_basis')) {
    Schema::table('budget_opex_articles', function (Blueprint $table): void {
        $table->string('amount_basis', 16)->default('total')->after('cost_type');
    });
    echo "added budget_opex_articles.amount_basis\n";
} else {
    echo "budget amount_basis ok\n";
}

echo "ensure-lab-shot-tables done\n";
