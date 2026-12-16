<?php

if (! function_exists('initials')) {
    /** "Akmal Mebel" -> "AM" */
    function initials(string $name): string
    {
        $words = preg_split('/\s+/u', trim($name)) ?: [];

        return mb_strtoupper(implode('', array_map(fn ($w) => mb_substr($w, 0, 1), array_slice($words, 0, 2))));
    }
}

if (! function_exists('validation_attributes')) {
    /**
     * Laravel attribute nomlarini faqat PHP guruh fayldan oladi (validation.attributes),
     * JSON’dagi "validation.attributes.*" kalitlarini emas — shu yerda JSON’dan yig‘amiz.
     *
     * @return array<string, string>
     */
    function validation_attributes(string $locale): array
    {
        $json = json_decode((string) file_get_contents(lang_path("$locale.json")), true);
        $out = [];
        foreach ($json as $key => $value) {
            if (str_starts_with($key, 'validation.attributes.')) {
                $out[substr($key, strlen('validation.attributes.'))] = $value;
            }
        }

        return $out;
    }
}
