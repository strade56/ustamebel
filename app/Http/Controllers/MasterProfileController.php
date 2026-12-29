<?php

namespace App\Http\Controllers;

use App\Http\Presenters\MasterProfilePage;
use App\Models\Review;
use App\Models\Seller;
use App\Models\SellerCertificate;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MasterProfileController extends Controller
{
    public function __invoke(Request $request, Seller $seller, MasterProfilePage $page): Response
    {
        abort_unless($seller->isVerified(), 404);

        return Inertia::render('Masters/Show', $page->build($seller, $request->user(), $request->integer('baho'), $request->boolean('foto')))
            ->withViewData('og', $page->og($seller)); // Telegram va qidiruv robotlari JS ishlatmaydi (UX-121)
    }

    /** Sharh fotolari maxfiy diskda; faqat tasdiqlangan ustaning o‘z sharhi uchun ommaviy beriladi. */
    public function reviewPhoto(Request $request, Seller $seller, Media $media): StreamedResponse
    {
        abort_unless($seller->isVerified(), 404);
        $review = $media->model;
        abort_unless($review instanceof Review && $review->seller_id === $seller->id && $media->collection_name === 'photos', 404);

        return $media->toInlineResponse($request);
    }

    /** Sertifikat fayli maxfiy diskda; faqat tasdiqlangan ustaning tasdiqlangan sertifikati ommaviy beriladi. */
    public function certificateFile(Request $request, Seller $seller, SellerCertificate $certificate): StreamedResponse
    {
        abort_unless($seller->isVerified() && $certificate->seller_id === $seller->id && $certificate->status === 'approved', 404);
        $media = $certificate->getFirstMedia('file');
        abort_if($media === null, 404);

        return $media->toInlineResponse($request);
    }
}
