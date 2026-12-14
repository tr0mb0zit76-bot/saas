<?php

namespace App\Services\Pdf;

use App\Models\PrintFormTemplate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\Tcpdf\Fpdi;

/**
 * Gotenberg/LibreOffice часто не рисует VML-картинки PhpWord в PDF.
 * Для browser-preview дорисовываем PNG подписи/печати поверх последней страницы PDF.
 */
class PrintFormOverlayPdfStampService
{
    /** Согласовано с useOverlayPreviewGeometry legacy-якорями (px @ 3.78 px/mm). */
    private const LEGACY_PX_PER_MM = 3.78;

    private const SIGNATURE_ANCHOR_X_PX = 620.0;

    private const SIGNATURE_ANCHOR_Y_PX = 945.0;

    private const STAMP_ANCHOR_X_PX = 460.0;

    private const STAMP_ANCHOR_Y_PX = 907.0;

    public function stamp(string $pdfContents, PrintFormTemplate $template): ?string
    {
        if (! str_starts_with($pdfContents, '%PDF')) {
            return null;
        }

        $resolved = $this->resolveOverlayImages($template);
        $overlays = $resolved['overlays'];
        $cleanup = $resolved['cleanup'];
        if ($overlays === []) {
            return null;
        }

        $temporaryPdfPath = tempnam(sys_get_temp_dir(), 'crm-pdf-overlay-src-');
        if ($temporaryPdfPath === false) {
            foreach ($cleanup as $path) {
                @unlink($path);
            }

            return null;
        }

        $cleanup[] = $temporaryPdfPath;

        try {
            if (file_put_contents($temporaryPdfPath, $pdfContents) === false) {
                return null;
            }

            $pdf = new Fpdi;
            $pdf->setPrintHeader(false);
            $pdf->setPrintFooter(false);
            $pdf->SetAutoPageBreak(false);

            $pageCount = $pdf->setSourceFile($temporaryPdfPath);
            if ($pageCount < 1) {
                return null;
            }

            for ($pageNumber = 1; $pageNumber <= $pageCount; $pageNumber++) {
                $templateId = $pdf->importPage($pageNumber);
                $templateSize = $pdf->getTemplateSize($templateId);
                $width = (float) ($templateSize['width'] ?? 210);
                $height = (float) ($templateSize['height'] ?? 297);
                $orientation = $width > $height ? 'L' : 'P';

                $pdf->AddPage($orientation, [$width, $height]);
                $pdf->useTemplate($templateId);

                if ($pageNumber === $pageCount) {
                    foreach ($overlays as $overlay) {
                        $this->placeOverlay($pdf, $overlay, $width, $height);
                    }
                }
            }

            $stamped = $pdf->Output('', 'S');
            if (! is_string($stamped) || ! str_starts_with($stamped, '%PDF')) {
                return null;
            }

            return $stamped;
        } catch (\Throwable $exception) {
            Log::warning('pdf.print_form_overlay_stamp_failed', [
                'template_id' => $template->id,
                'message' => $exception->getMessage(),
            ]);

            return null;
        } finally {
            foreach ($cleanup as $path) {
                @unlink($path);
            }
        }
    }

    /**
     * @return array{overlays: list<array{path: string, width_mm: float, height_mm: float, offset_x_mm: float, offset_y_mm: float, anchor_x_px: float, anchor_y_px: float}>, cleanup: list<string>}
     */
    private function resolveOverlayImages(PrintFormTemplate $template): array
    {
        $settings = is_array($template->settings) ? $template->settings : [];
        $applyOffsets = $template->shouldApplyCrmOverlayOffsets();
        $result = [];
        $cleanup = [];

        foreach (
            [
                'internal_signature' => [self::SIGNATURE_ANCHOR_X_PX, self::SIGNATURE_ANCHOR_Y_PX, 42.0, 18.0],
                'internal_stamp' => [self::STAMP_ANCHOR_X_PX, self::STAMP_ANCHOR_Y_PX, 30.0, 30.0],
            ] as $key => [$anchorX, $anchorY, $defaultW, $defaultH]
        ) {
            $path = data_get($settings, 'image_overlays.'.$key.'.path');
            $disk = (string) data_get($settings, 'image_overlays.'.$key.'.disk', 'local');
            if (! is_string($path) || $path === '' || ! Storage::disk($disk)->exists($path)) {
                continue;
            }

            $resolved = $this->absoluteImagePath($disk, $path);
            if ($resolved === null) {
                continue;
            }

            $absolute = $resolved['absolute'];
            foreach ($resolved['cleanup'] as $tmp) {
                $cleanup[] = $tmp;
            }

            $result[] = [
                'path' => $absolute,
                'width_mm' => (float) data_get($settings, 'image_overlays.'.$key.'.width_mm', $defaultW),
                'height_mm' => (float) data_get($settings, 'image_overlays.'.$key.'.height_mm', $defaultH),
                'offset_x_mm' => $applyOffsets
                    ? (float) data_get($settings, 'image_overlays.'.$key.'.offset_x_mm', 0)
                    : 0.0,
                'offset_y_mm' => $applyOffsets
                    ? (float) data_get($settings, 'image_overlays.'.$key.'.offset_y_mm', 0)
                    : 0.0,
                'anchor_x_px' => $anchorX,
                'anchor_y_px' => $anchorY,
            ];
        }

        return ['overlays' => $result, 'cleanup' => $cleanup];
    }

