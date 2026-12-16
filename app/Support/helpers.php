<?php

if (! function_exists('initials')) {
    /** "Akmal Mebel" -> "AM" */
    function initials(string $name): string
    {
        $words = preg_split('/\s+/u', trim($name)) ?: [];

        return mb_strtoupper(implode('', array_map(fn ($w) => mb_substr($w, 0, 1), array_slice($words, 0, 2))));
    }
}
