<?php

declare(strict_types=1);

namespace App\Filament\Resources\Legal;

use App\Domain\Legal\Actions\LegalDocumentActions;
use App\Domain\Legal\Enums\LegalDocumentType;
use App\Domain\Order\Models\LegalDocumentVersion;
use App\Filament\Support\Admin;
use App\Filament\Support\NavigationGroup;
use App\Support\Auth\Permissions;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Sürümlü yasal metinler. Taslak düzenlenir → yayınlanır; yayınlanan sürüm değiştirilemez/silinemez (yeni sürüm açılır).
 * Sipariş şablonlarında {{seller.name}}, {{buyer.name}}, {{order.items_table}} gibi yer tutucular kullanılır.
 */
class LegalDocumentResource extends Resource
{
    protected static ?string $model = LegalDocumentVersion::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Content;

    protected static ?int $navigationSort = 50;

    protected static ?string $modelLabel = 'Yasal metin';

    protected static ?string $pluralModelLabel = 'Yasal metinler';

    protected static ?string $slug = 'yasal-metinler';

    public static function canViewAny(): bool
    {
        return (bool) Admin::user()?->can(Permissions::ManageSettings->value);
    }

    public static function canEdit(Model $record): bool
    {
        /** @var LegalDocumentVersion $record */
        return self::canViewAny() && $record->published_at === null;
    }

    public static function canDelete(Model $record): bool
    {
        return self::canEdit($record);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('type')->label('Tür')->options(LegalDocumentType::class)->required()->disabledOn('edit'),
            TextInput::make('title')->label('Başlık')->required()->maxLength(160),
            TextInput::make('summary_of_changes')->label('Bu sürümdeki değişiklik')->maxLength(255)->columnSpanFull(),
            RichEditor::make('body_template')->label('Metin')->required()->columnSpanFull()
                ->toolbarButtons(['bold', 'italic', 'underline', 'link', 'h2', 'h3', 'bulletList', 'orderedList', 'blockquote'])
                ->helperText('Sipariş şablonlarında yer tutucular: {{seller.name}}, {{seller.address}}, {{seller.mersis}}, {{seller.kep}}, {{buyer.name}}, {{buyer.address}}, {{order.number}}, {{order.items_table}}, {{order.total}}, {{order.payment_method}} …'),
        ]);
    }

    public static function table(Table $table): Table
    {
        $actions = resolve(LegalDocumentActions::class);

        return $table->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('type')->label('Tür')->formatStateUsing(fn (string $state): string => LegalDocumentType::tryFrom($state)?->getLabel() ?? $state),
                TextColumn::make('title')->label('Başlık')->searchable(),
                TextColumn::make('version')->label('Sürüm'),
                TextColumn::make('published_at')->label('Yayın')->dateTime('d.m.Y H:i')->placeholder('Taslak')->badge()
                    ->color(fn ($state): string => $state ? 'success' : 'warning'),
                TextColumn::make('content_hash')->label('Özet (SHA-256)')->limit(12)->fontFamily('mono')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([SelectFilter::make('type')->label('Tür')->options(LegalDocumentType::class)])
            ->headerActions([
                CreateAction::make()->label('Yeni sürüm (taslak)')
                    ->using(fn (array $data): LegalDocumentVersion => $actions->saveDraft(LegalDocumentType::from((string) ($data['type'] instanceof LegalDocumentType ? $data['type']->value : $data['type'])), self::draftData($data))),
            ])
            ->recordActions([
                Action::make('view')->label('Gör')->icon(Heroicon::OutlinedEye)
                    ->visible(fn (LegalDocumentVersion $r): bool => $r->published_at !== null && LegalDocumentType::tryFrom($r->type)?->slug() !== null)
                    ->url(fn (LegalDocumentVersion $r): string => route('store.legal', LegalDocumentType::from($r->type)->slug()), true),
                EditAction::make()->using(fn (LegalDocumentVersion $record, array $data): LegalDocumentVersion => $actions->saveDraft(LegalDocumentType::from($record->type), self::draftData($data), $record)),
                Action::make('newVersion')->label('Yeni sürüm aç')->icon(Heroicon::OutlinedDocumentDuplicate)
                    ->visible(fn (LegalDocumentVersion $r): bool => $r->published_at !== null)
                    ->action(function (LegalDocumentVersion $record) use ($actions): void {
                        $actions->saveDraft(LegalDocumentType::from($record->type), ['title' => $record->title, 'body_template' => $record->body_template]);
                        Notification::make()->title('Taslak sürüm oluşturuldu')->success()->send();
                    }),
                Action::make('publish')->label('Yayınla')->icon(Heroicon::OutlinedCheckBadge)->color('success')
                    ->visible(fn (LegalDocumentVersion $r): bool => $r->published_at === null)
                    ->requiresConfirmation()
                    ->modalDescription('Yayınlanan sürüm değiştirilemez ve silinemez. Metnin hukukçu tarafından onaylandığından emin olun.')
                    ->action(function (LegalDocumentVersion $record) use ($actions): void {
                        $actions->publish($record, Admin::user());
                        Notification::make()->title('Yayınlandı')->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageLegalDocuments::route('/')];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{title: string, body_template: string, summary_of_changes: string|null}
     */
    private static function draftData(array $data): array
    {
        return [
            'title' => (string) ($data['title'] ?? ''),
            'body_template' => (string) ($data['body_template'] ?? ''),
            'summary_of_changes' => isset($data['summary_of_changes']) ? (string) $data['summary_of_changes'] : null,
        ];
    }
}
