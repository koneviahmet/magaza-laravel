<?php

declare(strict_types=1);

namespace App\Filament\Resources\Marketing\RelationManagers;

use App\Domain\Promotion\Actions\GenerateCouponsAction;
use App\Domain\Promotion\Enums\PromotionType;
use App\Domain\Promotion\Models\Coupon;
use App\Domain\Promotion\Models\Promotion;
use App\Domain\Promotion\Support\CouponCode;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class CouponsRelationManager extends RelationManager
{
    protected static string $relationship = 'coupons';

    protected static ?string $title = 'Kupon kodları';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        /** @var Promotion $ownerRecord */
        return $ownerRecord->type === PromotionType::Coupon;
    }

    public function table(Table $table): Table
    {
        /** @var Promotion $promotion */
        $promotion = $this->getOwnerRecord();

        return $table->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('code')->label('Kod')->searchable()->copyable()->fontFamily('mono'),
                TextColumn::make('usage')->label('Kullanım')->state(fn (Coupon $c): string => $c->usage_count.($c->usage_limit ? " / {$c->usage_limit}" : '')),
                TextColumn::make('batch')->label('Toplu üretim')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('expires_at')->label('Son geçerlilik')->dateTime('d.m.Y H:i')->placeholder('Kampanya süresi'),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->filters([SelectFilter::make('batch')->label('Toplu üretim')->options(fn (): array => $promotion->coupons()->whereNotNull('batch')->distinct()->pluck('batch', 'batch')->all())])
            ->headerActions([
                Action::make('add')->label('Kod ekle')->icon(Heroicon::OutlinedPlus)
                    ->schema([
                        TextInput::make('code')->label('Kod')->required()->maxLength(32)->regex('/^[A-Za-z0-9-ıİşŞğĞüÜöÖçÇ]+$/')
                            ->rule(fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail): void {
                                if (Coupon::query()->where('code', CouponCode::normalize((string) $value))->exists()) {
                                    $fail('Bu kod zaten var.');
                                }
                            }),
                        TextInput::make('usage_limit')->label('Kullanım sınırı (boş = kampanya sınırı)')->integer()->minValue(1),
                    ])
                    ->action(function (array $data) use ($promotion): void {
                        resolve(GenerateCouponsAction::class)->single($promotion, $data['code'], isset($data['usage_limit']) ? (int) $data['usage_limit'] : null);
                        Notification::make()->title('Kupon eklendi')->success()->send();
                    }),
                Action::make('batch')->label('Toplu üret')->icon(Heroicon::OutlinedSquare3Stack3d)
                    ->schema([
                        TextInput::make('quantity')->label('Adet')->integer()->minValue(1)->maxValue(10000)->required()->default(100),
                        TextInput::make('prefix')->label('Ön ek')->maxLength(8)->regex('/^[A-Za-z0-9]*$/'),
                        TextInput::make('length')->label('Rastgele kısım uzunluğu')->integer()->minValue(8)->maxValue(16)->default(10),
                        TextInput::make('usage_limit')->label('Kod başı kullanım')->integer()->minValue(1)->default(1),
                    ])
                    ->action(function (array $data) use ($promotion): void {
                        $batch = resolve(GenerateCouponsAction::class)->batch($promotion, (int) $data['quantity'], (string) ($data['prefix'] ?? ''), (int) $data['length'], (int) $data['usage_limit']);
                        Notification::make()->title("{$data['quantity']} kupon üretildi")->body("Toplu üretim: {$batch}")->success()->send();
                    }),
            ])
            ->recordActions([
                Action::make('toggle')->label(fn (Coupon $c): string => $c->is_active ? 'Pasifleştir' : 'Etkinleştir')
                    ->action(fn (Coupon $c) => $c->forceFill(['is_active' => ! $c->is_active])->save()),
            ])
            ->toolbarActions([
                BulkAction::make('deactivate')->label('Seçilenleri pasifleştir')->requiresConfirmation()
                    ->action(fn (Collection $records) => Coupon::query()->whereKey($records->modelKeys())->update(['is_active' => false])),
            ]);
    }
}
