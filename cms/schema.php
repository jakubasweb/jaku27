<?php
/**
 * Schemat edytowalnych treści. Z niego powstaje formularz panelu i walidacja zapisu –
 * do content.json trafia wyłącznie to, co jest tu opisane (reszta danych pozostaje bez zmian).
 */
declare(strict_types=1);

// Zgodne z przyciskami filtrów w cms/template.html
const CMS_CATEGORIES = [
    'chrzciny' => 'Chrzciny',
    'komunie'  => 'Komunie',
    'urodziny' => 'Urodziny',
    'inne'     => 'Pozostałe',
];

const CMS_CATEGORY_DEFAULT = 'inne';

const CMS_PRICE_ICONS = [
    'balloon'    => 'Balon',
    'garland'    => 'Girlanda',
    'heart'      => 'Serce',
    'sparkles'   => 'Iskry',
    'image-plus' => 'Ścianka',
    'star'       => 'Gwiazdka',
];

// Wartości muszą się zgadzać z polami „Co Cię interesuje?” w formularzu wyceny i z send.php
const CMS_DECO_OPTIONS = [
    ''                               => '— bez wyboru —',
    'Girlanda'                       => 'Girlanda',
    'Ścianka / tło do zdjęć'         => 'Ścianka / tło',
    'Łuk'                            => 'Łuk',
    'Bukiety z helem'                => 'Bukiety z helem',
    'Cyfry i litery'                 => 'Cyfry i litery',
    'Pełna oprawa sali'              => 'Pełna oprawa sali',
    'Upominki / boxy z balonem'      => 'Upominki / boxy',
    'Animacje dla dzieci'            => 'Animacje dla dzieci',
    'Nie wiem – proszę o doradztwo'  => 'Doradź mi',
];

