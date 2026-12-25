<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers;

use App\Eloquents\Document;
use App\Eloquents\DocumentVersion;
use App\Eloquents\Permission;
use App\Eloquents\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DocumentResponseSecurityTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private User $staff;

    public function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->user = factory(User::class)->create();

        $this->staff = factory(User::class)->states('staff')->create();
        Permission::create(['name' => 'staff.documents.read']);
        $this->staff->syncPermissions(['staff.documents.read']);
    }

    private function samplePdfBytes(): string
    {
        return "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n"
            . "2 0 obj\n<< /Type /Pages /Kids [] /Count 0 >>\nendobj\n"
            . "trailer\n<< /Root 1 0 R >>\n%%EOF\n";
    }

    private function samplePngBytes(): string
    {
        $bytes = file_get_contents(base_path('tests/TestFile.png'));
        $this->assertNotFalse($bytes);
        return $bytes;
    }

    /**
     * @return array{0: Document, 1: DocumentVersion}
     */
    private function createDocumentWithVersion(
        string $filename,
        string $content,
        ?string $dbExtension = null
    ): array {
        $latestPath = 'documents/latest_' . $filename;
        $versionPath = 'documents/v1_' . $filename;
        Storage::put($latestPath, $content);
        Storage::put($versionPath, $content);

        $ext = $dbExtension ?? pathinfo($filename, PATHINFO_EXTENSION);

        $document = factory(Document::class)->create([
            'path' => $latestPath,
            'size' => strlen($content),
            'extension' => $ext,
            'is_public' => true,
            'audience' => 'everyone',
        ]);

        $version = DocumentVersion::create([
            'document_id' => $document->id,
            'version' => 1,
            'path' => $versionPath,
            'size' => strlen($content),
            'extension' => $ext,
            'uploaded_by' => $this->staff->id,
        ]);

        return [$document, $version];
    }

    public static function dangerousFilesProvider(): array
    {
        return [
            'HTMLファイル' => [
                'page.html',
                '<!DOCTYPE html><html><body><p>sample</p></body></html>',
                null,
            ],
            'XHTMLファイル' => [
                'page.xhtml',
                '<?xml version="1.0" encoding="UTF-8"?><html xmlns="http://www.w3.org/1999/xhtml"><body/></html>',
                null,
            ],
            'SVGファイル' => [
                'image.svg',
                '<svg xmlns="http://www.w3.org/2000/svg"><rect width="10" height="10"/></svg>',
                null,
            ],
            'XMLファイル' => [
                'data.xml',
                '<?xml version="1.0" encoding="UTF-8"?><root><item>1</item></root>',
                null,
            ],
            'jpg拡張子に偽装したHTML' => [
                'disguised.jpg',
                "  \n<html><body>hello</body></html>",
                null,
            ],
            'pdf拡張子に偽装したSVG' => [
                'disguised.pdf',
                "\n  <svg xmlns=\"http://www.w3.org/2000/svg\"></svg>",
                null,
            ],
            'txt拡張子に偽装したHTML断片' => [
                'disguised.txt',
                '  <script>void(0)</script>',
                null,
            ],
            'png拡張子に偽装したXML' => [
                'disguised.png',
                '<?xml version="1.0"?><root/>',
                null,
            ],
            'DBの拡張子のみsvgのファイル' => [
                'opaque.bin',
                'plain body',
                'svg',
            ],
        ];
    }

    #[Test]
    #[DataProvider('dangerousFilesProvider')]
    public function 危険な形式または偽装された配布資料は現行版と旧版の全4エンドポイントでダウンロード強制になる(
        string $filename,
        string $content,
        ?string $dbExtension
    ): void {
        [$document, $version] = $this->createDocumentWithVersion($filename, $content, $dbExtension);

        $userDocResponse = $this->actingAs($this->user)->get(route('documents.show', [
            'document' => $document,
        ]));
        $this->assertForcedDownload($userDocResponse);

        $userVersionResponse = $this->actingAs($this->user)->get(route('documents.versions.show', [
            'document' => $document,
            'version' => $version,
        ]));
        $this->assertForcedDownload($userVersionResponse);

        $staffDocResponse = $this->actingAs($this->staff)
            ->withSession(['staff_authorized' => true])
            ->get(route('staff.documents.show', [
                'document' => $document,
            ]));
        $this->assertForcedDownload($staffDocResponse);

        $staffVersionResponse = $this->actingAs($this->staff)
            ->withSession(['staff_authorized' => true])
            ->get(route('staff.documents.versions.show', [
                'document' => $document,
                'version' => $version,
            ]));
        $this->assertForcedDownload($staffVersionResponse);
    }

    #[Test]
    public function 安全なPNGとPDFは現行版と旧版の全4エンドポイントでインライン表示されnosniffが付く(): void
    {
        $cases = [
            ['photo.png', $this->samplePngBytes(), 'image/png'],
            ['guide.pdf', $this->samplePdfBytes(), 'application/pdf'],
        ];

        foreach ($cases as [$filename, $content, $expectedMime]) {
            [$document, $version] = $this->createDocumentWithVersion($filename, $content);

            $userDocResponse = $this->actingAs($this->user)->get(route('documents.show', [
                'document' => $document,
            ]));
            $this->assertSafeInline($userDocResponse, $expectedMime);

            $userVersionResponse = $this->actingAs($this->user)->get(route('documents.versions.show', [
                'document' => $document,
                'version' => $version,
            ]));
            $this->assertSafeInline($userVersionResponse, $expectedMime);

            $staffDocResponse = $this->actingAs($this->staff)
                ->withSession(['staff_authorized' => true])
                ->get(route('staff.documents.show', [
                    'document' => $document,
                ]));
            $this->assertSafeInline($staffDocResponse, $expectedMime);

            $staffVersionResponse = $this->actingAs($this->staff)
                ->withSession(['staff_authorized' => true])
                ->get(route('staff.documents.versions.show', [
                    'document' => $document,
                    'version' => $version,
                ]));
            $this->assertSafeInline($staffVersionResponse, $expectedMime);
        }
    }

    private function assertForcedDownload($response): void
    {
        $response->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $cacheControl = strtolower((string) $response->headers->get('Cache-Control', ''));
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringNotContainsString('public', $cacheControl);
        $contentDisposition = (string) $response->headers->get('Content-Disposition', '');
        $this->assertStringStartsWith(
            'attachment;',
            strtolower($contentDisposition),
            '危険な形式は attachment でダウンロードさせる必要があります'
        );
        $this->assertSame(
            'application/octet-stream',
            strtolower((string) $response->headers->get('Content-Type', ''))
        );
    }

    private function assertSafeInline($response, string $expectedMime): void
    {
        $response->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $cacheControl = strtolower((string) $response->headers->get('Cache-Control', ''));
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringNotContainsString('public', $cacheControl);
        $contentDisposition = strtolower((string) $response->headers->get('Content-Disposition', ''));
        $this->assertStringNotContainsString(
            'attachment',
            $contentDisposition,
            '安全な画像・PDF はこれまでどおりインライン表示される必要があります'
        );
        $this->assertStringStartsWith(
            $expectedMime,
            strtolower((string) $response->headers->get('Content-Type', ''))
        );
    }
}
