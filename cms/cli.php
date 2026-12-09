<?php
/**
 * Narzędzie administratora (tylko z wiersza poleceń, np. przez SSH):
 *   php cms/cli.php user:set <login>   ustawia/zmienia login i hasło (hasło wpisywane w terminalu)
 *   php cms/cli.php totp:enable        włącza logowanie kodem z aplikacji (wyświetla klucz)
 *   php cms/cli.php totp:disable       wyłącza kod z aplikacji
 *   php cms/cli.php render             generuje index.html z data/content.json
 *   php cms/cli.php status             pokazuje stan konfiguracji
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/bootstrap.php';

function cli_out(string $s): void
{
    fwrite(STDOUT, $s . PHP_EOL);
}

function cli_prompt(string $label, bool $hidden = false): string
{
    fwrite(STDOUT, $label);
    $stty = $hidden && DIRECTORY_SEPARATOR === '/' && function_exists('shell_exec');
    if ($stty) {
        @shell_exec('stty -echo');
    }
    $line = fgets(STDIN);
    if ($stty) {
        @shell_exec('stty echo');
        fwrite(STDOUT, PHP_EOL);
    }
    return rtrim((string) $line, "\r\n");
}

$cmd = $argv[1] ?? '';
try {
    switch ($cmd) {
        case 'user:set':
            $user = trim((string) ($argv[2] ?? ''));
            if (!preg_match('/^[\w.@-]{3,60}$/u', $user)) {
                cli_out('Podaj login (3–60 znaków: litery, cyfry, . _ @ -): php cms/cli.php user:set <login>');
                exit(1);
            }
            $pass = cli_prompt('Hasło (min. ' . CMS_MIN_PASSWORD . ' znaków): ', true);
            if (($err = cms_password_error($pass)) !== null) {
                cli_out($err);
                exit(1);
            }
            if ($pass !== cli_prompt('Powtórz hasło: ', true)) {
                cli_out('Hasła nie są takie same.');
                exit(1);
            }
            $auth = cms_auth_load() ?? [];
            $auth['user'] = $user;
            $auth['hash'] = password_hash($pass, PASSWORD_DEFAULT);
            cms_json_write(cms_auth_file(), $auth, 0600);
            cli_out('Zapisano użytkownika „' . $user . '”.');
            break;

        case 'totp:enable':
            $auth = cms_auth_load();
            if (!$auth) {
                cli_out('Najpierw utwórz użytkownika: php cms/cli.php user:set <login>');
                exit(1);
            }
            $secret = cms_b32_encode(random_bytes(20));
            $auth['totp'] = ['secret' => $secret, 'last' => 0];
            cms_json_write(cms_auth_file(), $auth, 0600);
            cli_out('Klucz do aplikacji uwierzytelniającej (Google Authenticator, Microsoft Authenticator, Aegis…):');
            cli_out('  ' . trim(chunk_split($secret, 4, ' ')));
            cli_out('Dodaj konto ręcznie („wpisz klucz”), typ: czasowy. Albo użyj adresu otpauth (np. do wygenerowania kodu QR):');
            cli_out('  otpauth://totp/Jaku%20panel:' . rawurlencode((string) $auth['user']) . '?secret=' . $secret . '&issuer=Jaku%20panel');
            cli_out('Od teraz przy logowaniu wymagany jest 6-cyfrowy kod.');
            break;

        case 'totp:disable':
            $auth = cms_auth_load();
            if ($auth) {
                unset($auth['totp']);
                cms_json_write(cms_auth_file(), $auth, 0600);
            }
            cli_out('Wyłączono kod z aplikacji.');
            break;

        case 'render':
            cms_render_site(cms_content_load());
            cli_out('Wygenerowano index.html.');
            break;

        case 'status':
            $auth = cms_auth_load();
            cli_out('Katalog danych: ' . CMS_DATA);
            if (cms_data_in_webroot()) {
                cli_out('UWAGA: katalog danych leży w webroot – chroni go tylko .htaccess (nie działa na nginx). Ustaw CMS_DATA poza public_html w cms/config.local.php.');
            }
            cli_out('Użytkownik:     ' . ($auth['user'] ?? '— brak (user:set)'));
            cli_out('Kod z aplikacji: ' . (!empty($auth['totp']['secret']) ? 'włączony' : 'wyłączony'));
            cli_out('GD + WebP:      ' . (function_exists('imagewebp') ? 'tak' : 'NIE – wgrywanie zdjęć nie zadziała'));
            cli_out('EXIF:           ' . (function_exists('exif_read_data') ? 'tak' : 'nie (zdjęcia z telefonu mogą być obrócone)'));
            cli_out('Kopie zapasowe: ' . count(cms_backups_list()));
            break;

        default:
            cli_out('Polecenia: user:set <login> | totp:enable | totp:disable | render | status');
            exit($cmd === '' ? 0 : 1);
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Błąd: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
