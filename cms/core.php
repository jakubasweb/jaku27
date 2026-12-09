<?php
/** Rdzeń: pliki, logi, sesje, CSRF, limity prób, logowanie, TOTP. */
declare(strict_types=1);

const CMS_DUMMY_HASH = '$2y$11$1dzWVL7utehOjvGrPK4GoOvgDdcqj25tR3GzluhArg5en5Oyi51gm';

/* ---------- Pliki ---------- */

function cms_dir(string $sub = ''): string
{
    $root = CMS_DATA;
    if (!is_dir($root) && !@mkdir($root, 0700, true) && !is_dir($root)) {
        throw new RuntimeException('Nie można utworzyć katalogu danych.');
    }
    // Gdy katalog danych leży w webroot, nie może być dostępny z internetu
    if (!is_file($root . '/.htaccess')) {
        @file_put_contents($root . '/.htaccess', "Require all denied\n");
    }
    $dir = $sub === '' ? $root : $root . '/' . $sub;
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('Nie można utworzyć katalogu: ' . $sub);
    }
    return $dir;
}

function cms_json_read(string $file): ?array
{
    $raw = @file_get_contents($file);
    if ($raw === false) {
        return null;
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : null;
}

function cms_write(string $file, string $data, int $mode = 0640): void
{
    $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (file_put_contents($tmp, $data, LOCK_EX) === false) {
        throw new RuntimeException('Nie można zapisać pliku: ' . basename($file));
    }
    @chmod($tmp, $mode);
    if (!rename($tmp, $file)) {
        @unlink($tmp);
        throw new RuntimeException('Nie można zapisać pliku: ' . basename($file));
    }
}

function cms_json_write(string $file, array $data, int $mode = 0640): void
{
    cms_write($file, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n", $mode);
}

/* ---------- Żądanie i log ---------- */

function cms_ip(): string
{
    return preg_replace('/[^0-9a-fA-F:.]/', '', (string) ($_SERVER['REMOTE_ADDR'] ?? 'cli')) ?: 'cli';
}

function cms_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

function cms_log(string $event, array $ctx = []): void
{
    try {
        $file = cms_dir('logs') . '/admin.log';
        if (is_file($file) && filesize($file) > 1048576) {
            @rename($file, $file . '.1');
        }
        $line = date('c') . "\t" . cms_ip() . "\t" . $event . "\t" . json_encode($ctx, JSON_UNESCAPED_UNICODE) . "\n";
        @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
    } catch (Throwable $e) {
        // log nie może zablokować działania panelu
    }
}

/* ---------- Limity prób ---------- */

function cms_rl_file(string $key): string
{
    return cms_dir('ratelimit') . '/' . hash('sha256', $key) . '.json';
}

function cms_rl_state(string $key): array
{
    $d = cms_json_read(cms_rl_file($key)) ?? [];
    $since = time() - CMS_LOGIN_WINDOW;
    $fails = array_values(array_filter((array) ($d['fails'] ?? []), static fn($t) => is_int($t) && $t > $since));
    return ['fails' => $fails, 'lock' => (int) ($d['lock'] ?? 0)];
}

function cms_rl_wait(string $key): int
{
    return max(0, cms_rl_state($key)['lock'] - time());
}

function cms_rl_fail(string $key, int $max): void
{
    $s = cms_rl_state($key);
    $s['fails'][] = time();
    if (count($s['fails']) >= $max) {
        $s['lock'] = time() + CMS_LOGIN_LOCK;
        $s['fails'] = [];
    }
    cms_json_write(cms_rl_file($key), $s, 0600);
}

function cms_rl_reset(string $key): void
{
    @unlink(cms_rl_file($key));
}

/* ---------- TOTP (RFC 6238) ---------- */

function cms_b32_decode(string $s): string
{
    $map = array_flip(str_split('ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'));
    $bits = '';
    foreach (str_split(strtoupper(rtrim($s, '='))) as $c) {
        if (!isset($map[$c])) {
            return '';
        }
        $bits .= str_pad(decbin($map[$c]), 5, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 8) as $byte) {
        if (strlen($byte) === 8) {
            $out .= chr(bindec($byte));
        }
    }
    return $out;
}

function cms_b32_encode(string $bin): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split($bin) as $c) {
        $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 5) as $chunk) {
        $out .= $alphabet[bindec(str_pad($chunk, 5, '0'))];
    }
    return $out;
}

