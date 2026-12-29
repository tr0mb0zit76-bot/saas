<?php

namespace App\Http\Controllers\Integrations;

use App\Http\Controllers\Controller;
use App\Models\IntegrationGatewayJob;
use App\Models\IntegrationSyncRun;
use App\Models\IntegrationVtbGateway;
use App\Models\Tenant;
use App\Services\Integrations\Vtb\VtbBankAdapter;
use App\Services\Integrations\Vtb\VtbGatewayJobService;
use App\Services\Integrations\Vtb\VtbGatewayRegistry;
use App\Services\Saas\TenantConnectorService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Throwable;

class VtbGatewayController extends Controller
{
    public function __construct(
        private readonly VtbGatewayRegistry $gateways,
        private readonly VtbGatewayJobService $jobs,
        private readonly VtbBankAdapter $adapter,
        private readonly TenantConnectorService $connectors,
    ) {}

    public function poll(Request $request): JsonResponse
    {
        $gateway = $this->authenticateGateway($request);
        $tenant = $this->tenantFor($gateway->tenant_id);

        return TenantContext::runAs($tenant, function () use ($gateway, $tenant): JsonResponse {
            if (! $tenant->featureEnabled('integrations')) {
                return response()->json(['message' => 'feature:integrations is off'], 403);
            }

            $this->gateways->touch($gateway);

            try {
                $credentials = $this->connectors->decryptedSecrets($tenant, (string) $gateway->connector_id);
            } catch (InvalidArgumentException $e) {
                return response()->json(['message' => $e->getMessage()], 404);
            }

            $safe = collect($this->connectors->listSafe($tenant))
                ->first(fn (array $row): bool => $row['id'] === (string) $gateway->connector_id);
            $endpoints = is_array($safe['endpoints'] ?? null) ? $safe['endpoints'] : [];
            if (! filled($credentials['cust_id'] ?? null) && filled($endpoints['cust_id'] ?? null)) {
                $credentials['cust_id'] = (string) $endpoints['cust_id'];
            }

            $payload = $this->jobs->poll($gateway, $tenant, $credentials);

            return response()->json([
                'ok' => true,
                'job' => $payload['job'],
                'credentials' => $payload['credentials'],
                'vtb' => [
                    'soap_url' => 'https://h2h.db.vtb.ru/bss/s/bsi.dll?soap/',
                ],
            ]);
        });
    }

    public function credentials(Request $request): JsonResponse
    {
        $gateway = $this->authenticateGateway($request);
        $tenant = $this->tenantFor($gateway->tenant_id);

        return TenantContext::runAs($tenant, function () use ($gateway, $tenant): JsonResponse {
            if (! $tenant->featureEnabled('integrations')) {
                return response()->json(['message' => 'feature:integrations is off'], 403);
            }

            $this->gateways->touch($gateway);

            try {
                $credentials = $this->connectors->decryptedSecrets($tenant, (string) $gateway->connector_id);
            } catch (InvalidArgumentException $e) {
                return response()->json(['message' => $e->getMessage()], 404);
            }

            $safe = collect($this->connectors->listSafe($tenant))
                ->first(fn (array $row): bool => $row['id'] === (string) $gateway->connector_id);
            $endpoints = is_array($safe['endpoints'] ?? null) ? $safe['endpoints'] : [];
            if (! filled($credentials['cust_id'] ?? null) && filled($endpoints['cust_id'] ?? null)) {
                $credentials['cust_id'] = (string) $endpoints['cust_id'];
            }

            return response()->json([
                'ok' => true,
                'credentials' => [
                    'cust_id' => (string) ($credentials['cust_id'] ?? ''),
                    'login' => (string) ($credentials['login'] ?? $credentials['username'] ?? ''),
                    'password' => (string) ($credentials['password'] ?? ''),
                ],
                'vtb' => [
                    'soap_url' => 'https://h2h.db.vtb.ru/bss/s/bsi.dll?soap/',
                ],
            ]);
        });
    }

