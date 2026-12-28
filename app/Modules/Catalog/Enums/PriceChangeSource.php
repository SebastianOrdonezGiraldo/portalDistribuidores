<?php

namespace App\Modules\Catalog\Enums;

enum PriceChangeSource: string
{
    case Created = 'created';
    case Editor = 'editor';
    case QuickEdit = 'list';
    case Import = 'import';
    case System = 'system';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Al crear el producto',
            self::Editor => 'Edición',
            self::QuickEdit => 'Listado',
            self::Import => 'Importación',
            self::System => 'Sistema',
        };
    }
}
