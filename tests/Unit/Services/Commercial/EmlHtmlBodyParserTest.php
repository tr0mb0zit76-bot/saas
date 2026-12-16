<?php

namespace Tests\Unit\Services\Commercial;

use App\Services\Commercial\EmlHtmlBodyParser;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class EmlHtmlBodyParserTest extends TestCase
{
    private EmlHtmlBodyParser $parser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->parser = new EmlHtmlBodyParser;
    }

    #[Test]
    public function it_prefers_html_part_in_multipart_alternative(): void
    {
        $raw = $this->multipartAlternative(
            plain: "Hello plain\nSecond line",
            html: '<html><body><h1>Offer</h1><p>Hello HTML</p></body></html>',
            subject: 'КП для клиента',
        );

        $parsed = $this->parser->parse($raw);

        $this->assertSame('html', $parsed['source']);
        $this->assertSame('КП для клиента', $parsed['subject']);
        $this->assertStringContainsString('<h1>Offer</h1>', $parsed['html_body']);
        $this->assertStringNotContainsString('Hello plain', $parsed['html_body']);
    }

    #[Test]
    public function it_falls_back_to_plain_wrapped_as_html(): void
    {
        $raw = implode("\r\n", [
            'From: seller@example.com',
            'To: buyer@example.com',
            'Subject: Plain offer',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
            '',
            'Ставка 1000 USD',
            'Маршрут Москва — Казань',
        ]);

        $parsed = $this->parser->parse($raw);

        $this->assertSame('plain', $parsed['source']);
        $this->assertSame('Plain offer', $parsed['subject']);
        $this->assertStringContainsString('Ставка 1000 USD', $parsed['html_body']);
        $this->assertStringContainsString('<br>', $parsed['html_body']);
        $this->assertNotNull($parsed['css_inline']);
    }

    #[Test]
    public function it_decodes_quoted_printable_html_and_extracts_css(): void
    {
        $html = "<html><head><style>p{color:red;}</style></head><body><p>Quoted=20HTML</p></body></html>";
        // Use real QP for space as =20 in body via encoding
        $qpBody = quoted_printable_encode('<html><head><style>p{color:red;}</style></head><body><p>Quoted HTML</p></body></html>');

        $raw = implode("\r\n", [
            'From: a@example.com',
            'Subject: QP',
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: quoted-printable',
            '',
            $qpBody,
        ]);

        $parsed = $this->parser->parse($raw);

        $this->assertSame('html', $parsed['source']);
        $this->assertStringContainsString('Quoted HTML', $parsed['html_body']);
        $this->assertStringContainsString('p{color:red;}', (string) $parsed['css_inline']);
        $this->assertStringNotContainsString('<style', $parsed['html_body']);
        unset($html);
    }

    #[Test]
    public function it_rejects_non_email_payload(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('не похож на письмо');

        $this->parser->parse('%PDF-1.4 not an email');
    }

    #[Test]
    public function it_rejects_email_without_body_parts(): void
    {
        $raw = implode("\r\n", [
            'From: a@example.com',
            'Subject: Empty',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            '',
            '',
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('нет текста');

        $this->parser->parse($raw);
    }

    private function multipartAlternative(string $plain, string $html, string $subject): string
    {
        $boundary = 'bnd_test_001';

        return implode("\r\n", [
            'From: seller@example.com',
            'To: buyer@example.com',
            "Subject: {$subject}",
            'MIME-Version: 1.0',
            "Content-Type: multipart/alternative; boundary=\"{$boundary}\"",
            '',
            "--{$boundary}",
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
            '',
            $plain,
            "--{$boundary}",
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
            '',
            $html,
            "--{$boundary}--",
            '',
        ]);
    }
}
