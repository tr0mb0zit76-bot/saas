<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\Saas\TenantConnectorService;
use App\Support\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Bind Orientum tenant one_c_bp to its own OData publication (not AA multi-IB clone).
 * Credentials: ORIENTUM_ONE_C_* process/env only — never commit.
 */
class SaasBindOrientumOneCCommand extends Command
{
    protected $signature = 'saas:bind-orientum-onec
        {--tenant=orientum : Tenant slug}
        {--base-url= : Override ORIENTUM_ONE_C_BASE_URL}
        {--username= : Override ORIENTUM_ONE_C_USERNAME}
        {--password= : Override ORIENTUM_ONE_C_PASSWORD}
        {--dry-run : Print non-secret plan without writing}
        {--smoke : After bind (or with existing secrets), GET EntitySets + Catalog_Контрагенты}';

    protected $description = 'Bind Orientum one_c_bp connector to Orientum 1C OData (single-pub, tenant settings)';

    private const FORBIDDEN_HOST_FRAGMENTS = [
        'avtoaliyans',
        'avtoalians',
        'avtoalyns',
        'autalliance',
    ];

    public function handle(TenantConnectorService $connectors): int
    {
        $slug = trim((string) $this->option('tenant'));
        $baseUrl = rtrim($this->resolveSecretish('base-url', 'ORIENTUM_ONE_C_BASE_URL'), '/');
        $username = $this->resolveSecretish('username', 'ORIENTUM_ONE_C_USERNAME');
        $password = $this->resolveSecretish('password', 'ORIENTUM_ONE_C_PASSWORD');
        $dryRun = (bool) $this->option('dry-run');
        $smoke = (bool) $this->option('smoke');

        if ($baseUrl === '' || $username === '' || $password === '') {
            $this->error('Need ORIENTUM_ONE_C_BASE_URL, ORIENTUM_ONE_C_USERNAME, ORIENTUM_ONE_C_PASSWORD (or --base-url/--username/--password).');

            return self::FAILURE;
        }

        if ($this->hostLooksLikeAvtoaliyans($baseUrl)) {
            $this->error('Refusing bind: base URL looks like Avtoaliyans / AA host.');

            return self::FAILURE;
        }

        $tenant = Tenant::query()->where('slug', $slug)->first();
        if ($tenant === null) {
            if ($dryRun && $smoke) {
                $this->warn("Tenant [{$slug}] not found — smoke-only (no DB bind).");

                return $this->runSmoke($baseUrl, $username, $password);
            }

            $this->error("Tenant [{$slug}] not found.");

            return self::FAILURE;
        }

        if (! $tenant->featureEnabled('integrations')) {
            $this->error("Tenant [{$slug}] missing feature:integrations.");

            return self::FAILURE;
        }

        $mapping = [
            'odata' => [
                'realization_path' => '/odata/standard.odata/Document_РеализацияТоваровУслуг',
                'counterparty_path' => '/odata/standard.odata/Catalog_Контрагенты',
                'organization_path' => '/odata/standard.odata/Catalog_Организации',
                'bank_incoming_path' => '/odata/standard.odata/Document_ПоступлениеНаРасчетныйСчет',
                'bank_outgoing_path' => '/odata/standard.odata/Document_СписаниеСРасчетногоСчета',
            ],
            'service_content_template' => 'Транспортные услуги по заказу {order_number}',
        ];

        $existing = collect($connectors->listSafe($tenant))
            ->first(fn (array $row): bool => ($row['adapter_key'] ?? '') === 'one_c_bp');
        $existingId = is_array($existing) ? (string) ($existing['id'] ?? '') : '';

        $this->info("Tenant: {$slug}#{$tenant->id}");
        $this->line('Adapter: one_c_bp (single-pub)');
        $this->line('Base URL: '.$baseUrl);
        $this->line('Username: '.$username);
        $this->line('Password: [redacted]');
        $this->line('Existing connector id: '.($existingId !== '' ? $existingId : '(new)'));

        if ($dryRun) {
            $this->warn('Dry-run: no DB write.');
            if ($smoke) {
                return $this->runSmoke($baseUrl, $username, $password);
            }

            return self::SUCCESS;
        }

        TenantContext::bypass(true);
        try {
            $bound = $connectors->bind(
                $tenant,
                'one_c_bp',
                ['base_url' => $baseUrl],
                $mapping,
                [
                    'username' => $username,
                    'password' => $password,
                ],
                true,
                $existingId !== '' ? $existingId : null,
                false,
                'platform',
            );
        } finally {
            TenantContext::bypass(false);
        }

        $storedBase = (string) data_get($bound, 'endpoints.base_url', '');
        $pubs = data_get($bound, 'endpoints.publications');
        if ($storedBase !== $baseUrl) {
            $this->error('Bind wrote unexpected base_url.');

            return self::FAILURE;
        }
        if (is_array($pubs) && $pubs !== []) {
            $this->error('Bind must be single-pub (no AA publications tree).');

            return self::FAILURE;
        }
        if ($this->payloadLooksLikeAvtoaliyans(json_encode($bound, JSON_UNESCAPED_UNICODE) ?: '')) {
            $this->error('Bound connector still mentions Avtoaliyans / AA host names.');

            return self::FAILURE;
        }

        $this->info('Bound connector id='.$bound['id'].' has_secrets='.(($bound['has_secrets'] ?? false) ? 'yes' : 'no'));

        if ($smoke) {
            return $this->runSmoke($baseUrl, $username, $password);
        }

        return self::SUCCESS;
    }

