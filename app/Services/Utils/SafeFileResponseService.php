<?php

declare(strict_types=1);

namespace App\Services\Utils;

use finfo;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\File as SymfonyFile;

class SafeFileResponseService
{
    /**
     * ブラウザーでインライン表示するとスクリプト実行等の恐れがある拡張子（小文字）
     *
     * @var array<int, string>
     */
    private const DANGEROUS_EXTENSIONS = [
        'html',
        'htm',
        'shtml',
        'shtm',
        'xhtml',
        'xht',
        'mhtml',
        'mht',
        'svg',
        'svgz',
        'xml',
        'xsl',
        'xslt',
        'xsd',
        'dtd',
        'mml',
        'mathml',
        'rss',
        'atom',
        'rdf',
        'plist',
        'xbl',
        'js',
        'mjs',
        'cjs',
        'swf',
        'hta',
        'htc',
        'jnlp',
        'wml',
        'wmls',
    ];

    /**
     * ブラウザーでインライン表示するとスクリプト実行等の恐れがある MIME タイプ
     *
     * @var array<int, string>
     */
    private const DANGEROUS_MIMES = [
        'text/html',
        'application/xhtml+xml',
        'application/xhtml',
        'image/svg+xml',
        'image/svg',
        'text/xml',
        'application/xml',
        'text/xsl',
        'text/javascript',
        'application/javascript',
        'application/x-javascript',
        'application/ecmascript',
        'text/ecmascript',
        'message/rfc822',
        'multipart/related',
        'application/x-shockwave-flash',
        'application/x-silverlight-app',
        'application/x-java-jnlp-file',
        'text/vnd.wap.wml',
        'text/vnd.wap.wmlscript',
    ];

    /**
     * 実バイト列から安全にインライン表示できると確認済みの画像・PDF の MIME タイプ
     * （XMP 等のメタデータ断片による誤検知を避けるため、中身のスキャン対象外とする）
     *
     * @var array<int, string>
     */
    private const SAFE_INLINE_BINARY_MIMES = [
        'image/png',
        'image/jpeg',
        'image/gif',
        'image/webp',
        'image/avif',
        'image/bmp',
        'image/x-icon',
        'image/vnd.microsoft.icon',
        'application/pdf',
    ];

    private const SNIFF_BYTES = 4096;

    /**
     * 拡張子・実ファイルの MIME タイプ・ファイル先頭 4096 バイト内の中身を確認し、
     * スクリプトが動きうる形式は強制ダウンロード、それ以外はインライン表示で返す。
     * いずれの場合も X-Content-Type-Options: nosniff と Cache-Control: private, no-store を付与する。
     */
    public function makeResponse(string $fullPath, ?string $originalExtension = null): BinaryFileResponse
    {
        if ($this->shouldForceDownload($fullPath, $originalExtension)) {
            $response = response()->download($fullPath, basename($fullPath), [
                'Content-Type' => 'application/octet-stream',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        } else {
            $response = response()->file($fullPath, [
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        // BinaryFileResponse のコンストラクタが既定で public を付与するため生成後に上書きする
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    public function shouldForceDownload(string $fullPath, ?string $originalExtension = null): bool
    {
        if (
            $this->isDangerousExtension(pathinfo($fullPath, PATHINFO_EXTENSION)) ||
            $this->isDangerousExtension($originalExtension)
        ) {
            return true;
        }

        $finfoMime = $this->detectFinfoMime($fullPath);
        if ($this->isDangerousMime($finfoMime)) {
            return true;
        }

        $symfonyMime = $this->detectSymfonyMime($fullPath);
        if ($this->isDangerousMime($symfonyMime)) {
            return true;
        }

        if ($finfoMime !== null && in_array($finfoMime, self::SAFE_INLINE_BINARY_MIMES, true)) {
            return false;
        }

        return $this->containsDangerousMarkupInHead($fullPath);
    }

    private function isDangerousExtension(?string $extension): bool
    {
        if ($extension === null) {
            return false;
        }

        $normalized = strtolower(ltrim(trim($extension), '.'));
        if ($normalized === '') {
            return false;
        }

        return in_array($normalized, self::DANGEROUS_EXTENSIONS, true);
    }

    private function detectFinfoMime(string $fullPath): ?string
    {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($fullPath);
        if (!is_string($mime) || $mime === '') {
            return null;
        }

        return $this->normalizeMime($mime);
    }

    private function detectSymfonyMime(string $fullPath): ?string
    {
        $mime = (new SymfonyFile($fullPath))->getMimeType();
        if (!is_string($mime) || $mime === '') {
            return null;
        }

        return $this->normalizeMime($mime);
    }

    private function normalizeMime(string $mime): string
    {
        $parts = explode(';', strtolower(trim($mime)));
        return trim($parts[0]);
    }

    private function isDangerousMime(?string $mime): bool
    {
        if ($mime === null || $mime === '') {
            return false;
        }

        if (in_array($mime, self::DANGEROUS_MIMES, true)) {
            return true;
        }

        return str_ends_with($mime, '+xml')
            || str_contains($mime, 'html')
            || str_contains($mime, 'svg');
    }

    /**
     * ファイル先頭 SNIFF_BYTES バイト内に危険な HTML・SVG・XML のマークアップが含まれるか判定する
     */
    private function containsDangerousMarkupInHead(string $fullPath): bool
    {
        $handle = @fopen($fullPath, 'rb');
        if ($handle === false) {
            return true;
        }

        $head = fread($handle, self::SNIFF_BYTES);
        fclose($handle);

        if (!is_string($head) || $head === '') {
            return false;
        }

        // UTF-16 BOM 付き偽装ファイルも検査できるよう UTF-8 へ変換する
        if (str_starts_with($head, "\xFF\xFE")) {
            $head = (string) mb_convert_encoding(substr($head, 2), 'UTF-8', 'UTF-16LE');
        } elseif (str_starts_with($head, "\xFE\xFF")) {
            $head = (string) mb_convert_encoding(substr($head, 2), 'UTF-8', 'UTF-16BE');
        } elseif (str_starts_with($head, "\xEF\xBB\xBF")) {
            $head = substr($head, 3);
        }

        $head = ltrim($head, " \t\r\n\0\x0B");
        if ($head === '') {
            return false;
        }

        $pattern = '/(?:'
            . '<!doctype\s+html\b'
            . '|<\?xml\b'
            . '|<!entity\b'
            . '|<(?:html|head|body|script|svg|xhtml|iframe|object|embed|math|frameset)\b'
            . '|xmlns\s*=\s*["\']https?:\/\/www\.w3\.org\/(?:1999\/xhtml|2000\/svg)'
            . ')/i';

        return preg_match($pattern, $head) === 1;
    }
}
