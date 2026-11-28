<?php
if (!defined('ITABLOG')) { http_response_code(403); exit; }

function media_types(): array
{
    return ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
}

function media_max_bytes(): int
{
    return max(1, min(20, (int) setting('upload_max_mb', '5'))) * 1048576;
}

/** Valida o envio e devolve [erro, mime]. Nunca confia no nome nem no tipo informados pelo navegador. */
function media_validate_upload($file): array
{
    if (!is_array($file) || !isset($file['error']) || is_array($file['error'])) {
        return ['Envio inválido.', ''];
    }
    if ($file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['Nenhum arquivo foi enviado.', ''];
    }
    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE || (int) $file['size'] > media_max_bytes()) {
        return ['O arquivo excede o limite de ' . (int) (media_max_bytes() / 1048576) . ' MB.', ''];
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
        return ['Falha ao receber o arquivo. Tente novamente.', ''];
    }
    $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset(media_types()[$mime])) {
        return ['Formato não permitido. Envie JPG, PNG, WebP ou GIF.', ''];
    }
    $info = @getimagesize($file['tmp_name']);
    if (!$info || $info[0] < 1 || $info[1] < 1) {
        return ['O arquivo não é uma imagem válida.', ''];
    }
    if ($info[0] * $info[1] > 24000000 || !media_memory_ok($info[0], $info[1])) {
        return ['A imagem é grande demais em pixels. Reduza as dimensões e envie de novo.', ''];
    }
    return ['', $mime];
}

function media_memory_ok(int $w, int $h): bool
{
    $limit = trim((string) ini_get('memory_limit'));
    if ($limit === '' || $limit === '-1') {
        return true;
    }
    $bytes = (float) $limit;
    switch (strtolower(substr($limit, -1))) {
        case 'g': $bytes *= 1024;
        // no break
        case 'm': $bytes *= 1024;
        // no break
        case 'k': $bytes *= 1024;
    }
    return ($w * $h * 6 + memory_get_usage()) < $bytes * 0.9;
}

function media_open(string $path, string $mime)
{
    switch ($mime) {
        case 'image/jpeg':
            $im = @imagecreatefromjpeg($path);
            break;
        case 'image/png':
            $im = @imagecreatefrompng($path);
            break;
        case 'image/webp':
            $im = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false;
            break;
        case 'image/gif':
            $im = @imagecreatefromgif($path);
            break;
        default:
            $im = false;
    }
    if (!$im) {
        return null;
    }
    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
        $exif = @exif_read_data($path);
        $rot = [3 => 180, 6 => -90, 8 => 90][(int) ($exif['Orientation'] ?? 0)] ?? 0;
        if ($rot) {
            $r = imagerotate($im, $rot, 0);
            if ($r) {
                $im = $r;
            }
        }
    }
    return $im;
}

/** Redesenha a imagem em uma tela nova: descarta metadados e qualquer carga embutida. */
function media_redraw($src, int $maxW, bool $alpha, int $cropSquare = 0)
{
    $w = imagesx($src);
    $h = imagesy($src);
    $sx = 0;
    $sy = 0;
    if ($cropSquare > 0) {
        $side = min($w, $h);
        $sx = (int) (($w - $side) / 2);
        $sy = (int) (($h - $side) / 2);
        $w = $h = $side;
        $nw = $nh = min($side, $cropSquare);
    } else {
        $nw = min($w, $maxW);
        $nh = max(1, (int) round($h * $nw / $w));
    }
    $dst = imagecreatetruecolor($nw, $nh);
    if ($alpha) {
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefilledrectangle($dst, 0, 0, $nw, $nh, imagecolorallocatealpha($dst, 0, 0, 0, 127));
    } else {
        imagefilledrectangle($dst, 0, 0, $nw, $nh, imagecolorallocate($dst, 255, 255, 255));
    }
    imagecopyresampled($dst, $src, 0, 0, $sx, $sy, $nw, $nh, $w, $h);
    return $dst;
}

function media_save($im, string $file, string $ext): bool
{
    switch ($ext) {
        case 'jpg':
            imageinterlace($im, true);
            return imagejpeg($im, $file, 84);
        case 'png':
            return imagepng($im, $file, 6);
        case 'webp':
            return imagewebp($im, $file, 82);
        case 'gif':
            return imagegif($im, $file);
    }
    return false;
}

function media_ensure_dir(string $relative): string
{
    $path = ITB_UPLOADS;
    foreach (array_filter(explode('/', $relative), 'strlen') as $part) {
        $path .= '/' . $part;
        if (!is_dir($path)) {
            @mkdir($path, 0755);
        }
        if (!is_file($path . '/index.html')) {
            @file_put_contents($path . '/index.html', '');
        }
    }
    return $path;
}

