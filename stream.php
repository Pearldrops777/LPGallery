<?php

declare(strict_types=1);

/*
 * LPGallery – On-the-fly image scaler & UTF-8 watermark endpoint
 * Copyright (C) 2026 Lambert Peeters (GPL-3.0)
 */

$plugin_cf = [];
include __DIR__ . '/config/config.php';

$encoded = (string) ($_GET['src'] ?? '');
$decoded = base64_decode($encoded, true);
if ($decoded === false || $decoded === '' || str_contains($decoded, "\0")) {
    header('HTTP/1.1 400 Bad Request');
    exit;
}

$cmsRoot = realpath(__DIR__ . '/../..');
$galleryBase = $cmsRoot !== false ? realpath($cmsRoot . '/userfiles/gallery') : false;
$realSrc = realpath($decoded);

if (
    $galleryBase === false ||
    $realSrc === false ||
    !str_starts_with($realSrc, $galleryBase . DIRECTORY_SEPARATOR) ||
    !is_file($realSrc) ||
    preg_match('/\.jpe?g$/i', $realSrc) !== 1
) {
    header('HTTP/1.1 403 Forbidden');
    exit;
}

$info = @getimagesize($realSrc);
if ($info === false) {
    header('HTTP/1.1 415 Unsupported Media Type');
    exit;
}

$origW = max(1, (int) $info[0]);
$origH = max(1, (int) $info[1]);

// Guard against memory exhaustion (DoS) on huge images (> 25 megapixels)
if (($origW * $origH) > 25000000) {
    header('HTTP/1.1 413 Content Too Large');
    exit;
}

$reqW = max(0, min(4000, (int) ($_GET['w'] ?? 0)));
$reqH = max(0, min(4000, (int) ($_GET['h'] ?? 0)));

$cfg = $plugin_cf['LPGallery'] ?? [];
$quality = max(10, min(100, (int) ($cfg['viewer_jpeg_quality'] ?? 85)));

// HTTP caching via ETag and Cache-Control
$mtime = (int) @filemtime($realSrc);
$wmSig = implode('|', [
    (string) ($cfg['wm_text'] ?? ''),
    (string) ($cfg['wm_size'] ?? ''),
    (string) ($cfg['wm_padding'] ?? ''),
    (string) ($cfg['wm_vertical'] ?? ''),
    (string) ($cfg['wm_horizontal'] ?? ''),
    (string) ($cfg['wm_hex_color'] ?? ''),
    (string) ($cfg['wm_opacity'] ?? ''),
    (string) $quality,
]);
$etag = '"' . sha1($realSrc . '|' . $mtime . '|' . $reqW . 'x' . $reqH . '|' . $wmSig) . '"';

header('Cache-Control: public, max-age=86400');
header('ETag: ' . $etag);
if ($mtime > 0) {
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
}

$ifNoneMatch = trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''));
if ($ifNoneMatch === $etag) {
    header('HTTP/1.1 304 Not Modified');
    exit;
}

$ratio = 1.0;
if ($reqW > 0) {
    $ratio = min($ratio, $reqW / $origW);
}
if ($reqH > 0) {
    $ratio = min($ratio, $reqH / $origH);
}

$outW = max(1, (int) round($origW * $ratio));
$outH = max(1, (int) round($origH * $ratio));

$srcImg = @imagecreatefromjpeg($realSrc);
if ($srcImg === false) {
    header('HTTP/1.1 500 Internal Server Error');
    exit;
}

$canvas = imagecreatetruecolor($outW, $outH);
imagecopyresampled($canvas, $srcImg, 0, 0, 0, 0, $outW, $outH, imagesx($srcImg), imagesy($srcImg));
imagedestroy($srcImg);

$wmText = trim((string) ($cfg['wm_text'] ?? ''));

if ($wmText !== '') {
    // wm_size is a point size (6-200). Without a TrueType font, the bitmap
    // fallback can only use GD font 1-5, so the size is mapped to the nearest one.
    $pt = max(6, min(200, (int) ($cfg['wm_size'] ?? 15)));
    $sizeIdx = $pt <= 9 ? 1 : ($pt <= 11 ? 2 : ($pt <= 13 ? 3 : ($pt <= 15 ? 4 : 5)));
    $padding = max(0, (int) ($cfg['wm_padding'] ?? 16));
    $posY = (string) ($cfg['wm_vertical'] ?? 'bottom');
    $posX = (string) ($cfg['wm_horizontal'] ?? 'center');

    $hex = str_pad(substr(ltrim((string) ($cfg['wm_hex_color'] ?? 'ffffff'), '#'), 0, 6), 6, '0');
    // wm_opacity: 0 = invisible, 100 = solid. GD alpha runs from 0 (opaque) to 127 (transparent).
    $opacity = max(0, min(100, (int) ($cfg['wm_opacity'] ?? 100)));
    $alpha = (int) round(127 * (1 - $opacity / 100));
    imagealphablending($canvas, true);
    $rgb = imagecolorallocatealpha(
        $canvas,
        (int) hexdec(substr($hex, 0, 2)),
        (int) hexdec(substr($hex, 2, 2)),
        (int) hexdec(substr($hex, 4, 2)),
        $alpha
    );

    $fontFile = null;
    if (function_exists('imagettftext') && function_exists('imagettfbbox')) {
        $fontPaths = [
            __DIR__ . '/font.ttf',
            '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
            '/usr/share/fonts/truetype/liberation/LiberationSans-Regular.ttf',
            '/usr/share/fonts/truetype/freefont/FreeSans.ttf',
            '/usr/share/fonts/dejavu/DejaVuSans.ttf',
        ];
        foreach ($fontPaths as $candidate) {
            if (is_file($candidate)) {
                $fontFile = $candidate;
                break;
            }
        }
    }

    if ($fontFile !== null) {
        $box = imagettfbbox($pt, 0, $fontFile, $wmText);
        $boxW = abs((int) $box[2] - (int) $box[0]);
        $boxH = abs((int) $box[7] - (int) $box[1]);

        $x = $padding;
        if ($posX === 'right') {
            $x = $outW - $boxW - $padding;
        } elseif ($posX === 'center') {
            $x = (int) (($outW - $boxW) / 2);
        }

        $y = $padding + $boxH;
        if ($posY === 'bottom') {
            $y = $outH - $padding;
        } elseif ($posY === 'middle' || $posY === 'center') {
            $y = (int) (($outH + $boxH) / 2);
        }

        imagettftext($canvas, $pt, 0, $x, $y, $rgb, $fontFile, $wmText);
    } else {
        $ascii = str_replace('©', '(c)', $wmText);
        $boxW = strlen($ascii) * imagefontwidth($sizeIdx);
        $boxH = imagefontheight($sizeIdx);

        $x = $padding;
        if ($posX === 'right') {
            $x = $outW - $boxW - $padding;
        } elseif ($posX === 'center') {
            $x = (int) (($outW - $boxW) / 2);
        }

        $y = $padding;
        if ($posY === 'bottom') {
            $y = $outH - $boxH - $padding;
        } elseif ($posY === 'middle' || $posY === 'center') {
            $y = (int) (($outH - $boxH) / 2);
        }

        imagestring($canvas, $sizeIdx, $x, $y, $ascii, $rgb);
    }
}

header('Content-Type: image/jpeg');
imagejpeg($canvas, null, $quality);
imagedestroy($canvas);
exit;