    public function complete(Request $request): JsonResponse
    {
        $gateway = $this->authenticateGateway($request);
        $tenant = $this->tenantFor($gateway->tenant_id);

        $validated = $request->validate([
            'job_id' => ['required', 'integer'],
            'lease_token' => ['required', 'string', 'max:80'],
            'status' => ['required', 'string', 'in:done,failed'],
            'error' => ['nullable', 'string', 'max:4000'],
            'result' => ['nullable', 'array'],
            'result.accounts' => ['nullable', 'array'],
            'result.lines' => ['nullable', 'array'],
            'result.account' => ['nullable', 'string', 'max:64'],
            'result.sync_run_id' => ['nullable', 'integer'],
            'result.frontcookie_present' => ['nullable', 'boolean'],
        ]);

        return TenantContext::runAs($tenant, function () use ($gateway, $tenant, $validated): JsonResponse {
            if (! $tenant->featureEnabled('integrations')) {
                return response()->json(['message' => 'feature:integrations is off'], 403);
            }

            $this->gateways->touch($gateway);

            try {
                $job = $this->jobs->complete(
                    $tenant,
                    (int) $validated['job_id'],
                    (string) $validated['lease_token'],
                    (string) $validated['status'],
                    is_array($validated['result'] ?? null) ? $validated['result'] : [],
                    $validated['error'] ?? null,
                );
            } catch (InvalidArgumentException $e) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            if ((string) $job->connector_id !== (string) $gateway->connector_id) {
                return response()->json(['message' => 'Connector mismatch.'], 403);
            }

            $ingest = null;
            $syncRunId = data_get($job->payload, 'sync_run_id');
            $syncRunId = is_numeric($syncRunId) ? (int) $syncRunId : null;

            try {
                if ($validated['status'] === IntegrationGatewayJob::STATUS_FAILED) {
                    $this->adapter->markSyncFailed($tenant, $syncRunId, (string) ($validated['error'] ?? 'gateway failed'));
                } elseif ($job->type === IntegrationGatewayJob::TYPE_FETCH_STATEMENT) {
                    $result = is_array($validated['result'] ?? null) ? $validated['result'] : [];
                    $result['sync_run_id'] = $syncRunId;
                    $ingest = $this->adapter->applyIngest($tenant, (string) $gateway->connector_id, $result);
                } elseif ($job->type === IntegrationGatewayJob::TYPE_AUTH_PING && $syncRunId !== null) {
                    IntegrationSyncRun::query()
                        ->whereKey($syncRunId)
                        ->where('tenant_id', $tenant->id)
                        ->update([
                            'status' => IntegrationSyncRun::STATUS_SUCCEEDED,
                            'finished_at' => now(),
                            'meta' => [
                                'kind' => 'auth_ping',
                                'frontcookie_present' => (bool) data_get($validated, 'result.frontcookie_present'),
                                'accounts' => data_get($validated, 'result.accounts', []),
                            ],
                        ]);
                }
            } catch (Throwable $e) {
                $this->adapter->markSyncFailed($tenant, $syncRunId, $e->getMessage());

                return response()->json([
                    'ok' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            return response()->json([
                'ok' => true,
                'job_id' => $job->id,
                'ingest' => $ingest,
            ]);
        });
    }

    /**
     * Legacy alias kept for agents that post lines directly after completing a job out-of-band.
     */
    public function ingest(Request $request): JsonResponse
    {
        $gateway = $this->authenticateGateway($request);
        $tenant = $this->tenantFor($gateway->tenant_id);

        $validated = $request->validate([
            'lines' => ['required', 'array'],
            'account' => ['nullable', 'string', 'max:64'],
            'sync_run_id' => ['nullable', 'integer'],
        ]);

        return TenantContext::runAs($tenant, function () use ($gateway, $tenant, $validated): JsonResponse {
            if (! $tenant->featureEnabled('integrations')) {
                return response()->json(['message' => 'feature:integrations is off'], 403);
            }

            $this->gateways->touch($gateway);

            try {
                $result = $this->adapter->applyIngest($tenant, (string) $gateway->connector_id, $validated);
            } catch (Throwable $e) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return response()->json(['ok' => true, 'ingest' => $result]);
        });
    }

    private function authenticateGateway(Request $request): IntegrationVtbGateway
    {
        $token = $request->bearerToken() ?: (string) $request->header('X-Vtb-Gateway-Token', '');
        if ($token === '') {
            abort(401, 'Gateway token required.');
        }

        $gateway = $this->gateways->findByToken($token);
        if ($gateway === null) {
            abort(401, 'Invalid gateway token.');
        }

        return $gateway;
    }

    private function tenantFor(int $tenantId): Tenant
    {
        $tenant = Tenant::query()->find($tenantId);
        abort_if($tenant === null, 404, 'Tenant missing.');

        return $tenant;
    }
}
