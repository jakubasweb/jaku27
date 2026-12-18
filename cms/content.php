<?php
/** Treści: wczytywanie, walidacja wg schematu, zapis z kopią zapasową, przywracanie. */
declare(strict_types=1);

function cms_content_file(): string
{
    return CMS_DATA . '/content.json';
}

function cms_content_load(): array
{
    $file = cms_content_file();
    // Pierwsze uruchomienie: żywa treść powstaje z wzorca z repozytorium, który nigdy nie jest nadpisywany przez panel
    if (!is_file($file) && is_file(CMS_ROOT . '/data/content.seed.json')) {
        cms_dir();
        copy(CMS_ROOT . '/data/content.seed.json', $file);
    }
    $c = cms_json_read($file);
    if ($c === null) {
        throw new RuntimeException('Brak pliku treści (data/content.json).');
    }
    return cms_content_migrate($c);
}

function cms_path_get(array $arr, string $path)
{
    foreach (explode('.', $path) as $seg) {
        if (!is_array($arr) || !array_key_exists($seg, $arr)) {
            return null;
        }
        $arr = $arr[$seg];
    }
    return $arr;
}

function cms_path_set(array &$arr, string $path, $value): void
{
    $ref = &$arr;
    foreach (explode('.', $path) as $seg) {
        if (!isset($ref[$seg]) || !is_array($ref[$seg])) {
            $ref[$seg] = [];
        }
        $ref = &$ref[$seg];
    }
    $ref = $value;
}

/* ---------- Czyszczenie danych ---------- */

function cms_clean_text($v, int $max): string
{
    if (!is_string($v) || !mb_check_encoding($v, 'UTF-8')) {
        return '';
    }
    $v = preg_replace('/[\x00-\x1F\x7F\x{2028}\x{2029}]+/u', ' ', $v) ?? '';
    $v = preg_replace('/\s+/u', ' ', $v) ?? '';
    return mb_substr(trim($v), 0, $max);
}

function cms_clean_lines($v, int $max, int $maxItems): array
{
    if (!is_string($v) || !mb_check_encoding($v, 'UTF-8')) {
        return [];
    }
    $out = [];
    foreach (preg_split('/\R/u', $v) ?: [] as $line) {
        $line = cms_clean_text($line, $max);
        if ($line !== '') {
            $out[] = $line;
        }
    }
    return array_slice($out, 0, $maxItems);
}

