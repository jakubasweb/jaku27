<?php
/**
 * Obrazy dekoracyjne w tłach elementów strony (pola schematu typu „image”).
 *
 * W content.json pole zapisane jest jako {"id": "...", "alt": "..."}. Identyfikator wskazuje zestaw plików:
 *   hero            – wbudowane zdjęcie nagłówka (img/web/hero-<szerokość>.webp)
 *   g12 / uXXXXXXXXXX – zdjęcie z galerii (img/web/gallery/<id>-sm.webp)
 *   sXXXXXXXXXX     – obraz wgrany przez panel do tła (img/web/slots/<id>-<szerokość>.webp)
 * Adresy, srcset i wymiary wylicza cms_images_resolve() przy generowaniu strony.
 */
declare(strict_types=1);

const CMS_SLOT_WIDTHS = [480, 800, 1200, 1600, 1920];

/** Przetwarza wgrany obraz tła do kilku szerokości (dla srcset). @return array{id:string} */
function cms_image_process_slot(array $file): array
{
    [$img, $w, $h] = cms_image_open($file);
    if (!is_dir(CMS_SLOTS) && !@mkdir(CMS_SLOTS, 0755, true) && !is_dir(CMS_SLOTS)) {
        throw new RuntimeException('Nie udało się przygotować katalogu na obrazy.');
    }
    if (!is_file(CMS_SLOTS . '/.htaccess') && is_file(CMS_GALLERY . '/.htaccess')) {
        @copy(CMS_GALLERY . '/.htaccess', CMS_SLOTS . '/.htaccess');
    }

    $widths = array_values(array_filter(CMS_SLOT_WIDTHS, static fn(int $x) => $x < $w));
    $widths[] = min($w, max(CMS_SLOT_WIDTHS));
    $widths = array_values(array_unique($widths));

    $id = 's' . bin2hex(random_bytes(5));
    $written = [];
    try {
        foreach ($widths as $tw) {
            $out = $tw === $w ? $img : imagescale($img, $tw, max(1, (int) round($h * $tw / $w)), IMG_BICUBIC);
            if ($out === false) {
                throw new RuntimeException('Nie udało się zmniejszyć obrazu.');
            }
            imagealphablending($out, false);
            imagesavealpha($out, true);
            $path = CMS_SLOTS . '/' . $id . '-' . $tw . '.webp';
            if (!@imagewebp($out, $path, 80)) {
                throw new RuntimeException('Nie udało się zapisać obrazu na serwerze.');
            }
            @chmod($path, 0644);
            $written[] = $path;
        }
    } catch (Throwable $e) {
        foreach ($written as $p) {
            @unlink($p);
        }
        throw $e;
    }
    return ['id' => $id];
}

/** Pliki obrazu o danym identyfikatorze, rosnąco wg szerokości: [szerokość, adres względny, ścieżka na dysku]. */
function cms_image_files(string $id): array
{
    $files = [];
    if ($id === 'hero') {
        foreach (CMS_SLOT_WIDTHS as $w) {
            $files[] = [$w, 'img/web/hero-' . $w . '.webp', CMS_ROOT . '/img/web/hero-' . $w . '.webp'];
        }
    } elseif (preg_match('/^(?:g\d{1,3}|u[0-9a-f]{10})$/', $id)) {
        $path = CMS_GALLERY . '/' . $id . '-sm.webp';
        $size = is_file($path) ? @getimagesize($path) : false;
        if ($size !== false) {
            $files[] = [(int) $size[0], 'img/web/gallery/' . $id . '-sm.webp', $path];
        }
    } elseif (preg_match('/^s[0-9a-f]{10}$/', $id)) {
        foreach (glob(CMS_SLOTS . '/' . $id . '-*.webp') ?: [] as $path) {
            if (preg_match('/-(\d+)\.webp$/', $path, $m)) {
                $files[] = [(int) $m[1], 'img/web/slots/' . basename($path), $path];
            }
        }
        usort($files, static fn($a, $b) => $a[0] <=> $b[0]);
    }
    return array_values(array_filter($files, static fn($f) => is_file($f[2])));
}

/** Dane do znaczników <img>/<link>: src, srcset, w, h. Null, gdy identyfikator jest nieznany lub brakuje plików. */
function cms_image_info(string $id): ?array
{
    $files = cms_image_files($id);
    if (!$files) {
        return null;
    }
    $main = $files[0];
    foreach ($files as $f) {
        if ($f[0] <= 1600) {
            $main = $f;
        }
    }
    $size = @getimagesize($main[2]);
    if ($size === false) {
        return null;
    }
    return [
        'src' => $main[1],
        'srcset' => implode(', ', array_map(static fn($f) => $f[1] . ' ' . $f[0] . 'w', $files)),
        'w' => (int) $size[0],
        'h' => (int) $size[1],
    ];
}

