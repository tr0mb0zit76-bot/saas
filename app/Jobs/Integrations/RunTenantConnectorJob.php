<?php

namespace App\Jobs\Integrations;

use App\Jobs\Middleware\RequireJobTenantContext;
use App\Jobs\Middleware\SetTenantFromJob;
use App\Models\Tenant;
use App\Services\Integrations\Vtb\VtbBankAdapter;
use App\Services\Saas\TenantConnectorService;
use App\Support\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use RuntimeException;

/**
 * Tenant connector sync entrypoint (ADR-022). VTB enqueues gateway pull jobs.
 */
class RunTenantConnectorJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * @param  array{date_from?: string, date_to?: string, account?: string, bic?: string}  $options
     */
    public function __construct(
        public int $tenantId,
        public string $connectorId,
        public array $options = [],
    ) {}

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [
            new SetTenantFromJob,
            new RequireJobTenantContext,
        ];
    }

    public function handle(TenantConnectorService $connectors, VtbBankAdapter $vtb): void
    {
        $tenant = TenantContext::get() ?? Tenant::query()->find($this->tenantId);
        if ($tenant === null) {
            throw new RuntimeException('Tenant missing.');
        }

        if (! $tenant->featureEnabled('integrations')) {
            throw new RuntimeException('feature:integrations is off.');
        }

        $row = collect($connectors->listForPlatform($tenant))
            ->first(fn (array $item): bool => $item['id'] === $this->connectorId);

        if (! is_array($row) || ! ($row['enabled'] ?? false)) {
            throw new RuntimeException('Connector disabled or missing.');
        }

        if (($row['adapter_key'] ?? '') === 'vtb_bank') {
            $vtb->enqueueStatementSync($tenant, $this->connectorId, 'job', $this->options);

            return;
        }

        // Other adapters remain deal-specific stubs until live runtimes ship.
    }
}
