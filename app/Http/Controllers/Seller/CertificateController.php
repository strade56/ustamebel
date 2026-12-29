<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\SellerCertificate;
use App\Support\ImageScrub;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CertificateController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $seller = FeedController::seller($request);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:80'],
            'issuer' => ['nullable', 'string', 'max:80'],
            'year' => ['nullable', 'integer', 'between:1980,'.now()->year],
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
        ]);
        if ($seller->certificates()->count() >= SellerCertificate::MAX_PER_SELLER) {
            throw ValidationException::withMessages(['file' => __('certificate.limit', ['n' => SellerCertificate::MAX_PER_SELLER])]);
        }

        $cert = $seller->certificates()->create(collect($data)->except('file')->all());
        $file = $request->file('file');
        if ($file->getMimeType() === 'application/pdf') {
            $cert->addMedia($file)->usingFileName(Str::random(20).'.pdf')->toMediaCollection('file');
        } else {
            // ommaviy rasm: EXIF tozalanadi
            [$clean, $ext] = ImageScrub::clean($file, 'file');
            $cert->addMedia($clean)->usingFileName(Str::random(20).'.'.$ext)->toMediaCollection('file');
        }
        AuditLog::record('seller.certificate_uploaded', $cert);

        return back()->with('status', __('certificate.sent'));
    }

    public function destroy(Request $request, SellerCertificate $certificate): RedirectResponse
    {
        abort_unless($certificate->seller_id === FeedController::seller($request)->id, 404);
        AuditLog::record('seller.certificate_deleted', $certificate, ['meta' => ['title' => $certificate->title]]);
        $certificate->delete();

        return back();
    }
}
