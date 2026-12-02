<?php

declare(strict_types=1);

namespace App\Filament\Resources\Catalog\Attributes\RelationManagers;

use App\Domain\Catalog\Models\Attribute;
use App\Domain\Catalog\Support\SlugGenerator;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ColorColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ValuesRelationManager extends RelationManager
{
    protected static string $relationship = 'values';

    protected static ?string $title = 'Değerler';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        /** @var Attribute $ownerRecord */
        return $ownerRecord->type->hasValues();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('value')->label('Değer')->required()->maxLength(80),
            ColorPicker::make('swatch')->label('Renk (isteğe bağlı)')->regex('/^#[0-9a-fA-F]{6}$/'),
        ]);
    }

    public function table(Table $table): Table
    {
        $slug = function (array $data): array {
            $data['slug'] = SlugGenerator::slugify((string) $data['value']);

            return $data;
        };

        return $table
            ->defaultSort('position')
            ->reorderable('position')
            ->columns([
                TextColumn::make('value')->label('Değer'),
                TextColumn::make('slug')->label('Adres')->color('gray'),
                ColorColumn::make('swatch')->label('Renk'),
            ])
            ->headerActions([CreateAction::make()->mutateDataUsing($slug)])
            ->recordActions([EditAction::make()->mutateDataUsing($slug), DeleteAction::make()]);
    }
}