/** Wartość pola obrazu z uzupełnieniem o wartość domyślną. @return array{id:string,alt:string} */
function cms_image_normalize(array $f, $value): array
{
    $def = is_array($f['default'] ?? null) ? $f['default'] : ['id' => '', 'alt' => ''];
    if (!is_array($value) || !is_string($value['id'] ?? null) || $value['id'] === '') {
        return ['id' => (string) $def['id'], 'alt' => (string) ($def['alt'] ?? '')];
    }
    return ['id' => $value['id'], 'alt' => is_string($value['alt'] ?? null) ? $value['alt'] : ''];
}

/** Zwraca kopię treści, w której pola obrazów mają dodatkowo src, srcset, w, h (do szablonu). */
function cms_images_resolve(array $content): array
{
    $one = static function (array $f, $value): array {
        $v = cms_image_normalize($f, $value);
        $info = cms_image_info($v['id']);
        if ($info === null && !empty($f['default']['id'])) {
            $info = cms_image_info((string) $f['default']['id']);
            $v['id'] = (string) $f['default']['id'];
        }
        if ($info === null) {
            throw new RuntimeException('Brak pliku obrazu dla pola „' . ($f['label'] ?? $f['path'] ?? '') . '”.');
        }
        return $v + $info;
    };

    foreach (cms_schema() as $section) {
        foreach ($section['fields'] as $f) {
            if ($f['type'] === 'image') {
                cms_path_set($content, $f['path'], $one($f, cms_path_get($content, $f['path'])));
            } elseif ($f['type'] === 'list') {
                $list = cms_path_get($content, $f['path']);
                foreach ($f['item'] as $sub) {
                    if ($sub['type'] !== 'image' || !is_array($list)) {
                        continue;
                    }
                    foreach ($list as $i => $item) {
                        $list[$i][$sub['key']] = $one($sub, is_array($item) ? ($item[$sub['key']] ?? null) : null);
                    }
                }
                if (is_array($list)) {
                    cms_path_set($content, $f['path'], $list);
                }
            }
        }
    }
    return $content;
}

/** Przenosi stary zapis kafelków okazji (img/w/h/alt) do pola „image”. */
function cms_content_migrate(array $c): array
{
    foreach ((array) ($c['occasions']['items'] ?? []) as $i => $item) {
        if (is_array($item) && !isset($item['image']) && isset($item['img'])) {
            $c['occasions']['items'][$i]['image'] = ['id' => (string) $item['img'], 'alt' => (string) ($item['alt'] ?? '')];
            unset($c['occasions']['items'][$i]['img'], $c['occasions']['items'][$i]['w'], $c['occasions']['items'][$i]['h'], $c['occasions']['items'][$i]['alt']);
        }
    }
    // Powrót do filtrów chrzciny / komunie / urodziny / inne z zapisów o podziale eventy / dekoracje / upominki
    $dekoracje = array_fill_keys(['g17', 'g22', 'g36'], 'chrzciny')
        + array_fill_keys(['g14', 'g23', 'g24', 'g28', 'g35', 'g39', 'g40'], 'komunie');
    foreach ((array) ($c['gallery']['items'] ?? []) as $i => $item) {
        $cat = is_array($item) ? ($item['cat'] ?? '') : '';
        if ($cat === 'eventy') {
            $c['gallery']['items'][$i]['cat'] = 'inne';
        } elseif ($cat === 'upominki') {
            $c['gallery']['items'][$i]['cat'] = 'urodziny';
        } elseif ($cat === 'dekoracje') {
            $c['gallery']['items'][$i]['cat'] = $dekoracje[$item['id'] ?? ''] ?? 'inne';
        }
    }
    // „key” kafelka okazji to filtr galerii otwierany po kliknięciu
    $tileFilters = ['eventy' => 'inne', 'dekoracje' => 'all', 'upominki' => 'urodziny'];
    foreach ((array) ($c['occasions']['items'] ?? []) as $i => $item) {
        if (is_array($item) && isset($tileFilters[$item['key'] ?? ''])) {
            $c['occasions']['items'][$i]['key'] = $tileFilters[$item['key']];
        }
    }
    return $c;
}

/** Identyfikatory wgranych plików (galeria „u…” i obrazy tła „s…”) wymienione w danym tekście JSON. */
function cms_uploaded_ids(string $json): array
{
    preg_match_all('/"((?:u|s)[0-9a-f]{10})"/', $json, $m);
    return array_flip($m[1]);
}

/** Usuwa wgrane, nieużywane obrazy tła (poza bieżącą treścią i kopiami zapasowymi), starsze niż doba. */
function cms_slots_cleanup(array $content): void
{
    $keep = cms_uploaded_ids((string) json_encode($content));
    foreach (cms_backups_list() as $b) {
        $keep += cms_uploaded_ids((string) @file_get_contents(cms_backups_dir() . '/' . $b['name']));
    }
    foreach (glob(CMS_SLOTS . '/s*-*.webp') ?: [] as $f) {
        if (preg_match('/^(s[0-9a-f]{10})-\d+\.webp$/', basename($f), $m) && !isset($keep[$m[1]]) && filemtime($f) < time() - 86400) {
            @unlink($f);
        }
    }
}
