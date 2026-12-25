<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Utils;

use App\Services\Utils\SafeFileResponseService;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SafeFileResponseServiceTest extends TestCase
{
    private SafeFileResponseService $service;

    /** @var array<int, string> */
    private array $tempFiles = [];

    public function setUp(): void
    {
        parent::setUp();
        $this->service = new SafeFileResponseService();
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        $this->tempFiles = [];
        parent::tearDown();
    }

    private function writeTempFile(string $filename, string $content): string
    {
        $dir = sys_get_temp_dir() . '/pd_safe_file_test_' . uniqid('', true);
        mkdir($dir, 0700, true);
        $path = $dir . '/' . $filename;
        file_put_contents($path, $content);
        $this->tempFiles[] = $path;
        register_shutdown_function(static function () use ($dir): void {
            if (is_dir($dir)) {
                @rmdir($dir);
            }
        });
        return $path;
    }

    private function sampleJpegBytes(bool $withXmp = false): string
    {
        $xmp = '';
        if ($withXmp) {
            $xmpBody = "http://ns.adobe.com/xap/1.0/\x00"
                . '<?xml version="1.0"?><x:xmpmeta><rdf:RDF><svg/></rdf:RDF></x:xmpmeta>';
            $xmp = "\xFF\xE1" . pack('n', strlen($xmpBody) + 2) . $xmpBody;
        }

        return "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00"
            . $xmp
            . "\xFF\xD9";
    }

    private function samplePngWithXmpInHeadBytes(): string
    {
        $chunk = static function (string $type, string $data): string {
            return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
        };
        $ihdr = pack('NNCCCCC', 1, 1, 8, 2, 0, 0, 0);
        $itxt = "XML:com.adobe.xmp\x00\x00\x00\x00\x00"
            . '<?xml version="1.0"?><x:xmpmeta><html/></x:xmpmeta>';
        $idat = (string) gzcompress("\x00\x00\x00\x00");

        return "\x89PNG\r\n\x1A\n"
            . $chunk('IHDR', $ihdr)
            . $chunk('iTXt', $itxt)
            . $chunk('IDAT', $idat)
            . $chunk('IEND', '');
    }

    private function sampleGifBytes(): string
    {
        return "GIF89a\x01\x00\x01\x00\x80\x00\x00\x00\x00\x00\xFF\xFF\xFF!\xF9\x04\x01\x00\x00\x00\x00"
            . ",\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02D\x01\x00;";
    }

    private function sampleWebpBytes(): string
    {
        $vp8 = "\x30\x01\x00\x9D\x01\x2A\x01\x00\x01\x00\x02\x00\x34\x25\xA4\x00\x03\x70\x00\xFE\xFB\x94\x00\x00";
        $riffSize = 4 + 8 + strlen($vp8);
        return 'RIFF' . pack('V', $riffSize) . 'WEBPVP8 ' . pack('V', strlen($vp8)) . $vp8;
    }

    private function samplePdfWithXmpBytes(): string
    {
        return "%PDF-1.4\n1 0 obj\n<< /Type /Metadata /Subtype /XML >>\nstream\n"
            . '<?xml version="1.0"?><x:xmpmeta><html><body>meta</body></html></x:xmpmeta>'
            . "\nendstream\nendobj\n%%EOF\n";
    }

    #[Test]
    public function 大文字の危険拡張子はファイル名でもDB拡張子でもダウンロード強制になる(): void
    {
        $htmlPath = $this->writeTempFile('PAGE.HTML', 'plain text');
        $svgPath = $this->writeTempFile('ICON.SVG', 'plain text');
        $xmlPath = $this->writeTempFile('DATA.XML', 'plain text');
        $opaquePath = $this->writeTempFile('opaque.bin', 'plain text');

        $this->assertTrue($this->service->shouldForceDownload($htmlPath));
        $this->assertTrue($this->service->shouldForceDownload($svgPath));
        $this->assertTrue($this->service->shouldForceDownload($xmlPath));
        $this->assertTrue($this->service->shouldForceDownload($opaquePath, 'SVG'));
        $this->assertTrue($this->service->shouldForceDownload($opaquePath, '.XHTML'));
    }

    #[Test]
    public function UTF16のBOM付きで偽装したHTMLやSVGはダウンロード強制になる(): void
    {
        $utf16le = "\xFF\xFE" . mb_convert_encoding('<html><body>hello</body></html>', 'UTF-16LE', 'UTF-8');
        $utf16be = "\xFE\xFF" . mb_convert_encoding('<svg xmlns="http://www.w3.org/2000/svg"/>', 'UTF-16BE', 'UTF-8');

        $lePath = $this->writeTempFile('disguised-le.txt', $utf16le);
        $bePath = $this->writeTempFile('disguised-be.txt', $utf16be);

        $this->assertTrue($this->service->shouldForceDownload($lePath));
        $this->assertTrue($this->service->shouldForceDownload($bePath));
    }

    #[Test]
    public function JPEGとGIFとWebPおよびXMPメタデータ付き画像とPDFはインライン表示される(): void
    {
        $pngWithXmp = $this->samplePngWithXmpInHeadBytes();
        $this->assertLessThan(4096, strlen($pngWithXmp));

        $cases = [
            'photo.jpg' => $this->sampleJpegBytes(false),
            'photo-xmp.jpg' => $this->sampleJpegBytes(true),
            'anim.gif' => $this->sampleGifBytes(),
            'image.webp' => $this->sampleWebpBytes(),
            'photo-xmp.png' => $pngWithXmp,
            'guide-xmp.pdf' => $this->samplePdfWithXmpBytes(),
        ];

        foreach ($cases as $filename => $bytes) {
            $path = $this->writeTempFile($filename, $bytes);
            $this->assertFalse(
                $this->service->shouldForceDownload($path),
                "{$filename} は安全にインライン表示される必要があります"
            );
        }
    }

    #[Test]
    public function makeResponseは両方の分岐でnosniffとprivate_no_storeを付与する(): void
    {
        $dangerPath = $this->writeTempFile('sample.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');
        $dangerResponse = $this->service->makeResponse($dangerPath);

        $this->assertSame('nosniff', $dangerResponse->headers->get('X-Content-Type-Options'));
        $dangerCache = strtolower((string) $dangerResponse->headers->get('Cache-Control', ''));
        $this->assertStringContainsString('private', $dangerCache);
        $this->assertStringContainsString('no-store', $dangerCache);
        $this->assertStringNotContainsString('public', $dangerCache);
        $this->assertStringStartsWith(
            'attachment;',
            strtolower((string) $dangerResponse->headers->get('Content-Disposition', ''))
        );

        $safePath = $this->writeTempFile('sample.gif', $this->sampleGifBytes());
        $safeResponse = $this->service->makeResponse($safePath);

        $this->assertSame('nosniff', $safeResponse->headers->get('X-Content-Type-Options'));
        $safeCache = strtolower((string) $safeResponse->headers->get('Cache-Control', ''));
        $this->assertStringContainsString('private', $safeCache);
        $this->assertStringContainsString('no-store', $safeCache);
        $this->assertStringNotContainsString('public', $safeCache);
        $this->assertStringNotContainsString(
            'attachment',
            strtolower((string) $safeResponse->headers->get('Content-Disposition', ''))
        );
    }
}