    private function resolveSecretish(string $option, string $envKey): string
    {
        $fromOption = trim((string) $this->option($option));
        if ($fromOption !== '') {
            return $fromOption;
        }

        $fromLaravel = trim((string) env($envKey, ''));
        if ($fromLaravel !== '') {
            return $fromLaravel;
        }

        $fromProcess = getenv($envKey);
        if (is_string($fromProcess) && trim($fromProcess) !== '') {
            return trim($fromProcess);
        }

        return trim((string) ($_ENV[$envKey] ?? $_SERVER[$envKey] ?? ''));
    }

    private function hostLooksLikeAvtoaliyans(string $url): bool
    {
        $host = strtolower((string) (parse_url($url, PHP_URL_HOST) ?? ''));
        $path = strtolower((string) (parse_url($url, PHP_URL_PATH) ?? ''));
        $haystack = $host.' '.$path.' '.$url;

        return $this->payloadLooksLikeAvtoaliyans($haystack);
    }

    private function payloadLooksLikeAvtoaliyans(string $payload): bool
    {
        $lower = mb_strtolower($payload);
        foreach (self::FORBIDDEN_HOST_FRAGMENTS as $fragment) {
            if (str_contains($lower, $fragment)) {
                return true;
            }
        }

        return str_contains($lower, 'автоальянс');
    }

    private function runSmoke(string $baseUrl, string $username, string $password): int
    {
        $root = $baseUrl.'/odata/standard.odata/';
        $this->line('Smoke: GET EntitySets @ '.$root);

        try {
            $rootResponse = Http::withBasicAuth($username, $password)
                ->timeout(45)
                ->acceptJson()
                ->get($root);
        } catch (\Throwable $e) {
            $this->error('Smoke root failed: '.$e->getMessage());

            return self::FAILURE;
        }

        if (! $rootResponse->successful()) {
            $this->error('Smoke root HTTP '.$rootResponse->status());

            return self::FAILURE;
        }

        $sets = $rootResponse->json('value');
        $count = is_array($sets) ? count($sets) : 0;
        $this->info("EntitySets: {$count}");

        if ($count < 1) {
            $this->error('Expected non-empty EntitySets.');

            return self::FAILURE;
        }

        $catalogUrl = $baseUrl.'/odata/standard.odata/Catalog_Контрагенты?$top=1';
        $this->line('Smoke: GET Catalog_Контрагенты $top=1');

        try {
            $catalogResponse = Http::withBasicAuth($username, $password)
                ->timeout(45)
                ->acceptJson()
                ->get($catalogUrl);
        } catch (\Throwable $e) {
            $this->error('Smoke catalog failed: '.$e->getMessage());

            return self::FAILURE;
        }

        if (! $catalogResponse->successful()) {
            $this->error('Smoke catalog HTTP '.$catalogResponse->status());

            return self::FAILURE;
        }

        $rows = $catalogResponse->json('value');
        $rowCount = is_array($rows) ? count($rows) : 0;
        $this->info("Catalog_Контрагенты rows (top=1 page): {$rowCount}");

        if ($this->hostLooksLikeAvtoaliyans($baseUrl)) {
            $this->error('Smoke URL still looks like Avtoaliyans.');

            return self::FAILURE;
        }

        $this->info('Smoke OK — Orientum OData reachable; no AA host in bind URL.');

        return self::SUCCESS;
    }
}
