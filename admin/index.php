<?php
/** Panel administracyjny – jedyny punkt wejścia (logowanie, edycja treści, zdjęcia, kopie). */
declare(strict_types=1);

require __DIR__ . '/../cms/bootstrap.php';
require __DIR__ . '/../cms/admin_ui.php';

header('Content-Security-Policy: default-src \'none\'; script-src \'self\'; style-src \'self\'; img-src \'self\' data: blob:; connect-src \'self\'; form-action \'self\'; base-uri \'none\'; frame-ancestors \'none\'');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store, max-age=0');
header('X-Robots-Tag: noindex, nofollow');

function admin_html(string $html, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    echo $html;
    exit;
}

function admin_json(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function admin_redirect(string $tab = ''): never
{
    header('Location: ./' . ($tab !== '' ? '#' . rawurlencode($tab) : ''), true, 303);
    exit;
}

function admin_tab($v): string
{
    $ids = array_map(static fn($s) => $s['id'], cms_schema());
    $ids[] = 'konto';
    return is_string($v) && in_array($v, $ids, true) ? $v : 'start';
}

function admin_editor(array $content, array $errors = [], ?string $flash = null, string $tab = 'start', int $status = 200): never
{
    admin_html(cms_ui_editor($content, $errors, $flash, cms_backups_list(), cms_auth_load() ?? [], cms_csrf(), $tab), $status);
}

$action = '';
try {
    cms_session_start();
    $method = (string) ($_SERVER['REQUEST_METHOD'] ?? '');
    if ($method === 'POST') {
        $action = (string) ($_POST['a'] ?? '');
    } elseif ($method !== 'GET' && $method !== 'HEAD') {
        header('Allow: GET, POST');
        admin_html('Metoda niedozwolona.', 405);
    }

    if ($method !== 'POST') {
        if (!cms_is_auth()) {
            admin_html(cms_ui_login(null, cms_csrf()));
        }
        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);
        admin_editor(cms_content_load(), [], is_string($flash) ? $flash : null);
    }

    $wantsJson = $action === 'upload' || $action === 'ping';
    $reject = static function (string $msg, int $status) use ($wantsJson): never {
        $wantsJson ? admin_json(['ok' => false, 'error' => $msg], $status) : admin_html(h($msg), $status);
    };

    if (!cms_same_origin()) {
        cms_log('csrf_origin');
        $reject('Nieprawidłowe żądanie.', 403);
    }

    $token = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
    $token = is_string($token) ? $token : null;

    if ($action === 'login') {
        if (!cms_csrf_ok($token)) {
            admin_html(cms_ui_login('Sesja wygasła. Spróbuj ponownie.', cms_csrf()), 403);
        }
        $err = cms_login_attempt((string) ($_POST['user'] ?? ''), (string) ($_POST['pass'] ?? ''), (string) ($_POST['code'] ?? ''));
        if ($err !== null) {
            admin_html(cms_ui_login($err, cms_csrf()), 401);
        }
        cms_session_cleanup();
        cms_session_login((string) (cms_auth_load()['user'] ?? ''));
        admin_redirect();
    }

    if (!cms_is_auth() || !cms_csrf_ok($token)) {
        $reject('Sesja wygasła. Zaloguj się ponownie.', 403);
    }

    switch ($action) {
        case 'ping':
            admin_json(['ok' => true]);

        case 'logout':
            cms_log('logout');
            cms_session_destroy();
            admin_redirect();

        case 'upload':
            if (count((array) ($_SESSION['pending'] ?? [])) + count((array) ($_SESSION['pending_slots'] ?? [])) >= 100) {
                admin_json(['ok' => false, 'error' => 'Zbyt wiele niezapisanych zdjęć. Najpierw zapisz zmiany.'], 429);
            }
            try {
                if (($_POST['kind'] ?? '') === 'slot') {
                    $img = cms_image_process_slot((array) ($_FILES['photo'] ?? []));
                    $_SESSION['pending_slots'][$img['id']] = true;
                    cms_log('upload', ['id' => $img['id']]);
                    admin_json(['ok' => true, 'id' => $img['id'], 'src' => cms_image_info($img['id'])['src'] ?? '']);
                }
                $img = cms_image_process((array) ($_FILES['photo'] ?? []));
            } catch (RuntimeException $e) {
                admin_json(['ok' => false, 'error' => $e->getMessage()], 422);
            }
            $_SESSION['pending'][$img['id']] = ['w' => $img['w'], 'h' => $img['h']];
            cms_log('upload', ['id' => $img['id']]);
            admin_json(['ok' => true, 'id' => $img['id']]);

        case 'save':
            $tab = admin_tab($_POST['tab'] ?? '');
            $post = is_array($_POST['f'] ?? null) ? $_POST['f'] : [];
            [$new, $errors] = cms_content_apply(cms_content_load(), $post, (array) ($_SESSION['pending'] ?? []));
            if ($errors) {
                admin_editor($new, $errors, null, $tab, 422);
            }
            cms_content_save($new);
            $_SESSION['pending'] = [];
            $_SESSION['pending_slots'] = [];
            cms_log('save');
            $_SESSION['flash'] = 'Zapisano. Zmiany są już widoczne na stronie.';
            admin_redirect($tab);

        case 'restore':
            $name = (string) ($_POST['name'] ?? '');
            cms_content_restore($name);
            cms_log('restore', ['name' => $name]);
            $_SESSION['flash'] = 'Przywrócono wybraną wersję strony.';
            admin_redirect('konto');

        case 'password':
            $auth = cms_auth_load();
            $current = (string) ($_POST['old'] ?? '');
            $new = (string) ($_POST['new'] ?? '');
            if (!$auth || !password_verify($current, (string) $auth['hash'])) {
                $msg = 'Obecne hasło jest nieprawidłowe.';
            } elseif ($new !== (string) ($_POST['new2'] ?? '')) {
                $msg = 'Nowe hasła nie są takie same.';
            } else {
                $msg = cms_password_error($new);
            }
            if ($msg !== null) {
                cms_log('password_fail');
                admin_editor(cms_content_load(), [$msg], null, 'konto', 422);
            }
            $auth['hash'] = password_hash($new, PASSWORD_DEFAULT);
            cms_json_write(cms_auth_file(), $auth, 0600);
            session_regenerate_id(true);
            cms_session_purge_others();
            cms_log('password_changed');
            $_SESSION['flash'] = 'Hasło zostało zmienione.';
            admin_redirect('konto');

        default:
            $reject('Nieprawidłowe żądanie.', 400);
    }
} catch (Throwable $e) {
    cms_log('error', ['msg' => $e->getMessage(), 'file' => basename($e->getFile()), 'line' => $e->getLine()]);
    $msg = 'Wystąpił błąd. Zmiany nie zostały zapisane, strona działa bez zmian. Spróbuj ponownie lub skontaktuj się z administratorem.';
    if ($action === 'upload' || $action === 'ping') {
        admin_json(['ok' => false, 'error' => $msg], 500);
    }
    admin_html(cms_ui_page('Błąd', '<main class="login"><h1>Błąd</h1><p class="alert alert--error">' . h($msg) . '</p><p><a href="./">Wróć do panelu</a></p></main>'), 500);
}
