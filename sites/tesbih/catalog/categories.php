<?php

/*
 * Tesbih mağazası kategori ağacı — `php artisan store:import-categories` ile yüklenir.
 * Kimlik slug'dır; var olan kategoriler değiştirilmez, yalnızca eksikler eklenir.
 * Açıklamalar yönetim panelinden zenginleştirilebilir.
 */

return [
    [
        'name' => 'Tesbihler',
        'meta_description' => 'Kehribar, oltu taşı, kuka, sedef ve gümüş tesbih modelleri.',
        'children' => [
            [
                'name' => 'Kehribar Tesbihler',
                'meta_description' => 'Damla, sıkma ve fosil kehribar tesbihler.',
                'children' => [
                    ['name' => 'Damla Kehribar'],
                    ['name' => 'Sıkma Kehribar'],
                    ['name' => 'Fosil Kehribar'],
                ],
            ],
            ['name' => 'Oltu Taşı Tesbihler', 'meta_description' => 'Erzurum oltu taşından el işçiliği tesbihler.'],
            ['name' => 'Kuka Tesbihler'],
            ['name' => 'Sedef Tesbihler'],
            ['name' => 'Gümüş Tesbihler'],
            ['name' => 'Ağaç Tesbihler'],
            ['name' => 'Doğal Taş Tesbihler'],
            ['name' => '99\'luk Tesbihler', 'slug' => '99luk-tesbihler'],
        ],
    ],
    [
        'name' => 'Aksesuarlar',
        'children' => [
            ['name' => 'Püskül'],
            ['name' => 'İmame'],
            ['name' => 'Tesbih Kutusu'],
        ],
    ],
    [
        'name' => 'Hediyelik',
        'children' => [
            ['name' => 'Hediye Setleri'],
        ],
    ],
];
