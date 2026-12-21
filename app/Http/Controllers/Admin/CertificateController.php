<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Sellers\SellerNotifier;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\SellerCertificate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CertificateController extends Controller
{
    public function __construct(private SellerNotifier $notifier) {}

    public function index(): Response
    {
        return Inertia::render('Admin/Certificates', [
            'rows' => SellerCertificate::with('seller')->where('status', 'pending')->oldest('id')->get()->map(fn (SellerCertificate $c) => [
                'id' => $c->id,
                'seller' => $c->seller->brand_name,
                'title' => $c->title,
                'issuer' => $c->issuer,
                'year' => $c->year,
                'date' => $c->created_at?->format('d.m.Y H:i'),
                'url' => route('admin.certificates.file', $c),
            ]),
        ]);
    }

    public function file(Request $request, SellerCertificate $certificate): StreamedResponse
    {
        $media = $certificate->getFirstMedia('file');
        abort_if($media === null, 404);
        AuditLog::record('certificate.file_viewed', $certificate, ['meta' => ['media_id' => $media->id]]);

        return $media->toInlineResponse($request);
    }

    public function decide(Request $request, SellerCertificate $certificate): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'reason' => ['required_if:decision,reject', 'nullable', 'string', 'min:3', 'max:255'],
        ]);
        $approve = $data['decision'] === 'approve';
        $certificate->update([
            'status' => $approve ? 'approved' : 'rejected',
            'reject_reason' => $approve ? null : $data['reason'],
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);
        AuditLog::record('seller.certificate_'.$data['decision'], $certificate);
        $this->notifier->notify($certificate->seller, $approve ? 'certificate_approved' : 'certificate_rejected', ['title' => $certificate->title, 'reason' => (string) $certificate->reject_reason]);

        return back();
    }
}
