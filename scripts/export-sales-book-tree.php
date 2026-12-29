<?php

declare(strict_types=1);

/**
 * Export full sales book tree from the bootstrapped Laravel app to JSON + markdown files.
 *
 * Usage (from app root):
 *   php scripts/export-sales-book-tree.php --out=storage/app/sales-book-export
 */

use App\Models\SalesBookArticle;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Storage;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$outDir = __DIR__.'/../storage/app/sales-book-export';
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--out=')) {
        $outDir = substr($arg, 6);
        if (! str_starts_with($outDir, '/') && ! preg_match('#^[A-Za-z]:#', $outDir)) {
            $outDir = getcwd().DIRECTORY_SEPARATOR.$outDir;
        }
    }
}

$pagesDir = $outDir.DIRECTORY_SEPARATOR.'pages';
$assetsDir = $outDir.DIRECTORY_SEPARATOR.'assets';
if (! is_dir($pagesDir) && ! mkdir($pagesDir, 0777, true) && ! is_dir($pagesDir)) {
    fwrite(STDERR, "Cannot create {$pagesDir}\n");
    exit(1);
}
if (! is_dir($assetsDir) && ! mkdir($assetsDir, 0777, true) && ! is_dir($assetsDir)) {
    fwrite(STDERR, "Cannot create {$assetsDir}\n");
    exit(1);
}

$articles = SalesBookArticle::query()
    ->orderByRaw('parent_id is null desc')
    ->orderBy('parent_id')
    ->orderBy('sort_order')
    ->orderBy('id')
    ->get([
        'id',
        'parent_id',
        'title',
        'markdown_content',
        'sort_order',
        'status',
        'tags',
        'cover_image_path',
        'content_format',
    ]);

$byId = [];
foreach ($articles as $article) {
    $byId[$article->id] = $article;
}

$manifest = [];
foreach ($articles as $article) {
    $slug = sprintf('%05d', $article->id);
    $rel = "pages/{$slug}.md";
    $path = $outDir.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $rel);
    file_put_contents($path, (string) $article->markdown_content);

    $parentTitle = '';
    if ($article->parent_id && isset($byId[$article->parent_id])) {
        $parentTitle = (string) $byId[$article->parent_id]->title;
    }

    $manifest[] = [
        'id' => $article->id,
        'parent_id' => $article->parent_id,
        'parent_title' => $parentTitle,
        'title' => (string) $article->title,
        'sort_order' => (int) $article->sort_order,
        'status' => is_object($article->status) ? $article->status->value : (string) $article->status,
        'tags' => is_array($article->tags) ? $article->tags : [],
        'cover_image_path' => $article->cover_image_path,
        'content_format' => $article->content_format,
        'markdown_path' => $rel,
    ];
}

file_put_contents(
    $outDir.DIRECTORY_SEPARATOR.'manifest.json',
    json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)."\n"
);

$assetNames = [];
foreach ($manifest as $entry) {
    $markdownPath = $outDir.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, (string) $entry['markdown_path']);
    if (! is_readable($markdownPath)) {
        continue;
    }
    $markdown = (string) file_get_contents($markdownPath);
    if (preg_match_all('#sales-book-assets(?:%2F|/)([A-Za-z0-9._-]+)#', $markdown, $matches) > 0) {
        foreach ($matches[1] as $name) {
            $assetNames[$name] = true;
        }
    }
    if (is_string($entry['cover_image_path'] ?? null) && str_starts_with((string) $entry['cover_image_path'], 'sales-book-')) {
        $assetNames[basename((string) $entry['cover_image_path'])] = true;
    }
}

$assetsCopied = 0;
foreach (array_keys($assetNames) as $name) {
    $storagePath = 'sales-book-assets/'.$name;
    if (! Storage::disk('local')->exists($storagePath)) {
        continue;
    }
    file_put_contents(
        $assetsDir.DIRECTORY_SEPARATOR.$name,
        Storage::disk('local')->get($storagePath)
    );
    $assetsCopied++;
}

echo 'exported='.count($manifest)." assets={$assetsCopied} out={$outDir}\n";
