<?php

declare(strict_types=1);

namespace App\Filament\Resources\Content;

use App\Domain\Content\Models\NewsletterSubscriber;
use App\Filament\Support\Admin;
use App\Filament\Support\NavigationGroup;
use App\Support\Auth\Permissions;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/** Bülten aboneleri (çift onaylı). Dışa aktarma yalnızca onaylı aboneler. */
class NewsletterSubscriberResource extends Resource
{
    protected static ?string $model = NewsletterSubscriber::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelopeOpen;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Marketing;

    protected static ?int $navigationSort = 20;

    protected static ?string $modelLabel = 'Bülten abonesi';

    protected static ?string $pluralModelLabel = 'Bülten aboneleri';

    protected static ?string $slug = 'bulten-aboneleri';

    public const array STATUSES = ['pending' => 'Onay bekliyor', 'confirmed' => 'Onaylı', 'unsubscribed' => 'Ayrıldı'];

    public static function canViewAny(): bool
    {
        return (bool) Admin::user()?->can(Permissions::ManagePromotions->value);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('email')->label('E-posta')->searchable(),
                TextColumn::make('status')->label('Durum')->badge()->formatStateUsing(fn (string $state): string => self::STATUSES[$state] ?? $state)
                    ->color(fn (string $state): string => ['confirmed' => 'success', 'pending' => 'warning'][$state] ?? 'gray'),
                TextColumn::make('source')->label('Kaynak'),
                TextColumn::make('confirmed_at')->label('Onay')->dateTime('d.m.Y H:i')->placeholder('—'),
                TextColumn::make('created_at')->label('Kayıt')->dateTime('d.m.Y')->sortable(),
            ])
            ->filters([SelectFilter::make('status')->label('Durum')->options(self::STATUSES)])
            ->headerActions([
                Action::make('export')->label('Onaylıları dışa aktar (CSV)')->icon(Heroicon::OutlinedArrowDownTray)
                    ->action(function (): StreamedResponse {
                        activity('marketing')->causedBy(Admin::user())->log('Bülten listesi dışa aktarıldı');

                        return response()->streamDownload(function (): void {
                            $out = fopen('php://output', 'w');
                            if ($out === false) {
                                return;
                            }
                            fputcsv($out, ['email', 'confirmed_at']);
                            NewsletterSubscriber::query()->where('status', 'confirmed')->orderBy('id')
                                ->each(fn (NewsletterSubscriber $s): int|false => fputcsv($out, [$s->email, $s->getAttribute('confirmed_at')?->toIso8601String()]));
                            fclose($out);
                        }, 'bulten-aboneleri-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageNewsletterSubscribers::route('/')];
    }
}
