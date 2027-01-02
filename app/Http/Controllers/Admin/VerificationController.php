<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Sellers\SellerVerificationService;
use App\Http\Controllers\Controller;
use App\Http\Presenters\AdminVerification;
use App\Models\AuditLog;
use App\Models\Seller;
use App\Models\SellerDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class VerificationController extends Controller
{
    public function index(Request $request, AdminVerification $page): Response
    {
        return Inertia::render('Admin/Verification', $page->build((string) $request->query('tab', 'pending'), $request->integer('ariza') ?: null));
    }

    public function approve(Request $request, Seller $seller, SellerVerificationService $service): RedirectResponse
    {
        $data = $request->validate(['identity' => ['accepted'], 'note' => ['nullable', 'string', 'max:1000']]);
        $service->approve($seller, $request->user(), $data['note'] ?? null);

        return $this->done('verify.done.verified');
    }

    public function info(Request $request, Seller $seller, SellerVerificationService $service): RedirectResponse
    {
        $service->requestInfo($seller, $request->user(), $request->validate(['note' => ['required', 'string', 'max:1000']])['note']);

        return $this->done('verify.done.needs_info');
    }

    public function reject(Request $request, Seller $seller, SellerVerificationService $service): RedirectResponse
    {
        $service->reject($seller, $request->user(), $request->validate(['note' => ['required', 'string', 'max:1000']])['note']);

        return $this->done('verify.done.rejected');
    }

    /** Shaxsiy hujjat fayli — faqat moderator/admin (route middleware), maxfiy diskdan. */
    public function file(Request $request, Media $media): HttpResponse
    {
        abort_unless($media->model instanceof SellerDocument, 404);
        AuditLog::record('kyc.file_viewed', $media->model, ['meta' => ['media_id' => $media->id]]);

        $body = SellerDocument::decrypted($media);

        return $body === null ? $media->toInlineResponse($request)
            : response($body, 200, ['Content-Type' => $media->getCustomProperty('mime'), 'Content-Disposition' => 'inline', 'Cache-Control' => 'private, no-store']);
    }

    private function done(string $key): RedirectResponse
    {
        return to_route('admin.verification')->with('status', __($key));
    }
}
