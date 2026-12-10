<?php

namespace App\Console\Commands;

use App\Enums\SalesBookArticleStatus;
use App\Models\SalesBookArticle;
use App\Models\Tenant;
use App\Services\SalesBookParentChildLinksService;
use App\Support\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class SaasImportOrientumSalesBookCommand extends Command
{
    protected $signature = 'saas:import-orientum-sales-book
        {--tenant=orientum : Tenant slug}
        {--src= : Manifest directory (default: database/seeders/data/orientum-aa-sales-book)}
        {--dry-run : Count creates/updates without writing}';

    protected $description = 'Import AA cutover sales-book tree into a tenant (Orientum by default)';

    public function handle(SalesBookParentChildLinksService $childLinks): int
    {
        $tenantSlug = trim((string) $this->option('tenant'));
        $src = trim((string) $this->option('src'));
        if ($src === '') {
            $src = database_path('seeders/data/orientum-aa-sales-book');
        }
        $dryRun = (bool) $this->option('dry-run');

        $manifestPath = rtrim($src, '/\\').DIRECTORY_SEPARATOR.'manifest.json';
        if (! is_readable($manifestPath)) {
            $this->error("Missing manifest: {$manifestPath}");

            return self::FAILURE;
        }

        /** @var list<array<string, mixed>> $entries */
        $entries = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);

        $tenant = Tenant::query()->where('slug', $tenantSlug)->first();
        if ($tenant === null) {
            $this->error("Tenant [{$tenantSlug}] not found.");

            return self::FAILURE;
        }

        $created = 0;
        $updated = 0;
        $unchanged = 0;

        TenantContext::runAs($tenant, function () use ($entries, $src, $dryRun, $childLinks, &$created, &$updated, &$unchanged): void {
            // Cleanup browser probes from earlier cutover attempts.
            if (! $dryRun) {
                SalesBookArticle::query()
                    ->where(function ($query): void {
                        $query->where('title', 'like', 'AA Cutover Probe%')
                            ->orWhereJsonContains('tags', 'source:aa-cutover-probe');
                    })
                    ->delete();

                // Neutralized brand titles: rename before match-by-title so reimport updates in place.
                $titleRenames = [
                    'CRM «Ориентум» — полное руководство пользователя' => 'CRM компании — полное руководство пользователя',
                ];
                foreach ($titleRenames as $from => $to) {
                    SalesBookArticle::query()->where('title', $from)->update(['title' => $to]);
                }
            }

            $idByTitle = [];

            foreach ($entries as $entry) {
                $title = trim((string) ($entry['title'] ?? ''));
                $parentTitle = trim((string) ($entry['parent_title'] ?? ''));
                if ($title === '') {
                    continue;
                }

                $markdownPath = rtrim($src, '/\\').DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, (string) $entry['markdown_path']);
                $markdown = is_readable($markdownPath) ? (string) file_get_contents($markdownPath) : '';
                $tags = is_array($entry['tags'] ?? null) ? array_values(array_filter($entry['tags'], 'is_string')) : [];
                $sortOrder = (int) ($entry['sort_order'] ?? 0);

                $existing = SalesBookArticle::query()->where('title', $title)->get();
                $article = null;
                if ($parentTitle === '') {
                    $article = $existing->first(fn (SalesBookArticle $row): bool => $row->parent_id === null)
                        ?? $existing->first();
                } else {
                    $parentId = $idByTitle[$parentTitle] ?? SalesBookArticle::query()->where('title', $parentTitle)->value('id');
                    if ($parentId) {
                        $article = $existing->first(fn (SalesBookArticle $row): bool => (int) $row->parent_id === (int) $parentId);
                    }
                    $article ??= $existing->first();
                }

                if ($dryRun) {
                    $article ? $updated++ : $created++;
                    $idByTitle[$title] = $article?->id ?? (-1 * (count($idByTitle) + 1));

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

                    $dirty ? $updated++ : $unchanged++;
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
                $this->mergeDuplicateCrmGuideRoots($childLinks);

                foreach (SalesBookArticle::query()->whereNull('parent_id')->pluck('id') as $parentId) {
                    try {
                        $childLinks->syncParentById((int) $parentId);
                    } catch (\Throwable $exception) {
                        report($exception);
                        $this->warn('child-links sync failed for parent #'.$parentId.': '.$exception->getMessage());
                    }
                }
            }
        });

        $assetsCopied = $this->copyBookAssets(rtrim($src, '/\\').DIRECTORY_SEPARATOR.'assets', $dryRun);

        $this->info(
            "tenant={$tenantSlug} created={$created} updated={$updated} unchanged={$unchanged}"
            ." assets={$assetsCopied} dry_run=".($dryRun ? '1' : '0')
        );

        return self::SUCCESS;
    }

    /**
     * AA cutover historically shipped both «🧮Руководство по CRM» and «Руководство по CRM»
     * as root sections. Collapse them into one published root and keep pack guides untouched.
     */
    private function mergeDuplicateCrmGuideRoots(SalesBookParentChildLinksService $childLinks): void
    {
        $roots = SalesBookArticle::query()
            ->whereNull('parent_id')
            ->where(function ($query): void {
                $query->where('title', 'Руководство по CRM')
                    ->orWhere('title', '🧮Руководство по CRM');
            })
            ->orderBy('id')
            ->get();

        if ($roots->count() <= 1) {
            $keep = $roots->first();
            if ($keep !== null && $keep->title !== 'Руководство по CRM') {
                $keep->forceFill(['title' => 'Руководство по CRM'])->save();
                $this->info("Normalized CRM guide title for #{$keep->id}");
            }

            return;
        }

        $keep = $roots
            ->sort(function (SalesBookArticle $a, SalesBookArticle $b): int {
                $childDiff = $b->children()->count() <=> $a->children()->count();

                return $childDiff !== 0 ? $childDiff : $a->id <=> $b->id;
            })
            ->first();

        if ($keep === null) {
            return;
        }

        foreach ($roots as $root) {
            if ($root->id === $keep->id) {
                continue;
            }

            $moved = 0;
            foreach ($root->children()->get() as $child) {
                $duplicate = SalesBookArticle::query()
                    ->where('parent_id', $keep->id)
                    ->where('title', $child->title)
                    ->first();

                if ($duplicate !== null) {
                    $this->warn("Skip duplicate child «{$child->title}» (#{$child->id}) under CRM guide #{$keep->id}");

                    continue;
                }

                $child->forceFill(['parent_id' => $keep->id])->save();
                $moved++;
            }

            $root->refresh();
            if ($root->children()->exists()) {
                $this->warn("Left CRM guide duplicate #{$root->id}: still has children after merge");

                continue;
            }

            $root->delete();
            $this->info("Merged CRM guide #{$root->id} into #{$keep->id} (moved={$moved})");
        }

        if ($keep->title !== 'Руководство по CRM') {
            $keep->forceFill(['title' => 'Руководство по CRM'])->save();
        }

        $childLinks->syncParentById((int) $keep->id);
    }

    private function copyBookAssets(string $assetsDir, bool $dryRun): int
    {
        if (! is_dir($assetsDir)) {
            return 0;
        }

        $copied = 0;
        $iterator = new \DirectoryIterator($assetsDir);
        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }

            $name = $file->getFilename();
            if ($name === '.gitkeep' || str_starts_with($name, '.')) {
                continue;
            }

            $target = 'sales-book-assets/'.$name;
            if ($dryRun) {
                $copied++;

                continue;
            }

            $binary = file_get_contents($file->getPathname());
            if ($binary === false) {
                $this->warn("Skip unreadable asset: {$name}");

                continue;
            }

            Storage::disk('local')->put($target, $binary);
            $copied++;
        }

        return $copied;
    }
}
