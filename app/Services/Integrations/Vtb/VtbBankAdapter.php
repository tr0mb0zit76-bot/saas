<?php

namespace App\Services\Integrations\Vtb;

use App\Models\IntegrationSyncRun;
use App\Models\IntegrationVtbGateway;
use App\Models\Tenant;
use App\Services\Saas\TenantConnectorService;
use InvalidArgumentException;

final class VtbBankAdapter
{
    public function __construct(
        private readonly TenantConnectorService $connectors,
        private readonly VtbGatewayRegistry $gateways,
        private readonly VtbGatewayJobService $jobs,
        private readonly VtbStatementIngestService $ingest,
    ) {}

    /**
     * @return array{status: string, message: string, gateway_last_seen_at: ?string}
     */
    public function health(Tenant $tenant, string $connectorId): array
    {
        $safe = $this->requireConnector($tenant, $connectorId);
        $secrets = $this->connectors->decryptedSecrets($tenant, $connectorId);
        $endpoints = is_array($safe['endpoints'] ?? null) ? $safe['endpoints'] : [];

        $custId = trim((string) ($endpoints['cust_id'] ?? $secrets['cust_id'] ?? ''));
        $login = trim((string) ($secrets['login'] ?? $secrets['username'] ?? ''));
        $password = trim((string) ($secrets['password'] ?? ''));
        $hasGatewayToken = filled($secrets['gateway_token'] ?? null);

        if ($custId === '' || $login === '' || $password === '' || ! $hasGatewayToken) {
            return [
                'status' => 'config_incomplete',
                'message' => 'Нужны CustId, логин/пароль ДБО и токен шлюза.',
                'gateway_last_seen_at' => null,
            ];
        }

        $gateway = IntegrationVtbGateway::query()
            ->where('tenant_id', $tenant->id)
            ->where('connector_id', $connectorId)
            ->first();

        $lastSeen = $gateway?->last_seen_at;
        if ($lastSeen === null || $lastSeen->lt(now()->subMinutes(15))) {
            return [
                'status' => 'gateway_offline',
                'message' => 'Конфиг полный, но шлюз не на связи (нет poll за 15 мин). Запустите агент на ПК с КриптоПро.',
                'gateway_last_seen_at' => $lastSeen?->toIso8601String(),
            ];
        }

        return [
            'status' => 'config_ok',
            'message' => 'Шлюз на связи. Можно синхронизировать выписку.',
            'gateway_last_seen_at' => $lastSeen->toIso8601String(),
        ];
    }

    /**
     * @param  array{date_from?: string, date_to?: string, account?: string, bic?: string}  $options
     */
    public function enqueueStatementSync(
        Tenant $tenant,
        string $connectorId,
        string $triggeredBy = 'manual',
        array $options = [],
    ): IntegrationSyncRun {
        $this->requireConnector($tenant, $connectorId);

        $run = IntegrationSyncRun::query()->create([
            'tenant_id' => $tenant->id,
            'connector_id' => $connectorId,
            'adapter_key' => 'vtb_bank',
            'status' => IntegrationSyncRun::STATUS_WAITING_GATEWAY,
            'triggered_by' => $triggeredBy,
            'meta' => $options,
        ]);

        $this->jobs->enqueueFetchStatement($tenant, $connectorId, [
            'date_from' => $options['date_from'] ?? now()->subDay()->toDateString(),
            'date_to' => $options['date_to'] ?? now()->toDateString(),
            'account' => $options['account'] ?? null,
            'bic' => $options['bic'] ?? null,
            'sync_run_id' => $run->id,
        ]);

        return $run;
    }

    public function enqueueAuthPing(Tenant $tenant, string $connectorId): IntegrationSyncRun
    {
        $this->requireConnector($tenant, $connectorId);

        $run = IntegrationSyncRun::query()->create([
            'tenant_id' => $tenant->id,
            'connector_id' => $connectorId,
            'adapter_key' => 'vtb_bank',
            'status' => IntegrationSyncRun::STATUS_WAITING_GATEWAY,
            'triggered_by' => 'test',
            'meta' => ['kind' => 'auth_ping'],
        ]);

        $this->jobs->enqueueAuthPing($tenant, $connectorId, $run->id);

        return $run;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{import_id: int|null, lines_created: int, lines_skipped: int, account_number: string}
     */
    public function applyIngest(Tenant $tenant, string $connectorId, array $payload): array
    {
        $this->requireConnector($tenant, $connectorId);

        $lines = is_array($payload['lines'] ?? null) ? $payload['lines'] : [];
        $account = isset($payload['account']) ? (string) $payload['account'] : null;
        $result = $this->ingest->ingest($tenant, $lines, $account);

        $syncRunId = data_get($payload, 'sync_run_id');
        if (is_numeric($syncRunId)) {
            IntegrationSyncRun::query()
                ->whereKey((int) $syncRunId)
                ->where('tenant_id', $tenant->id)
                ->update([
                    'status' => IntegrationSyncRun::STATUS_SUCCEEDED,
                    'lines_created' => $result['lines_created'],
                    'lines_skipped' => $result['lines_skipped'],
                    'finished_at' => now(),
                    'meta' => array_merge(
                        (array) (IntegrationSyncRun::query()->whereKey((int) $syncRunId)->value('meta') ?? []),
                        ['account_number' => $result['account_number'], 'import_id' => $result['import_id']],
                    ),
                ]);
        }

        return $result;
    }

    public function markSyncFailed(Tenant $tenant, ?int $syncRunId, string $error): void
    {
        if ($syncRunId === null) {
            return;
        }

        IntegrationSyncRun::query()
            ->whereKey($syncRunId)
            ->where('tenant_id', $tenant->id)
            ->update([
                'status' => IntegrationSyncRun::STATUS_FAILED,
                'error' => $error,
                'finished_at' => now(),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function requireConnector(Tenant $tenant, string $connectorId): array
    {
        $safe = collect($this->connectors->listSafe($tenant))
            ->first(fn (array $row): bool => $row['id'] === $connectorId && $row['adapter_key'] === 'vtb_bank');

        if (! is_array($safe) || ! ($safe['enabled'] ?? false)) {
            throw new InvalidArgumentException('VTB connector missing or disabled.');
        }

        if (! $tenant->featureEnabled('integrations')) {
            throw new InvalidArgumentException('feature:integrations is off.');
        }

        return $safe;
    }
}
