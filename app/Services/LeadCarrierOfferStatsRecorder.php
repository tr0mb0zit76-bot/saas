<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Lead;
use App\Models\LeadCarrierOfferEvent;
use App\Support\LeadPerformerPayloadNormalizer;
use Illuminate\Support\Facades\Schema;

final class LeadCarrierOfferStatsRecorder
{
    public function recordFromLead(Lead $lead, string $event = 'saved'): void
    {
        if (! Schema::hasTable('lead_carrier_offer_events')) {
            return;
        }

        $performers = LeadPerformerPayloadNormalizer::normalizeList(
            is_array($lead->performers) ? $lead->performers : null,
        );

        $fingerprint = $this->corridorFingerprint($lead);

        foreach ($performers as $performer) {
            $offers = is_array($performer['offers'] ?? null) ? $performer['offers'] : [];
            foreach ($offers as $offer) {
                if (! is_array($offer)) {
                    continue;
                }

                LeadCarrierOfferEvent::query()->create([
                    'tenant_id' => $lead->tenant_id,
                    'lead_id' => $lead->id,
                    'stage' => $performer['stage'] ?? null,
                    'offer_id' => $offer['id'] ?? null,
                    'contractor_id' => $offer['contractor_id'] ?? null,
                    'amount' => $offer['amount'] ?? null,
                    'currency' => $offer['currency'] ?? null,
                    'exchange_rate' => $offer['exchange_rate'] ?? null,
                    'selected' => (bool) ($offer['selected'] ?? false),
                    'source' => $offer['source'] ?? null,
                    'corridor_fingerprint' => $fingerprint,
                    'event' => $event,
                ]);
            }
        }
    }

    private function corridorFingerprint(Lead $lead): string
    {
        $loading = mb_strtolower(trim((string) ($lead->loading_location ?? '')));
        $unloading = mb_strtolower(trim((string) ($lead->unloading_location ?? '')));

        return substr(hash('sha256', $loading.'|'.$unloading), 0, 32);
    }
}
