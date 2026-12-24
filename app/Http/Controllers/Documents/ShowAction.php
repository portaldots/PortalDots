<?php

namespace App\Http\Controllers\Documents;

use Storage;
use App\Http\Controllers\Controller;
use App\Eloquents\Document;
use App\Services\Utils\SafeFileResponseService;

class ShowAction extends Controller
{
    public function __invoke(Document $document, SafeFileResponseService $safeFileResponseService)
    {
        if (!$document->is_public) {
            abort(404);
            return;
        }

        $path = Storage::path($document->path);
        abort_if(!is_file($path), 404);

        return $safeFileResponseService->makeResponse($path, $document->extension);
    }
}