/** Waliduje jedno pole schematu; błędy dopisuje do $errors. */
function cms_field_value(array $f, $in, $old, array &$errors, string $where)
{
    $label = $where . ($f['label'] ?? '');
    switch ($f['type']) {
        case 'text':
        case 'textarea':
            $v = cms_clean_text($in, (int) ($f['max'] ?? 200));
            if ($v === '' && ($f['required'] ?? true)) {
                $errors[] = 'Pole „' . $label . '” nie może być puste.';
                return is_string($old) ? $old : '';
            }
            if ($v !== '' && ($f['validate'] ?? '') === 'email' && !filter_var($v, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Pole „' . $label . '” musi zawierać poprawny adres e-mail.';
            }
            if ($v !== '' && ($f['validate'] ?? '') === 'phone') {
                $digits = preg_replace('/\D/', '', $v) ?? '';
                if (!preg_match('/^[\d\s()+-]+$/', $v) || strlen($digits) < 9 || strlen($digits) > 15) {
                    $errors[] = 'Pole „' . $label . '” musi zawierać poprawny numer telefonu.';
                }
            }
            return $v;
        case 'lines':
            $v = cms_clean_lines($in, (int) ($f['max'] ?? 100), (int) ($f['maxItems'] ?? 20));
            if (count($v) < (int) ($f['min'] ?? 0)) {
                $errors[] = 'Pole „' . $label . '” nie może być puste.';
                return is_array($old) ? $old : [];
            }
            return $v;
        case 'bool':
            return !empty($in);
        case 'image':
            $cur = cms_image_normalize($f, $old);
            if (!is_array($in)) {
                return $cur;
            }
            $id = is_string($in['id'] ?? null) ? $in['id'] : '';
            if ($id !== $cur['id'] && cms_image_info($id) === null) {
                $errors[] = 'Pole „' . $label . '” wskazuje nieznany lub usunięty obraz. Wgraj obraz ponownie.';
                $id = $cur['id'];
            }
            return ['id' => $id, 'alt' => cms_clean_text($in['alt'] ?? '', 200)];
        case 'select':
            $opts = $f['options'] ?? [];
            if (is_string($in) && array_key_exists($in, $opts)) {
                return $in;
            }
            return is_string($old) && array_key_exists($old, $opts) ? $old : (string) array_key_first($opts);
    }
    return $old;
}

function cms_list_value(array $f, $in, $old, array &$errors, string $where)
{
    $in = is_array($in) ? $in : [];
    $old = is_array($old) ? array_values($old) : [];
    $label = $where . $f['label'];

    if (!empty($f['fixed'])) {
        $out = [];
        foreach ($old as $i => $oldItem) {
            $item = $oldItem;
            $post = is_array($in[$i] ?? null) ? $in[$i] : [];
            foreach ($f['item'] as $sub) {
                $item[$sub['key']] = cms_field_value($sub, $post[$sub['key']] ?? null, $oldItem[$sub['key']] ?? null, $errors, $label . ' ' . ($i + 1) . ' – ');
            }
            $out[] = $item;
        }
        return $out;
    }

    $out = [];
    foreach (array_values($in) as $i => $post) {
        if (!is_array($post)) {
            continue;
        }
        $item = [];
        foreach ($f['item'] as $sub) {
            $item[$sub['key']] = cms_field_value($sub, $post[$sub['key']] ?? null, null, $errors, $label . ' ' . (count($out) + 1) . ' – ');
        }
        $out[] = $item;
    }
    $min = (int) ($f['min'] ?? 0);
    $max = (int) ($f['max'] ?? 100);
    if (count($out) < $min) {
        $errors[] = 'W sekcji „' . $label . '” musi zostać co najmniej ' . $min . ' pozycja.';
        return $old;
    }
    if (count($out) > $max) {
        $errors[] = 'W sekcji „' . $label . '” może być najwyżej ' . $max . ' pozycji.';
        return $old;
    }
    return $out;
}

function cms_gallery_value(array $old, $in, array $pending, array &$errors): array
{
    $byId = [];
    foreach ($old as $it) {
        $byId[$it['id']] = $it;
    }
    $out = [];
    $seen = [];
    foreach (is_array($in) ? array_values($in) : [] as $row) {
        $id = is_array($row) && is_string($row['id'] ?? null) ? $row['id'] : '';
        if ($id === '' || isset($seen[$id])) {
            continue;
        }
        if (isset($byId[$id])) {
            $item = $byId[$id];
        } elseif (isset($pending[$id])) {
            $item = ['id' => $id, 'w' => (int) $pending[$id]['w'], 'h' => (int) $pending[$id]['h']];
        } else {
            continue; // nieznany identyfikator – nie da się podstawić dowolnej ścieżki
        }
        $seen[$id] = true;
        $cat = is_string($row['cat'] ?? null) ? $row['cat'] : '';
        $cap = cms_clean_text($row['cap'] ?? '', 80);
        $alt = cms_clean_text($row['alt'] ?? '', 200);
        $item['cat'] = array_key_exists($cat, CMS_CATEGORIES) ? $cat : CMS_CATEGORY_DEFAULT;
        $item['cap'] = $cap !== '' ? $cap : ($alt !== '' ? mb_substr($alt, 0, 80) : 'Realizacja');
        $item['alt'] = $alt !== '' ? $alt : ($cap !== '' ? $cap : 'Dekoracja z balonów');
        $out[] = $item;
    }
    if (count($out) > 200) {
        $errors[] = 'W galerii może być najwyżej 200 zdjęć.';
        return $old;
    }
    return $out;
}

/**
 * Przetwarza dane z formularza. Zwraca [nowa treść, błędy].
 * Pola spoza schematu (adres strony, nazwa, ikony itp.) zostają takie, jakie były.
 */
function cms_content_apply(array $old, array $post, array $pending): array
{
    $new = $old;
    $errors = [];
    foreach (cms_schema() as $section) {
        foreach ($section['fields'] as $f) {
            $in = cms_path_get($post, $f['path']);
            $cur = cms_path_get($old, $f['path']);
            $where = $section['label'] . ' → ';
            if ($f['type'] === 'list') {
                $val = cms_list_value($f, $in, $cur, $errors, $where);
            } elseif ($f['type'] === 'gallery') {
                $val = cms_gallery_value(is_array($cur) ? $cur : [], $in, $pending, $errors);
            } else {
                $val = cms_field_value($f, $in, $cur, $errors, $where);
            }
            cms_path_set($new, $f['path'], $val);
        }
    }
    return [$new, $errors];
}

/* ---------- Kopie zapasowe i zapis ---------- */

function cms_backups_dir(): string
{
    return cms_dir('backups');
}

/** @return list<array{name:string,time:int}> od najnowszej */
function cms_backups_list(): array
{
    $out = [];
    foreach (glob(cms_backups_dir() . '/content-*.json') ?: [] as $f) {
        $name = basename($f);
        if (preg_match('/^content-(\d{8})-(\d{6})-[0-9a-f]{4}\.json$/', $name, $m)) {
            $t = DateTime::createFromFormat('YmdHis', $m[1] . $m[2]);
            $out[] = ['name' => $name, 'time' => $t ? $t->getTimestamp() : 0];
        }
    }
    usort($out, static fn($a, $b) => strcmp($b['name'], $a['name']));
    return $out;
}

function cms_backup_make(): void
{
    $cur = @file_get_contents(cms_content_file());
    if ($cur === false) {
        return;
    }
    cms_write(cms_backups_dir() . '/content-' . date('Ymd-His') . '-' . bin2hex(random_bytes(2)) . '.json', $cur, 0600);
    foreach (array_slice(cms_backups_list(), CMS_BACKUPS_KEEP) as $b) {
        @unlink(cms_backups_dir() . '/' . $b['name']);
    }
}

/** Zapisuje treść i generuje stronę; w razie błędu przywraca poprzednią wersję. */
function cms_content_save(array $new): void
{
    cms_render_html($new); // błąd szablonu wychodzi przed jakimkolwiek zapisem

    $old = @file_get_contents(cms_content_file());
    cms_backup_make();
    cms_json_write(cms_content_file(), $new, 0640);
    try {
        cms_render_site($new);
    } catch (Throwable $e) {
        if ($old !== false) {
            cms_write(cms_content_file(), $old, 0640);
        }
        throw $e;
    }
    cms_gallery_cleanup($new);
    cms_slots_cleanup($new);
}

function cms_content_restore(string $name): void
{
    if (!preg_match('/^content-\d{8}-\d{6}-[0-9a-f]{4}\.json$/', $name)) {
        throw new RuntimeException('Nieprawidłowa kopia.');
    }
    $c = cms_json_read(cms_backups_dir() . '/' . $name);
    if ($c === null) {
        throw new RuntimeException('Nie można odczytać kopii.');
    }
    $c = cms_content_migrate($c);
    $c['gallery']['items'] = array_values(array_filter(
        (array) ($c['gallery']['items'] ?? []),
        static fn($it) => is_file(CMS_GALLERY . '/' . $it['id'] . '-sm.webp')
    ));
    cms_content_save($c);
}

/* ---------- Pliki galerii ---------- */

function cms_gallery_ids(array $content): array
{
    return array_map(static fn($it) => (string) $it['id'], (array) ($content['gallery']['items'] ?? []));
}

/** Usuwa wgrane przez panel, nieużywane zdjęcia (poza bieżącą treścią i kopiami zapasowymi). */
function cms_gallery_cleanup(array $content): void
{
    $keep = array_flip(cms_gallery_ids($content)) + cms_uploaded_ids((string) json_encode($content));
    foreach (cms_backups_list() as $b) {
        $c = cms_json_read(cms_backups_dir() . '/' . $b['name']);
        if ($c) {
            $keep += array_flip(cms_gallery_ids($c)) + cms_uploaded_ids((string) json_encode($c));
        }
    }
    foreach (glob(CMS_GALLERY . '/u*-*.webp') ?: [] as $f) {
        if (preg_match('/^(u[0-9a-f]{10})-(sm|lg)\.webp$/', basename($f), $m) && !isset($keep[$m[1]]) && filemtime($f) < time() - 86400) {
            @unlink($f);
        }
    }
}
