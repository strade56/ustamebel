<?php

namespace App\Http\Controllers;

use App\Models\Seller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class MasterFavoriteController extends Controller
{
    public function index(Request $request): Response
    {
        $ids = DB::table('seller_favorites')->where('user_id', $request->user()->id)->orderByDesc('created_at')->pluck('seller_id');

        return Inertia::render('Masters/Favorites', [
            'masters' => Seller::with('district')->where('status', 'verified')->whereIn('id', $ids)->get()
                ->sortBy(fn (Seller $s) => $ids->search($s->id))->map(fn (Seller $s) => $s->summary())->values(),
        ]);
    }

    /** Saralanganlarga qo‘shadi yoki olib tashlaydi. */
    public function toggle(Request $request, Seller $seller): RedirectResponse
    {
        abort_unless($seller->isVerified(), 404);
        $q = DB::table('seller_favorites')->where('user_id', $request->user()->id)->where('seller_id', $seller->id);
        $q->exists() ? $q->delete() : DB::table('seller_favorites')->insert(['user_id' => $request->user()->id, 'seller_id' => $seller->id]);

        return back();
    }
}
