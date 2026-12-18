<?php
/** Widoki panelu administracyjnego (HTML bez stylów i skryptów inline – panel działa pod ścisłym CSP). */
declare(strict_types=1);

function h($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function cms_ui_name(string $path): string
{
    $parts = explode('.', $path);
    return 'f[' . implode('][', $parts) . ']';
}

function cms_ui_page(string $title, string $body, string $class = ''): string
{
    return '<!DOCTYPE html><html lang="pl"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex, nofollow">'
        . '<title>' . h($title) . '</title><link rel="stylesheet" href="admin.css"></head>'
        . '<body class="' . h($class) . '">' . $body . '</body></html>';
}

function cms_ui_login(?string $error, string $csrf, bool $locked = false): string
{
    $b = '<main class="login"><h1>Panel strony Jaku</h1><p class="muted">Zaloguj się, aby edytować treść strony.</p>';
    if ($error) {
        $b .= '<p class="alert alert--error" role="alert">' . h($error) . '</p>';
    }
    $b .= '<form method="post" action="./" autocomplete="off">'
        . '<input type="hidden" name="a" value="login"><input type="hidden" name="csrf" value="' . h($csrf) . '">'
        . '<label for="u">Login</label><input id="u" name="user" type="text" autocomplete="username" required autofocus maxlength="80">'
        . '<label for="p">Hasło</label><input id="p" name="pass" type="password" autocomplete="current-password" required maxlength="200">'
        . '<label for="c">Kod z aplikacji <span class="muted">(jeśli włączony)</span></label><input id="c" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="10">'
        . '<button class="btn" type="submit">Zaloguj</button></form></main>';
    return cms_ui_page('Logowanie – panel strony', $b, 'is-login');
}

function cms_ui_field(array $f, string $name, $value, string $id): string
{
    $label = h($f['label'] ?? '');
    $help = isset($f['help']) ? '<small class="help">' . h($f['help']) . '</small>' : '';
    $max = (int) ($f['max'] ?? 0);
    switch ($f['type']) {
        case 'text':
            return '<div class="field"><label for="' . $id . '">' . $label . '</label>'
                . '<input id="' . $id . '" type="text" name="' . h($name) . '" value="' . h($value) . '"' . ($max ? ' maxlength="' . $max . '"' : '') . '>' . $help . '</div>';
        case 'textarea':
            return '<div class="field"><label for="' . $id . '">' . $label . '</label>'
                . '<textarea id="' . $id . '" name="' . h($name) . '" rows="3"' . ($max ? ' maxlength="' . $max . '"' : '') . '>' . h($value) . '</textarea>' . $help . '</div>';
        case 'lines':
            $rows = max(3, min(10, count((array) $value) + 1));
            return '<div class="field"><label for="' . $id . '">' . $label . '</label>'
                . '<textarea id="' . $id . '" name="' . h($name) . '" rows="' . $rows . '">' . h(implode("\n", (array) $value)) . '</textarea>' . $help . '</div>';
        case 'bool':
            return '<div class="field"><label class="check"><input type="checkbox" name="' . h($name) . '" value="1"' . ($value ? ' checked' : '') . '> ' . $label . '</label></div>';
        case 'image':
            $cur = cms_image_normalize($f, $value);
            $info = cms_image_info($cur['id']);
            $def = '';
            if (!empty($f['default']['id'])) {
                $defInfo = cms_image_info((string) $f['default']['id']);
                $info ??= $defInfo;
                $def = ' data-default-id="' . h($f['default']['id']) . '" data-default-alt="' . h($f['default']['alt'] ?? '') . '" data-default-src="' . h($defInfo['src'] ?? '') . '"';
            }
            return '<div class="field imgfield" data-image' . $def . '><span class="imgfield__label" id="' . $id . 'l">' . $label . '</span>'
                . '<div class="imgfield__row"><img class="imgfield__preview" src="../' . h($info['src'] ?? '') . '" alt="" data-image-preview>'
                . '<div class="imgfield__ctl"><input type="hidden" name="' . h($name) . '[id]" value="' . h($cur['id']) . '" data-image-id>'
                . '<div class="imgfield__btns"><input id="' . $id . 'f" class="sr-only" type="file" accept="image/jpeg,image/png,image/webp" data-image-upload aria-describedby="' . $id . 's">'
                . '<label class="btn btn--small imgfield__pick" for="' . $id . 'f">Zmień obraz</label>'
                . ($def !== '' ? '<button type="button" class="btn btn--small" data-image-reset>Przywróć domyślny</button>' : '') . '</div>'
                . '<p class="upload__status" id="' . $id . 's" role="status" aria-live="polite" data-image-status></p>'
                . '<label for="' . $id . 'a">Opis obrazu <span class="muted">(dla Google i osób niewidomych; zostaw puste, jeśli obraz jest tylko ozdobą)</span></label>'
                . '<input id="' . $id . 'a" type="text" name="' . h($name) . '[alt]" value="' . h($cur['alt']) . '" maxlength="200" data-image-alt></div></div>' . $help . '</div>';
                        case 'select':
                            $o = '';
            foreach ($f['options'] as $k => $t) {
                $o .= '<option value="' . h($k) . '"' . ((string) $k === (string) $value ? ' selected' : '') . '>' . h($t) . '</option>';
            }
            return '<div class="field"><label for="' . $id . '">' . $label . '</label><select id="' . $id . '" name="' . h($name) . '">' . $o . '</select></div>';
    }
    return '';
}

function cms_ui_list_item(array $f, string $base, string $idx, array $values): string
{
    $fixed = !empty($f['fixed']);
    $h = '<fieldset class="item" data-item><legend class="item__title">' . h($f['itemLabel'] ?? 'Pozycja') . ' <span class="item__no"></span></legend>';
    if (!$fixed) {
        $h .= '<div class="item__tools">';
        if (!empty($f['movable'])) {
            $h .= '<button type="button" class="btn btn--small" data-move="-1" aria-label="Przesuń wyżej">▲</button>'
                . '<button type="button" class="btn btn--small" data-move="1" aria-label="Przesuń niżej">▼</button>';
        }
        $h .= '<button type="button" class="btn btn--small btn--danger" data-remove>Usuń</button></div>';
    }
    foreach ($f['item'] as $sub) {
        $n = $base . '[' . $idx . '][' . $sub['key'] . ']';
        $h .= cms_ui_field($sub, $n, $values[$sub['key']] ?? ($sub['type'] === 'lines' ? [] : ''), 'f' . bin2hex(random_bytes(4)));
    }
    return $h . '</fieldset>';
}

function cms_ui_list(array $f, array $items): string
{
    $base = cms_ui_name($f['path']);
    $fixed = !empty($f['fixed']);
    $h = '<div class="field repeat" data-repeat><h3 class="repeat__title">' . h($f['label']) . '</h3><div data-items>';
    foreach (array_values($items) as $i => $it) {
        $h .= cms_ui_list_item($f, $base, (string) $i, $it);
    }
    $h .= '</div>';
    if (!$fixed) {
        $h .= '<template data-template>' . cms_ui_list_item($f, $base, '__i__', $f['new'] ?? []) . '</template>'
            . '<button type="button" class="btn btn--ghost" data-add>+ Dodaj pozycję</button>';
    }
    return $h . '</div>';
}

function cms_ui_gallery_card(string $idx, array $it): string
{
    $base = 'f[gallery][items][' . $idx . ']';
    $cats = '';
    foreach (CMS_CATEGORIES as $k => $t) {
        $cats .= '<option value="' . h($k) . '"' . (($it['cat'] ?? CMS_CATEGORY_DEFAULT) === $k ? ' selected' : '') . '>' . h($t) . '</option>';
    }
    $id = (string) ($it['id'] ?? '');
    $uid = 'g' . bin2hex(random_bytes(4));
    return '<li class="gcard" data-item><input type="hidden" name="' . $base . '[id]" value="' . h($id) . '">'
        . ($id !== '' ? '<img class="gcard__img" src="../img/web/gallery/' . h($id) . '-sm.webp" alt="" loading="lazy">' : '<img class="gcard__img" alt="">')
        . '<div class="gcard__body">'
        . '<label for="' . $uid . 'c">Kategoria</label><select id="' . $uid . 'c" name="' . $base . '[cat]">' . $cats . '</select>'
        . '<label for="' . $uid . 't">Tytuł zdjęcia</label><input id="' . $uid . 't" type="text" name="' . $base . '[cap]" maxlength="80" value="' . h($it['cap'] ?? '') . '">'
        . '<label for="' . $uid . 'a">Opis zdjęcia <span class="muted">(co widać – dla Google i osób niewidomych)</span></label>'
        . '<textarea id="' . $uid . 'a" name="' . $base . '[alt]" rows="3" maxlength="200">' . h($it['alt'] ?? '') . '</textarea>'
        . '<div class="item__tools"><button type="button" class="btn btn--small" data-move="-1" aria-label="Przesuń wcześniej">◀</button>'
        . '<button type="button" class="btn btn--small" data-move="1" aria-label="Przesuń później">▶</button>'
        . '<button type="button" class="btn btn--small btn--danger" data-remove>Usuń</button></div>'
        . '</div></li>';
}

function cms_ui_gallery(array $items): string
{
    $h = '<div class="field repeat" data-repeat data-gallery><h3 class="repeat__title">Zdjęcia w galerii</h3>'
        . '<div class="upload"><label class="btn" for="photo-input">+ Dodaj zdjęcia</label>'
        . '<input id="photo-input" class="sr-only" type="file" accept="image/jpeg,image/png,image/webp" multiple data-upload>'
        . '<p class="muted">JPG, PNG lub WebP (do ' . (int) (CMS_MAX_UPLOAD / 1048576) . ' MB). Zdjęcia są automatycznie zmniejszane i optymalizowane. Nowe zdjęcia pojawią się na stronie po kliknięciu „Zapisz i opublikuj”.</p>'
        . '<p class="upload__status" role="status" aria-live="polite" data-upload-status></p></div>'
        . '<ul class="gallery-grid" data-items>';
    foreach (array_values($items) as $i => $it) {
        $h .= cms_ui_gallery_card((string) $i, $it);
    }
    $h .= '</ul><template data-template>' . cms_ui_gallery_card('__i__', ['cat' => CMS_CATEGORY_DEFAULT]) . '</template></div>';
    return $h;
}

function cms_ui_editor(array $content, array $errors, ?string $flash, array $backups, array $user, string $csrf, string $tab = 'start'): string
{
    $sections = cms_schema();
    $tabs = '';
    foreach ($sections as $s) {
        $tabs .= '<button type="button" class="tab" role="tab" data-tab="' . h($s['id']) . '">' . h($s['label']) . '</button>';
    }
    $tabs .= '<button type="button" class="tab" role="tab" data-tab="konto">Konto i kopie</button>';

    $b = '<header class="top"><div class="top__in"><strong class="top__title">Panel strony Jaku</strong>'
        . '<span class="top__links"><a href="../" target="_blank" rel="noopener">Zobacz stronę ↗</a>'
        . '<form method="post" action="./" class="inline"><input type="hidden" name="a" value="logout"><input type="hidden" name="csrf" value="' . h($csrf) . '"><button class="btn btn--small" type="submit">Wyloguj</button></form></span></div>'
        . '<nav class="tabs" role="tablist" aria-label="Sekcje strony">' . $tabs . '</nav></header><main class="wrap">';

    if ($flash) {
        $b .= '<p class="alert alert--ok" role="status">' . h($flash) . '</p>';
    }
    if ($errors) {
        $b .= '<div class="alert alert--error" role="alert"><strong>Nie zapisano zmian – popraw poniższe:</strong><ul>';
        foreach ($errors as $e) {
            $b .= '<li>' . h($e) . '</li>';
        }
        $b .= '</ul></div>';
    }

    $b .= '<form method="post" action="./" id="editor" autocomplete="off"><input type="hidden" name="a" value="save">'
        . '<input type="hidden" name="csrf" value="' . h($csrf) . '"><input type="hidden" name="tab" value="' . h($tab) . '" data-tab-field>';
    foreach ($sections as $s) {
        $b .= '<section class="panel" id="p-' . h($s['id']) . '" data-panel="' . h($s['id']) . '"><h2>' . h($s['label']) . '</h2>';
        foreach ($s['fields'] as $f) {
            $val = cms_path_get($content, $f['path']);
            if ($f['type'] === 'list') {
                $b .= cms_ui_list($f, (array) $val);
            } elseif ($f['type'] === 'gallery') {
                $b .= cms_ui_gallery((array) $val);
            } else {
                $b .= cms_ui_field($f, cms_ui_name($f['path']), $val, 'f' . bin2hex(random_bytes(4)));
            }
        }
        $b .= '</section>';
    }
    $b .= '<div class="savebar" data-savebar><span class="muted" data-dirty hidden>Masz niezapisane zmiany</span>'
        . '<button type="submit" class="btn btn--primary">Zapisz i opublikuj</button></div></form>';

    // Konto i kopie
    $b .= '<section class="panel" id="p-konto" data-panel="konto"><h2>Konto i kopie zapasowe</h2>'
        . '<div class="card"><h3>Zmiana hasła</h3><form method="post" action="./" autocomplete="off">'
        . '<input type="hidden" name="a" value="password"><input type="hidden" name="csrf" value="' . h($csrf) . '">'
        . '<div class="field"><label for="pw0">Obecne hasło</label><input id="pw0" type="password" name="old" autocomplete="current-password" required></div>'
        . '<div class="field"><label for="pw1">Nowe hasło (min. ' . CMS_MIN_PASSWORD . ' znaków)</label><input id="pw1" type="password" name="new" autocomplete="new-password" required minlength="' . CMS_MIN_PASSWORD . '"></div>'
        . '<div class="field"><label for="pw2">Powtórz nowe hasło</label><input id="pw2" type="password" name="new2" autocomplete="new-password" required minlength="' . CMS_MIN_PASSWORD . '"></div>'
        . '<button type="submit" class="btn">Zmień hasło</button></form>'
        . '<p class="muted">Logowanie dwuskładnikowe (kod z aplikacji): ' . (!empty($user['totp']['secret']) ? '<strong>włączone</strong>' : 'wyłączone – włącza je administrator poleceniem <code>php cms/cli.php totp:enable</code>') . '.</p></div>'
        . '<div class="card"><h3>Poprzednie wersje strony</h3><p class="muted">Przed każdym zapisem program zachowuje poprzednią wersję treści (ostatnie ' . CMS_BACKUPS_KEEP . '). Przywrócenie też można cofnąć.</p>';
    if (!$backups) {
        $b .= '<p>Brak kopii – pojawią się po pierwszym zapisie.</p>';
    } else {
        $b .= '<ul class="backups">';
        foreach ($backups as $bk) {
            $b .= '<li><span>' . h(date('d.m.Y H:i:s', $bk['time'])) . '</span>'
                . '<form method="post" action="./" class="inline" data-confirm="Przywrócić wersję z ' . h(date('d.m.Y H:i', $bk['time'])) . '? Obecna wersja zostanie zachowana w kopiach.">'
                . '<input type="hidden" name="a" value="restore"><input type="hidden" name="csrf" value="' . h($csrf) . '"><input type="hidden" name="name" value="' . h($bk['name']) . '">'
                . '<button type="submit" class="btn btn--small">Przywróć</button></form></li>';
        }
        $b .= '</ul>';
    }
    $b .= '</div></section></main><script src="admin.js" data-csrf="' . h($csrf) . '" defer></script>';
    return cms_ui_page('Panel strony Jaku', $b);
}
