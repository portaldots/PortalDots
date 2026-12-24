<?php

namespace Tests\Feature\Services\Utils;

use App\Services\Utils\ParseMarkdownService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ParseMarkdownServiceTest extends TestCase
{
    public static function 危険なHTML(): array
    {
        return [
            'imgのonerror' => ['<img src=x onerror=alert(document.domain)>', ['onerror', 'alert(']],
            'script要素' => ['<script>alert(1)</script>', ['<script', 'alert(']],
            'javascriptスキームのリンク' => ['[click](javascript:alert(1))', ['javascript:']],
            'aタグのjavascript href' => ['<a href="javascript:alert(1)">x</a>', ['javascript:']],
            'javascriptスキームのiframe' => ['<iframe src="javascript:alert(1)"></iframe>', ['javascript:']],
            'dataスキームのiframe' => [
                '<iframe src="data:text/html,<script>alert(1)</script>"></iframe>',
                ['data:', '<script'],
            ],
            'iframeのsrcdocとonload' => [
                '<iframe src="https://example.com" srcdoc="<script>alert(1)</script>" onload="alert(2)"></iframe>',
                ['srcdoc', 'onload', 'alert('],
            ],
            '相対URLのiframe' => ['<iframe src="/staff/users"></iframe>', ['/staff/users']],
            'videoのjavascriptとonerror' => [
                '<video src="javascript:alert(1)" onerror="alert(2)"></video>',
                ['javascript:', 'onerror', 'alert('],
            ],
            'svgのonload' => ['<svg onload=alert(1)></svg>', ['onload', 'alert(']],
            'styleとform要素' => [
                '<style>body{display:none}</style><form action="https://evil.test"><input name="pw"></form>',
                ['<style', '<form', '<input'],
            ],
        ];
    }

    #[Test]
    #[DataProvider('危険なHTML')]
    public function render_スクリプトを実行できるHTMLを出力しない(string $markdown, array $forbidden)
    {
        $html = ParseMarkdownService::render($markdown);

        foreach ($forbidden as $needle) {
            $this->assertStringNotContainsStringIgnoringCase($needle, $html);
        }
    }

    #[Test]
    public function render_5_0_2で表示できていた安全なHTML要素と属性は残る()
    {
        $iframe = '<iframe src="https://www.youtube.com/embed/dQw4w9WgXcQ"'
            . ' width="560" height="315" frameborder="0" allowfullscreen loading="lazy" title="動画"></iframe>';
        $video = '<video controls playsinline width="400" poster="https://example.com/p.jpg">'
            . '<source src="https://example.com/v1.webm" type="video/webm">'
            . '<source src="https://example.com/v1.mp4" type="video/mp4"></video>';
        $markdown = implode("\n\n", [
            '<h2 id="section-1">見出し</h2>',
            '<a href="#section-1">移動</a>',
            $iframe,
            $video,
            '<audio controls><source src="https://example.com/a.mp3" type="audio/mpeg"></audio>',
            '<details open><summary>詳細</summary><p>本文<br><u>下線</u><mark>強調</mark></p></details>',
        ]);

        $html = ParseMarkdownService::render($markdown);

        $this->assertStringContainsString('<h2 id="section-1">見出し</h2>', $html);
        $this->assertStringContainsString('<a href="#section-1">移動</a>', $html);
        $this->assertStringContainsString('<iframe src="https://www.youtube.com/embed/dQw4w9WgXcQ"', $html);
        $this->assertStringContainsString('allowfullscreen', $html);
        $this->assertStringContainsString('<video controls', $html);
        $this->assertStringContainsString('src="https://example.com/v1.webm"', $html);
        $this->assertStringContainsString('src="https://example.com/v1.mp4"', $html);
        $this->assertStringContainsString('<audio controls', $html);
        $this->assertStringContainsString('<details open', $html);
        $this->assertStringContainsString('<summary>詳細</summary>', $html);
        $this->assertStringContainsString('<u>下線</u>', $html);
        $this->assertStringContainsString('<mark>強調</mark>', $html);
    }

    #[Test]
    public function render_通常のMarkdownの装飾は残る()
    {
        $html = ParseMarkdownService::render(
            "# 見出し\n\n**太字** [リンク](https://example.com) ![画像](/img.png)\n\n| a | b |\n|---|---|\n| 1 | 2 |"
        );

        $this->assertStringContainsString('<h1>見出し</h1>', $html);
        $this->assertStringContainsString('<strong>太字</strong>', $html);
        $this->assertStringContainsString('<a href="https://example.com">リンク</a>', $html);
        $this->assertStringContainsString('<img src="/img.png" alt="画像"', $html);
        $this->assertStringContainsString('<table>', $html);
    }
}
