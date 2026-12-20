<?php
/**
 * On-the-fly student-photo thumbnail: shrinks a large uploaded photo (some are
 * close to 2MB) down to a small JPEG, once, then caches it on disk so every
 * later request is a plain static-file read. Used by lists that show many
 * small photos at once (e.g. the attendance roster), so the page does not
 * have to download dozens of full-size originals just to show 36x36 avatars.
 */
require_once __DIR__ . '/../config/config.php';

$file = $_GET['f'] ?? '';
$w = max(24, min(200, (int) ($_GET['w'] ?? 80)));

if (!preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $file)) {
    http_response_code(404);
    exit;
}
$srcPath = UPLOAD_PATH_STUDENTS . '/' . $file;
if (!is_file($srcPath)) {
    http_response_code(404);
    exit;
}

$cacheDir = UPLOAD_PATH_STUDENTS . '/thumbs';
if (!is_dir($cacheDir)) {
    mkdir($cacheDir, 0755, true);
}
$cachePath = $cacheDir . '/' . pathinfo($file, PATHINFO_FILENAME) . '_' . $w . '.jpg';

if (!is_file($cachePath) || filemtime($cachePath) < filemtime($srcPath)) {
    $info = @getimagesize($srcPath);
    if (!$info) {
        http_response_code(404);
        exit;
    }
    [$srcW, $srcH] = $info;
    $src = match ($info[2]) {
        IMAGETYPE_JPEG => imagecreatefromjpeg($srcPath),
        IMAGETYPE_PNG => imagecreatefrompng($srcPath),
        IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? imagecreatefromwebp($srcPath) : false,
        default => false,
    };
    if (!$src) {
        http_response_code(404);
        exit;
    }
    $dstW = $w;
    $dstH = max(1, (int) round($srcH * ($w / $srcW)));
    $dst = imagecreatetruecolor($dstW, $dstH);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);
    imagejpeg($dst, $cachePath, 82);
    imagedestroy($src);
    imagedestroy($dst);
}

header('Content-Type: image/jpeg');
header('Cache-Control: public, max-age=2592000, immutable');
header('Content-Length: ' . filesize($cachePath));
readfile($cachePath);
