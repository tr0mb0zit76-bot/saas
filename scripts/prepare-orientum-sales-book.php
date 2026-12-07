<?php

declare(strict_types=1);

/**
 * Brand-replace AA sales book export for Orientum import.
 *
 * Usage:
 *   php scripts/prepare-orientum-sales-book.php
 *   php scripts/prepare-orientum-sales-book.php --src=storage/app/aa-sales-book-export --out=storage/app/orientum-sales-book-import --published-only
 */

$root = dirname(__DIR__);
$src = $root.'/storage/app/aa-sales-book-export';
$out = $root.'/storage/app/orientum-sales-book-import';
$publishedOnly = true;

foreach ($argv as $arg) {
    if (str_starts_with($arg, '--src=')) {
        $src = substr($arg, 6);
    } elseif (str_starts_with($arg, '--out=')) {
        $out = substr($arg, 6);
    } elseif ($arg === '--include-drafts') {
        $publishedOnly = false;
    } elseif ($arg === '--published-only') {
        $publishedOnly = true;
    }
}

$manifestPath = $src.'/manifest.json';
if (! is_readable($manifestPath)) {
    fwrite(STDERR, "Missing manifest: {$manifestPath}\n");
    exit(1);
}

/** @var list<array<string,mixed>> $entries */
$entries = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);

$pagesOut = $out.'/pages';
if (is_dir($out)) {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($out, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $file) {
        $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }
}
if (! mkdir($pagesOut, 0777, true) && ! is_dir($pagesOut)) {
    fwrite(STDERR, "Cannot create {$pagesOut}\n");
    exit(1);
}

function brandReplace(string $text): string
{
    $pairs = [
        'ООО "Автоальянс Смоленск"' => 'ООО «Ориентум»',
        'ООО «Автоальянс Смоленск»' => 'ООО «Ориентум»',
        'Автоальянс-Смоленск' => 'Ориентум',
        'Автоальянс Смоленск' => 'Ориентум',
        'Автоальянса' => 'Ориентума',
        'Автоальянсу' => 'Ориентуму',
        'Автоальянсом' => 'Ориентумом',
        'Автоальянсе' => 'Ориентуме',
        'Автоальянс' => 'Ориентум',
        'автоальянса' => 'ориентума',
        'автоальянсу' => 'ориентуму',
        'автоальянсом' => 'ориентумом',
        'автоальянсе' => 'ориентуме',
        'автоальянс' => 'ориентум',
        'Avtoaliyans' => 'Orientum',
        'avtoaliyans.ru' => 'orientum.traklo.pro',
        'crm.avtoaliyans.ru' => 'orientum.traklo.pro',
        'https://crm.avtoaliyans.ru' => 'https://orientum.traklo.pro',
        'http://crm.avtoaliyans.ru' => 'https://orientum.traklo.pro',
    ];

    return strtr($text, $pairs);
}

$outManifest = [];
$skippedDrafts = 0;
$brandHits = 0;

foreach ($entries as $entry) {
    $status = strtolower((string) ($entry['status'] ?? ''));
    if ($publishedOnly && $status !== '' && $status !== 'published') {
        $skippedDrafts++;
        continue;
    }

    $rel = (string) $entry['markdown_path'];
    $srcPath = $src.'/'.$rel;
    if (! is_readable($srcPath)) {
        fwrite(STDERR, "Missing page: {$srcPath}\n");
        exit(1);
    }

    $markdown = (string) file_get_contents($srcPath);
    $before = $markdown;
    $markdown = brandReplace($markdown);
    $title = brandReplace((string) $entry['title']);
    $parentTitle = brandReplace((string) ($entry['parent_title'] ?? ''));

    if ($markdown !== $before || $title !== (string) $entry['title'] || $parentTitle !== (string) ($entry['parent_title'] ?? '')) {
        $brandHits++;
    }

    $slug = sprintf('%05d', (int) $entry['id']);
    $outRel = "pages/{$slug}.md";
    file_put_contents($out.'/'.$outRel, $markdown);

    $outManifest[] = [
        'source_id' => (int) $entry['id'],
        'parent_title' => $parentTitle,
        'title' => $title,
        'sort_order' => (int) ($entry['sort_order'] ?? 0),
        'status' => 'published',
        'tags' => array_values(array_unique(array_merge(
            is_array($entry['tags'] ?? null) ? $entry['tags'] : [],
            ['source:aa-cutover', 'brand:orientum']
        ))),
        'markdown_path' => $outRel,
    ];
}

// Parents before children: roots first, then entries whose parent_title already appears as a title.
$byTitle = [];
foreach ($outManifest as $row) {
    $byTitle[$row['title']] = true;
}

usort($outManifest, static function (array $a, array $b): int {
    $aRoot = $a['parent_title'] === '';
    $bRoot = $b['parent_title'] === '';
    if ($aRoot !== $bRoot) {
        return $aRoot ? -1 : 1;
    }

    return ($a['sort_order'] <=> $b['sort_order']) ?: strcmp($a['title'], $b['title']);
});

file_put_contents(
    $out.'/manifest.json',
    json_encode($outManifest, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)."\n"
);

$assetsCopied = 0;
$assetsSrc = $src.'/assets';
$assetsOut = $out.'/assets';
if (is_dir($assetsSrc)) {
    if (! is_dir($assetsOut) && ! mkdir($assetsOut, 0777, true) && ! is_dir($assetsOut)) {
        fwrite(STDERR, "Cannot create {$assetsOut}\n");
        exit(1);
    }
    foreach (scandir($assetsSrc) ?: [] as $name) {
        if ($name === '.' || $name === '..' || str_starts_with($name, '.')) {
            continue;
        }
        $from = $assetsSrc.'/'.$name;
        if (! is_file($from)) {
            continue;
        }
        if (! copy($from, $assetsOut.'/'.$name)) {
            fwrite(STDERR, "Failed to copy asset {$name}\n");
            exit(1);
        }
        $assetsCopied++;
    }
}

echo "prepared=".count($outManifest)." skipped_drafts={$skippedDrafts} brand_touched={$brandHits} assets={$assetsCopied} out={$out}\n";