function cms_totp_code(string $secret, int $counter): string
{
    $h = hash_hmac('sha1', pack('J', $counter), cms_b32_decode($secret), true);
    $o = ord($h[19]) & 15;
    $v = (unpack('N', substr($h, $o, 4))[1] & 0x7FFFFFFF) % 1000000;
    return str_pad((string) $v, 6, '0', STR_PAD_LEFT);
}

/** Sprawdza kod (±30 s) i odrzuca ponowne użycie tego samego kodu. */
function cms_totp_verify(string $secret, string $code, int &$last): bool
{
    $code = preg_replace('/\s+/', '', $code) ?? '';
    if (!preg_match('/^\d{6}$/', $code)) {
        return false;
    }
    $now = intdiv(time(), 30);
    for ($c = $now - 1; $c <= $now + 1; $c++) {
        if ($c > $last && hash_equals(cms_totp_code($secret, $c), $code)) {
            $last = $c;
            return true;
        }
    }
    return false;
}

/* ---------- Użytkownik ---------- */

function cms_auth_file(): string
{
    return cms_dir() . '/auth.json';
}

function cms_auth_load(): ?array
{
    return cms_json_read(cms_auth_file());
}

function cms_password_error(string $pass): ?string
{
    if (mb_strlen($pass) < CMS_MIN_PASSWORD) {
        return 'Hasło musi mieć co najmniej ' . CMS_MIN_PASSWORD . ' znaków.';
    }
    if (mb_strlen($pass) > 200) {
        return 'Hasło jest zbyt długie.';
    }
    return null;
}

/** Zwraca komunikat błędu albo null po udanym logowaniu. Próby są serializowane, więc limit nie da się ominąć równoległymi żądaniami. */
function cms_login_attempt(string $user, string $pass, string $code): ?string
{
    $lock = @fopen(cms_dir('ratelimit') . '/login.lock', 'c');
    if ($lock) {
        flock($lock, LOCK_EX);
    }
    $failed = false;
    try {
        $result = cms_login_attempt_locked($user, $pass, $code, $failed);
    } finally {
        if ($lock) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
    if ($failed) {
        usleep(random_int(300000, 700000));
    }
    return $result;
}

function cms_login_attempt_locked(string $user, string $pass, string $code, bool &$failed): ?string
{
    $ipKey = 'ip:' . cms_ip();
    foreach ([$ipKey, 'all'] as $k) {
        $wait = cms_rl_wait($k);
        if ($wait > 0) {
            return 'Zbyt wiele prób logowania. Spróbuj ponownie za ' . (int) ceil($wait / 60) . ' min.';
        }
    }

    $auth = cms_auth_load();
    $hash = (string) ($auth['hash'] ?? CMS_DUMMY_HASH);
    $userOk = $auth !== null && hash_equals(mb_strtolower((string) $auth['user']), mb_strtolower(trim($user)));
    $passOk = password_verify($pass, $hash);
    $ok = $userOk && $passOk;

    if ($ok && !empty($auth['totp']['secret'])) {
        $last = (int) ($auth['totp']['last'] ?? 0);
        $ok = cms_totp_verify((string) $auth['totp']['secret'], $code, $last);
        $auth['totp']['last'] = $last;
    }

    if ($ok) {
        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            $auth['hash'] = password_hash($pass, PASSWORD_DEFAULT);
        }
        cms_json_write(cms_auth_file(), $auth, 0600);
        cms_rl_reset($ipKey);
        cms_log('login_ok', ['user' => $auth['user']]);
        return null;
    }

    cms_rl_fail($ipKey, CMS_LOGIN_MAX_IP);
    cms_rl_fail('all', CMS_LOGIN_MAX_ALL);
    cms_log('login_fail', ['user' => mb_substr($user, 0, 40)]);
    $failed = true;
    return 'Nieprawidłowy login, hasło lub kod.';
}

