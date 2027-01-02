<?php

namespace App\Http\Presenters;

use App\Domain\Sellers\SellerVerificationService;
use App\Models\Seller;
use App\Models\SellerDocument;
use App\Support\Dates;

/** Admin-tekshirish: navbat (SLA bo‘yicha) va tanlangan ariza tafsiloti. */
class AdminVerification
{
    public const TABS = ['pending', 'needs_info', 'rejected'];

    /** @return array<string, mixed> */
    public function build(string $tab, ?int $selected): array
    {
        $tab = in_array($tab, self::TABS, true) ? $tab : 'pending';
        $counts = Seller::whereIn('status', self::TABS)->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');
        $sellers = Seller::with('district', 'documents', 'user', 'portfolio')->where('status', $tab)->get()
            ->sortBy(fn (Seller $s) => SellerVerificationService::deadline($s)->timestamp)->values();
        $current = $sellers->firstWhere('id', $selected) ?? $sellers->first();

        return [
            'tab' => $tab,
            'counts' => ['pending' => (int) ($counts['pending'] ?? 0), 'needs_info' => (int) ($counts['needs_info'] ?? 0), 'rejected' => (int) ($counts['rejected'] ?? 0)],
            'rows' => $sellers->map(fn (Seller $s) => [
                'id' => $s->id,
                'name' => $s->brand_name,
                'district' => $s->district?->localizedName() ?? '',
                'arrived' => Dates::day($s->submitted_at ?? $s->created_at),
                'docs' => $s->documents->count(),
                'docsTotal' => count(SellerDocument::TYPES),
                'sla' => $this->sla($s),
            ]),
            'selected' => $current ? $this->detail($current) : null,
        ];
    }

    /**
     * Soat hisobida qolgan vaqt va SLA oshganmi.
     *
     * @return array{hours: int, late: bool}
     */
    private function sla(Seller $s): array
    {
        $hours = (int) floor(now()->diffInMinutes(SellerVerificationService::deadline($s), false) / 60);

        return ['hours' => max($hours, 0), 'late' => $hours < 0];
    }

    /** @return array<string, mixed> */
    private function detail(Seller $s): array
    {
        $docs = $s->documents->keyBy('type');
        // shortcut: STIR shifrlangan, SQL bilan qidirib bo‘lmaydi — hamma usta o‘qiladi; minglab usta bo‘lsa HMAC ustuni qo‘shing
        $twin = $s->stir ? Seller::whereKeyNot($s->id)->whereNotNull('stir')->select(['id', 'brand_name', 'stir'])->cursor()->first(fn (Seller $o) => $o->stir === $s->stir) : null;

        return [
            'id' => $s->id,
            'name' => $s->brand_name,
            'owner' => (string) $s->user->name,
            'phone' => $s->user->phone,
            'district' => $s->district?->localizedName() ?? '',
            'address' => $s->workshop_address,
            'status' => $s->status,
            'note' => $s->review_note,
            'sla' => $this->sla($s),
            'documents' => collect(SellerDocument::TYPES)->map(fn (string $t) => [
                'type' => $t,
                'status' => $docs->get($t)?->status,
                'url' => ($m = $docs->get($t)?->getFirstMedia('file')) ? route('admin.verification.file', $m) : null,
            ])->values(),
            'checks' => [
                ['key' => 'stir', 'ok' => filled($s->stir), 'value' => $s->stir ? mb_strtoupper((string) $s->legal_type).' · '.$s->stir : null],
                ...($twin ? [['key' => 'stir_twin', 'ok' => false, 'value' => $twin->brand_name]] : []),
                ['key' => 'docs', 'ok' => $docs->count() === count(SellerDocument::TYPES), 'value' => $docs->count().'/'.count(SellerDocument::TYPES)],
                ['key' => 'portfolio', 'ok' => $s->portfolio->count() >= 6, 'value' => (string) $s->portfolio->count()],
                ['key' => 'address', 'ok' => filled($s->workshop_address), 'value' => null],
                ['key' => 'telegram', 'ok' => $s->user->telegram_chat_id !== null, 'value' => null],
            ],
        ];
    }
}
