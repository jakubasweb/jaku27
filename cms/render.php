<?php
/**
 * Generator strony: cms/template.html + data/content.json -> index.html.
 *
 * Składnia szablonu:
 *   {{ sciezka.do.pola }}        wartość z ucieczką HTML (bezpieczne w treści i w atrybutach)
 *   {{{ nazwa }}}                tylko wartości wyliczone przez CMS (np. JSON-LD) – nigdy treści od użytkownika
 *   {{#each lista}}…{{/each}}    pętla; wewnątrz {{pole}}, {{this}}, {{@index}}, {{@first}}, {{@last}}
 *   {{#if pole}}…{{/if}}, {{#unless pole}}…{{/unless}}
 */
declare(strict_types=1);

function cms_tpl_parse(string $tpl): array
{
    // Linie zawierające wyłącznie znacznik blokowy nie zostawiają pustych wierszy
    $tpl = preg_replace('/^[ \t]*(\{\{[#\/][^{}]*\}\})[ \t]*\R/m', '$1', $tpl) ?? $tpl;

    preg_match_all('/\{\{\{\s*([\w.@]+)\s*\}\}\}|\{\{\s*([#\/]?)([\w.@]+)(?:\s+([\w.@]+))?\s*\}\}/', $tpl, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);

    $tokens = [];
    $pos = 0;
    foreach ($m as $t) {
        $start = $t[0][1];
        if ($start > $pos) {
            $tokens[] = ['type' => 'text', 'value' => substr($tpl, $pos, $start - $pos)];
        }
        $pos = $start + strlen($t[0][0]);

        if (($t[1][0] ?? '') !== '') {
            $tokens[] = ['type' => 'raw', 'path' => $t[1][0]];
            continue;
        }
        $kind = $t[2][0];
        $name = $t[3][0];
        $arg = $t[4][0] ?? '';
        if ($kind === '#') {
            if (!in_array($name, ['each', 'if', 'unless'], true) || $arg === '') {
                throw new RuntimeException('Nieznany znacznik szablonu: ' . $t[0][0]);
            }
            $tokens[] = ['type' => 'open', 'name' => $name, 'path' => $arg];
        } elseif ($kind === '/') {
            $tokens[] = ['type' => 'close', 'name' => $name];
        } else {
            $tokens[] = ['type' => 'var', 'path' => $name];
        }
    }
    if ($pos < strlen($tpl)) {
        $tokens[] = ['type' => 'text', 'value' => substr($tpl, $pos)];
    }

    $i = 0;
    return ['type' => 'root', 'children' => cms_tpl_build($tokens, $i, null)];
}

function cms_tpl_build(array $tokens, int &$i, ?string $closing): array
{
    $children = [];
    $n = count($tokens);
    while ($i < $n) {
        $tk = $tokens[$i++];
        if ($tk['type'] === 'open') {
            $children[] = ['type' => $tk['name'], 'path' => $tk['path'], 'children' => cms_tpl_build($tokens, $i, $tk['name'])];
        } elseif ($tk['type'] === 'close') {
            if ($tk['name'] !== $closing) {
                throw new RuntimeException('Niezgodny znacznik zamykający w szablonie: ' . $tk['name']);
            }
            return $children;
        } else {
            $children[] = $tk;
        }
    }
    if ($closing !== null) {
        throw new RuntimeException('Niezamknięty blok w szablonie: ' . $closing);
    }
    return $children;
}
function cms_tpl_lookup(string $path, array $scopes, &$found)
{
    $found = true;
    $first = explode('.', $path)[0];
    for ($i = count($scopes) - 1; $i >= 0; $i--) {
        $scope = $scopes[$i];
        if ($path === 'this' && array_key_exists('__this', $scope)) {
            return $scope['__this'];
        }
        if ($path[0] === '@' && array_key_exists($path, $scope)) {
            return $scope[$path];
        }
        if (is_array($scope) && array_key_exists($first, $scope)) {
            $v = $scope;
            foreach (explode('.', $path) as $seg) {
                if (!is_array($v) || !array_key_exists($seg, $v)) {
                    $found = false;
                    return null;
                }
                $v = $v[$seg];
            }
            return $v;
        }
    }
    $found = false;
    return null;
}

