<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Customer\Models\Customer;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Oturum açıkken askıya alınan/silinen müşteriyi hemen dışarı çıkarır. */
class EnsureCustomerIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $customer = Auth::guard('customer')->user();

        if ($customer instanceof Customer && ! $customer->status->canLogIn()) {
            Auth::guard('customer')->logout();
            $request->session()->regenerateToken();

            return to_route('login')->withErrors(['email' => __('Hesabınıza şu anda erişilemiyor.')]);
        }

        return $next($request);
    }
}
