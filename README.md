# Jaku – Dekoracje balonowe: strona www

Statyczna strona (HTML + CSS + JS bez bibliotek) z formularzem wyceny obsługiwanym przez `send.php`.

## Co wrzucić na serwer

Cała zawartość tego katalogu **z wyjątkiem** `img/gallery/` i `img/pagedesign/` (to oryginały ~25 MB – strona używa zoptymalizowanych kopii z `img/web/`).

```
index.html, polityka-prywatnosci.html, regulamin.html, 404.html
send.php, .htaccess, robots.txt, site.webmanifest, favicon.ico
css/  js/  fonts/  img/icons.svg  img/web/
admin/  cms/  data/content.seed.json  data/.htaccess      (panel CMS – patrz niżej)
```

## Panel CMS (`/admin/`)

Prosty panel w PHP (bez bazy danych i bibliotek): klientka loguje się, edytuje teksty, cennik, FAQ, listę miejscowości i galerię (wgrywanie zdjęć), a po kliknięciu „Zapisz i opublikuj” program generuje statyczny `index.html`. Publiczna strona nadal jest zwykłym plikiem HTML.

**Jak to działa**

- `cms/template.html` – szablon strony (składnia opisana na górze `cms/render.php`). **Zmiany układu/HTML robisz tutaj, nie w `index.html`** – ten plik jest generowany.
- `data/content.json` – żywa treść strony (powstaje na serwerze z wzorca `data/content.seed.json`; nie jest w repozytorium).
- `cms/schema.php` – opis pól widocznych w panelu (dodanie pola = wpis w schemacie + znacznik w szablonie).
- `data/backups/` – ostatnie 30 wersji treści (przywracanie w panelu, zakładka „Konto i kopie”).
- Zdjęcia dodane w panelu trafiają do `img/web/gallery/` jako `u*-sm.webp` i `u*-lg.webp` (ponownie kodowane do WebP, z korektą obrotu EXIF).
- **Obrazy tła** (nagłówek, kafelki okazji, „O mnie” i każdy kolejny element) to pola schematu typu `image` – w panelu przy danej sekcji: podgląd, „Zmień obraz”, „Przywróć domyślny” i opis. Wgrany obraz powstaje w kilku szerokościach (480–1920 px, `srcset`) w `img/web/slots/s*-<szerokość>.webp`. Nowy obraz w przyszłości: dodaj do `cms/schema.php` pole `['path' => 'sekcja.image', 'type' => 'image', 'label' => '…', 'default' => ['id' => 'g39', 'alt' => '…']]` (w liście: `['key' => 'image', 'type' => 'image', …]`) i użyj w szablonie `{{sekcja.image.src}}`, `{{sekcja.image.srcset}}`, `{{sekcja.image.w}}`, `{{sekcja.image.h}}`, `{{sekcja.image.alt}}`. Logika: `cms/slots.php`.

**Pierwsze uruchomienie (przez SSH, w katalogu strony)**

```
php cms/cli.php status                 # sprawdza GD/WebP, katalog danych
php cms/cli.php user:set ewa           # ustawia login i hasło (min. 12 znaków)
php cms/cli.php totp:enable            # opcjonalnie: kod z aplikacji (zalecane); pokazuje klucz do wpisania w aplikacji
```

Nie ma instalatora w przeglądarce ani „odzyskiwania hasła” – to celowe (brak możliwości przejęcia panelu z zewnątrz). Reset hasła = ponowne `user:set`.

**Zalecenia dla hostingu**

1. Katalog `data/` najlepiej przenieść **poza** `public_html` i wskazać go w `cms/config.local.php` (plik nie trafia do repozytorium):
   ```php
   <?php define('CMS_DATA', '/home/UZYTKOWNIK/jaku_data');
   ```
   Skopiuj tam `content.seed.json`. Jeśli zostaje w webroot, chroni go `data/.htaccess` (`Require all denied`) – sprawdź, że `https://twojadomena.pl/data/auth.json` zwraca 403/404.
2. PHP 8.1+ z rozszerzeniami `gd` (z WebP), `mbstring`, `fileinfo`, najlepiej `exif`.
3. **Wdrażanie zmian z repozytorium:** nie nadpisuj `data/`, `img/web/gallery/u*` ani `index.html` na serwerze bez potrzeby – zawierają treści edytowane przez klientkę. Po zmianie `cms/template.html` uruchom `php cms/cli.php render`.
4. Logi logowań i zapisów: `data/logs/admin.log`. Blokada: 5 nieudanych prób z jednego IP = 15 min przerwy.

