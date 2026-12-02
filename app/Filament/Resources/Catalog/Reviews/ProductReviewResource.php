<?php

declare(strict_types=1);

namespace App\Filament\Resources\Catalog\Reviews;

use App\Domain\Catalog\Actions\ReviewActions;
use App\Domain\Catalog\Enums\ReviewStatus;
use App\Domain\Catalog\Models\ProductReview;
use App\Filament\Resources\Catalog\Reviews\Pages\ListProductReviews;
use App\Filament\Support\Admin;
use App\Filament\Support\NavigationGroup;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use UnitEnum;

/** Yorum moderasyonu. Yorum metinleri panelde düz metin olarak gösterilir. */
class ProductReviewResource extends Resource
{
    protected static ?string $model = ProductReview::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Catalog;

    protected static ?int $navigationSort = 60;

    protected static ?string $modelLabel = 'Yorum';

    protected static ?string $pluralModelLabel = 'Yorumlar';

    protected static ?string $slug = 'yorumlar';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = ProductReview::query()->where('status', ReviewStatus::Pending)->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function table(Table $table): Table
    {
        $moderate = fn (ReviewStatus $status): \Closure => fn (ProductReview $record, array $data = []) => resolve(ReviewActions::class)
            ->moderate($record, $status, Admin::user(), $data['reply'] ?? null);

        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('product'))
            ->columns([
                TextColumn::make('created_at')->label('Tarih')->since()->sortable(),
                TextColumn::make('product.name')->label('Ürün')->limit(30),
                TextColumn::make('rating')->label('Puan')->formatStateUsing(fn (int $state): string => str_repeat('★', $state).str_repeat('☆', 5 - $state)),
                TextColumn::make('author_name')->label('Yazan'),
                TextColumn::make('body')->label('Yorum')->limit(80)->wrap(),
                TextColumn::make('status')->label('Durum')->badge(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Durum')->options(ReviewStatus::class)->default(ReviewStatus::Pending->value),
            ])
            ->recordActions([
                Action::make('approve')->label('Onayla')->icon(Heroicon::OutlinedCheck)->color('success')
                    ->visible(fn (ProductReview $record): bool => $record->status !== ReviewStatus::Approved)
                    ->action($moderate(ReviewStatus::Approved)),
                Action::make('reject')->label('Reddet')->icon(Heroicon::OutlinedXMark)->color('danger')
                    ->visible(fn (ProductReview $record): bool => $record->status !== ReviewStatus::Rejected)
                    ->requiresConfirmation()->action($moderate(ReviewStatus::Rejected)),
                Action::make('reply')->label('Yanıtla')->icon(Heroicon::OutlinedChatBubbleLeft)
                    ->schema([Textarea::make('reply')->label('Mağaza yanıtı')->required()->maxLength(2000)])
                    ->fillForm(fn (ProductReview $record): array => ['reply' => $record->reply])
                    ->action(fn (ProductReview $record, array $data) => resolve(ReviewActions::class)->moderate($record, $record->status, Admin::user(), $data['reply'])),
            ])
            ->toolbarActions([
                BulkAction::make('approveAll')->label('Seçilenleri onayla')->icon(Heroicon::OutlinedCheck)
                    ->action(fn (Collection $records) => $records->each(fn (mixed $r) => $r instanceof ProductReview ? resolve(ReviewActions::class)->moderate($r, ReviewStatus::Approved, Admin::user()) : null)),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListProductReviews::route('/')];
    }
}
