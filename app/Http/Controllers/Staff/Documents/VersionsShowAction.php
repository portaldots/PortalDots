<?php

namespace App\Http\Controllers\Staff\Documents;

use Storage;
use App\Http\Controllers\Controller;
use App\Eloquents\Document;
use App\Eloquents\DocumentVersion;
use App\Services\Utils\SafeFileResponseService;

class VersionsShowAction extends Controller
{
    public function __invoke(
        Document $document,
        DocumentVersion $version,
        SafeFileResponseService $safeFileResponseService
    ) {
        $path = Storage::path($version->path);
        abort_if(!is_file($path), 404);

        return $safeFileResponseService->makeResponse($path, $version->extension);
    }
}
