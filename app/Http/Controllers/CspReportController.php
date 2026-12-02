<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/** CSP ihlal raporları (tarayıcıdan). Yalnızca gerekli alanlar, kısaltılarak log'a yazılır; kişisel veri tutulmaz. */
class CspReportController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $report = (array) (json_decode((string) $request->getContent(), true)['csp-report'] ?? []);

        if ($report !== []) {
            Log::channel(config('logging.default'))->warning('CSP ihlali', [
                'directive' => mb_substr((string) ($report['violated-directive'] ?? $report['effective-directive'] ?? ''), 0, 100),
                'blocked' => mb_substr((string) ($report['blocked-uri'] ?? ''), 0, 200),
                'page' => mb_substr((string) parse_url((string) ($report['document-uri'] ?? ''), PHP_URL_PATH), 0, 200),
            ]);
        }

        return response()->noContent();
    }
}
