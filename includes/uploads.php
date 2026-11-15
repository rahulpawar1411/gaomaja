<?php

/**
 * Secure photo storage + image compressor (shared-hosting friendly).
 * No GPS / location stamp on photos.
 */

function uploads_root(): string
{
    return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads';
}

function uploads_ensure_dirs(): void
{
    $root = uploads_root();
    $notes = $root . DIRECTORY_SEPARATOR . 'task_notes';
    $people = $root . DIRECTORY_SEPARATOR . 'people';
    $diary = $root . DIRECTORY_SEPARATOR . 'diary';
    $daily = $root . DIRECTORY_SEPARATOR . 'daily';
    foreach ([$root, $notes, $people, $diary, $daily] as $dir) {
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
    }
    $ht = $root . DIRECTORY_SEPARATOR . '.htaccess';
    if (!is_file($ht)) {
        file_put_contents(
            $ht,
            "# Deny script execution in uploads\n"
            . "<FilesMatch \"\\.(?i:php|phtml|php3|php4|php5|phar|cgi|pl|py|asp|aspx|exe|sh)$\">\n"
            . "  Require all denied\n"
            . "</FilesMatch>\n"
            . "Options -Indexes\n"
        );
    }
    $idx = $root . DIRECTORY_SEPARATOR . 'index.html';
    if (!is_file($idx)) {
        file_put_contents($idx, '');
    }
}

/**
 * Compress / resize image with GD. No EXIF GPS writing.
 * Saves as JPEG when possible for smaller size.
 *
 * @return array{ok:bool,path?:string,error?:string} absolute filesystem path on ok
 */
function compress_image_file(string $srcPath, string $destPath, int $maxEdge = 1280, int $jpegQuality = 78): array
{
    if (!is_file($srcPath)) {
        return ['ok' => false, 'error' => 'source missing'];
    }
    if (!function_exists('imagecreatetruecolor')) {
        // GD missing — copy as-is
        if (!@copy($srcPath, $destPath)) {
            return ['ok' => false, 'error' => 'copy failed'];
        }
        return ['ok' => true, 'path' => $destPath];
    }

    $info = @getimagesize($srcPath);
    if ($info === false) {
        return ['ok' => false, 'error' => 'not an image'];
    }
    $mime = (string) ($info['mime'] ?? '');
    $w = (int) ($info[0] ?? 0);
    $h = (int) ($info[1] ?? 0);
    if ($w < 1 || $h < 1) {
        return ['ok' => false, 'error' => 'bad size'];
    }

    switch ($mime) {
        case 'image/jpeg':
        case 'image/jpg':
        case 'image/pjpeg':
            $src = @imagecreatefromjpeg($srcPath);
            break;
        case 'image/png':
            $src = @imagecreatefrompng($srcPath);
            break;
        case 'image/webp':
            $src = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($srcPath) : false;
            break;
        case 'image/gif':
            $src = @imagecreatefromgif($srcPath);
            break;
        default:
            return ['ok' => false, 'error' => 'unsupported'];
    }
    if (!$src) {
        return ['ok' => false, 'error' => 'decode failed'];
    }

    // Fix JPEG orientation from EXIF if present (display only; strip GPS by re-encoding)
    if (in_array($mime, ['image/jpeg', 'image/jpg', 'image/pjpeg'], true) && function_exists('exif_read_data')) {
        $exif = @exif_read_data($srcPath);
        $ori = (int) ($exif['Orientation'] ?? 1);
        if ($ori === 3) {
            $src = imagerotate($src, 180, 0);
        } elseif ($ori === 6) {
            $src = imagerotate($src, -90, 0);
            $tmp = $w;
            $w = $h;
            $h = $tmp;
        } elseif ($ori === 8) {
            $src = imagerotate($src, 90, 0);
            $tmp = $w;
            $w = $h;
            $h = $tmp;
        }
    }

    $maxEdge = max(400, min(2000, $maxEdge));
    $scale = 1.0;
    $long = max($w, $h);
    if ($long > $maxEdge) {
        $scale = $maxEdge / $long;
    }
    $nw = max(1, (int) round($w * $scale));
    $nh = max(1, (int) round($h * $scale));

    $dst = imagecreatetruecolor($nw, $nh);
    // white background for PNG/GIF transparency → JPEG
    $white = imagecolorallocate($dst, 255, 255, 255);
    imagefill($dst, 0, 0, $white);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    imagedestroy($src);

    $jpegQuality = max(55, min(92, $jpegQuality));
    $ok = imagejpeg($dst, $destPath, $jpegQuality);
    imagedestroy($dst);
    if (!$ok) {
        return ['ok' => false, 'error' => 'encode failed'];
    }
    @chmod($destPath, 0644);
    return ['ok' => true, 'path' => $destPath];
}

/**
 * @param array $file $_FILES['photo'] style
 * @return array{ok:bool,path?:string,error?:string} relative web path uploads/...
 */