/** Processa um envio para a biblioteca. Retorna ['error' => string] ou ['media' => linha]. */
function media_store_upload($file, int $userId): array
{
    [$error, $mime] = media_validate_upload($file);
    if ($error !== '') {
        return ['error' => $error];
    }
    $src = media_open($file['tmp_name'], $mime);
    if (!$src) {
        return ['error' => 'Não foi possível ler a imagem. O arquivo pode estar corrompido.'];
    }
    $ext = media_types()[$mime];
    if ($ext === 'webp' && !function_exists('imagewebp')) {
        $ext = 'jpg';
    }
    $alpha = $ext !== 'jpg';
    $rel = date('Y/m');
    $dir = media_ensure_dir($rel);
    $name = bin2hex(random_bytes(12));

    $main = media_redraw($src, 1920, $alpha);
    if (!@media_save($main, $dir . '/' . $name . '.' . $ext, $ext)) {
        return ['error' => 'Não foi possível gravar a imagem. Verifique as permissões da pasta uploads.'];
    }
    $width = imagesx($main);
    $height = imagesy($main);
    $variants = [];
    foreach ([800, 400] as $vw) {
        if ($width > $vw && @media_save(media_redraw($src, $vw, $alpha), $dir . '/' . $name . '-' . $vw . '.' . $ext, $ext)) {
            $variants[] = $vw;
        }
    }
    $title = mb_substr(trim((string) preg_replace('/[^\p{L}\p{N} _.\-]+/u', ' ', pathinfo((string) ($file['name'] ?? ''), PATHINFO_FILENAME))), 0, 120);
    $row = [
        'user_id'  => $userId,
        'path'     => $rel . '/' . $name . '.' . $ext,
        'variants' => implode(',', $variants),
        'mime'     => array_search($ext, media_types(), true) ?: 'image/jpeg',
        'width'    => $width,
        'height'   => $height,
        'size'     => (int) @filesize($dir . '/' . $name . '.' . $ext),
        'title'    => $title !== '' ? $title : 'imagem',
        'alt'      => '',
        'created_at' => now(),
    ];
    $row['id'] = db_insert('media', $row);
    return ['media' => $row];
}

/** Avatar quadrado, fora da biblioteca de mídia. Retorna ['error'] ou ['path']. */
function avatar_store_upload($file): array
{
    [$error, $mime] = media_validate_upload($file);
    if ($error !== '') {
        return ['error' => $error];
    }
    $src = media_open($file['tmp_name'], $mime);
    if (!$src) {
        return ['error' => 'Não foi possível ler a imagem.'];
    }
    $dir = media_ensure_dir('avatars');
    $name = bin2hex(random_bytes(12)) . '.jpg';
    if (!@media_save(media_redraw($src, 256, false, 256), $dir . '/' . $name, 'jpg')) {
        return ['error' => 'Não foi possível gravar a imagem.'];
    }
    return ['path' => 'avatars/' . $name];
}

function avatar_delete(?string $path): void
{
    if ($path && preg_match('~^avatars/[a-f0-9]{24}\.jpg$~', $path)) {
        @unlink(ITB_UPLOADS . '/' . $path);
    }
}

function media_variant_path(string $path, int $w): string
{
    return (string) preg_replace('~\.(\w+)$~', '-' . $w . '.$1', $path);
}

/** URL da imagem na menor variante que cubra a largura pedida. */
function media_src(string $path, string $variants, int $want = 0): string
{
    if ($want > 0) {
        $vs = array_filter(array_map('intval', explode(',', $variants)));
        sort($vs);
        foreach ($vs as $vw) {
            if ($vw >= $want) {
                return upload_url(media_variant_path($path, $vw));
            }
        }
    }
    return upload_url($path);
}

function media_srcset(string $path, string $variants, int $width): string
{
    $set = [];
    $vs = array_filter(array_map('intval', explode(',', $variants)));
    sort($vs);
    foreach ($vs as $vw) {
        $set[] = upload_url(media_variant_path($path, $vw)) . ' ' . $vw . 'w';
    }
    $set[] = upload_url($path) . ' ' . $width . 'w';
    return implode(', ', $set);
}

function media_delete(array $media): void
{
    if (preg_match('~^\d{4}/\d{2}/[a-f0-9]{24}\.(jpg|png|webp|gif)$~', (string) $media['path'])) {
        @unlink(ITB_UPLOADS . '/' . $media['path']);
        foreach ([800, 400] as $vw) {
            @unlink(ITB_UPLOADS . '/' . media_variant_path($media['path'], $vw));
        }
    }
    db_delete('media', 'id = ?', [(int) $media['id']]);
}

function fmt_bytes(int $bytes): string
{
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 1, ',', '.') . ' MB';
    }
    return number_format(max(1, $bytes / 1024), 0, ',', '.') . ' KB';
}
