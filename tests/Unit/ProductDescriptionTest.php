<?php

namespace Tests\Unit;

use App\Modules\Catalog\Support\ProductDescription;
use PHPUnit\Framework\TestCase;

class ProductDescriptionTest extends TestCase
{
    public function test_known_headings_become_sections_with_specs_and_lists(): void
    {
        $sections = ProductDescription::sections(
            "ADAPTADOR\r\nFicha Técnica\r\nAdaptador universal.\r\n\r\nEntrada: 100–240 V\r\nSalida: 9 V\r\n\r\nCaracterísticas\r\nCompacto.\r\nSeguro: sí.\r\nRecomendaciones de uso:\r\n\r\nMantener ventilado.",
            'Adaptador electro estimuladores',
        );

        $this->assertSame([
            ['title' => null, 'blocks' => [
                ['type' => 'text', 'text' => 'Adaptador universal.'],
                ['type' => 'specs', 'rows' => [['Entrada', '100–240 V'], ['Salida', '9 V']]],
            ]],
            ['title' => 'Características', 'blocks' => [['type' => 'list', 'items' => ['Compacto.', 'Seguro: sí.']]]],
            ['title' => 'Recomendaciones de uso', 'blocks' => [['type' => 'text', 'text' => 'Mantener ventilado.']]],
        ], $sections);
    }

    public function test_text_without_the_pattern_is_kept_as_written(): void
    {
        $text = "Camilla plegable: ideal para terapia.\nSoporta 200 kg.";

        $this->assertSame(
            [['title' => null, 'blocks' => [['type' => 'text', 'text' => $text]]]],
            ProductDescription::sections($text, 'Camilla'),
        );
        $this->assertSame([], ProductDescription::sections(null));
    }
}
