<?php
/** Obsługa zdjęć: walidacja, ponowne zakodowanie do WebP (usuwa ukryty kod i EXIF), miniatura + duży obraz. */
declare(strict_types=1);

function cms_image_fit(int $w, int $h, int $maxW, int $maxH): array
{
    $r = min($maxW / $w, $maxH / $h, 1.0);
    return [max(1, (int) round($w * $r)), max(1, (int) round($h * $r))];
}

/** Waliduje wgrany plik i zwraca obraz GD (po korekcie obrotu z EXIF) wraz z wymiarami. */
function cms_image_open(array $file): array
{
    if (!function_exists('imagecreatefromstring') || !function_exists('imagewebp')) {
        throw new RuntimeException('Serwer nie obsługuje przetwarzania obrazów (brak GD z WebP).');
    }
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Nie udało się przesłać pliku (maks. ' . (int) (CMS_MAX_UPLOAD / 1048576) . ' MB).');
    }
    $tmp = (string) $file['tmp_name'];
    if (!is_uploaded_file($tmp) || (int) $file['size'] > CMS_MAX_UPLOAD || (int) $file['size'] < 1) {
        throw new RuntimeException('Plik jest zbyt duży (maks. ' . (int) (CMS_MAX_UPLOAD / 1048576) . ' MB).');
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        throw new RuntimeException('Dozwolone formaty zdjęć: JPG, PNG, WebP.');
    }
    $info = @getimagesize($tmp);
    if ($info === false || $info[0] < 200 || $info[1] < 200) {
        throw new RuntimeException('Zdjęcie jest uszkodzone lub zbyt małe (min. 200 × 200 px).');
    }
    if ($info[0] * $info[1] > CMS_MAX_PIXELS) {
        throw new RuntimeException('Zdjęcie ma zbyt dużą rozdzielczość. Zmniejsz je i spróbuj ponownie.');
    }

    @ini_set('memory_limit', '512M');
    $img = @imagecreatefromstring((string) file_get_contents($tmp));
    if ($img === false) {
        throw new RuntimeException('Nie można odczytać zdjęcia.');
    }
    imagepalettetotruecolor($img);
    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
        $exif = @exif_read_data($tmp);
        $angle = [3 => 180, 6 => -90, 8 => 90][(int) ($exif['Orientation'] ?? 1)] ?? 0;
        if ($angle !== 0) {
            $rot = imagerotate($img, $angle, 0);
            if ($rot !== false) {
                $img = $rot;
            }
        }
    }

    return [$img, imagesx($img), imagesy($img)];
}

/** @return array{id:string,w:int,h:int} */
function cms_image_process(array $file): array
{
    [$img, $w, $h] = cms_image_open($file);
    $id = 'u' . bin2hex(random_bytes(5));
    $written = [];
    try {
        $smSize = [0, 0];
        foreach (['sm' => [640, 960], 'lg' => [1600, 1600]] as $suffix => $box) {
            [$nw, $nh] = cms_image_fit($w, $h, $box[0], $box[1]);
            $out = ($nw === $w && $nh === $h) ? $img : imagescale($img, $nw, $nh, IMG_BICUBIC);
            if ($out === false) {
                throw new RuntimeException('Nie udało się zmniejszyć zdjęcia.');
            }
            imagealphablending($out, false);
            imagesavealpha($out, true);
            $path = CMS_GALLERY . '/' . $id . '-' . $suffix . '.webp';
            if (!@imagewebp($out, $path, 80)) {
                throw new RuntimeException('Nie udało się zapisać zdjęcia na serwerze.');
            }
            @chmod($path, 0644);
            $written[] = $path;
            if ($suffix === 'sm') {
                $smSize = [$nw, $nh];
            }
        }
    } catch (Throwable $e) {
        foreach ($written as $p) {
            @unlink($p);
        }
        throw $e;
    }
    return ['id' => $id, 'w' => $smSize[0], 'h' => $smSize[1]];
}
