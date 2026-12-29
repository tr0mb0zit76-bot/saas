<?php

namespace App\Services\Integrations\Vtb;

use App\Models\IntegrationVtbGateway;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Support\Str;

final class VtbGatewayRegistry
{
    public function issueToken(): string
    {
        return 'vtb_'.Str::random(48);
    }

    public function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public function upsert(Tenant $tenant, string $connectorId, string $plaintextToken): IntegrationVtbGateway
    {
        return IntegrationVtbGateway::query()->updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'connector_id' => $connectorId,
            ],
            [
                'token_hash' => $this->hashToken($plaintextToken),
            ],
        );
    }

    public function findByToken(string $plaintextToken): ?IntegrationVtbGateway
    {
        $hash = $this->hashToken($plaintextToken);

        // Lookup happens before TenantContext is known — bypass scope for token hash only.
        return TenantContext::runWithoutScope(
            fn (): ?IntegrationVtbGateway => IntegrationVtbGateway::query()
                ->where('token_hash', $hash)
                ->first(),
        );
    }

    public function touch(IntegrationVtbGateway $gateway): void
    {
        $gateway->forceFill(['last_seen_at' => now()])->save();
    }

    public function forget(Tenant $tenant, string $connectorId): void
    {
        IntegrationVtbGateway::query()
            ->where('tenant_id', $tenant->id)
            ->where('connector_id', $connectorId)
            ->delete();
    }
}