function save_task_note_photo(array $file, int $taskId, int $userId): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => null];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'फोटो upload अयशस्वी (code ' . (int) $file['error'] . ')'];
    }

    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'error' => 'अवैध upload'];
    }

    $size = (int) ($file['size'] ?? 0);
    if ($size < 1 || $size > 8 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'फोटो कमाल 8 MB (compress होईल)'];
    }

    $map = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'image/jpg' => 'jpg',
        'image/pjpeg' => 'jpg',
    ];
    $mime = '';
    if (class_exists('finfo')) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string) ($finfo->file($tmp) ?: '');
    }
    $img = @getimagesize($tmp);
    if ($img === false) {
        return ['ok' => false, 'error' => 'फाइल image नाही'];
    }
    if ($mime === '' && !empty($img['mime'])) {
        $mime = (string) $img['mime'];
    }
    if (!isset($map[$mime])) {
        return ['ok' => false, 'error' => 'फक्त JPG / PNG / WEBP / GIF'];
    }

    uploads_ensure_dirs();
    $subdir = uploads_root() . DIRECTORY_SEPARATOR . 'task_notes' . DIRECTORY_SEPARATOR . $taskId;
    if (!is_dir($subdir)) {
        mkdir($subdir, 0755, true);
    }

    $name = 'u' . $userId . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.jpg';
    $dest = $subdir . DIRECTORY_SEPARATOR . $name;
    $comp = compress_image_file($tmp, $dest, 1280, 78);
    if (!$comp['ok']) {
        // fallback: move original with original extension
        $name = 'u' . $userId . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $map[$mime];
        $dest = $subdir . DIRECTORY_SEPARATOR . $name;
        if (!move_uploaded_file($tmp, $dest)) {
            return ['ok' => false, 'error' => 'फोटो save झाला नाही'];
        }
        @chmod($dest, 0644);
    }

    return [
        'ok' => true,
        'path' => 'uploads/task_notes/' . $taskId . '/' . basename($dest),
    ];
}

/**
 * Optional people / beneficiary photo (compressed, no GPS).
 * @return array{ok:bool,path?:?string,error?:string}
 */
function save_people_photo(array $file, int $personId): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => null];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'फोटो upload अयशस्वी'];
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'error' => 'अवैध upload'];
    }
    $size = (int) ($file['size'] ?? 0);
    if ($size < 1 || $size > 8 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'फोटो कमाल 8 MB'];
    }
    $img = @getimagesize($tmp);
    if ($img === false) {
        return ['ok' => false, 'error' => 'फाइल image नाही'];
    }

    uploads_ensure_dirs();
    $subdir = uploads_root() . DIRECTORY_SEPARATOR . 'people' . DIRECTORY_SEPARATOR . $personId;
    if (!is_dir($subdir)) {
        mkdir($subdir, 0755, true);
    }
    $name = 'p' . $personId . '_' . date('Ymd_His') . '.jpg';
    $dest = $subdir . DIRECTORY_SEPARATOR . $name;
    $comp = compress_image_file($tmp, $dest, 1000, 76);
    if (!$comp['ok']) {
        if (!move_uploaded_file($tmp, $dest)) {
            return ['ok' => false, 'error' => 'फोटो save झाला नाही'];
        }
    }
    return ['ok' => true, 'path' => 'uploads/people/' . $personId . '/' . basename($dest)];
}

/**
 * Generic compressed image under uploads/{folder}/{id}/ — no GPS.
 * @return array{ok:bool,path?:?string,error?:string}
 */
function save_compressed_photo(array $file, string $folder, int $id, int $maxEdge = 1200): array
{
    $folder = preg_replace('/[^a-z0-9_]+/i', '', $folder) ?: 'misc';
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => null];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'फोटो upload अयशस्वी'];
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'error' => 'अवैध upload'];
    }
    $size = (int) ($file['size'] ?? 0);
    if ($size < 1 || $size > 8 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'फोटो कमाल 8 MB'];
    }
    if (@getimagesize($tmp) === false) {
        return ['ok' => false, 'error' => 'फाइल image नाही'];
    }
    uploads_ensure_dirs();
    $subdir = uploads_root() . DIRECTORY_SEPARATOR . $folder . DIRECTORY_SEPARATOR . max(0, $id);
    if (!is_dir($subdir)) {
        mkdir($subdir, 0755, true);
    }
    $name = $folder . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.jpg';
    $dest = $subdir . DIRECTORY_SEPARATOR . $name;
    $comp = compress_image_file($tmp, $dest, $maxEdge, 76);
    if (!$comp['ok']) {
        if (!move_uploaded_file($tmp, $dest)) {
            return ['ok' => false, 'error' => 'फोटो save झाला नाही'];
        }
    }
    return ['ok' => true, 'path' => 'uploads/' . $folder . '/' . max(0, $id) . '/' . basename($dest)];
}

function save_diary_photo(array $file, int $visitId): array
{
    return save_compressed_photo($file, 'diary', $visitId, 1200);
}

function save_daily_photo(array $file, int $reportId): array
{
    return save_compressed_photo($file, 'daily', $reportId, 1200);
}

/** Safe public URL path for stored relative path */
function upload_public_url(?string $rel): string
{
    $rel = str_replace('\\', '/', (string) $rel);
    if ($rel === '' || str_contains($rel, '..') || !str_starts_with($rel, 'uploads/')) {
        return '';
    }
    return $rel;
}
