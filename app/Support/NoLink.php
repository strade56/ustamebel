<?php

namespace App\Support;

/** Ism va brend nomi rasmiy Telegram/SMS xabarlariga qo‘yiladi: unda havola bo‘lmasin (SEC-108). */
final class NoLink
{
    public const RULE = 'not_regex:~https?:|www\.|@|\.(uz|ru|com|net|org|me|io|info|su|kz|xyz|site|online|shop|link|top)\b~iu';
}
