<?php

namespace App\Modules\Catalog\Support;

/**
 * Reads the product CSV as people save it from Excel: separated by ";", "," or tabs,
 * in UTF-8, UTF-16 or Windows ("ANSI") encoding, with Spanish or English headings.
 */
final class ProductCsvReader
{
    private const HEADINGS = [
        'action' => ['action', 'accion'],
        'sku' => ['sku', 'codigo', 'referencia'],
        'name' => ['name', 'nombre', 'producto'],
        'brand' => ['brand', 'marca'],
        'description' => ['description', 'descripcion'],
        'category_id' => ['category_id', 'category', 'categoria'],
        'price' => ['price', 'precio_oro', 'oro'],
        'silver_price' => ['silver_price', 'precio_plata', 'plata'],
        'stock' => ['stock', 'existencias', 'unidades'],
        'is_active' => ['is_active', 'activo', 'publicado'],
        'is_vat_excluded' => ['is_vat_excluded', 'iva_excluido', 'excluido_de_iva'],
    ];

    /**
     * @return array{error: string|null, ignored_columns: list<string>, skipped: int, rows: list<array{row: int, cells: array<string, string>}>}
     */
    public function read(string $path): array
    {
        $result = ['error' => null, 'ignored_columns' => [], 'skipped' => 0, 'rows' => []];
        $text = $this->toUtf8((string) file_get_contents($path));

        if (trim($text) === '') {
            return ['error' => 'El archivo está vacío.'] + $result;
        }

        $stream = fopen('php://temp', 'r+b');

        if ($stream === false) {
            return ['error' => 'No fue posible leer el archivo.'] + $result;
        }

        fwrite($stream, $text);
        rewind($stream);

        $delimiter = $this->delimiter((string) strtok($text, "\r\n"));
        $columns = [];

        foreach ((array) fgetcsv($stream, 0, $delimiter, '"', '') as $index => $heading) {
            $field = $this->field((string) $heading);

            if ($field !== null && ! in_array($field, $columns, true)) {
                $columns[$index] = $field;
            } elseif (trim((string) $heading) !== '') {
                $result['ignored_columns'][] = trim((string) $heading);
            }
        }

        if (! in_array('sku', $columns, true)) {
            fclose($stream);

            return ['error' => 'La primera fila debe tener los títulos de las columnas y uno debe ser SKU.'] + $result;
        }

        if (array_diff($columns, ['sku', 'action']) === []) {
            fclose($stream);

            return ['error' => 'El archivo solo trae el SKU. Agrega al menos una columna para cambiar, por ejemplo precio_oro.'] + $result;
        }

        for ($number = 2; ($row = fgetcsv($stream, 0, $delimiter, '"', '')) !== false; $number++) {
            $cells = [];

            foreach ($columns as $index => $field) {
                $cells[$field] = $this->clean((string) ($row[$index] ?? ''));
            }

            if (implode('', $cells) === '') {
                $result['skipped']++;

                continue;
            }

            $result['rows'][] = ['row' => $number, 'cells' => $cells];
        }

        fclose($stream);

        if ($result['rows'] === []) {
            $result['error'] = 'El archivo no tiene productos debajo de los títulos.';
        }

        return $result;
    }

    /** Also undoes ="0123", which keeps a numeric SKU as text in Excel. */
    private function clean(string $cell): string
    {
        $cell = (string) preg_replace('/^[\s\x{A0}]+|[\s\x{A0}]+$/u', '', $cell);

        return preg_match('/^="(.*)"$/s', $cell, $match) === 1 ? $match[1] : $cell;
    }

    private function toUtf8(string $text): string
    {
        if (str_starts_with($text, "\xFF\xFE") || str_starts_with($text, "\xFE\xFF")) {
            return (string) mb_convert_encoding(substr($text, 2), 'UTF-8', $text[0] === "\xFF" ? 'UTF-16LE' : 'UTF-16BE');
        }

        if (str_starts_with($text, "\xEF\xBB\xBF")) {
            return substr($text, 3);
        }

        return mb_check_encoding($text, 'UTF-8') ? $text : (string) mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
    }

    private function delimiter(string $headings): string
    {
        $counts = [';' => substr_count($headings, ';'), ',' => substr_count($headings, ','), "\t" => substr_count($headings, "\t")];
        arsort($counts);

        return (string) array_key_first($counts);
    }

    private function field(string $heading): ?string
    {
        $key = str($heading)->squish()->lower()->ascii()->replace(' ', '_')->toString();

        foreach (self::HEADINGS as $field => $names) {
            if (in_array($key, $names, true)) {
                return $field;
            }
        }

        return null;
    }
}
