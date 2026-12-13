<?php
/**
 * Konfiguracja mini-CMS. Nadpisania umieść w cms/config.local.php (plik nie trafia do repozytorium), np.:
 *   define('CMS_DATA', '/home/uzytkownik/jaku_data');   // katalog danych POZA public_html (zalecane)
 */
declare(strict_types=1);

if (is_file(__DIR__ . '/config.local.php')) {
    require __DIR__ . '/config.local.php';
}

defined('CMS_ROOT') || define('CMS_ROOT', dirname(__DIR__));
defined('CMS_DATA') || define('CMS_DATA', CMS_ROOT . '/data');
defined('CMS_GALLERY') || define('CMS_GALLERY', CMS_ROOT . '/img/web/gallery');

defined('CMS_SLOTS') || define('CMS_SLOTS', CMS_ROOT . '/img/web/slots');   // obrazy tła wgrywane przez panel

const CMS_SESSION_IDLE   = 1800;      // wylogowanie po bezczynności (s)
const CMS_SESSION_MAX    = 28800;     // maksymalny czas jednej sesji (s)
const CMS_LOGIN_WINDOW   = 900;       // okno liczenia nieudanych logowań (s)
const CMS_LOGIN_LOCK     = 900;       // czas blokady po przekroczeniu limitu (s)
const CMS_LOGIN_MAX_IP   = 5;         // nieudane próby z jednego IP
const CMS_LOGIN_MAX_ALL  = 30;        // nieudane próby łącznie (ochrona przed rozproszonym zgadywaniem)
const CMS_BACKUPS_KEEP   = 30;        // liczba kopii zapasowych treści
const CMS_MAX_UPLOAD     = 15 * 1024 * 1024;
const CMS_MAX_PIXELS     = 40000000;  // limit rozdzielczości wgrywanego zdjęcia
const CMS_MIN_PASSWORD   = 12;

date_default_timezone_set('Europe/Warsaw');
mb_internal_encoding('UTF-8');
