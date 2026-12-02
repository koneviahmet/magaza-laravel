<?php

declare(strict_types=1);

namespace App\Filament\Resources\Legal;

use App\Domain\Legal\Models\DataSubjectRequest;
use App\Filament\Support\Admin;
use App\Filament\Support\NavigationGroup;
use App\Support\Auth\Permissions;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** KVKK ilgili kişi başvuruları — yasal süre takibi. Yanıt başvurana ayrıca (e-posta/KEP) iletilir. */
class DataSubjectRequestResource extends Resource
{
    protected static ?string $model = DataSubjectRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Customers;

    protected static ?string $modelLabel = 'KVKK başvurusu';

    protected static ?string $pluralModelLabel = 'KVKK başvuruları';

    protected static ?string $slug = 'kvkk-basvurulari';

    public static function canViewAny(): bool
    {
        return (bool) Admin::user()?->can(Permissions::ManageCustomers->value);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = DataSubjectRequest::query()->whereIn('status', ['received', 'in_progress'])->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextEntry::make('reference')->label('Başvuru no'),
            TextEntry::make('due_at')->label('Son yanıt tarihi')->dateTime('d.m.Y'),
            TextEntry::make('applicant_name')->label('Başvuran'),
            TextEntry::make('applicant_email')->label('E-posta')->copyable(),
            TextEntry::make('request_type')->label('Talep')->formatStateUsing(fn (string $state): string => DataSubjectRequest::TYPES[$state] ?? $state)->columnSpanFull(),
            TextEntry::make('details')->label('Açıklama')->columnSpanFull()->extraAttributes(['class' => 'whitespace-pre-line']),
            TextEntry::make('response_summary')->label('Yanıt özeti')->placeholder('—')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('due_at')
            ->columns([
                TextColumn::make('reference')->label('No')->searchable(),
                TextColumn::make('applicant_name')->label('Başvuran')->searchable(),
                TextColumn::make('request_type')->label('Talep')->formatStateUsing(fn (string $state): string => DataSubjectRequest::TYPES[$state] ?? $state)->limit(40),
                TextColumn::make('status')->label('Durum')->badge()->formatStateUsing(fn (string $state): string => DataSubjectRequest::STATUSES[$state] ?? $state),
                TextColumn::make('due_at')->label('Son tarih')->date('d.m.Y')->sortable()
                    ->color(fn (DataSubjectRequest $r): ?string => $r->isOverdue() ? 'danger' : null),
            ])
            ->filters([SelectFilter::make('status')->label('Durum')->options(DataSubjectRequest::STATUSES)])
            ->recordActions([
                ViewAction::make(),
                Action::make('update')->label('Durumu güncelle')->icon(Heroicon::OutlinedPencilSquare)
                    ->fillForm(fn (DataSubjectRequest $r): array => ['status' => $r->status, 'response_summary' => $r->getAttribute('response_summary')])
                    ->schema([
                        Select::make('status')->label('Durum')->options(DataSubjectRequest::STATUSES)->required(),
                        Textarea::make('response_summary')->label('Yanıt özeti (iç kayıt)')->maxLength(5000)->rows(4),
                    ])
                    ->action(function (DataSubjectRequest $record, array $data): void {
                        $record->forceFill([
                            'status' => $data['status'],
                            'response_summary' => $data['response_summary'] ?? null,
                            'handled_by' => Admin::id(),
                            'answered_at' => in_array($data['status'], ['answered', 'rejected'], true) ? ($record->getAttribute('answered_at') ?? now()) : null,
                        ])->save();
                        activity('legal')->causedBy(Admin::user())->performedOn($record)->withProperties(['status' => $data['status']])->log('KVKK başvurusu güncellendi');
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageDataSubjectRequests::route('/')];
    }
}