function cms_schema(): array
{
    $head = static fn(string $p, string $t = 'Tytuł sekcji', string $l = 'Wstęp pod tytułem') => [
        ['path' => $p . '.title', 'type' => 'text', 'label' => $t, 'max' => 100],
        ['path' => $p . '.lead', 'type' => 'textarea', 'label' => $l, 'max' => 400],
    ];

    return [
        [
            'id' => 'start', 'label' => 'Strona główna',
            'fields' => [
                ['path' => 'hero.title', 'type' => 'text', 'label' => 'Nagłówek', 'max' => 100, 'help' => 'Duży tytuł na samej górze strony.'],
                ['path' => 'hero.suffix', 'type' => 'text', 'label' => 'Dopisek w nagłówku (mniejszy, w drugiej linii)', 'max' => 80],
                ['path' => 'hero.lead', 'type' => 'textarea', 'label' => 'Krótki opis pod nagłówkiem', 'max' => 300],
                ['path' => 'hero.image', 'type' => 'image', 'label' => 'Zdjęcie w tle nagłówka',
                    'help' => 'Najlepiej poziome, szerokie zdjęcie (min. 1600 px). Tekst leży na lewo i na dole, więc najważniejsze elementy zdjęcia umieść na górze i po prawej.',
                    'default' => ['id' => 'hero', 'alt' => 'Kolorowa girlanda z balonów w pastelowych kolorach tęczy ze złotymi gwiazdkami i srebrnymi balonami w kształcie gwiazd']],
                ['path' => 'usp', 'type' => 'list', 'fixed' => true, 'label' => 'Cztery atuty pod zdjęciem', 'itemLabel' => 'Atut',
                    'item' => [
                        ['key' => 'title', 'type' => 'text', 'label' => 'Tytuł', 'max' => 50],
                        ['key' => 'sub', 'type' => 'text', 'label' => 'Podpis', 'max' => 60],
                    ]],
            ],
        ],
        [
            'id' => 'okazje', 'label' => 'Okazje',
            'fields' => array_merge($head('occasions'), [
                ['path' => 'occasions.items', 'type' => 'list', 'fixed' => true, 'label' => 'Kafelki okazji', 'itemLabel' => 'Okazja',
                    'item' => [
                        ['key' => 'title', 'type' => 'text', 'label' => 'Nazwa', 'max' => 40],
                        ['key' => 'text', 'type' => 'textarea', 'label' => 'Opis', 'max' => 200],
                        ['key' => 'image', 'type' => 'image', 'label' => 'Zdjęcie w tle kafelka', 'help' => 'Kafelek jest wysoki (ok. 3:4) – najlepiej sprawdza się zdjęcie pionowe. Na dole zdjęcie jest przyciemnione pod tekst.'],
                    ]],
            ]),
        ],
        [
            'id' => 'galeria', 'label' => 'Galeria',
            'fields' => array_merge($head('gallery'), [
                ['path' => 'gallery.items', 'type' => 'gallery', 'label' => 'Zdjęcia'],
            ]),
        ],
        [
            'id' => 'cennik', 'label' => 'Cennik',
            'fields' => array_merge($head('prices'), [
                ['path' => 'prices.items', 'type' => 'list', 'label' => 'Pozycje cennika', 'itemLabel' => 'Pozycja', 'min' => 1, 'max' => 12, 'movable' => true,
                    'item' => [
                        ['key' => 'title', 'type' => 'text', 'label' => 'Nazwa usługi', 'max' => 60],
                        ['key' => 'amount', 'type' => 'text', 'label' => 'Cena (np. 450 zł)', 'max' => 30],
                        ['key' => 'from', 'type' => 'bool', 'label' => 'Pokaż „od” przed ceną'],
                        ['key' => 'features', 'type' => 'lines', 'label' => 'Co zawiera (każda pozycja w osobnej linii, najlepiej 3)', 'max' => 80, 'maxItems' => 6],
                        ['key' => 'button', 'type' => 'text', 'label' => 'Napis na przycisku', 'max' => 30],
                        ['key' => 'deco', 'type' => 'select', 'label' => 'Zaznacz w formularzu wyceny po kliknięciu', 'options' => CMS_DECO_OPTIONS, 'required' => false],
                        ['key' => 'icon', 'type' => 'select', 'label' => 'Ikona', 'options' => CMS_PRICE_ICONS],
                        ['key' => 'featured', 'type' => 'bool', 'label' => 'Wyróżnij jako „Polecana”'],
                    ],
                    'new' => ['title' => 'Nowa usługa', 'amount' => '0 zł', 'from' => true, 'features' => [], 'button' => 'Wyceń', 'deco' => '', 'icon' => 'star', 'featured' => false]],
                ['path' => 'prices.note', 'type' => 'textarea', 'label' => 'Uwaga pod cennikiem', 'max' => 500],
                ['path' => 'steps', 'type' => 'list', 'fixed' => true, 'label' => 'Jak wygląda współpraca (4 kroki)', 'itemLabel' => 'Krok',
                    'item' => [
                        ['key' => 'title', 'type' => 'text', 'label' => 'Tytuł', 'max' => 50],
                        ['key' => 'text', 'type' => 'textarea', 'label' => 'Opis', 'max' => 250],
                    ]],
            ]),
        ],
        [
            'id' => 'omnie', 'label' => 'O mnie',
            'fields' => [
                ['path' => 'about.title', 'type' => 'text', 'label' => 'Nagłówek', 'max' => 80],
                ['path' => 'about.p1', 'type' => 'textarea', 'label' => 'Pierwszy akapit', 'max' => 800],
                ['path' => 'about.p2', 'type' => 'textarea', 'label' => 'Drugi akapit', 'max' => 800],
                ['path' => 'about.image1', 'type' => 'image', 'label' => 'Pierwsze zdjęcie (lewa kolumna)', 'help' => 'Zdjęcie pionowe (proporcje 3:4); zostanie przycięte do środka.',
                    'default' => ['id' => 'g39', 'alt' => 'Słup z balonów w bieli, zieleni i złocie przygotowany na komunię']],
                ['path' => 'about.image2', 'type' => 'image', 'label' => 'Drugie zdjęcie (prawa kolumna)', 'help' => 'Zdjęcie pionowe (proporcje 3:4); zostanie przycięte do środka.',
                    'default' => ['id' => 'g37', 'alt' => 'Różowa dekoracja z balonów i ścianką z cekinów na roczek']],
                ['path' => 'about.values', 'type' => 'list', 'fixed' => true, 'label' => 'Cztery wyróżniki', 'itemLabel' => 'Wyróżnik',
                    'item' => [
                        ['key' => 'title', 'type' => 'text', 'label' => 'Tytuł', 'max' => 50],
                        ['key' => 'sub', 'type' => 'text', 'label' => 'Podpis', 'max' => 60],
                    ]],
            ],
        ],
        [
            'id' => 'obszar', 'label' => 'Obszar działania',
            'fields' => array_merge($head('area'), [
                ['path' => 'area.towns', 'type' => 'lines', 'label' => 'Miejscowości (każda w osobnej linii)', 'max' => 60, 'maxItems' => 40, 'min' => 1,
                    'help' => 'Ta sama lista podpowiada miejscowości w formularzu wyceny i trafia do danych dla Google.'],
            ]),
        ],
        [
            'id' => 'faq', 'label' => 'Pytania (FAQ)',
            'fields' => [
                ['path' => 'faq.title', 'type' => 'text', 'label' => 'Tytuł sekcji', 'max' => 100],
                ['path' => 'faq.items', 'type' => 'list', 'label' => 'Pytania i odpowiedzi', 'itemLabel' => 'Pytanie', 'min' => 1, 'max' => 40, 'movable' => true,
                    'item' => [
                        ['key' => 'q', 'type' => 'text', 'label' => 'Pytanie', 'max' => 160],
                        ['key' => 'a', 'type' => 'textarea', 'label' => 'Odpowiedź', 'max' => 800],
                    ],
                    'new' => ['q' => 'Nowe pytanie', 'a' => 'Odpowiedź…']],
            ],
        ],
        [
            'id' => 'kontakt', 'label' => 'Kontakt i Google',
            'fields' => array_merge([
                ['path' => 'contact.phone', 'type' => 'text', 'label' => 'Telefon', 'max' => 20, 'validate' => 'phone', 'help' => 'Np. 667 285 016. Zmieni się w całej stronie.'],
                ['path' => 'contact.email', 'type' => 'text', 'label' => 'E-mail do wyświetlenia na stronie', 'max' => 120, 'validate' => 'email',
                    'help' => 'Uwaga: adres, na który przychodzą zapytania z formularza, ustawia administrator w pliku send.php.'],
                ['path' => 'contact.facebook', 'type' => 'text', 'label' => 'Adres profilu na Facebooku (opcjonalnie)', 'max' => 200,
                    'help' => 'Pełny adres, np. https://www.facebook.com/nazwa. Puste pole ukrywa kafelek w sekcji wyceny.'],
                ['path' => 'contact.messenger', 'type' => 'text', 'label' => 'Link do Messengera (opcjonalnie)', 'max' => 200,
                    'help' => 'Pełny adres, np. https://m.me/nazwa – nazwa taka jak w adresie strony na Facebooku. Puste pole ukrywa kafelek w sekcji wyceny.'],
                ['path' => 'contact.whatsapp', 'type' => 'text', 'label' => 'Link do WhatsAppa (opcjonalnie)', 'max' => 200,
                    'help' => 'Pełny adres, np. https://wa.me/48600123456 (numer z 48, bez spacji). Nie zmienia się razem z polem Telefon. Puste pole ukrywa kafelek w sekcji wyceny.'],
                ['path' => 'contact.area', 'type' => 'text', 'label' => 'Obszar działania (krótko)', 'max' => 60],
            ], $head('quote', 'Sekcja wyceny – tytuł', 'Sekcja wyceny – wstęp'), $head('cta', 'Końcowe zaproszenie – tytuł', 'Końcowe zaproszenie – tekst'), [
                ['path' => 'seo.title', 'type' => 'text', 'label' => 'Tytuł strony w Google (do ok. 60 znaków)', 'max' => 120],
                ['path' => 'seo.description', 'type' => 'textarea', 'label' => 'Opis strony w Google (do ok. 160 znaków)', 'max' => 300],
                ['path' => 'seo.og_title', 'type' => 'text', 'label' => 'Tytuł przy udostępnianiu w mediach społecznościowych', 'max' => 120],
                ['path' => 'seo.og_description', 'type' => 'textarea', 'label' => 'Opis przy udostępnianiu w mediach społecznościowych', 'max' => 300],
            ]),
        ],
    ];
}
