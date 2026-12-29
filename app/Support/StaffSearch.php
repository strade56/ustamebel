<?php

namespace App\Support;

use Illuminate\Http\Request;

/** Admin ro‘yxatlaridagi `q` qidiruvi: matn LIKE belgilaridan tozalanadi, telefon kamida 4 raqamdan boshlab qidiriladi. */
class StaffSearch
{
    public readonly string $q;

    public readonly string $like;

    private readonly string $digits;

    public function __construct(Request $request)
    {
        $this->q = trim((string) $request->string('q')->limit(60, ''));
        $this->like = '%'.addcslashes($this->q, '%_\\').'%';
        $this->digits = (string) preg_replace('/\D/', '', $this->q);
    }

    /** `name` yoki telefon bo‘yicha: users so‘rovi (whereHas ichida ham). */
    public function user(mixed $query): void
    {
        $query->whereLike('name', $this->like);
        $this->phone($query);
    }

    public function phone(mixed $query): void
    {
        if (strlen($this->digits) >= 4) {
            $query->orWhereLike('phone', "%{$this->digits}%");
        }
    }
}
