<?php

namespace Tests\Feature\Saas;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RegexIterator;
use SplFileInfo;

/**
 * Guard: Traklo Pro marketing / showcase surface must not mention Avtoaliyans.
 * Extends PHPUnit TestCase (no DB) so CI SaaS suite can run it without mysql CLI.
 */
class ShowcaseAvtoaliyansScrubTest extends TestCase
{
    /** @var list<string> */
    private const SCAN_ROOTS = [
        'resources/js/Pages/Public',
        'resources/js/Components/Public',
        'resources/locales/public',
        'public/locales',
        'public/showcase-shots',
        'config/showcase.php',
        'database/seeders/ShowcaseDemoSeeder.php',
        'database/seeders/SaasDemoSeeder.php',
        'scripts/_playwright/capture-showcase-feature-shots.mjs',
    ];

    private const FORBIDDEN = '/avtoaliyans|автоальянс/iu';

    #[Test]
    public function showcase_and_marketing_paths_have_no_avtoaliyans_mentions(): void
    {
        $base = dirname(__DIR__, 3);
        $hits = [];

        foreach (self::SCAN_ROOTS as $relative) {
            $path = $base.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
            if (! file_exists($path)) {
                continue;
            }

            if (is_file($path)) {
                $this->scanFile($base, $path, $hits);

                continue;
            }

            $iterator = new RegexIterator(
                new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path)),
                '/\.(?:vue|js|ts|tsx|json|php|mjs|css|md|html|svg|txt)$/i',
            );

            /** @var SplFileInfo $file */
            foreach ($iterator as $file) {
                if (! $file->isFile()) {
                    continue;
                }
                $this->scanFile($base, $file->getPathname(), $hits);
            }
        }

        $this->assertSame(
            [],
            $hits,
            "Avtoaliyans mentions in showcase/marketing paths:\n".implode("\n", $hits),
        );
    }

    /**
     * @param  list<string>  $hits
     */
    private function scanFile(string $base, string $absolutePath, array &$hits): void
    {
        $contents = @file_get_contents($absolutePath);
        if ($contents === false || $contents === '') {
            return;
        }

        if (! preg_match(self::FORBIDDEN, $contents)) {
            return;
        }

        $relative = str_replace('\\', '/', substr($absolutePath, strlen($base) + 1));
        $hits[] = $relative;
    }
}
