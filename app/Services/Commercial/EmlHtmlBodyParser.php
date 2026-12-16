<?php

namespace App\Services\Commercial;

use App\Support\MailSync\MailMimeBodyExtractor;
use InvalidArgumentException;
use RuntimeException;

/**
 * Извлекает HTML-тело из .eml для GrapesJS-редактора шаблонов КП.
 *
 * Предпочитает text/html; иначе оборачивает text/plain в простой HTML.
 */
final class EmlHtmlBodyParser
{
    private const MAX_BYTES = 5_242_880; // 5 MiB

    /**
     * @return array{
     *     html_body: string,
     *     css_inline: string|null,
     *     subject: string|null,
     *     source: 'html'|'plain'
     * }
     */
    public function parse(string $raw): array
    {
        $raw = $this->normalizeRaw($raw);

        if ($raw === '') {
            throw new InvalidArgumentException('Файл пустой — загрузите корректный .eml.');
        }

        if (strlen($raw) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Файл слишком большой (лимит 5 МБ).');
        }

        if (! $this->looksLikeEmail($raw)) {
            throw new InvalidArgumentException('Файл не похож на письмо (.eml).');
        }

        [$headers, $body] = $this->splitHeadersAndBody($raw);
        $headerMap = $this->parseHeaders($headers);
        $subject = $this->decodeHeaderValue($headerMap['subject'] ?? null);

        $extracted = $this->extractPreferredBody($headerMap, $body);

        if ($extracted === null) {
            throw new InvalidArgumentException('В письме нет текста (text/html или text/plain).');
        }

        if ($extracted['source'] === 'html') {
            [$htmlBody, $cssInline] = $this->splitHtmlAndCss($extracted['content']);

            return [
                'html_body' => $htmlBody,
                'css_inline' => $cssInline,
                'subject' => $subject,
                'source' => 'html',
            ];
        }

        return [
            'html_body' => $this->plainToHtml($extracted['content']),
            'css_inline' => 'body{margin:0;padding:0;background:#f4f4f5;}',
            'subject' => $subject,
            'source' => 'plain',
        ];
    }

    /**
     * @param  array<string, string>  $headers
     * @return array{content: string, source: 'html'|'plain'}|null
     */
    private function extractPreferredBody(array $headers, string $body): ?array
    {
        $contentType = strtolower(trim($headers['content-type'] ?? 'text/plain'));
        $charset = $this->headerParam($headers['content-type'] ?? null, 'charset') ?? 'utf-8';
        $encoding = strtolower(trim($headers['content-transfer-encoding'] ?? '8bit'));

        if (str_starts_with($contentType, 'multipart/')) {
            $boundary = $this->headerParam($headers['content-type'] ?? null, 'boundary');

            if ($boundary === null || $boundary === '') {
                throw new InvalidArgumentException('В multipart-письме нет boundary.');
            }

            return $this->extractFromMultipart($body, $boundary);
        }

        $decoded = $this->decodePartBody($body, $encoding, $charset);

        if (str_starts_with($contentType, 'text/html')) {
            $decoded = trim($decoded);

            return $decoded !== '' ? ['content' => $decoded, 'source' => 'html'] : null;
        }

        if (str_starts_with($contentType, 'text/plain') || $contentType === '' || $contentType === 'text/plain') {
            $decoded = trim($decoded);

            return $decoded !== '' ? ['content' => $decoded, 'source' => 'plain'] : null;
        }

        // Без явного text/* — пробуем как HTML, иначе plain.
        $trimmed = trim($decoded);
        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/<\s*(html|body|table|div|p)\b/i', $trimmed) === 1) {
            return ['content' => $trimmed, 'source' => 'html'];
        }

