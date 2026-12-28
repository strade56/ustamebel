<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\District;
use App\Models\FurnitureType;
use App\Models\Plan;
use App\Models\Seller;
use App\Models\Subscription;
use App\Support\NoLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** “Usta bo‘lish”: kirgan foydalanuvchi ariza to‘ldiradi → draft usta + `seller` roli; keyin hujjatlar profil sahifasida. */
class OnboardingController extends Controller
{
    public function create(Request $request): Response|RedirectResponse
    {
        abort_if($request->user()->hasAnyRole(['moderator', 'admin', 'measurer', 'installer']), 403);
        if ($request->user()->seller) {
            return to_route('seller.profile');
        }

        return Inertia::render('Seller/Onboarding', [
            'districts' => District::orderBy('sort')->get()->map(fn (District $d) => ['value' => $d->id, 'label' => $d->localizedName()]),
            'types' => FurnitureType::orderBy('sort')->get()->map(fn (FurnitureType $t) => ['value' => $t->id, 'label' => $t->localizedName()]),
            'name' => $request->user()->name,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user->hasAnyRole(['moderator', 'admin', 'measurer', 'installer']), 403);
        if ($user->seller) {
            return to_route('seller.profile');
        }

        $data = $request->validate([
            'owner' => ['required', 'string', 'min:2', 'max:60'],
            'brand_name' => ['required', 'string', 'min:2', 'max:80', NoLink::RULE],
            'legal_type' => ['required', Rule::in(['yatt', 'mchj'])],
            'stir' => ['required', 'digits:9'],
            'district_id' => ['required', 'integer', Rule::exists('districts', 'id')],
            'workshop_address' => ['required', 'string', 'max:255'],
            'areas' => ['required', 'array', 'min:1'],
            'areas.*' => ['integer', Rule::exists('districts', 'id')],
            'types' => ['required', 'array', 'min:1'],
            'types.*' => ['integer', Rule::exists('furniture_types', 'id')],
        ]);

        DB::transaction(function () use ($user, $data) {
            $user->update(['name' => trim($data['owner'])]);
            $seller = Seller::create([
                'user_id' => $user->id,
                'brand_name' => trim($data['brand_name']),
                'legal_type' => $data['legal_type'],
                'stir' => $data['stir'],
                'district_id' => $data['district_id'],
                'workshop_address' => trim($data['workshop_address']),
                'status' => 'draft',
            ]);
            $seller->serviceAreas()->sync($data['areas']);
            $seller->furnitureTypes()->sync($data['types']);
            Subscription::create(['seller_id' => $seller->id, 'plan_id' => Plan::where('code', 'free')->value('id'), 'starts_at' => now()]);
            $user->assignRole('seller');
            AuditLog::record('seller.registered', $seller);
        });

        return to_route('seller.profile')->with('status', __('onboarding.done'));
    }
}