**Zabezpieczenia:** hasła `password_hash`, limit prób logowania, opcjonalne TOTP, sesja `HttpOnly`/`Secure`/`SameSite=Strict` z limitem bezczynności 30 min, tokeny CSRF + kontrola `Origin`, ścisłe CSP dla panelu, wyłącznie tekst (HTML jest zawsze escapowany), zdjęcia ponownie kodowane do WebP, katalog zdjęć bez wykonywania skryptów, kopie zapasowe przy każdym zapisie.

## Do zrobienia przed publikacją

1. **Odblokuj indeksowanie (SEO/GEO)** – środowisko testowe jest zablokowane przed wyszukiwarkami i botami AI. Na produkcji: (a) usuń `<meta name="robots" content="noindex, nofollow">` z `cms/template.html` (linia 9) i uruchom `php cms/cli.php render`; (b) usuń tę samą metkę z `polityka-prywatnosci.html` i `regulamin.html` (`404.html` zostaw z `noindex`); (c) w `robots.txt` zamień `Disallow: /` na `Allow: /` (ewentualnie z `Disallow: /admin/` i `Disallow: /data/`) i dodaj linię `Sitemap: https://twojadomena.pl/sitemap.xml`; (d) dodaj `sitemap.xml`. Panel `/admin/` ma własny `X-Robots-Tag: noindex` – nie ruszaj go. Po wdrożeniu sprawdź `https://twojadomena.pl/robots.txt` oraz źródło strony głównej.
2. **Domena** – adres `https://test.jakudekoracje.pl` (zamień go tylko przy zmianie domeny): w `data/content.seed.json` (pole `site.url` – używane w canonical, Open Graph i JSON-LD generowanych w `index.html`; jeśli panel już działa, popraw też `data/content.json`), a także w `polityka-prywatnosci.html`, `regulamin.html`, `robots.txt`. Potem `php cms/cli.php render`.
3. **Formularz** – `send.php` wysyła maile przez `mail()` na `kontakt@jakudekoracje.pl` (stała `MAIL_TO` na górze pliku). Hosting musi obsługiwać PHP 7.4+. Po wdrożeniu wyślij testowe zapytanie ze zdjęciem.
4. **HTTPS** – włącz certyfikat SSL; `.htaccess` przekierowuje wtedy ruch na HTTPS (wymaga Apache + mod_rewrite). Na nginx przenieś reguły ręcznie.
5. **Treści do weryfikacji** – ceny „od”, godziny odpowiedzi (24 h), zasady zadatku/dojazdu/montażu, lista miejscowości i odpowiedzi FAQ to propozycje; dopasuj je do swojej oferty (większość edytujesz w panelu `/admin/`; ceny trafiają też do JSON-LD).
6. **Dokumenty prawne** – `polityka-prywatnosci.html` i `regulamin.html` to wzorce przygotowane bez danych firmowych. Jeśli prowadzisz działalność gospodarczą, uzupełnij dane identyfikacyjne wymagane przepisami (nazwa firmy, adres, NIP) i najlepiej poproś o weryfikację prawnika.
7. **Zdjęcie w hero** (`img/pagedesign/hero-bg.jpg`) – upewnij się, że masz prawa do jego użycia.
8. **Statystyki / marketing** – strona nie używa zewnętrznych skryptów. Jeśli dodasz np. Google Analytics, wstaw go jako `<script type="text/plain" data-consent="analytics" src="…"></script>` (uruchomi się dopiero po zgodzie z banera) i dopisz domeny do nagłówka `Content-Security-Policy` w `.htaccess`.
9. **Social media** – w stopce nie ma linków do Facebooka/Instagrama; dodaj je, gdy będą gotowe.

## Priorytety do zrobienia

