<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Domain\Catalog\Models\Category;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;

/**
 * JSON alan şemasından (block.json "settings", plugin.json "settings") panel form bileşeni.
 * Sunucu tarafı temizleme her zaman ayrıca yapılır (BlockSanitizer / UpdatePluginSettingsAction).
 */
final class SchemaFields
{
    /**
     * @param  array<string, array<string, mixed>>  $fields
     * @return list<Field>
     */
    public static function many(array $fields): array
    {
        $components = [];
        foreach ($fields as $key => $field) {
            $components[] = self::make((string) $key, $field);
        }

        return $components;
    }

    /** @param array<string, mixed> $f */
    public static function make(string $key, array $f): Field
    {
        $label = (string) ($f['label'] ?? $key);
        $max = (int) ($f['max'] ?? 0);

        $component = match ($f['type'] ?? 'text') {
            'textarea' => Textarea::make($key)->rows(3)->maxLength($max ?: 2000)->columnSpanFull(),
            'richtext' => RichEditor::make($key)->columnSpanFull()->toolbarButtons(['bold', 'italic', 'link', 'h2', 'h3', 'bulletList', 'orderedList']),
            'url' => TextInput::make($key)->maxLength(500)->placeholder('/kampanyalar')->rule('regex:#^(/(?!/)|https://)#')
                ->validationMessages(['regex' => 'Site içi (/…) veya https:// ile başlamalı.']),
            'image' => FileUpload::make($key)->image()->disk('public')->directory('blocks')->visibility('public')
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(4096)->columnSpanFull(),
            'color' => ColorPicker::make($key),
            'select' => Select::make($key)->options((array) ($f['options'] ?? []))->selectablePlaceholder(false),
            'toggle' => Toggle::make($key)->inline(false),
            'number' => TextInput::make($key)->integer()->minValue((int) ($f['min'] ?? 0))->maxValue((int) ($f['max'] ?? 1000)),
            'category' => Select::make($key)->searchable()->options(fn (): array => Category::query()->orderBy('_lft')->get()
                ->mapWithKeys(fn (Category $c): array => [$c->id => (string) $c->getTranslation('name', 'tr')])->all()),
            'datetime' => DateTimePicker::make($key)->seconds(false),
            'secret' => TextInput::make($key)->password()->revealable(false)->maxLength(500)->autocomplete('new-password')
                ->placeholder('Kayıtlıysa boş bırakın (değişmez)'),
            'repeater' => Repeater::make($key)->columnSpanFull()->collapsible()->reorderable()->maxItems((int) ($f['max_items'] ?? 12))
                ->columns(2)->schema(self::many((array) ($f['fields'] ?? []))),
            default => TextInput::make($key)->maxLength($max ?: 200),
        };

        $component->label($label)->helperText(isset($f['help']) ? (string) $f['help'] : null);

        return ($f['type'] ?? 'text') === 'secret' ? $component : $component->default($f['default'] ?? null);
    }
}
