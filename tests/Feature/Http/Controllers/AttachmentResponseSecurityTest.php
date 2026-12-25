<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers;

use App\Eloquents\Answer;
use App\Eloquents\AnswerDetail;
use App\Eloquents\Circle;
use App\Eloquents\Document;
use App\Eloquents\Form;
use App\Eloquents\Permission;
use App\Eloquents\Question;
use App\Eloquents\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AttachmentResponseSecurityTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private User $staff;
    private Form $form;
    private Question $question;
    private Answer $answer;
    private AnswerDetail $detail;

    public function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->form = factory(Form::class)->create();
        $this->question = factory(Question::class)->create([
            'form_id' => $this->form->id,
            'type' => 'upload',
        ]);
        $circle = factory(Circle::class)->create();
        $this->answer = factory(Answer::class)->create([
            'form_id' => $this->form->id,
            'circle_id' => $circle->id,
        ]);
        $this->user = factory(User::class)->create();
        $this->user->circles()->attach($circle->id, ['is_leader' => true]);

        $this->staff = factory(User::class)->states('staff')->create();
        Permission::create(['name' => 'staff.forms.answers.read']);
        Permission::create(['name' => 'staff.documents.read']);
        $this->staff->syncPermissions(['staff.forms.answers.read', 'staff.documents.read']);

        $this->detail = factory(AnswerDetail::class)->create([
            'answer_id' => $this->answer->id,
            'question_id' => $this->question->id,
            'answer' => 'answer_details/initial.txt',
        ]);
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

    private function storeAnswerUpload(string $filename, string $content): void
    {
        $relativePath = 'answer_details/' . $filename;
        Storage::put($relativePath, $content);
        $this->detail->answer = $relativePath;
        $this->detail->save();
    }

    private function createDocument(string $filename, string $content, ?string $dbExtension = null): Document
    {
        $relativePath = 'documents/' . $filename;
        Storage::put($relativePath, $content);

        return factory(Document::class)->create([
            'path' => $relativePath,
            'size' => strlen($content),
            'extension' => $dbExtension ?? pathinfo($filename, PATHINFO_EXTENSION),
            'is_public' => true,
        ]);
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
    public function 危険な形式または偽装されたファイルは全4エンドポイントでダウンロード強制とnosniffになる(
        string $filename,
        string $content,
        ?string $dbExtension
    ): void {
        if ($dbExtension === null) {
            $this->storeAnswerUpload($filename, $content);

            $userUploadResponse = $this->actingAs($this->user)->get(route('forms.answers.uploads.show', [
                'form' => $this->form,
                'answer' => $this->answer,
                'question' => $this->question,
            ]));
            $this->assertForcedDownload($userUploadResponse);

            $staffUploadResponse = $this->actingAs($this->staff)
                ->withSession(['staff_authorized' => true])
                ->get(route('staff.forms.answers.uploads.show', [
                    'form' => $this->form,
                    'answer' => $this->answer,
                    'question' => $this->question,
                ]));
            $this->assertForcedDownload($staffUploadResponse);
        }

        $document = $this->createDocument($filename, $content, $dbExtension);

        $userDocumentResponse = $this->actingAs($this->user)->get(route('documents.show', [
            'document' => $document,
        ]));
        $this->assertForcedDownload($userDocumentResponse);

        $staffDocumentResponse = $this->actingAs($this->staff)
            ->withSession(['staff_authorized' => true])
            ->get(route('staff.documents.show', [
                'document' => $document,
            ]));
        $this->assertForcedDownload($staffDocumentResponse);
    }

    #[Test]
    public function html拡張子にPNG中身を入れたファイルもダウンロード強制になる(): void
    {
        $png = $this->samplePngBytes();
        $this->storeAnswerUpload('fake.html', $png);

        $response = $this->actingAs($this->user)->get(route('forms.answers.uploads.show', [
            'form' => $this->form,
            'answer' => $this->answer,
            'question' => $this->question,
        ]));

        $this->assertForcedDownload($response);
    }

    #[Test]
    public function 安全なPNGとPDFは全4エンドポイントでインライン表示されnosniffが付く(): void
    {
        $cases = [
            ['photo.png', $this->samplePngBytes(), 'image/png'],
            ['guide.pdf', $this->samplePdfBytes(), 'application/pdf'],
        ];

        foreach ($cases as [$filename, $content, $expectedMime]) {
            $this->storeAnswerUpload($filename, $content);

            $userUploadResponse = $this->actingAs($this->user)->get(route('forms.answers.uploads.show', [
                'form' => $this->form,
                'answer' => $this->answer,
                'question' => $this->question,
            ]));
            $this->assertSafeInline($userUploadResponse, $expectedMime);

            $staffUploadResponse = $this->actingAs($this->staff)
                ->withSession(['staff_authorized' => true])
                ->get(route('staff.forms.answers.uploads.show', [
                    'form' => $this->form,
                    'answer' => $this->answer,
                    'question' => $this->question,
                ]));
            $this->assertSafeInline($staffUploadResponse, $expectedMime);

            $document = $this->createDocument($filename, $content);

            $userDocumentResponse = $this->actingAs($this->user)->get(route('documents.show', [
                'document' => $document,
            ]));
            $this->assertSafeInline($userDocumentResponse, $expectedMime);

            $staffDocumentResponse = $this->actingAs($this->staff)
                ->withSession(['staff_authorized' => true])
                ->get(route('staff.documents.show', [
                    'document' => $document,
                ]));
            $this->assertSafeInline($staffDocumentResponse, $expectedMime);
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
