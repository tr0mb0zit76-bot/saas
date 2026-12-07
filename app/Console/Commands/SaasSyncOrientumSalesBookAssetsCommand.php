<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class SaasSyncOrientumSalesBookAssetsCommand extends Command
{
    protected $signature = 'saas:sync-orientum-sales-book-assets
        {--src= : Assets directory (default: database/seeders/data/orientum-aa-sales-book/assets)}
        {--dry-run : Count files without writing}';

    protected $description = 'Copy bundled Orientum AA sales-book image assets into local private storage';

    public function handle(): int
    {
        $src = trim((string) $this->option('src'));
        if ($src === '') {
            $src = database_path('seeders/data/orientum-aa-sales-book/assets');
        }
        $dryRun = (bool) $this->option('dry-run');

        if (! is_dir($src)) {
            $this->error("Missing assets directory: {$src}");

            return self::FAILURE;
        }

        $copied = 0;
        $skipped = 0;
        foreach (scandir($src) ?: [] as $name) {
            if ($name === '.' || $name === '..' || str_starts_with($name, '.')) {
                continue;
            }

            $from = $src.DIRECTORY_SEPARATOR.$name;
            if (! is_file($from)) {
                continue;
            }

            $target = 'sales-book-assets/'.$name;
            if ($dryRun) {
                $copied++;

                continue;
            }

            $binary = file_get_contents($from);
            if ($binary === false) {
                $this->warn("Unreadable: {$name}");
                $skipped++;

                continue;
            }

            Storage::disk('local')->put($target, $binary);
            if (! Storage::disk('local')->exists($target)) {
                $this->warn("Write failed: {$target}");
                $skipped++;

                continue;
            }

            $copied++;
        }

        $sample = Storage::disk('local')->exists('sales-book-assets/OmqkA73oTZruQ38pJKR7RMiebPPujV3bTfdDgnym.png') ? 'yes' : 'no';
        $this->info("assets_copied={$copied} skipped={$skipped} dry_run=".($dryRun ? '1' : '0')." sample_exists={$sample}");

        return $skipped > 0 && $copied === 0 ? self::FAILURE : self::SUCCESS;
    }
}