function cms_tpl_render(array $node, array $scopes, array $raw): string
{
    $out = '';
    foreach ($node['children'] as $c) {
        switch ($c['type']) {
            case 'text':
                $out .= $c['value'];
                break;
            case 'raw':
                if (!array_key_exists($c['path'], $raw)) {
                    throw new RuntimeException('Brak wartości {{{' . $c['path'] . '}}} w szablonie.');
                }
                $out .= (string) $raw[$c['path']];
                break;
            case 'var':
                $v = cms_tpl_lookup($c['path'], $scopes, $found);
                if (!$found || is_array($v)) {
                    throw new RuntimeException('Brak pola „' . $c['path'] . '” w treści strony.');
                }
                $out .= htmlspecialchars(is_bool($v) ? ($v ? '1' : '') : (string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                break;
            case 'if':
            case 'unless':
                $v = cms_tpl_lookup($c['path'], $scopes, $found);
                $truthy = $found && !empty($v);
                if (($c['type'] === 'if') === $truthy) {
                    $out .= cms_tpl_render($c, $scopes, $raw);
                }
                break;
            case 'each':
                $list = cms_tpl_lookup($c['path'], $scopes, $found);
                if (!$found || !is_array($list)) {
                    throw new RuntimeException('Pole „' . $c['path'] . '” nie jest listą.');
                }
                $list = array_values($list);
                $n = count($list);
                foreach ($list as $i => $item) {
                    $scope = is_array($item) ? $item : ['__this' => $item];
                    $scope['__this'] = $item;
                    $scope['@index'] = $i;
                    $scope['@first'] = $i === 0;
                    $scope['@last'] = $i === $n - 1;
                    $out .= cms_tpl_render($c, array_merge($scopes, [$scope]), $raw);
                }
                break;
        }
    }
    return $out;
}

/** Liczba z ceny, np. „1 200 zł” -> 1200 (0, gdy brak liczby). */
function cms_price_number(string $amount): int
{
    return preg_match('/\d[\d\s\x{00A0}]*/u', $amount, $m) ? (int) preg_replace('/\D/', '', $m[0]) : 0;
}

function cms_phone_tel(string $phone): string
{
    $digits = preg_replace('/\D/', '', $phone) ?? '';
    if (str_starts_with(trim($phone), '+')) {
        return '+' . $digits;
    }
    if (strlen($digits) === 11 && str_starts_with($digits, '48')) {
        return '+' . $digits;
    }
    return '+48' . ltrim($digits, '0');
}

function cms_ld_json(array $c): string
{
    $url = rtrim((string) $c['site']['url'], '/') . '/';
    $areas = array_map(static fn($t) => ['@type' => 'City', 'name' => $t], $c['area']['towns']);

    $offers = [];
    $min = 0;
    foreach ($c['prices']['items'] as $p) {
        $n = cms_price_number((string) $p['amount']);
        if ($n > 0) {
            $min = $min === 0 ? $n : min($min, $n);
            $offers[] = [
                '@type' => 'Offer',
                'itemOffered' => ['@type' => 'Service', 'name' => $p['title']],
                'priceSpecification' => ['@type' => 'PriceSpecification', 'minPrice' => $n, 'priceCurrency' => 'PLN'],
            ];
        }
    }

    $business = [
        '@type' => 'LocalBusiness',
        '@id' => $url . '#biznes',
        'name' => $c['site']['name'],
        'description' => $c['seo']['description'],
        'url' => $url,
        'image' => $url . 'img/web/og-image.jpg',
        'logo' => $url . 'img/web/logo-192.png',
        'telephone' => cms_phone_tel((string) $c['contact']['phone']),
        'email' => $c['contact']['email'],
        'founder' => ['@type' => 'Person', 'name' => $c['site']['owner']],
    ];
    if ($min > 0) {
        $business['priceRange'] = 'od ' . $min . ' zł';
    }
    $business['address'] = ['@type' => 'PostalAddress', 'addressLocality' => $c['site']['locality'], 'addressRegion' => $c['site']['region'], 'addressCountry' => 'PL'];
    $business['areaServed'] = $areas;
    if ($offers) {
        $business['makesOffer'] = $offers;
    }

    // Główne usługi (kafelki „Okazje”) jako katalog oferty – pomaga wyszukiwarkom i asystentom AI dopasować firmę do zapytania
    $catalog = [];
    foreach ($c['occasions']['items'] as $o) {
        $catalog[] = [
            '@type' => 'Offer',
            'itemOffered' => ['@type' => 'Service', 'name' => $o['title'], 'description' => $o['text']],
        ];
    }
    if ($catalog) {
        $business['hasOfferCatalog'] = ['@type' => 'OfferCatalog', 'name' => 'Oferta – ' . $c['site']['name'], 'itemListElement' => $catalog];
    }

    $faq = array_map(static fn($f) => [
        '@type' => 'Question',
        'name' => $f['q'],
        'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f['a']],
    ], $c['faq']['items']);

    $graph = [
        $business,
        ['@type' => 'WebSite', '@id' => $url . '#strona', 'url' => $url, 'name' => $c['site']['name'], 'inLanguage' => 'pl-PL'],
        ['@type' => 'FAQPage', 'mainEntity' => $faq],
    ];

    // HEX_TAG/HEX_AMP: treść użytkownika nie może zamknąć znacznika <script>
    return json_encode(['@context' => 'https://schema.org', '@graph' => $graph], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR);
}

/**
 * Pozycje cennika z kropkami prowadzącymi („Girlanda klasyczna......od 250 zł”) dzielimy na nazwę i cenę,
 * żeby CSS wyrównał ceny do prawej krawędzi. Treść w CMS pozostaje bez zmian.
 */
function cms_price_rows(array $features): array
{
    $rows = [];
    foreach ($features as $f) {
        $f = (string) $f;
        if (preg_match('/^(.*?\S)\s*\.{3,}\s*(\S.*)$/u', $f, $m)) {
            $rows[] = ['label' => $m[1], 'value' => $m[2]];
        } else {
            $rows[] = ['label' => $f, 'value' => ''];
        }
    }
    return $rows;
}

function cms_render_html(array $content): string
{
    $tpl = @file_get_contents(__DIR__ . '/template.html');
    if ($tpl === false) {
        throw new RuntimeException('Brak pliku szablonu.');
    }
    $content = cms_images_resolve(cms_content_migrate($content));
    $content['contact']['tel'] = cms_phone_tel((string) $content['contact']['phone']);
    foreach ($content['prices']['items'] as $i => $p) {
        $content['prices']['items'][$i]['rows'] = cms_price_rows((array) ($p['features'] ?? []));
    }
    $html = cms_tpl_render(cms_tpl_parse($tpl), [$content], ['ld_json' => cms_ld_json($content)]);

    if (!str_contains($html, '</html>') || str_contains($html, '{{')) {
        throw new RuntimeException('Wygenerowana strona jest niepoprawna.');
    }
    return $html;
}

/** Generuje i atomowo zapisuje index.html. */
function cms_render_site(array $content): void
{
    cms_write(CMS_ROOT . '/index.html', cms_render_html($content), 0644);
}
