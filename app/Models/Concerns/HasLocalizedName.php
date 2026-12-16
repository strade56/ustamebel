<?php

namespace App\Models\Concerns;

trait HasLocalizedName
{
    public function localizedName(?string $locale = null): string
    {
        $name = (array) $this->name;

        return $name[$locale ?? app()->getLocale()] ?? $name['uz'] ?? '';
    }
}
