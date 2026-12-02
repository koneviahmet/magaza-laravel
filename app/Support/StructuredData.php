<?php

declare(strict_types=1);

namespace App\Support;

use App\Settings\GeneralSettings;
use App\Settings\SeoSettings;

/** Schema.org yapılandırılmış verileri (JSON-LD). */
final class StructuredData
{
    /**
     * Ana sayfa: Organization + WebSite (site içi arama kutusu).
     *
     * @return array<string, mixed>
     */
    public static function homepage(): array
    {
        $general = resolve(GeneralSettings::class);
        $logo = resolve(SeoSettings::class)->organization_logo ?? $general->logo_path;
        $sameAs = array_values(array_filter($general->social_links, fn (string $url): bool => str_starts_with($url, 'https://')));

        return [
            '@context' => 'https://schema.org',
            '@graph' => [
                array_filter([
                    '@type' => 'Organization',
                    '@id' => route('store.home').'#organization',
                    'name' => store()->name(),
                    'url' => route('store.home'),
                    'logo' => $logo ? asset('storage/'.$logo) : null,
                    'email' => $general->email,
                    'telephone' => $general->phone,
                    'sameAs' => $sameAs ?: null,
                ]),
                [
                    '@type' => 'WebSite',
                    'name' => store()->name(),
                    'url' => route('store.home'),
                    'publisher' => ['@id' => route('store.home').'#organization'],
                    'potentialAction' => [
                        '@type' => 'SearchAction',
                        'target' => ['@type' => 'EntryPoint', 'urlTemplate' => route('store.search').'?q={search_term_string}'],
                        'query-input' => 'required name=search_term_string',
                    ],
                ],
            ],
        ];
    }
}
