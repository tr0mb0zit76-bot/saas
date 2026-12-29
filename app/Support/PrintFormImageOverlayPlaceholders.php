<?php

namespace App\Support;

use App\Models\PrintFormTemplate;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/**
 * Плейсhолдеры подписи/печати в DOCX (PhpWord setImageValue).
 */
final class PrintFormImageOverlayPlaceholders
{
    public const KEY_SIGNATURE = 'internal_signature';

    public const KEY_STAMP = 'internal_stamp';

    public const DEFAULT_SIGNATURE = 'signature';

    public const DEFAULT_STAMP = 'stamp';

    /**
     * @return list<string>
     */
    public static function overlayKeys(): array
    {
        return [self::KEY_SIGNATURE, self::KEY_STAMP];
    }

    public static function defaultPlaceholder(string $overlayKey): string
    {
        return match ($overlayKey) {
            self::KEY_SIGNATURE => self::DEFAULT_SIGNATURE,
            self::KEY_STAMP => self::DEFAULT_STAMP,
            default => '',
        };
    }

    /**
     * @param  array<string, mixed>  $overlays
     */
    public static function placeholderNameForKey(string $overlayKey, array $overlays): string
    {
        $configured = trim((string) data_get($overlays, $overlayKey.'.placeholder', self::defaultPlaceholder($overlayKey)));

        return $configured !== '' ? $configured : self::defaultPlaceholder($overlayKey);
    }

    /**
     * @param  array<string, mixed>  $overlays
     * @return list<string>
     */
    public static function allReservedNames(array $overlays): array
    {
        return collect(self::overlayKeys())
            ->map(fn (string $key): string => self::placeholderNameForKey($key, $overlays))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Ключи overlay с загруженным файлом, в порядке появления плейсhолдеров в DOCX.
     * Смещения VML привязываются к числу вставленных картинок — лишние ключи без файла не включаем.
     *
     * @return list<string>
     */
    public static function activeOverlayKeysInReadingOrder(PrintFormTemplate $template): array
    {
        $settings = is_array($template->settings) ? $template->settings : [];
        $overlays = is_array($settings['image_overlays'] ?? null) ? $settings['image_overlays'] : [];

        $keys = PrintFormTemplateOverlayAppearanceOrder::imageOverlayKeysInReadingOrder($template);

        return array_values(array_filter(
            $keys,
            static function (string $key) use ($overlays): bool {
                $path = data_get($overlays, $key.'.path');

                return is_string($path) && trim($path) !== '';
            },
        ));
    }

    /**
     * Ключи overlay, чьи картинки действительно вставлены в DOCX через setImageValue.
     *
     * @return list<string>
     */
    public static function embeddedOverlayKeys(PrintFormTemplate $template, string $docxContents): array
    {
        $overlays = data_get($template->settings, 'image_overlays');
        if (! is_array($overlays) || $docxContents === '') {
            return [];
        }

        $tmp = ApplicationTempDirectory::tempFile('crm-overlay-check-');
        file_put_contents($tmp, $docxContents);
        $zip = new ZipArchive;
        $embedded = [];

        try {
            if ($zip->open($tmp) !== true) {
                return [];
            }

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $part = (string) $zip->getNameIndex($i);
                if (! preg_match('#^word/((?:document|header\d+|footer\d+)\.xml)$#', $part, $match)) {
                    continue;
                }

                preg_match_all('/<v:imagedata\b[^>]*\br:id="([^"]+)"/', (string) $zip->getFromName($part), $ids);
                if ($ids[1] === []) {
                    continue;
                }

                $rels = (string) $zip->getFromName('word/_rels/'.$match[1].'.rels');
                foreach (array_unique($ids[1]) as $id) {
                    if (! preg_match('/<Relationship\b[^>]*\bId="'.preg_quote($id, '/').'"[^>]*>/', $rels, $rel)
                        || ! preg_match('/\bTarget="([^"]+)"/', $rel[0], $target)) {
                        continue;
                    }

                    $media = $zip->getFromName('word/'.ltrim($target[1], '/'));
                    if (is_string($media) && $media !== '') {
                        $embedded[md5($media)] = true;
                    }
                }
            }

            $zip->close();
        } finally {
            @unlink($tmp);
        }

        if ($embedded === []) {
            return [];
        }

        $keys = [];
        foreach (self::overlayKeys() as $key) {
            $path = ltrim((string) data_get($overlays, $key.'.path', ''), '/');
            if ($path === '') {
                continue;
            }

            $disk = (string) data_get($overlays, $key.'.disk', 'local');
            try {
                $contents = Storage::disk($disk)->get($path);
            } catch (\Throwable) {
                $contents = null;
            }
            if ($contents === null && $disk === 'local' && is_file(storage_path('app/'.$path))) {
                $contents = (string) file_get_contents(storage_path('app/'.$path));
            }

            if (is_string($contents) && isset($embedded[md5($contents)])) {
                $keys[] = $key;
            }
        }

        return $keys;
    }
}
