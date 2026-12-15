<?php

namespace App\Filament\Ia\Pages;

use Filament\Pages\Page;

class AreaAnnotatorPage extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-squares-plus';

    protected static ?string $navigationLabel = 'Anotação de Áreas';

    protected static ?string $title = 'Anotação de Áreas com Camadas & Altura';

    protected static ?string $slug = 'anotacao-areas';

    protected string $view = 'filament.ia.pages.area-annotator';
}