        return ['content' => $trimmed, 'source' => 'plain'];
    }

    /**
     * @return array{content: string, source: 'html'|'plain'}|null
     */
    private function extractFromMultipart(string $body, string $boundary): ?array
    {
        $parts = $this->splitMultipart($body, $boundary);
        $html = null;
        $plain = null;

        foreach ($parts as $part) {
            [$partHeadersRaw, $partBody] = $this->splitHeadersAndBody($part);
            $partHeaders = $this->parseHeaders($partHeadersRaw);
            $contentType = strtolower(trim($partHeaders['content-type'] ?? 'text/plain'));
            $disposition = strtolower(trim($partHeaders['content-disposition'] ?? ''));

            if (str_contains($disposition, 'attachment')) {
                continue;
            }

            if (str_starts_with($contentType, 'multipart/')) {
                $nestedBoundary = $this->headerParam($partHeaders['content-type'] ?? null, 'boundary');
                if ($nestedBoundary === null || $nestedBoundary === '') {
                    continue;
                }

                $nested = $this->extractFromMultipart($partBody, $nestedBoundary);
                if ($nested === null) {
                    continue;
                }

                if ($nested['source'] === 'html') {
                    $html ??= $nested['content'];
                } else {
                    $plain ??= $nested['content'];
                }

                continue;
            }

            $charset = $this->headerParam($partHeaders['content-type'] ?? null, 'charset') ?? 'utf-8';
            $encoding = strtolower(trim($partHeaders['content-transfer-encoding'] ?? '8bit'));
            $decoded = trim($this->decodePartBody($partBody, $encoding, $charset));

            if ($decoded === '') {
                continue;
            }

            if (str_starts_with($contentType, 'text/html')) {
                $html ??= $decoded;
            } elseif (str_starts_with($contentType, 'text/plain')) {
                $plain ??= $decoded;
            }
        }

        if ($html !== null) {
            return ['content' => $html, 'source' => 'html'];
        }

        if ($plain !== null) {
            return ['content' => $plain, 'source' => 'plain'];
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function splitMultipart(string $body, string $boundary): array
    {
        $delimiter = '--'.$boundary;
        $chunks = explode($delimiter, $body);
        $parts = [];

        foreach ($chunks as $chunk) {
            $chunk = ltrim($chunk, "\r\n");

            if ($chunk === '' || str_starts_with($chunk, '--')) {
                continue;
            }

            // Trim trailing CRLF before next boundary marker residue.
            $parts[] = rtrim($chunk, "\r\n");
        }

        return $parts;
    }

    private function decodePartBody(string $body, string $encoding, string $charset): string
    {
        $encodingFlag = match ($encoding) {
            'base64' => 3,
            'quoted-printable' => 4,
            '7bit' => 0,
            'binary' => 2,
            default => 1, // 8bit
        };

        return MailMimeBodyExtractor::decodeContent($body, $encodingFlag, $charset);
    }

    /**
     * @return array{0: string, 1: string|null}
     */
    private function splitHtmlAndCss(string $html): array
    {
        $cssChunks = [];
        $withoutStyle = preg_replace_callback(
            '/<\s*style\b[^>]*>(.*?)<\s*\/\s*style\s*>/is',
            function (array $matches) use (&$cssChunks): string {
                $css = trim($matches[1]);
                if ($css !== '') {
                    $cssChunks[] = $css;
                }

                return '';
            },
            $html,
        );

        $html = is_string($withoutStyle) ? $withoutStyle : $html;

        if (preg_match('/<\s*body\b[^>]*>(.*)<\s*\/\s*body\s*>/is', $html, $bodyMatch) === 1) {
            $html = $bodyMatch[1];
        } elseif (preg_match('/<\s*html\b[^>]*>(.*)<\s*\/\s*html\s*>/is', $html, $htmlMatch) === 1) {
            $html = preg_replace('/<\s*head\b[^>]*>.*?<\s*\/\s*head\s*>/is', '', $htmlMatch[1]) ?? $htmlMatch[1];
        }

        $html = trim($html);
        $css = $cssChunks === [] ? null : implode("\n", $cssChunks);

        if ($html === '') {
            throw new RuntimeException('HTML-часть письма пустая после разбора.');
        }

        return [$html, $css];
    }

    private function plainToHtml(string $plain): string
    {
        $escaped = htmlspecialchars($plain, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $withBreaks = nl2br($escaped, false);

        return '<div style="font-family:Arial,sans-serif;font-size:14px;line-height:1.5;color:#18181b;padding:24px;">'
            .$withBreaks
            .'</div>';
    }

    private function normalizeRaw(string $raw): string
    {
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        }

        return str_replace(["\r\n", "\r"], "\n", $raw);
    }

    private function looksLikeEmail(string $raw): bool
    {
        $head = substr($raw, 0, 4096);

        return preg_match(
            '/^(?:from|to|subject|date|mime-version|content-type|message-id|return-path|received)\s*:/im',
            $head,
        ) === 1;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function splitHeadersAndBody(string $raw): array
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $raw);

        if (preg_match("/^(.*?)\n\n(.*)$/s", $normalized, $matches) === 1) {
            return [$matches[1], $matches[2]];
        }

        return [$normalized, ''];
    }

    /**
     * @return array<string, string>
     */
    private function parseHeaders(string $headers): array
    {
        $headers = str_replace(["\r\n", "\r"], "\n", $headers);
        $headers = preg_replace("/\n[ \t]+/", ' ', $headers) ?? $headers;
        $map = [];

        foreach (explode("\n", $headers) as $line) {
            if ($line === '' || ! str_contains($line, ':')) {
                continue;
            }

            [$name, $value] = explode(':', $line, 2);
            $key = strtolower(trim($name));

            if ($key === '') {
                continue;
            }

            $map[$key] = trim($value);
        }

        return $map;
    }

    private function headerParam(?string $header, string $name): ?string
    {
        if ($header === null || $header === '') {
            return null;
        }

        $pattern = '/(?:^|;)\s*'.preg_quote($name, '/').'\s*=\s*(?:"([^"]+)"|([^;\s]+))/i';

        if (preg_match($pattern, $header, $matches) !== 1) {
            return null;
        }

        $value = $matches[1] !== '' ? $matches[1] : ($matches[2] ?? '');
        $value = trim($value);

        return $value !== '' ? $value : null;
    }

    private function decodeHeaderValue(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        if (function_exists('iconv_mime_decode') && str_contains($value, '=?')) {
            $decoded = @iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
            if (is_string($decoded) && trim($decoded) !== '') {
                return trim($decoded);
            }
        }

        if (preg_match_all('/=\?([^?]+)\?([bq])\?([^?]+)\?=/i', $value, $matches, PREG_SET_ORDER) > 0) {
            foreach ($matches as $match) {
                $charset = $match[1];
                $encoding = strtolower($match[2]);
                $payload = $match[3];
                $decodedChunk = $encoding === 'b'
                    ? (base64_decode(str_replace(' ', '', $payload), true) ?: $payload)
                    : quoted_printable_decode(str_replace('_', ' ', $payload));
                $converted = @mb_convert_encoding($decodedChunk, 'UTF-8', $charset);
                $value = str_replace($match[0], is_string($converted) ? $converted : $decodedChunk, $value);
            }
        }

        return trim($value) !== '' ? trim($value) : null;
    }
}
