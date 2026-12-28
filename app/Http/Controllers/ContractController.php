<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreContractRequest;
use App\Models\Contract;
use App\Models\Contractor;
use App\Services\ContractPrintResolver;
use App\Services\DocumentStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class ContractController extends Controller
{
    public function __construct(
        private readonly DocumentStorageService $documentStorage,
        private readonly ContractPrintResolver $contractPrintResolver,
    ) {}

    public function options(Request $request): JsonResponse
    {
        abort_unless(Schema::hasTable('contracts'), 404);

        $data = $request->validate([
            'contractor_id' => ['required', 'integer'],
            'party' => ['required', Rule::in([Contract::PARTY_CUSTOMER, Contract::PARTY_CARRIER])],
            'own_company_id' => ['required', 'integer'],
        ]);

        $contracts = Contract::query()
            ->where('contractor_id', (int) $data['contractor_id'])
            ->where('party', $data['party'])
            ->where('own_company_id', (int) $data['own_company_id'])
            ->whereNull('parent_id')
            ->orderByDesc('is_default')
            ->orderByDesc('contract_date')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Contract $contract): array => $this->serializeOption($contract))
            ->values();

        $suggested = $this->contractPrintResolver->autoSelect(
            (int) $data['contractor_id'],
            $data['party'],
            (int) $data['own_company_id'],
        );

        return response()->json([
            'contracts' => $contracts,
            'suggested_id' => $suggested?->id,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeOption(Contract $contract): array
    {
        [$number, $date] = $this->contractPrintResolver->printablePair($contract);

        return [
            'id' => $contract->id,
            'number' => $number,
            'date' => $date,
            'status' => $contract->status,
            'is_default' => (bool) $contract->is_default,
            'label' => trim(($number ?: 'без номера').($date ? ' от '.$date : '').($contract->is_default ? ' · по умолчанию' : '')),
        ];
    }

    public function store(StoreContractRequest $request, Contractor $contractor): RedirectResponse
    {
        $this->persist($request, $contractor, null);

        return back();
    }

    public function update(StoreContractRequest $request, Contractor $contractor, Contract $contract): RedirectResponse
    {
        abort_unless((int) $contract->contractor_id === (int) $contractor->id, 404);
        $this->persist($request, $contractor, $contract);

        return back();
    }

    public function destroy(Contractor $contractor, Contract $contract): RedirectResponse
    {
        abort_unless((int) $contract->contractor_id === (int) $contractor->id, 404);
        $contract->delete();

        return back();
    }

    public function preview(Contractor $contractor, Contract $contract): Response
    {
        abort_unless((int) $contract->contractor_id === (int) $contractor->id, 404);
        abort_if(blank($contract->file_path), 404);

        $driver = $contract->storage_driver ?: DocumentStorageService::DRIVER_LOCAL;
        $contents = $this->documentStorage->get((string) $contract->file_path, $driver);
        $mime = (string) ($contract->mime_type ?: 'application/octet-stream');

        return response($contents, 200, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, max-age=60',
            'Content-Disposition' => 'inline; filename="'.addslashes((string) ($contract->original_name ?: 'contract')).'"',
        ]);
    }

    private function persist(StoreContractRequest $request, Contractor $contractor, ?Contract $contract): void
    {
        abort_unless(Schema::hasTable('contracts'), 404);

        $data = $request->validated();
        $ownCompany = Contractor::query()->findOrFail((int) $data['own_company_id']);
        abort_unless((bool) $ownCompany->is_own_company, 422);

        $parentId = isset($data['parent_id']) ? (int) $data['parent_id'] : null;
        if ($parentId) {
            $parent = Contract::query()->findOrFail($parentId);
            abort_unless((int) $parent->contractor_id === (int) $contractor->id && $parent->parent_id === null, 422);
        }

        $attributes = [
            'contractor_id' => $contractor->id,
            'own_company_id' => $ownCompany->id,
            'party' => $data['party'],
            'kind' => $data['kind'],
            'number' => $this->blankToNull($data['number'] ?? null),
            'contract_date' => $data['contract_date'] ?? null,
            'numbering' => $data['numbering'],
            'our_number' => $this->blankToNull($data['our_number'] ?? null),
            'our_date' => $data['our_date'] ?? null,
            'status' => $data['status'],
            'valid_from' => $data['valid_from'] ?? null,
            'valid_to' => $data['valid_to'] ?? null,
            'is_default' => (bool) ($data['is_default'] ?? false) && $parentId === null,
            'parent_id' => $parentId,
            'amendment_number' => $this->blankToNull($data['amendment_number'] ?? null),
            'amendment_date' => $data['amendment_date'] ?? null,
            'updated_by' => $request->user()?->id,
        ];

        if ($contract === null) {
            $attributes['created_by'] = $request->user()?->id;
            $contract = Contract::query()->create($attributes);
        } else {
            $newNumber = $attributes['number'];
            if ((string) ($contract->number ?? '') !== (string) ($newNumber ?? '')) {
                $attributes['previous_number'] = $contract->number;
                $attributes['number_changed_at'] = now();
            }
            $contract->fill($attributes);
            $contract->save();
        }

        if ($contract->is_default) {
            Contract::query()
                ->where('contractor_id', $contractor->id)
                ->where('party', $contract->party)
                ->where('own_company_id', $contract->own_company_id)
                ->whereNull('parent_id')
                ->where('id', '!=', $contract->id)
                ->update(['is_default' => false]);
        }

        $file = $request->file('file');
        if ($file !== null) {
            $stored = $this->documentStorage->storeContractorUpload($file, (int) $contractor->id);
            $contract->forceFill([
                'file_path' => $stored['file_path'],
                'original_name' => $stored['original_name'],
                'mime_type' => $stored['mime_type'],
                'file_size' => $stored['file_size'],
                'storage_driver' => $stored['storage_driver'],
            ])->save();
        }
    }

    private function blankToNull(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }
}
