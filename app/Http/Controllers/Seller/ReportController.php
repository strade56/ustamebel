<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Review;
use App\Models\Seller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Usta hisobotlari: oxirgi 6 oy bo‘yicha takliflar, yutilgan buyurtmalar, yopilgan buyurtmalar aylanmasi va o‘rtacha baho. */
class ReportController extends Controller
{
    private const MONTHS = 6;

    public function show(Request $request): Response
    {
        return Inertia::render('Seller/Reports', ['rows' => $this->rows(FeedController::seller($request))]);
    }

    public function csv(Request $request): StreamedResponse
    {
        $rows = $this->rows(FeedController::seller($request));

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // Excel UTF-8
            fputcsv($out, array_map(fn (string $k) => __($k), ['reports.month', 'reports.offers', 'reports.won_n', 'reports.won_pct', 'reports.closed', 'reports.turnover_som', 'reports.rating', 'master.reviews']), ',', '"', '');
            foreach ($rows as $r) {
                fputcsv($out, [$r['month'], $r['offers'], $r['won'], $r['conversion'], $r['closed'], $r['turnover'] / 100, $r['rating'], $r['reviews']], ',', '"', '');
            }
            fclose($out);
        }, 'hisobot-'.now()->format('Y-m').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return list<array{month: string, offers: int, won: int, conversion: int|null, closed: int, turnover: int, rating: float|null, reviews: int}> */
    private function rows(Seller $seller): array
    {
        $start = now()->startOfMonth()->subMonths(self::MONTHS - 1);
        $key = fn (?\DateTimeInterface $d) => $d?->format('Y-m');

        $offers = Offer::where('seller_id', $seller->id)->where('created_at', '>=', $start)->get(['status', 'created_at'])->groupBy(fn (Offer $o) => $key($o->created_at));
        $closed = Order::where('seller_id', $seller->id)->where('status', 'closed')->where('closed_at', '>=', $start)->get(['total_tiyin', 'closed_at'])->groupBy(fn (Order $o) => $key($o->closed_at));
        $reviews = Review::where('seller_id', $seller->id)->where('created_at', '>=', $start)->get(['rating', 'created_at'])->groupBy(fn (Review $r) => $key($r->created_at));

        $rows = [];
        for ($i = 0; $i < self::MONTHS; $i++) {
            $m = $start->copy()->addMonths($i)->format('Y-m');
            $o = $offers->get($m, collect());
            $won = $o->where('status', 'selected')->count();
            $rev = $reviews->get($m, collect());
            $rows[] = [
                'month' => $m,
                'offers' => $o->count(),
                'won' => $won,
                'conversion' => $o->count() ? (int) round($won / $o->count() * 100) : null,
                'closed' => $closed->get($m, collect())->count(),
                'turnover' => (int) $closed->get($m, collect())->sum('total_tiyin'),
                'rating' => $rev->count() ? round((float) $rev->avg('rating'), 1) : null,
                'reviews' => $rev->count(),
            ];
        }

        return array_reverse($rows);
    }
}
