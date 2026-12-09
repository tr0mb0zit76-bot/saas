<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\ContentPacks\SalesBookContentPackInstaller;
use Illuminate\Console\Command;

class SaasReinstallGuidePacksCommand extends Command
{
    protected $signature = 'saas:reinstall-guide-packs {--tenant= : Optional tenant slug} {--reset : Overwrite pack-tagged pages}';

    protected $description = 'Install/refresh CRM user + admin guide content packs for tenants';

    public function handle(SalesBookContentPackInstaller $installer): int
    {
        $reset = (bool) $this->option('reset');
        $slug = trim((string) $this->option('tenant'));

        $query = Tenant::query()->orderBy('id');
        if ($slug !== '') {
            $query->where('slug', $slug);
        }

        $packs = [
            SalesBookContentPackInstaller::PACK_CRM_USER_GUIDE,
            SalesBookContentPackInstaller::PACK_ADMIN_GUIDE,
        ];

        $tenants = $query->get();
        if ($tenants->isEmpty()) {
            $this->warn('No tenants matched.');

            return self::SUCCESS;
        }

        foreach ($tenants as $tenant) {
            $installer->installMany($tenant, $packs, $reset);
            $this->line("tenant={$tenant->slug} packs=".implode(',', $packs).' reset='.($reset ? '1' : '0'));
        }

        $this->info('done tenants='.$tenants->count());

        return self::SUCCESS;
    }
}
