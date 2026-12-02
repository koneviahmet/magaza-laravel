<?php

declare(strict_types=1);
use App\Domain\Cart\CartResolver;
use App\Domain\Payment\Actions\HandlePaymentCallbackAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

// Güvenlik mimari kuralları (Faz 14): uygulama kodunda hata ayıklama ve tehlikeli fonksiyonlar yok.
arch('no debugging calls in app code')
    ->expect('App')
    ->not->toUse(['dd', 'dump', 'ray', 'var_dump', 'print_r', 'debug_backtrace']);

arch('no dangerous functions in app code')
    ->expect('App')
    ->not->toUse(['eval', 'exec', 'shell_exec', 'system', 'passthru', 'proc_open', 'popen', 'unserialize', 'extract']);

arch('the promotion engine stays pure')
    ->expect('App\Domain\Promotion\Engine')
    ->not->toUse([DB::class, Cache::class, Model::class, 'now']);

// İstisnalar bilinçli: ödeme sürücüleri sağlayıcı geri dönüşünü doğrular, sepet çözümleyici kendi çerezini okur.
arch('domain code does not read the HTTP request directly')
    ->expect('App\Domain')
    ->not->toUse([Request::class])
    ->ignoring([
        'App\Domain\Payment\Contracts',
        'App\Domain\Payment\Drivers',
        HandlePaymentCallbackAction::class,
        CartResolver::class,
    ]);

// Katmanlar (Faz 16): iş mantığı alan katmanında; denetleyiciler veritabanına doğrudan gitmez.
arch('domain does not depend on delivery layers')
    ->expect('App\Domain')
    ->not->toUse(['App\Http', 'App\Filament', 'App\Livewire']);

arch('storefront and account controllers delegate to the domain')
    ->expect(['App\Http\Controllers\Store', 'App\Http\Controllers\Account', 'App\Http\Controllers\Payment'])
    ->not->toUse([DB::class]);

arch('domain actions are final')
    ->expect('App\Domain\*\Actions')
    ->classes()
    ->toBeFinal();

arch('value objects are final and immutable')
    ->expect('App\Domain\Shared\ValueObjects')
    ->toBeFinal()
    ->toBeReadonly();

arch('env() is only read in config files')
    ->expect('env')
    ->not->toBeUsedIn('App');
