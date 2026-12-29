<?php

namespace Tests\Feature\Integrations;

use App\Models\IntegrationGatewayJob;
use App\Models\IntegrationSyncRun;
use App\Models\ManagementStatementLine;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Integrations\Vtb\VtbBankAdapter;
use App\Services\Integrations\Vtb\VtbGatewayJobService;
use App\Services\Integrations\Vtb\VtbGatewayRegistry;
use App\Services\Saas\TenantConnectorService;
use App\Support\RoleAccess;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Hash;
use Tests\SaasTestCase;

class VtbGatewayApiTest extends SaasTestCase
{
    private Tenant $tenantA;

    private Tenant $tenantB;

    private string $tokenA;

    private string $connectorA;

    protected function setUp(): void
    {
        parent::setUp();

        TenantContext::bypass(true);

        $this->tenantA = Tenant::query()->create([
            'slug' => 'vtb-a-'.uniqid(),
            'name' => 'VTB A',
            'status' => 'active',
            'plan' => 'enterprise',
        ]);
        $this->tenantB = Tenant::query()->create([
            'slug' => 'vtb-b-'.uniqid(),
            'name' => 'VTB B',
            'status' => 'active',
            'plan' => 'enterprise',
        ]);

        foreach ([$this->tenantA, $this->tenantB] as $tenant) {
            Role::query()->create([
                'tenant_id' => $tenant->id,
                'name' => 'admin',
                'display_name' => 'Admin',
                'permissions' => RoleAccess::permissionKeys(),
                'visibility_areas' => RoleAccess::defaultVisibilityAreas('admin'),
                'visibility_scopes' => RoleAccess::defaultVisibilityScopes('admin'),
            ]);
        }

        $roleA = Role::query()->where('tenant_id', $this->tenantA->id)->where('name', 'admin')->firstOrFail();
        User::query()->create([
            'tenant_id' => $this->tenantA->id,
            'role_id' => $roleA->id,
            'name' => 'Admin A',
            'email' => 'admin-a-'.uniqid().'@example.test',
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'is_active' => true,
        ]);

        TenantContext::bypass(false);

        $bound = TenantContext::runAs($this->tenantA, function (): array {
            return app(TenantConnectorService::class)->bind(
                $this->tenantA,
                'vtb_bank',
                [
                    'cust_id' => '12345',
                    'onboarding' => ['ibk_service_enabled' => true],
                ],
                [],
                [
                    'login' => 'dbo-user',
                    'password' => 'dbo-pass',
                ],
                true,
                null,
                true,
                'tenant',
            );
        });

        $this->connectorA = $bound['id'];
        $this->tokenA = (string) ($bound['gateway_token_once'] ?? '');
        $this->assertNotSame('', $this->tokenA);
    }

    public function test_invalid_gateway_token_is_rejected(): void
    {
        $this->postJson('/api/integrations/vtb/gateway/poll', [], [
            'Authorization' => 'Bearer wrong-token',
        ])->assertUnauthorized();
    }

    public function test_poll_returns_credentials_and_leases_job(): void
    {
        TenantContext::runAs($this->tenantA, function (): void {
            app(VtbBankAdapter::class)->enqueueStatementSync($this->tenantA, $this->connectorA, 'test', [
                'date_from' => '2026-12-01',
                'date_to' => '2026-12-02',
                'account' => '40702810100000000000',
            ]);
        });

        $response = $this->postJson('/api/integrations/vtb/gateway/poll', [], [
            'Authorization' => 'Bearer '.$this->tokenA,
        ])->assertOk();

        $response->assertJsonPath('credentials.cust_id', '12345');
        $response->assertJsonPath('credentials.login', 'dbo-user');
        $response->assertJsonPath('job.type', IntegrationGatewayJob::TYPE_FETCH_STATEMENT);
        $this->assertNotEmpty($response->json('job.lease_token'));

        $gateway = app(VtbGatewayRegistry::class)->findByToken($this->tokenA);
        $this->assertNotNull($gateway?->last_seen_at);
    }

    public function test_complete_ingest_is_idempotent_and_tenant_scoped(): void
    {
        $runId = null;
        $jobId = null;
        $lease = null;

        TenantContext::runAs($this->tenantA, function () use (&$runId, &$jobId, &$lease): void {
            $run = app(VtbBankAdapter::class)->enqueueStatementSync($this->tenantA, $this->connectorA, 'test', [
                'account' => '40702810999999999999',
            ]);
            $runId = $run->id;

            $poll = app(VtbGatewayJobService::class)->poll(
                app(VtbGatewayRegistry::class)->findByToken($this->tokenA),
                $this->tenantA,
                ['cust_id' => '12345', 'login' => 'dbo-user', 'password' => 'dbo-pass'],
            );
            $jobId = $poll['job']['id'];
            $lease = $poll['job']['lease_token'];
        });

        $lines = [
            [
                'account' => '40702810999999999999',
                'date' => '2026-12-01',
                'direction' => 'in',
                'amount' => 100.5,
                'purpose' => 'Оплата',
                'bank_tx_id' => 'tx-1',
            ],
        ];

        $this->postJson('/api/integrations/vtb/gateway/complete', [
            'job_id' => $jobId,
            'lease_token' => $lease,
            'status' => 'done',
            'result' => [
                'account' => '40702810999999999999',
                'lines' => $lines,
                'sync_run_id' => $runId,
            ],
        ], [
            'Authorization' => 'Bearer '.$this->tokenA,
        ])->assertOk()->assertJsonPath('ingest.lines_created', 1);

        TenantContext::runAs($this->tenantA, function (): void {
            $this->assertSame(1, ManagementStatementLine::query()->where('source', 'vtb_ibk')->count());
        });

        // Second ingest of same bank_tx_id skips.
        $this->postJson('/api/integrations/vtb/gateway/ingest', [
            'account' => '40702810999999999999',
            'lines' => $lines,
        ], [
            'Authorization' => 'Bearer '.$this->tokenA,
        ])->assertOk()->assertJsonPath('ingest.lines_created', 0)->assertJsonPath('ingest.lines_skipped', 1);

        TenantContext::runAs($this->tenantB, function (): void {
            $this->assertSame(0, ManagementStatementLine::query()->where('source', 'vtb_ibk')->count());
        });

        TenantContext::runAs($this->tenantA, function () use ($runId): void {
            $run = IntegrationSyncRun::query()->findOrFail($runId);
            $this->assertSame(IntegrationSyncRun::STATUS_SUCCEEDED, $run->status);
            $this->assertSame(1, $run->lines_created);
        });
    }

    public function test_feature_off_blocks_poll(): void
    {
        $this->tenantA->forceFill([
            'settings' => array_merge(
                is_array($this->tenantA->settings) ? $this->tenantA->settings : [],
                ['features' => ['integrations' => false]],
            ),
        ])->save();

        // Re-bind may have left feature on via plan; force plan-less override.
        $settings = is_array($this->tenantA->fresh()->settings) ? $this->tenantA->fresh()->settings : [];
        $settings['features'] = ['integrations' => false];
        $this->tenantA->forceFill(['plan' => 'start', 'settings' => $settings])->save();

        $this->postJson('/api/integrations/vtb/gateway/poll', [], [
            'Authorization' => 'Bearer '.$this->tokenA,
        ])->assertForbidden();
    }
}
