<?php

namespace App\Services\Integrations\Vtb;

use App\Models\IntegrationGatewayJob;
use App\Models\IntegrationSyncRun;
use App\Models\IntegrationVtbGateway;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class VtbGatewayJobService
{
    public function enqueueAuthPing(Tenant $tenant, string $connectorId, ?int $syncRunId = null): IntegrationGatewayJob
    {
        return $this->enqueue($tenant, $connectorId, IntegrationGatewayJob::TYPE_AUTH_PING, [
            'sync_run_id' => $syncRunId,
        ]);
    }

    /**
     * @param  array{date_from?: string, date_to?: string, account?: string, bic?: string, sync_run_id?: int|null}  $payload
     */
    public function enqueueFetchStatement(Tenant $tenant, string $connectorId, array $payload = []): IntegrationGatewayJob
    {
        return $this->enqueue($tenant, $connectorId, IntegrationGatewayJob::TYPE_FETCH_STATEMENT, $payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function enqueue(Tenant $tenant, string $connectorId, string $type, array $payload = []): IntegrationGatewayJob
    {
        return IntegrationGatewayJob::query()->create([
            'tenant_id' => $tenant->id,
            'connector_id' => $connectorId,
            'type' => $type,
            'payload' => $payload,
            'status' => IntegrationGatewayJob::STATUS_PENDING,
        ]);
    }

    /**
     * @return array{job: ?array<string, mixed>, credentials: array<string, mixed>}
     */
    public function poll(IntegrationVtbGateway $gateway, Tenant $tenant, array $credentials): array
    {
        $job = DB::transaction(function () use ($gateway, $tenant): ?IntegrationGatewayJob {
            $this->reclaimExpiredLeases($tenant, (string) $gateway->connector_id);

            /** @var IntegrationGatewayJob|null $pending */
            $pending = IntegrationGatewayJob::query()
                ->where('tenant_id', $tenant->id)
                ->where('connector_id', $gateway->connector_id)
                ->where('status', IntegrationGatewayJob::STATUS_PENDING)
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if ($pending === null) {
                return null;
            }

            $pending->forceFill([
                'status' => IntegrationGatewayJob::STATUS_LEASED,
                'lease_token' => Str::random(40),
                'leased_at' => now(),
            ])->save();

            return $pending->fresh();
        });

        if ($job === null) {
            return [
                'job' => null,
                'credentials' => $this->safeCredentials($credentials),
            ];
        }

        $syncRunId = data_get($job->payload, 'sync_run_id');
        if (is_numeric($syncRunId)) {
            IntegrationSyncRun::query()
                ->whereKey((int) $syncRunId)
                ->where('tenant_id', $tenant->id)
                ->where('status', IntegrationSyncRun::STATUS_WAITING_GATEWAY)
                ->update([
                    'status' => IntegrationSyncRun::STATUS_RUNNING,
                    'started_at' => now(),
                ]);
        }

        return [
            'job' => [
                'id' => $job->id,
                'type' => $job->type,
                'lease_token' => $job->lease_token,
                'payload' => $job->payload ?? [],
            ],
            'credentials' => $this->safeCredentials($credentials),
        ];
    }

    /**
     * @param  array<string, mixed>  $result
     */
    public function complete(
        Tenant $tenant,
        int $jobId,
        string $leaseToken,
        string $status,
        array $result = [],
        ?string $error = null,
    ): IntegrationGatewayJob {
        $job = IntegrationGatewayJob::query()
            ->where('tenant_id', $tenant->id)
            ->whereKey($jobId)
            ->first();

        if ($job === null) {
            throw new InvalidArgumentException('Job not found.');
        }

        if ($job->status !== IntegrationGatewayJob::STATUS_LEASED
            || ! hash_equals((string) $job->lease_token, $leaseToken)) {
            throw new InvalidArgumentException('Invalid lease for gateway job.');
        }

        if (! in_array($status, [IntegrationGatewayJob::STATUS_DONE, IntegrationGatewayJob::STATUS_FAILED], true)) {
            throw new InvalidArgumentException('Invalid completion status.');
        }

        $job->forceFill([
            'status' => $status,
            'result' => $result,
            'error' => $error,
            'lease_token' => null,
        ])->save();

        return $job->fresh() ?? $job;
    }

    private function reclaimExpiredLeases(Tenant $tenant, string $connectorId): void
    {
        IntegrationGatewayJob::query()
            ->where('tenant_id', $tenant->id)
            ->where('connector_id', $connectorId)
            ->where('status', IntegrationGatewayJob::STATUS_LEASED)
            ->where('leased_at', '<', now()->subMinutes(10))
            ->update([
                'status' => IntegrationGatewayJob::STATUS_PENDING,
                'lease_token' => null,
                'leased_at' => null,
            ]);
    }

    /**
     * @param  array<string, string>  $credentials
     * @return array{cust_id: string, login: string, password: string}
     */
    private function safeCredentials(array $credentials): array
    {
        return [
            'cust_id' => (string) ($credentials['cust_id'] ?? ''),
            'login' => (string) ($credentials['login'] ?? $credentials['username'] ?? ''),
            'password' => (string) ($credentials['password'] ?? ''),
        ];
    }
}
