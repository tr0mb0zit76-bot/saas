<?php

declare(strict_types=1);

/**
 * Import prepared Orientum sales-book manifest into the orientum tenant.
 *
 * Usage (on lab or prod app root):
 *   php scripts/import-orientum-sales-book.php
 *   php scripts/import-orientum-sales-book.php --dry-run
 *   php scripts/import-orientum-sales-book.php --tenant=orientum --src=storage/app/orientum-sales-book-import
 */

use App\Enums\SalesBookArticleStatus;
use App\Models\SalesBookArticle;
use App\Models\Tenant;
use App\Services\SalesBookParentChildLinksService;
use App\Support\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Storage;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

$tenantSlug = 'orientum';
$src = __DIR__.'/../storage/app/orientum-sales-book-import';
$dryRun = in_array('--dry-run', $argv, true);

foreach ($argv as $arg) {
    if (str_starts_with($arg, '--tenant=')) {
        $tenantSlug = substr($arg, 9);
    } elseif (str_starts_with($arg, '--src=')) {
        $src = substr($arg, 6);
    }
}

$manifestPath = rtrim($src, '/\\').DIRECTORY_SEPARATOR.'manifest.json';
if (! is_readable($manifestPath)) {
    fwrite(STDERR, "Missing manifest: {$manifestPath}\n");
    exit(1);
}

/** @var list<array<string,mixed>> $entries */
$entries = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);

$tenant = Tenant::query()->where('slug', $tenantSlug)->first();
if (! $tenant) {
    fwrite(STDERR, "Tenant [{$tenantSlug}] not found.\n");
    exit(1);
}

$created = 0;
$updated = 0;
$unchanged = 0;

TenantContext::runAs($tenant, function () use ($entries, $src, $dryRun, &$created, &$updated, &$unchanged): void {
    $links = app(SalesBookParentChildLinksService::class);
    $idByTitle = [];

    // First pass: ensure every article exists (parent may be created later if out of order).
    foreach ($entries as $entry) {
        $title = trim((string) $entry['title']);
        $parentTitle = trim((string) ($entry['parent_title'] ?? ''));
        $markdown = (string) file_get_contents(rtrim($src, '/\\').DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, (string) $entry['markdown_path']));
        $tags = is_array($entry['tags'] ?? null) ? $entry['tags'] : [];
        $sortOrder = (int) ($entry['sort_order'] ?? 0);

        $existing = SalesBookArticle::query()->where('title', $title)->get();
        $article = null;
        if ($parentTitle === '') {
            $article = $existing->first(fn (SalesBookArticle $row) => $row->parent_id === null)
                ?? $existing->first();
        } else {
            $parentId = $idByTitle[$parentTitle] ?? SalesBookArticle::query()->where('title', $parentTitle)->value('id');
            if ($parentId) {
                $article = $existing->first(fn (SalesBookArticle $row) => (int) $row->parent_id === (int) $parentId);
            }
            if (! $article) {
                $article = $existing->first();
            }
        }

        if ($dryRun) {
            if ($article) {
                $updated++;
            } else {
                $created++;
            }
            if ($title !== '') {
                $idByTitle[$title] = $article?->id ?? -1 * (count($idByTitle) + 1);
            }

            continue;
        }

        $parentId = null;
        if ($parentTitle !== '') {
            $parentId = $idByTitle[$parentTitle] ?? SalesBookArticle::query()->where('title', $parentTitle)->value('id');
            if (! $parentId) {
                $parent = SalesBookArticle::query()->create([
                    'parent_id' => null,
                    'title' => $parentTitle,
                    'markdown_content' => "# {$parentTitle}\n",
                    'sort_order' => 0,
                    'status' => SalesBookArticleStatus::Published,
                    'tags' => ['source:aa-cutover', 'brand:orientum', 'auto-parent'],
                ]);
                $parentId = $parent->id;
                $idByTitle[$parentTitle] = $parentId;
                $created++;
            }
        }

        if ($article) {
            $dirty = $article->markdown_content !== $markdown
                || (int) $article->parent_id !== (int) $parentId
                || (int) $article->sort_order !== $sortOrder
                || $article->status !== SalesBookArticleStatus::Published;

            $article->forceFill([
                'parent_id' => $parentId,
                'title' => $title,
                'markdown_content' => $markdown,
                'sort_order' => $sortOrder,
                'status' => SalesBookArticleStatus::Published,
                'tags' => $tags,
            ])->save();

            if ($dirty) {
                $updated++;
            } else {
                $unchanged++;
            }
        } else {
            $article = SalesBookArticle::query()->create([
                'parent_id' => $parentId,
                'title' => $title,
                'markdown_content' => $markdown,
                'sort_order' => $sortOrder,
                'status' => SalesBookArticleStatus::Published,
                'tags' => $tags,
            ]);
            $created++;
        }

        $idByTitle[$title] = $article->id;
    }

    if (! $dryRun) {
        $parents = SalesBookArticle::query()->whereNull('parent_id')->pluck('id');
        foreach ($parents as $parentId) {
            $links->syncParentById((int) $parentId);
        }
    }
});

$assetsCopied = 0;
$assetsDir = rtrim($src, '/\\').DIRECTORY_SEPARATOR.'assets';
if (is_dir($assetsDir)) {
    foreach (scandir($assetsDir) ?: [] as $name) {
        if ($name === '.' || $name === '..' || str_starts_with($name, '.')) {
            continue;
        }
        $from = $assetsDir.DIRECTORY_SEPARATOR.$name;
        if (! is_file($from)) {
            continue;
        }
        if ($dryRun) {
            $assetsCopied++;

            continue;
        }
        $binary = file_get_contents($from);
        if ($binary === false) {
            continue;
        }
        Storage::disk('local')->put('sales-book-assets/'.$name, $binary);
        $assetsCopied++;
    }
}

echo "tenant={$tenantSlug} created={$created} updated={$updated} unchanged={$unchanged} assets={$assetsCopied} dry_run=".($dryRun ? '1' : '0').PHP_EOL;
