<?php

namespace Tests\Unit;

use App\Services\HtmlSanitizer;
use PHPUnit\Framework\TestCase;

class HtmlSanitizerTest extends TestCase
{
    public function test_preserves_safe_formatting_html(): void
    {
        $input = '<h2>Judul</h2><p>Paragraf <strong>tebal</strong> dan <em>miring</em>.</p><ul><li>Item 1</li></ul><a href="https://jasaraharja.co.id" target="_blank">Resmi</a><img src="/storage/berita/foto.webp" alt="Dokumentasi">';

        $clean = HtmlSanitizer::clean($input);

        $this->assertStringContainsString('<h2>Judul</h2>', $clean);
        $this->assertStringContainsString('<strong>tebal</strong>', $clean);
        $this->assertStringContainsString('<em>miring</em>', $clean);
        $this->assertStringContainsString('<li>Item 1</li>', $clean);
        $this->assertStringContainsString('href="https://jasaraharja.co.id"', $clean);
        $this->assertStringContainsString('rel="noopener noreferrer"', $clean);
        $this->assertStringContainsString('src="/storage/berita/foto.webp"', $clean);
    }

    public function test_strips_dangerous_tags_and_event_handlers(): void
    {
        $input = '<p onclick="alert(1)" style="color:red">Aman</p>'
            .'<script>alert("xss")</script>'
            .'<style>body{display:none}</style>'
            .'<iframe src="https://evil.example"></iframe>'
            .'<svg onload="alert(1)"><circle r="10"/></svg>'
            .'<form action="https://evil.example"><input name="x"></form>'
            .'<img src="x" onerror="alert(2)">'
            .'<a href="javascript:alert(3)">Klik</a>'
            .'<a href="data:text/html,<script>alert(4)</script>">Data</a>'
            .'<a href="//evil.example/phish">ProtoRel</a>';

        $clean = HtmlSanitizer::clean($input);

        $this->assertStringContainsString('<p>Aman</p>', $clean);
        $this->assertStringNotContainsString('<script', $clean);
        $this->assertStringNotContainsString('<style', $clean);
        $this->assertStringNotContainsString('<iframe', $clean);
        $this->assertStringNotContainsString('<svg', $clean);
        $this->assertStringNotContainsString('<form', $clean);
        $this->assertStringNotContainsString('onclick', $clean);
        $this->assertStringNotContainsString('onerror', $clean);
        $this->assertStringNotContainsString('onload', $clean);
        $this->assertStringNotContainsString('style=', $clean);
        $this->assertStringNotContainsString('javascript:', $clean);
        $this->assertStringNotContainsString('data:text/html', $clean);
        $this->assertStringNotContainsString('//evil.example', $clean);
    }

    public function test_handles_null_and_empty_input(): void
    {
        $this->assertSame('', HtmlSanitizer::clean(null));
        $this->assertSame('', HtmlSanitizer::clean('   '));
    }
}
