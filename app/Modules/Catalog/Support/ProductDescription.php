<?php

namespace App\Modules\Catalog\Support;

use App\Modules\Shared\Support\TextNormalizer;

/**
 * Gives structure to the plain-text product descriptions without rewriting them:
 * known headings open a section, short lines under one become a list and
 * consecutive "Voltaje: 9 V" lines become a specification table. Text that does
 * not follow the pattern stays as it was written.
 */
final class ProductDescription
{
    /** Normalized lines that act as headings in the catalog texts. */
    private const array HEADINGS = [
        'advertencias', 'advertencias y precauciones', 'aplicaciones', 'beneficios',
        'caracteristicas', 'caracteristicas principales', 'contenido', 'contraindicaciones',
        'descripcion', 'dimensiones', 'especificaciones', 'especificaciones tecnicas', 'garantia',
        'incluye', 'indicaciones', 'instrucciones de uso', 'modelos y resistencias', 'modo de uso',
        'observaciones', 'precauciones', 'presentacion', 'recomendaciones', 'recomendaciones de uso',
        'resistencias y colores', 'tiempos de calentamiento', 'uso en calor', 'uso en frio', 'usos',
        'usos recomendados', 'usos y aplicaciones', 'usos y beneficios',
    ];

    private const int LIST_LINE_MAX = 220;

    /**
     * @return list<array{title: ?string, blocks: list<array{type: 'text', text: string}|array{type: 'list', items: list<string>}|array{type: 'specs', rows: list<array{0: string, 1: string}>}>}>
     */
    public static function sections(?string $description, string $productName = ''): array
    {
        $lines = array_map('trim', preg_split('/\R/u', trim((string) $description)) ?: []);

        if ($lines !== [] && self::repeatsName($lines[0], $productName)) {
            array_shift($lines);
        }

        $groups = [['title' => null, 'lines' => []]];

        foreach ($lines as $line) {
            $key = rtrim(TextNormalizer::normalize($line), ': ');

            if ($key === 'ficha tecnica') {
                continue;
            }

            if (in_array($key, self::HEADINGS, true)) {
                $groups[] = ['title' => rtrim($line, ': '), 'lines' => []];

                continue;
            }

            $groups[count($groups) - 1]['lines'][] = $line;
        }

        $sections = [];

        foreach ($groups as $group) {
            $blocks = self::blocks($group['lines'], $group['title']);

            if ($blocks !== [] || $group['title'] !== null) {
                $sections[] = ['title' => $group['title'], 'blocks' => $blocks];
            }
        }

        return $sections;
    }

    /** "ADAPTADOR" above a product already titled "ADAPTADOR ELECTRO…" adds nothing. */
    private static function repeatsName(string $line, string $productName): bool
    {
        $words = TextNormalizer::tokenize($line);

        return $words !== [] && array_diff($words, TextNormalizer::tokenize($productName)) === [];
    }

    /**
     * @param  list<string>  $lines
     * @return list<array<string, mixed>>
     */
    private static function blocks(array $lines, ?string $title): array
    {
        $filled = array_values(array_filter($lines, static fn (string $line): bool => $line !== ''));
        $isProse = $title === null
            || TextNormalizer::normalize($title) === 'descripcion'
            || count($filled) < 2
            || max(array_map('mb_strlen', $filled)) > self::LIST_LINE_MAX;

        if (! $isProse) {
            $rows = array_filter(array_map(self::spec(...), $filled));

            return count($rows) === count($filled)
                ? [['type' => 'specs', 'rows' => array_values($rows)]]
                : [['type' => 'list', 'items' => $filled]];
        }

        return self::proseBlocks($lines);
    }

    /**
     * @param  list<string>  $lines
     * @return list<array<string, mixed>>
     */
    private static function proseBlocks(array $lines): array
    {
        $blocks = [];
        $openText = null;
        $count = count($lines);

        for ($i = 0; $i < $count; $i++) {
            $rows = [];

            for ($j = $i; $j < $count && ($row = self::spec($lines[$j])) !== null; $j++) {
                $rows[] = $row;
            }

            if (count($rows) >= 2) {
                $blocks[] = ['type' => 'specs', 'rows' => $rows];
                $openText = null;
                $i = $j - 1;
            } elseif ($lines[$i] === '') {
                $openText = null;
            } elseif ($openText === null) {
                $openText = count($blocks);
                $blocks[] = ['type' => 'text', 'text' => $lines[$i]];
            } else {
                $blocks[$openText]['text'] .= "\n".$lines[$i];
            }
        }

        return $blocks;
    }

    /**
     * @return array{0: string, 1: string}|null
     */
    private static function spec(string $line): ?array
    {
        return preg_match('/^([^:]{2,40}):\s+(\S.{0,119})$/u', $line, $match) === 1
            ? [trim($match[1]), $match[2]]
            : null;
    }
}
