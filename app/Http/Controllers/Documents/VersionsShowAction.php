<?php

namespace App\Http\Controllers\Documents;

use Storage;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\Controller;
use App\Eloquents\Document;
use App\Eloquents\DocumentVersion;
use App\Services\Circles\SelectorService;
use App\Services\Utils\SafeFileResponseService;

class VersionsShowAction extends Controller
{
    /**
     * @var SelectorService
     */
    private $selectorService;

    public function __construct(SelectorService $selectorService)
    {
        $this->selectorService = $selectorService;
    }

    public function __invoke(
        Document $document,
        DocumentVersion $version,
        SafeFileResponseService $safeFileResponseService
    ) {
        $isVisible = Document::whereKey($document->id)
            ->visibleTo(Auth::user(), $this->selectorService->getCircle())
            ->exists();

        if (!$isVisible) {
            abort(404);
            return;
        }

        $path = Storage::path($version->path);
        abort_if(!is_file($path), 404);

        return $safeFileResponseService->makeResponse($path, $version->extension);
    }
}
