<?php

namespace App\View\Support;

use Illuminate\Support\Str;

/**
 * Browser tab title: the heading of the page, so several open tabs can be told apart.
 */
final class PageTitle
{
    private const SITE = 'Portal Distribuidores';

    public static function from(mixed ...$html): string
    {
        foreach ($html as $part) {
            if (preg_match('/<h1\b[^>]*>(.*?)<\/h1>/su', (string) $part, $match) === 1) {
                $heading = Str::squish(html_entity_decode(strip_tags($match[1]), ENT_QUOTES | ENT_HTML5));

                if ($heading !== '') {
                    return $heading.' | '.self::SITE;
                }
            }
        }

        return self::SITE;
    }
}
