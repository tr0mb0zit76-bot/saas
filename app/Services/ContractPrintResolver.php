<?php

namespace App\Services;

use App\Models\Contract;
use App\Models\Order;
use App\Support\OrderPrintFormContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

class ContractPrintResolver
{
    /**
     * @return array{
     *     customer_contract: array<string, string|null>,
     *     carrier_contract: array<string, string|null>,
     *     contract: array<string, string|null>
     * }
     */
    public function snapshotBlocks(Order $order, ?OrderPrintFormContext $context, ?string $templateParty = null): array
    {
        $customer = $this->valuesFor(
            $this->resolveCustomerContract($order),
        );
        $carrier = $this->valuesFor(
            $this->resolveCarrierContract($order, $context),
        );

        $party = $context?->printParty;
        if (! in_array($party, ['customer', 'carrier'], true)) {
            $party = in_array($templateParty, ['customer', 'carrier'], true) ? $templateParty : 'customer';
        }

        return [
            'customer_contract' => $customer,
            'carrier_contract' => $carrier,
            'contract' => $party === 'carrier' ? $carrier : $customer,
        ];
    }

    public function resolveCustomerContract(Order $order): ?Contract
    {
        if (! Schema::hasTable('contracts')) {
            return null;
        }

        $selectedId = Schema::hasColumn('orders', 'customer_contract_id')
            ? (int) ($order->customer_contract_id ?? 0)
            : 0;

        if ($selectedId > 0) {
            $selected = Contract::query()->find($selectedId);
            if ($this->matches($selected, (int) $order->customer_id, Contract::PARTY_CUSTOMER, (int) ($order->own_company_id ?? 0))) {
                return $selected;
            }
        }

        return $this->autoSelect(
            (int) $order->customer_id,
            Contract::PARTY_CUSTOMER,
            (int) ($order->own_company_id ?? 0),
        );
    }

    public function resolveCarrierContract(Order $order, ?OrderPrintFormContext $context): ?Contract
    {
        if (! Schema::hasTable('contracts')) {
            return null;
        }

        $carrierId = $context?->carrierContractorId ?: (int) ($order->carrier_id ?? 0);
        $slot = $context?->carrierSlot;
        $selectedId = $this->selectedCarrierContractId($order, $carrierId, $slot);

        if ($selectedId > 0) {
            $selected = Contract::query()->find($selectedId);
            if ($this->matches($selected, $carrierId, Contract::PARTY_CARRIER, (int) ($order->own_company_id ?? 0))) {
                return $selected;
            }
        }

        return $this->autoSelect($carrierId, Contract::PARTY_CARRIER, (int) ($order->own_company_id ?? 0));
    }

    public function autoSelect(int $contractorId, string $party, int $ownCompanyId): ?Contract
    {
        if ($contractorId <= 0 || $ownCompanyId <= 0 || ! Schema::hasTable('contracts')) {
            return null;
        }

        $active = Contract::query()
            ->where('contractor_id', $contractorId)
            ->where('party', $party)
            ->where('own_company_id', $ownCompanyId)
            ->whereNull('parent_id')
            ->where('status', Contract::STATUS_ACTIVE)
            ->get()
            ->filter(fn (Contract $contract): bool => $this->isCurrentlyValid($contract))
            ->values();

        $defaults = $active->where('is_default', true)->values();
        if ($defaults->count() === 1) {
            return $defaults->first();
        }

        if ($active->count() === 1) {
            return $active->first();
        }

        return null;
    }

    /**
     * @return array<string, string|null>
     */
    public function valuesFor(?Contract $contract): array
    {
        $empty = [
            'number' => null,
            'date' => null,
            'basis' => null,
            'amendment_number' => null,
            'amendment_date' => null,
        ];

        if (! $contract instanceof Contract) {
            return $empty;
        }

        $root = $contract;
        $amendment = null;
        if ($contract->isAmendment()) {
            $root = $contract->parent ?? Contract::query()->find($contract->parent_id);
            $amendment = $contract;
        } else {
            $amendment = $this->latestActiveAmendment($contract);
        }

        if (! $root instanceof Contract) {
            return $empty;
        }

        [$number, $date] = $this->printablePair($root);

        return [
            'number' => $number,
            'date' => $date,
            'basis' => $this->basisText($number, $date),
            'amendment_number' => $amendment?->amendment_number ?: $amendment?->number,
            'amendment_date' => $this->formatDate($amendment?->amendment_date ?? $amendment?->contract_date),
        ];
    }