    /**
     * @return array{absolute: string, cleanup: list<string>}|null
     */
    private function absoluteImagePath(string $disk, string $path): ?array
    {
        try {
            $candidate = Storage::disk($disk)->path($path);
            if (is_file($candidate)) {
                return ['absolute' => $candidate, 'cleanup' => []];
            }
        } catch (\Throwable) {
            // non-local adapter
        }

        try {
            $contents = Storage::disk($disk)->get($path);
        } catch (\Throwable) {
            return null;
        }

        $ext = strtolower((string) pathinfo($path, PATHINFO_EXTENSION)) ?: 'png';
        $tmp = tempnam(sys_get_temp_dir(), 'crm-overlay-img-');
        if ($tmp === false) {
            return null;
        }
        @unlink($tmp);
        $absolute = $tmp.'.'.$ext;
        if (file_put_contents($absolute, $contents) === false) {
            return null;
        }

        return ['absolute' => $absolute, 'cleanup' => [$absolute]];
    }

    /**
     * @param  array{path: string, width_mm: float, height_mm: float, offset_x_mm: float, offset_y_mm: float, anchor_x_px: float, anchor_y_px: float}  $overlay
     */
    private function placeOverlay(Fpdi $pdf, array $overlay, float $pageWidthMm, float $pageHeightMm): void
    {
        $widthMm = max(5.0, (float) $overlay['width_mm']);
        $heightMm = max(5.0, (float) $overlay['height_mm']);

        $x = ($overlay['anchor_x_px'] / self::LEGACY_PX_PER_MM)
            * ($pageWidthMm / 210.0)
            + (float) $overlay['offset_x_mm'];
        $y = ($overlay['anchor_y_px'] / self::LEGACY_PX_PER_MM)
            * ($pageHeightMm / 297.0)
            + (float) $overlay['offset_y_mm'];

        // Держим картинку на странице — иначе при одностраничном PDF якорь «ниже сгиба» клипится.
        $x = min(max(2.0, $x), max(2.0, $pageWidthMm - $widthMm - 2.0));
        $y = min(max(2.0, $y), max(2.0, $pageHeightMm - $heightMm - 2.0));

        $path = $overlay['path'];
        $type = strtoupper((string) pathinfo($path, PATHINFO_EXTENSION)) ?: 'PNG';
        if ($type === 'JPEG') {
            $type = 'JPG';
        }
        if ($type === 'WEBP' && function_exists('imagecreatefromwebp') && function_exists('imagepng')) {
            $img = @imagecreatefromwebp($path);
            if ($img !== false) {
                $tmpPng = tempnam(sys_get_temp_dir(), 'crm-overlay-webp-');
                if ($tmpPng !== false) {
                    @unlink($tmpPng);
                    $tmpPng .= '.png';
                    if (@imagepng($img, $tmpPng)) {
                        $path = $tmpPng;
                        $type = 'PNG';
                    }
                    imagedestroy($img);
                }
            }
        }
        if (! in_array($type, ['PNG', 'JPG'], true)) {
            $type = 'PNG';
        }

        $pdf->Image($path, $x, $y, $widthMm, $heightMm, $type);
        if ($path !== $overlay['path'] && is_file($path)) {
            @unlink($path);
        }
    }
}