/* ---------- Sesja i CSRF ---------- */

function cms_admin_path(): string
{
    return rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/admin/index.php'))), '/') . '/';
}

function cms_ua_hash(): string
{
    return hash('sha256', (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
}

function cms_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.gc_maxlifetime', (string) CMS_SESSION_MAX);
    session_save_path(cms_dir('sessions'));
    session_name('jaku_cms');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => cms_admin_path(),
        'secure'   => cms_https(),
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_start();

    if (random_int(1, 50) === 1) {
        cms_session_cleanup();
    }

    if (isset($_SESSION['uid'])) {
        $now = time();
        $expired = $now - (int) ($_SESSION['last'] ?? 0) > CMS_SESSION_IDLE
            || $now - (int) ($_SESSION['born'] ?? 0) > CMS_SESSION_MAX
            || !hash_equals((string) ($_SESSION['ua'] ?? ''), cms_ua_hash());
        if ($expired) {
            cms_session_destroy();
            session_start();
        } else {
            $_SESSION['last'] = $now;
        }
    }
}

function cms_session_destroy(): void
{
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
    setcookie('jaku_cms', '', ['expires' => 1, 'path' => cms_admin_path(), 'secure' => cms_https(), 'httponly' => true, 'samesite' => 'Strict']);
}

function cms_session_login(string $user): void
{
    session_regenerate_id(true);
    $_SESSION = [
        'uid'  => $user,
        'born' => time(),
        'last' => time(),
        'ua'   => cms_ua_hash(),
        'csrf' => bin2hex(random_bytes(32)),
    ];
}

function cms_is_auth(): bool
{
    return !empty($_SESSION['uid']);
}

function cms_csrf(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['csrf'];
}

function cms_csrf_ok(?string $token): bool
{
    return is_string($token) && $token !== '' && hash_equals(cms_csrf(), $token);
}

/** Żądanie POST musi pochodzić z tej samej domeny. */
function cms_same_origin(): bool
{
    $host = preg_replace('/:\d+$/', '', strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')));
    foreach (['HTTP_ORIGIN', 'HTTP_REFERER'] as $h) {
        $v = (string) ($_SERVER[$h] ?? '');
        if ($v !== '') {
            return strtolower((string) parse_url($v, PHP_URL_HOST)) === $host;
        }
    }
    return false;
}

/** Usuwa wszystkie sesje poza bieżącą (panel ma jednego użytkownika) – po zmianie hasła. */
function cms_session_purge_others(): void
{
    $current = 'sess_' . session_id();
    foreach (glob(cms_dir('sessions') . '/sess_*') ?: [] as $f) {
        if (basename($f) !== $current) {
            @unlink($f);
        }
    }
}

/** Czy katalog danych leży w webroot (wtedy ochrona zależy wyłącznie od .htaccess). */
function cms_data_in_webroot(): bool
{
    $data = realpath(CMS_DATA) ?: CMS_DATA;
    $root = realpath(CMS_ROOT) ?: CMS_ROOT;
    $data = str_replace('\\', '/', $data);
    $root = rtrim(str_replace('\\', '/', $root), '/') . '/';
    return strpos($data . '/', $root) === 0;
}

function cms_session_cleanup(): void
{
    $dir = cms_dir('sessions');
    foreach (glob($dir . '/sess_*') ?: [] as $f) {
        if (filemtime($f) < time() - CMS_SESSION_MAX) {
            @unlink($f);
        }
    }
}