Priorytety z analizy gotowości strony pod Generative Engine Optimization (GEO): [sesja „Generative Engine Optimization readiness”](agent-host-session://ahp-session/ff461f0f-cdb3-4a2e-b741-ca4d8a88eb93).

1. **Odblokować indeksację przed publikacją** – usunąć `<meta name="robots" content="noindex, nofollow">` z `cms/template.html` (oraz z `regulamin.html`, `polityka-prywatnosci.html`), zmienić `robots.txt` z `Disallow: /` na `Allow` i dodać wpis `Sitemap:`. Potem `php cms/cli.php render`. Rozważyć jawne reguły dla botów AI (GPTBot, OAI-SearchBot, PerplexityBot, ClaudeBot, Google-Extended).
2. **Dodać `sitemap.xml`** oraz rozszerzyć JSON-LD: `sameAs` (Google Business Profile, Facebook, Instagram), `openingHours`, pełny adres, `geo`, `priceCurrency` na poziomie `Offer`, opis i typ okazji w `Service`, `ImageObject` dla realizacji.
3. **Wzmocnić zaufanie (E-E-A-T)** – zebrać 5–10 opinii klientów i opublikować je z `Review`/`AggregateRating`, założyć i podlinkować Google Business Profile, uzupełnić dane firmy (nazwa, adres, NIP), rozbudować sekcję „O mnie” (staż, liczba realizacji, specjalizacja).
4. **Dodać podstrony per usługa/okazja (3–5 stron)** – zgodnie z ofertą w sekcji „Okazje”: eventy, dekoracje balonowe (osobno ewentualnie chrzest, komunia, wesele – to najczęstsze zapytania z długiego ogona), urodziny, balony i upominki. Każda z 400–800 słów unikalnej treści (typowe zestawy, widełki cen, własne zdjęcia), własnym FAQ, `Service`/`FAQPage`/`BreadcrumbList` w JSON-LD i CTA do formularza na onepage (`/#wycena`). Onepage zostaje hubem: karty w sekcji „Okazje” linkują do podstron. Wymaga rozbudowy CMS (schemat, szablon, render). Podstron per miejscowość na razie nie tworzyć (duplikaty treści) – pokrywa je sekcja „Obszar działania”; ewentualnie później Tarnobrzeg/Stalowa Wola, gdy będą realne realizacje i opinie stamtąd.
5. **Dodać treści referencyjne** – poradniki i porównania (np. lateks czy folia, ile balonów na girlandę) oraz cennik z widełkami i przykładami.
6. **Opcjonalnie: `llms.txt`** – krótki opis oferty i linki do najważniejszych podstron.

## Test formularza lokalnie (bez wysyłania maili)

Potrzebny PHP (`winget install PHP.PHP.8.3`) z rozszerzeniami `mbstring` i `fileinfo`. W katalogu strony uruchom (w jednej linii, PowerShell):

```
php -d extension_dir="$((Split-Path (Get-Command php).Source))\ext" -d extension=mbstring -d extension=fileinfo -S localhost:8000
```

Otwórz `http://localhost:8000` i wyślij formularz. Na `localhost` `send.php` nie wysyła maila, tylko zapisuje wiadomość w folderze `_outbox/`: plik `.eml` (otwiera się w Outlooku/Thunderbirdzie razem z załącznikiem), `.txt` z treścią i zdjęcie inspiracji. Na serwerze z prawdziwą domeną wysyła zwykły e-mail (przełącznik `SAVE_TO_FILE` na górze `send.php`). Folder `_outbox/` nie wgrywaj na serwer.

Panel CMS testujesz lokalnie tym samym serwerem (dodaj `-d extension=gd -d extension=exif`): najpierw `php <te same -d> cms\cli.php user:set test`, potem `http://localhost:8000/admin/`. Lokalne zapisy zmieniają `index.html`, `data/content.json` i `img/web/gallery/u*` – nie commituj ich (pliki `data/` i `u*` są w `.gitignore`; `index.html` przywróć przez `git checkout index.html`).

## Struktura

- `css/style.css` – style (czcionki Nunito i Lora hostowane lokalnie w `fonts/`)
- `js/main.js` – menu, galeria z lightboxem, walidacja i wysyłka formularza, baner cookies
- `img/web/` – zdjęcia WebP w dwóch rozmiarach (`-sm` miniatury, `-lg` powiększenia), hero, logo, ikony, `og-image.jpg`
- `img/icons.svg` – sprite ikon SVG
- `admin/` – panel CMS (`index.php`, `admin.css`, `admin.js`)
- `cms/` – logika CMS (`core.php` logowanie/sesje, `content.php` zapis i kopie, `render.php` generator, `images.php` zdjęcia, `slots.php` obrazy tła, `schema.php` pola panelu, `template.html` szablon strony, `cli.php` polecenia administratora)
- `data/content.seed.json` – wzorzec treści strony
