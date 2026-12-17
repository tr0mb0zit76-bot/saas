<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('leads')) {
            if (Schema::hasColumn('leads', 'carrier_payment_form') && Schema::hasColumn('leads', 'performers')) {
                $this->migrateCarrierPaymentFormIntoOffers();
            }

            Schema::table('leads', function (Blueprint $table): void {
                if (Schema::hasColumn('leads', 'precalculation')) {
                    $table->dropColumn('precalculation');
                }
                if (Schema::hasColumn('leads', 'carrier_payment_form')) {
                    $table->dropColumn('carrier_payment_form');
                }
                if (! Schema::hasColumn('leads', 'customer_payment_schedule')) {
                    $table->json('customer_payment_schedule')->nullable()->after('customer_payment_form');
                }
                if (! Schema::hasColumn('leads', 'commercial_quote')) {
                    $table->json('commercial_quote')->nullable()->after('expected_margin');
                }
            });
        }

        if (! Schema::hasTable('lead_carrier_offer_events')) {
            Schema::create('lead_carrier_offer_events', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('lead_id')->nullable()->index();
                $table->string('stage', 50)->nullable();
                $table->string('offer_id', 64)->nullable();
                $table->unsignedBigInteger('contractor_id')->nullable()->index();
                $table->decimal('amount', 14, 2)->nullable();
                $table->string('currency', 8)->nullable();
                $table->decimal('exchange_rate', 14, 6)->nullable();
                $table->boolean('selected')->default(false);
                $table->string('source', 32)->nullable();
                $table->string('corridor_fingerprint', 191)->nullable()->index();
                $table->string('event', 32)->default('saved');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_carrier_offer_events');

        if (! Schema::hasTable('leads')) {
            return;
        }

        Schema::table('leads', function (Blueprint $table): void {
            if (Schema::hasColumn('leads', 'commercial_quote')) {
                $table->dropColumn('commercial_quote');
            }
            if (Schema::hasColumn('leads', 'customer_payment_schedule')) {
                $table->dropColumn('customer_payment_schedule');
            }
            if (! Schema::hasColumn('leads', 'carrier_payment_form')) {
                $table->string('carrier_payment_form', 50)->nullable()->after('customer_payment_form');
            }
            if (! Schema::hasColumn('leads', 'precalculation')) {
                $table->json('precalculation')->nullable();
            }
        });
    }

    private function migrateCarrierPaymentFormIntoOffers(): void
    {
        DB::table('leads')
            ->select(['id', 'performers', 'carrier_payment_form'])
            ->orderBy('id')
            ->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    $headerForm = trim((string) ($row->carrier_payment_form ?? ''));
                    $performers = json_decode((string) ($row->performers ?? 'null'), true);
                    if (! is_array($performers) || $performers === []) {
                        continue;
                    }

                    $changed = false;
                    foreach ($performers as $index => $performer) {
                        if (! is_array($performer)) {
                            continue;
                        }

                        $offers = is_array($performer['offers'] ?? null) ? $performer['offers'] : [];
                        if ($offers === [] && (
                            ($performer['estimated_cost'] ?? null) !== null
                            || ($performer['contractor_id'] ?? null) !== null
                        )) {
                            $offers = [[
                                'id' => 'lo_'.Str::lower(Str::ulid()->toBase32()),
                                'contractor_id' => $performer['contractor_id'] ?? null,
                                'contractor_name' => $performer['contractor_name'] ?? null,
                                'amount' => $performer['estimated_cost'] ?? null,
                                'currency' => $performer['currency'] ?? 'RUB',
                                'exchange_rate' => 1,
                                'payment_form' => $performer['payment_form'] ?? ($headerForm !== '' ? $headerForm : null),
                                'payment_schedule' => [],
                                'selected' => true,
                                'note' => null,
                                'source' => 'migrated',
                            ]];
                            $performers[$index]['offers'] = $offers;
                            $changed = true;
                        } elseif ($headerForm !== '') {
                            foreach ($offers as $offerIndex => $offer) {
                                if (! is_array($offer)) {
                                    continue;
                                }
                                if (($offer['selected'] ?? false) && empty($offer['payment_form'])) {
                                    $offers[$offerIndex]['payment_form'] = $headerForm;
                                    $changed = true;
                                }
                            }
                            $performers[$index]['offers'] = $offers;
                        }
                    }

                    if ($changed) {
                        DB::table('leads')->where('id', $row->id)->update([
                            'performers' => json_encode($performers, JSON_UNESCAPED_UNICODE),
                        ]);
                    }
                }
            });
    }
};