    public function basisText(?string $number, ?string $date): ?string
    {
        $number = trim((string) $number);
        if ($number === '') {
            return null;
        }

        $date = trim((string) $date);
        if ($date === '') {
            return 'Договор № '.$number;
        }

        return 'Договор № '.$number.' от '.$date;
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    public function printablePair(Contract $contract): array
    {
        if ($contract->numbering === Contract::NUMBERING_COUNTERPARTY) {
            return [$this->blankToNull($contract->number), $this->formatDate($contract->contract_date)];
        }

        $number = $this->blankToNull($contract->our_number) ?? $this->blankToNull($contract->number);
        $date = $this->formatDate($contract->our_date) ?? $this->formatDate($contract->contract_date);

        return [$number, $date];
    }

    private function selectedCarrierContractId(Order $order, int $carrierId, ?int $slot): int
    {
        $performers = $this->performerRows($order);
        foreach ($performers as $performer) {
            if (! is_array($performer)) {
                continue;
            }

            if (($performer['carrier_mode'] ?? '') === 'split' && is_array($performer['split_carriers'] ?? null)) {
                foreach ($performer['split_carriers'] as $split) {
                    if (! is_array($split)) {
                        continue;
                    }
                    $splitSlot = (int) ($split['slot'] ?? 0);
                    $splitCarrier = (int) ($split['contractor_id'] ?? 0);
                    if ($carrierId > 0 && $splitCarrier !== $carrierId) {
                        continue;
                    }
                    if ($slot !== null && $slot > 0 && $splitSlot !== $slot) {
                        continue;
                    }
                    $id = (int) ($split['carrier_contract_id'] ?? 0);
                    if ($id > 0) {
                        return $id;
                    }
                }

                continue;
            }

            if ($carrierId > 0 && (int) ($performer['contractor_id'] ?? 0) !== $carrierId) {
                continue;
            }

            $id = (int) ($performer['carrier_contract_id'] ?? 0);
            if ($id > 0) {
                return $id;
            }
        }

        if (Schema::hasColumn('orders', 'carrier_contract_id')) {
            return (int) ($order->carrier_contract_id ?? 0);
        }

        return 0;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function performerRows(Order $order): array
    {
        if (is_array($order->performers) && $order->performers !== []) {
            return array_values(array_filter($order->performers, 'is_array'));
        }

        if (! Schema::hasTable('order_legs')) {
            return [];
        }

        $order->loadMissing('legs');

        return $order->legs
            ->map(fn ($leg): mixed => data_get($leg->metadata, 'performer'))
            ->filter(fn (mixed $performer): bool => is_array($performer))
            ->values()
            ->all();
    }

    private function matches(?Contract $contract, int $contractorId, string $party, int $ownCompanyId): bool
    {
        if (! $contract instanceof Contract || $contractorId <= 0) {
            return false;
        }

        if ((int) $contract->contractor_id !== $contractorId || $contract->party !== $party) {
            return false;
        }

        return $ownCompanyId <= 0 || (int) $contract->own_company_id === $ownCompanyId;
    }

    private function isCurrentlyValid(Contract $contract): bool
    {
        $today = Carbon::today();
        if ($contract->valid_from !== null && $contract->valid_from->gt($today)) {
            return false;
        }
        if ($contract->valid_to !== null && $contract->valid_to->lt($today)) {
            return false;
        }

        return true;
    }

    private function latestActiveAmendment(Contract $contract): ?Contract
    {
        return Contract::query()
            ->where('parent_id', $contract->id)
            ->where('status', Contract::STATUS_ACTIVE)
            ->orderByDesc('amendment_date')
            ->orderByDesc('id')
            ->first();
    }

    private function formatDate(mixed $value): ?string
    {
        if ($value instanceof Carbon) {
            return $value->format('d.m.Y');
        }

        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Carbon::parse((string) $value)->format('d.m.Y');
        } catch (\Throwable) {
            return null;
        }
    }

    private function blankToNull(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }
}
