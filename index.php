<?php

declare(strict_types=1);

/*
 * LPGallery – Folder-based JPEG gallery plugin for CMSimple_XH
 * Copyright (C) 2026 Lambert Peeters (GPL-3.0)
 * Page call: {{{LPGallery('userfiles/gallery/test')}}}
 */

if (!defined('CMSIMPLE_XH_VERSION')) {
    header('HTTP/1.1 403 Forbidden');
    exit;
}

require_once __DIR__ . '/includes/engine.php';

function LPGallery(string $folder = ''): string
{
    global $plugin_cf;

    if (!isset($plugin_cf['LPGallery'])) {
        include_once __DIR__ . '/config/config.php';
    }

    if (session_status() === PHP_SESSION_NONE) {
        @session_start();
    }

    $cfg = $plugin_cf['LPGallery'] ?? [];
    $cols = max(1, (int) ($cfg['grid_columns'] ?? 3));
    $rows = max(1, (int) ($cfg['grid_rows'] ?? 3));
    $perPage = $cols * $rows;

    $relPath = lpg_resolve_folder($folder);
    if ($relPath === null) {
        return lpg_notice('Invalid gallery path. Use a folder inside userfiles/gallery/ without "..".');
    }

    $absDir = dirname(__DIR__, 2) . '/' . $relPath;
    $absThumbs = $absDir . '_thumbs/';

    if (!lpg_ensure_dir($absThumbs)) {
        return lpg_notice('Cannot create or write to ' . $relPath . '. Check permissions on userfiles/gallery/ (see help/help.htm).');
    }

    clearstatcache(true, $absDir);
    clearstatcache(true, $absThumbs);

    if (!is_writable($absDir) || !is_writable($absThumbs)) {
        return lpg_notice('Folder ' . $relPath . ' is not writable by the web server (see help/help.htm).');
    }

    $images = lpg_scan_images($absDir);
    foreach ($images as $img) {
        lpg_ensure_sidecar($absDir, $img);
    }

    $isPost = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST');
    $view = $isPost ? lpg_post_param('lpg_view') : lpg_param('lpg_view');
    $item = $isPost ? lpg_post_param('lpg_item') : lpg_param('lpg_item');
    $page = max(0, (int) lpg_param('lpg_page'));
    $idx = $item !== '' ? (int) $item : -1;

    if ($isPost && $view === 'save_info' && isset($images[$idx])) {
        return lpg_handle_info_post($relPath, $absDir, $images, $idx, $perPage, $cfg);
    }
    if ($view === 'info' && isset($images[$idx])) {
        return lpg_render_info_form($relPath, $absDir, $images, $idx, $perPage);
    }
    if ($isPost && $view === 'save_comment' && isset($images[$idx])) {
        return lpg_handle_comment_post($relPath, $absDir, $images, $idx, $perPage, $cfg);
    }
    if ($isPost && $view === 'delete_comment' && isset($images[$idx])) {
        return lpg_handle_comment_delete($absDir, $images, $idx, $perPage);
    }
    if ($view === 'comment' && isset($images[$idx])) {
        return lpg_render_comment_form($relPath, $images, $idx, $perPage, $cfg);
    }
    if ($view === 'photo' && isset($images[$idx])) {
        return lpg_render_viewer($relPath, $absDir, $images, $idx, $perPage, $cfg);
    }

    return lpg_render_grid($relPath, $absDir, $images, $page, $perPage, $cfg);
}

function lpg_safe_css_size(string $val, string $fallback = '0.75em'): string
{
    $v = trim($val);
    return preg_match('/^[0-9]+(\.[0-9]+)?(px|em|rem|%)$/', $v) === 1 ? $v : $fallback;
}

function lpg_safe_css_color(string $val, string $fallback = '#888888'): string
{
    $v = trim($val);
    return preg_match('/^#[0-9a-fA-F]{3,8}$/', $v) === 1 ? $v : $fallback;
}

function lpg_render_grid(string $relPath, string $absDir, array $images, int $page, int $perPage, array $cfg): string
{
    global $sn, $su;

    $total = count($images);
    $baseUrl = $sn . '?' . $su;

    $out = '<section class="lpg-gallery">';
    $out .= '<header class="lpg-header"><span class="lpg-count">'
        . $total . ($total === 1 ? ' photo' : ' photos')
        . '</span></header>';

    if ($total === 0) {
        $out .= '<p class="lpg-empty">No JPEG photos found in <code>' . lpg_esc($relPath) . '</code>. Upload <code>.jpg</code> files and reload.</p>';
        return $out . '</section>';
    }

    $totalPages = (int) ceil($total / $perPage);
    $currentPage = min($page, $totalPages - 1);

    $cols = max(1, (int) ($cfg['grid_columns'] ?? 3));
    $thumbMax = max(32, (int) ($cfg['thumb_max_px'] ?? 160));
    $thumbQuality = max(10, min(100, (int) ($cfg['thumb_jpeg_quality'] ?? 80)));
    $squareCrop = lpg_bool($cfg['thumb_square_crop'] ?? 'false');
    $showCaptions = lpg_bool($cfg['grid_show_captions'] ?? 'true');
    $captionPos = strtolower((string) ($cfg['grid_caption_position'] ?? 'below'));
    $showComments = lpg_bool($cfg['comments_enabled'] ?? 'true');
    $hoverDesc = lpg_bool($cfg['grid_hover_description'] ?? 'true');
    $showGridTags = lpg_bool($cfg['grid_show_tags'] ?? 'true');
    $tagsSize = lpg_safe_css_size((string) ($cfg['tags_font_size'] ?? '0.75em'));
    $tagsColor = lpg_safe_css_color((string) ($cfg['tags_color'] ?? '#888888'));

    $gridId = 'lpg-grid-' . substr(md5($relPath), 0, 8);
    $out .= '<style>'
        . '#' . $gridId . '{display:grid;grid-template-columns:repeat(' . $cols . ',minmax(0,1fr));gap:1rem;align-items:start;}'
        . '#' . $gridId . ' .lpg-card{margin:0;padding:0;text-align:center;}'
        . '#' . $gridId . ' .lpg-card img{max-width:100%;height:auto;display:inline-block;}'
        . '#' . $gridId . ' .lpg-thumb-link{position:relative;display:block;}'
        . '#' . $gridId . ' .lpg-hover-desc{position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);z-index:10;'
        . 'width:max-content;min-width:100%;max-width:min(24rem,90vw);box-sizing:border-box;'
        . 'padding:.75rem 1rem;border-radius:4px;background:rgba(20,0,30,.88);color:#fff;'
        . 'font-size:.95rem;line-height:1.35;text-align:center;opacity:0;transition:opacity .2s ease;pointer-events:none;}'
        . '#' . $gridId . ' .lpg-thumb-link:hover .lpg-hover-desc,'
        . '#' . $gridId . ' .lpg-thumb-link:focus .lpg-hover-desc{opacity:1;}'
        . '@media(max-width:768px){#' . $gridId . '{grid-template-columns:repeat(' . min(2, $cols) . ',minmax(0,1fr));}}'
        . '@media(max-width:360px){#' . $gridId . '{grid-template-columns:1fr;}}'
        . '</style>';

    $out .= '<div id="' . $gridId . '" class="lpg-grid">';

    $slice = array_slice($images, $currentPage * $perPage, $perPage, true);
    foreach ($slice as $idx => $file) {
        lpg_build_thumbnail($absDir, $file, $thumbMax, $thumbQuality, $squareCrop);
        $meta = lpg_read_sidecar($absDir . lpg_sidecar_name($file));
        $title = lpg_format_title($meta['title'], $file);
        $thumbFile = '_thumbs/' . $file;
        $altText = $meta['alt'] !== '' ? $meta['alt'] : $title;
        $dim = @getimagesize($absDir . $thumbFile);
        $tw = $dim !== false ? (int) $dim[0] : $thumbMax;
        $th = $dim !== false ? (int) $dim[1] : $thumbMax;

        $captionHtml = '';
        if ($showCaptions) {
            $captionHtml .= '<figcaption class="lpg-caption">';
            $captionHtml .= '<span class="lpg-title">' . lpg_esc($title) . '</span>';
            $captionHtml .= '</figcaption>';
        }

        $photoUrl = $baseUrl . '&lpg_view=photo&lpg_item=' . $idx . '&lpg_page=' . $currentPage;

        $out .= '<figure class="lpg-card">';
        if ($captionPos === 'above') {
            $out .= $captionHtml;
        }
        // Hover overlay with the description (CSS only, so it works without JavaScript)
        $hoverHtml = ($hoverDesc && $meta['description'] !== '')
            ? '<span class="lpg-hover-desc">' . nl2br(lpg_esc($meta['description'])) . '</span>'
            : '';
        $out .= '<a class="lpg-thumb-link" href="' . lpg_esc($photoUrl) . '">'
            . '<img class="lpg-thumb" src="' . lpg_esc(lpg_public_url($relPath, $thumbFile)) . '" width="' . $tw . '" height="' . $th . '" alt="' . lpg_esc($altText) . '">'
            . $hoverHtml
            . '</a>';
        if ($captionPos !== 'above') {
            $out .= $captionHtml;
        }
        // Price is always shown under the thumbnail when it is set (independent of the caption setting)
        if ($meta['price'] !== '') {
            $out .= '<div class="lpg-price" style="font-weight:600">Price: ' . lpg_esc($meta['price']) . '</div>';
        }
        // Tags are visible, small text under the thumbnail; search engines index it too
        if ($showGridTags && $meta['tags'] !== '') {
            $out .= '<div class="lpg-tags lpg-grid-tags" style="font-size:' . lpg_esc($tagsSize) . ';color:' . lpg_esc($tagsColor) . '">'
                . lpg_esc($meta['tags']) . '</div>';
        }
        if ($showComments) {
            $cCount = count($meta['comments']);
            $commentUrl = $baseUrl . '&lpg_view=comment&lpg_item=' . $idx . '&lpg_page=' . $currentPage;
            $out .= '<div class="lpg-card-meta">'
                . '<span class="lpg-comment-count">' . ($cCount === 1 ? '1 comment' : $cCount . ' comments') . '</span>'
                . ' &middot; <a class="lpg-comment-add" href="' . lpg_esc($commentUrl) . '">Comment</a>'
                . '</div>';
        }
        if (lpg_is_admin()) {
            $editUrl = $baseUrl . '&lpg_view=info&lpg_item=' . $idx . '&lpg_page=' . $currentPage;
            $out .= '<div class="lpg-card-meta lpg-admin-edit"><a class="lpg-info-edit" href="' . lpg_esc($editUrl) . '">Edit information</a></div>';
        }
        $out .= '</figure>';
    }

    $out .= '</div>';

    if ($totalPages > 1) {
        $out .= '<nav class="lpg-pagination" aria-label="Gallery pages">';
        if ($currentPage > 0) {
            $out .= '<a class="lpg-page-prev" href="' . lpg_esc($baseUrl . '&lpg_page=' . ($currentPage - 1)) . '">&laquo; Previous</a> ';
        }
        $out .= '<span class="lpg-page-info">Page ' . ($currentPage + 1) . ' of ' . $totalPages . '</span>';
        if ($currentPage < $totalPages - 1) {
            $out .= ' <a class="lpg-page-next" href="' . lpg_esc($baseUrl . '&lpg_page=' . ($currentPage + 1)) . '">Next &raquo;</a>';
        }
        $out .= '</nav>';
    }

    return $out . '</section>';
}

function lpg_render_viewer(string $relPath, string $absDir, array $images, int $idx, int $perPage, array $cfg): string
{
    global $sn, $su;

    $total = count($images);
    $file = $images[$idx];
    $prevIdx = ($idx - 1 + $total) % $total;
    $nextIdx = ($idx + 1) % $total;
    $page = (int) floor($idx / $perPage);
    $baseUrl = $sn . '?' . $su;

    $meta = lpg_read_sidecar($absDir . lpg_sidecar_name($file));
    $title = lpg_format_title($meta['title'], $file);
    $altText = $meta['alt'] !== '' ? $meta['alt'] : $title;

    $out = '<section class="lpg-viewer">';
    $out .= '<nav class="lpg-viewer-nav">'
        . '<a class="lpg-back" href="' . lpg_esc($baseUrl . '&lpg_page=' . $page) . '">&larr; Back to gallery</a>'
        . ' <span class="lpg-sep">|</span> '
        . '<a class="lpg-prev" href="' . lpg_esc($baseUrl . '&lpg_view=photo&lpg_item=' . $prevIdx . '&lpg_page=' . $page) . '">&laquo; Prev</a> '
        . '<span class="lpg-pos">' . ($idx + 1) . ' / ' . $total . '</span> '
        . '<a class="lpg-next" href="' . lpg_esc($baseUrl . '&lpg_view=photo&lpg_item=' . $nextIdx . '&lpg_page=' . $page) . '">Next &raquo;</a>'
        . '</nav>';

    $showCaptions = lpg_bool($cfg['grid_show_captions'] ?? 'true');
    $captionPos = strtolower((string) ($cfg['grid_caption_position'] ?? 'below'));
    $tagsSize = lpg_safe_css_size((string) ($cfg['tags_font_size'] ?? '0.75em'));
    $tagsColor = lpg_safe_css_color((string) ($cfg['tags_color'] ?? '#888888'));

    if (lpg_is_admin()) {
        $out .= '<p class="lpg-admin-edit"><a class="lpg-info-edit" href="' . lpg_esc($baseUrl . '&lpg_view=info&lpg_item=' . $idx . '&lpg_page=' . $page) . '">Edit information</a></p>';
    }

    $headerHtml = '';
    if ($showCaptions) {
        $headerHtml .= '<div class="lpg-viewer-caption">';
        $headerHtml .= '<div class="lpg-title">' . lpg_esc($title) . '</div>';
        if ($meta['description'] !== '') {
            $headerHtml .= '<div class="lpg-desc">' . nl2br(lpg_esc($meta['description'])) . '</div>';
        }
        if ($meta['tags'] !== '') {
            $headerHtml .= '<div class="lpg-tags" style="font-size:' . lpg_esc($tagsSize) . ';color:' . lpg_esc($tagsColor) . '">' . lpg_esc($meta['tags']) . '</div>';
        }
        $headerHtml .= '</div>';
    }
    if ($meta['price'] !== '') {
        $headerHtml .= '<div class="lpg-price" style="font-weight:600">Price: ' . lpg_esc($meta['price']) . '</div>';
    }

    if ($captionPos === 'above') {
        $out .= $headerHtml;
    }

    $dim = @getimagesize($absDir . $file);
    $origW = $dim !== false ? (int) $dim[0] : 800;
    $origH = $dim !== false ? (int) $dim[1] : 600;
    $maxSide = max(100, (int) ($cfg['viewer_max_px'] ?? 800));
    [$w, $h] = lpg_scale_dimensions($origW, $origH, $maxSide);

    $out .= '<div class="lpg-stage">'
        . '<img class="lpg-photo" src="' . lpg_esc(lpg_stream_url($absDir . $file, $w, $h)) . '" width="' . $w . '" height="' . $h . '" alt="' . lpg_esc($altText) . '">'
        . '</div>';

    if ($captionPos !== 'above') {
        $out .= $headerHtml;
    }

    if (lpg_bool($cfg['meta_enabled'] ?? 'true') && !empty($meta['meta'])) {
        $rows = '';
        foreach ($meta['meta'] as $k => $v) {
            if ((string) $v === '') {
                continue;
            }
            $rows .= '<dt>' . lpg_esc((string) $k) . '</dt><dd>' . lpg_esc((string) $v) . '</dd>';
        }
        if ($rows !== '') {
            $out .= '<dl class="lpg-meta">' . $rows . '</dl>';
        }
    }

    if (lpg_bool($cfg['comments_enabled'] ?? 'true')) {
        $commentUrl = $baseUrl . '&lpg_view=comment&lpg_item=' . $idx . '&lpg_page=' . $page;
        $isAdmin = lpg_is_admin();
        $token = $isAdmin ? lpg_info_token() : '';
        $out .= '<div class="lpg-comments">';
        $out .= '<p><a class="lpg-comment-add" href="' . lpg_esc($commentUrl) . '">Add a comment</a></p>';
        foreach ($meta['comments'] as $cIdx => $c) {
            $author = trim((string) ($c['author'] ?? ''));
            $date = trim((string) ($c['date'] ?? ''));
            $msg = trim((string) ($c['message'] ?? ''));
            if ($msg === '') {
                continue;
            }
            $header = implode(' &middot; ', array_filter([$author !== '' ? lpg_esc($author) : 'Anonymous', lpg_esc($date)]));
            $deleteHtml = '';
            if ($isAdmin) {
                $deleteHtml = ' <form method="post" action="' . lpg_esc($baseUrl) . '" style="display:inline"'
                    . ' onsubmit="return confirm(\'Delete this comment?\')">'
                    . '<input type="hidden" name="lpg_view" value="delete_comment">'
                    . '<input type="hidden" name="lpg_item" value="' . $idx . '">'
                    . '<input type="hidden" name="lpg_comment_idx" value="' . (int) $cIdx . '">'
                    . '<input type="hidden" name="lpg_token" value="' . lpg_esc($token) . '">'
                    . '<button type="submit">[Delete]</button>'
                    . '</form>';
            }
            $out .= '<article class="lpg-comment">'
                . '<div class="lpg-comment-head">' . $header . $deleteHtml . '</div>'
                . '<div class="lpg-comment-body">' . nl2br(lpg_esc($msg)) . '</div>'
                . '</article>';
        }
        $out .= '</div>';
    }

    return $out . '</section>';
}

function lpg_render_comment_form(string $relPath, array $images, int $idx, int $perPage, array $cfg, string $error = '', string $author = '', string $message = ''): string
{
    global $sn, $su;

    $file = $images[$idx];
    $page = (int) floor($idx / $perPage);
    $baseUrl = $sn . '?' . $su;

    $useCaptcha = lpg_bool($cfg['comments_captcha'] ?? 'true');
    $challenge = '';
    if ($useCaptcha) {
        $n1 = random_int(2, 9);
        $n2 = random_int(1, 9);
        $_SESSION['lpg_captcha_answer'] = (string) ($n1 + $n2);
        $challenge = $n1 . ' + ' . $n2;
    }

    $out = '<section class="lpg-comment-form">';
    $out .= '<p><a href="' . lpg_esc($baseUrl . '&lpg_view=photo&lpg_item=' . $idx . '&lpg_page=' . $page) . '">&larr; Back to photo</a></p>';
    if ($error !== '') {
        $out .= '<p class="lpg-error"><strong>' . lpg_esc($error) . '</strong></p>';
    }
    $out .= '<p><img src="' . lpg_esc(lpg_public_url($relPath, '_thumbs/' . $file)) . '" alt="' . lpg_esc($file) . '"></p>';
    $out .= '<form method="post" action="' . lpg_esc($baseUrl) . '">';
    $out .= '<input type="hidden" name="lpg_view" value="save_comment">';
    $out .= '<input type="hidden" name="lpg_item" value="' . $idx . '">';
    $out .= '<input type="hidden" name="lpg_page" value="' . $page . '">';
    $out .= '<p><label>Your name<br><input type="text" name="lpg_author" maxlength="60" value="' . lpg_esc($author) . '"></label></p>';
    $out .= '<p><label>Comment<br><textarea name="lpg_message" rows="4" cols="36" maxlength="1000" required>' . lpg_esc($message) . '</textarea></label></p>';
    if ($useCaptcha) {
        $out .= '<p><label>Spam check: what is <strong>' . lpg_esc($challenge) . '</strong>?<br>'
            . '<input type="text" name="lpg_captcha" size="6" autocomplete="off" required></label></p>';
    }
    $out .= '<p><button type="submit">Post comment</button></p>';
    $out .= '</form></section>';

    return $out;
}

function lpg_handle_comment_post(string $relPath, string $absDir, array $images, int $idx, int $perPage, array $cfg): string
{
    global $sn, $su;

    $expected = (string) ($_SESSION['lpg_captcha_answer'] ?? '');
    unset($_SESSION['lpg_captcha_answer']);

    $author = lpg_clean_input(lpg_post_param('lpg_author'), 60);
    $message = lpg_clean_input(lpg_post_param('lpg_message'), 1000, true);

    if (lpg_bool($cfg['comments_captcha'] ?? 'true')) {
        $given = trim(lpg_post_param('lpg_captcha'));
        if ($expected === '' || !hash_equals($expected, $given)) {
            return lpg_render_comment_form($relPath, $images, $idx, $perPage, $cfg, 'Incorrect spam check answer. Please try again.', $author, $message);
        }
    }

    if ($message !== '') {
        lpg_append_comment($absDir . lpg_sidecar_name($images[$idx]), $author, $message);
    }

    $page = (int) floor($idx / $perPage);
    header('Location: ' . $sn . '?' . $su . '&lpg_view=photo&lpg_item=' . $idx . '&lpg_page=' . $page, true, 303);
    exit;
}

function lpg_handle_comment_delete(string $absDir, array $images, int $idx, int $perPage): string
{
    global $sn, $su;

    if (!lpg_is_admin()) {
        return lpg_notice('Only logged-in administrators can delete comments.');
    }

    $expected = (string) ($_SESSION['lpg_info_token'] ?? '');
    if ($expected === '' || !hash_equals($expected, lpg_post_param('lpg_token'))) {
        return lpg_notice('This delete request has expired. Open the photo and try again.');
    }

    $commentIdxRaw = lpg_post_param('lpg_comment_idx');
    if ($commentIdxRaw !== '' && ctype_digit($commentIdxRaw)) {
        lpg_delete_comment($absDir . lpg_sidecar_name($images[$idx]), (int) $commentIdxRaw);
    }

    $page = (int) floor($idx / $perPage);
    header('Location: ' . $sn . '?' . $su . '&lpg_view=photo&lpg_item=' . $idx . '&lpg_page=' . $page, true, 303);
    exit;
}

function lpg_is_admin(): bool
{
    global $adm;

    return !empty($adm);
}

function lpg_clean_input(string $value, int $max, bool $multiline = false): string
{
    $value = str_replace(["\r\n", "\r"], "\n", $value);
    if (!$multiline) {
        $value = str_replace("\n", ' ', $value);
    }
    $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value);
    return mb_substr(trim($clean ?? ''), 0, $max, 'UTF-8');
}

function lpg_info_token(): string
{
    if (empty($_SESSION['lpg_info_token'])) {
        $_SESSION['lpg_info_token'] = bin2hex(random_bytes(16));
    }
    return (string) $_SESSION['lpg_info_token'];
}

function lpg_render_info_form(string $relPath, string $absDir, array $images, int $idx, int $perPage, string $error = '', ?array $posted = null): string
{
    global $sn, $su;

    if (!lpg_is_admin()) {
        return lpg_notice('Only logged-in administrators can edit photo information.');
    }

    $file = $images[$idx];
    $page = (int) floor($idx / $perPage);
    $baseUrl = $sn . '?' . $su;
    $meta = lpg_read_sidecar($absDir . lpg_sidecar_name($file));

    if ($posted === null) {
        $metaValues = [];
        foreach ($meta['meta'] as $v) {
            $metaValues[] = is_scalar($v) ? (string) $v : '';
        }
        $posted = [
            'title' => $meta['title'],
            'description' => $meta['description'],
            'tags' => $meta['tags'],
            'alt' => $meta['alt'],
            'price' => $meta['price'],
            'meta' => $metaValues,
        ];
    }

    $out = '<section class="lpg-info-form">';
    $out .= '<p><a href="' . lpg_esc($baseUrl . '&lpg_view=photo&lpg_item=' . $idx . '&lpg_page=' . $page) . '">&larr; Back to photo</a></p>';
    if ($error !== '') {
        $out .= '<p class="lpg-error"><strong>' . lpg_esc($error) . '</strong></p>';
    }
    $out .= '<p><img src="' . lpg_esc(lpg_public_url($relPath, '_thumbs/' . $file)) . '" alt="' . lpg_esc($file) . '"></p>';
    $out .= '<form method="post" action="' . lpg_esc($baseUrl) . '">';
    $out .= '<input type="hidden" name="lpg_view" value="save_info">';
    $out .= '<input type="hidden" name="lpg_item" value="' . $idx . '">';
    $out .= '<input type="hidden" name="lpg_page" value="' . $page . '">';
    $out .= '<input type="hidden" name="lpg_token" value="' . lpg_esc(lpg_info_token()) . '">';
    $out .= '<p><label>Title<br><input type="text" name="lpg_title" maxlength="200" size="50" value="' . lpg_esc((string) $posted['title']) . '"></label></p>';
    $out .= '<p><label>Description<br><textarea name="lpg_description" rows="5" cols="50" maxlength="2000">' . lpg_esc((string) $posted['description']) . '</textarea></label></p>';
    $out .= '<p><label>Tags (comma-separated)<br><input type="text" name="lpg_tags" maxlength="300" size="50" value="' . lpg_esc((string) $posted['tags']) . '"></label></p>';
    $out .= '<p><label>Alt text<br><input type="text" name="lpg_alt" maxlength="200" size="50" value="' . lpg_esc((string) $posted['alt']) . '"></label></p>';
    $out .= '<p><label>Price<br><input type="text" name="lpg_price" maxlength="60" size="20" value="' . lpg_esc((string) $posted['price']) . '"></label></p>';

    $i = 0;
    foreach (array_keys($meta['meta']) as $k) {
        $val = $posted['meta'][$i] ?? '';
        $out .= '<p><label>' . lpg_esc((string) $k) . '<br><input type="text" name="lpg_meta[' . $i . ']" maxlength="200" size="50" value="' . lpg_esc((string) $val) . '"></label></p>';
        $i++;
    }

    $out .= '<p><button type="submit">Save information</button></p>';
    $out .= '</form></section>';

    return $out;
}

function lpg_handle_info_post(string $relPath, string $absDir, array $images, int $idx, int $perPage, array $cfg): string
{
    global $sn, $su;

    if (!lpg_is_admin()) {
        return lpg_notice('Only logged-in administrators can edit photo information.');
    }

    $expected = (string) ($_SESSION['lpg_info_token'] ?? '');
    if ($expected === '' || !hash_equals($expected, lpg_post_param('lpg_token'))) {
        return lpg_notice('This edit form has expired. Open the photo and try again.');
    }

    $file = $images[$idx];
    $page = (int) floor($idx / $perPage);
    $fields = [
        'title' => lpg_clean_input(lpg_post_param('lpg_title'), 200),
        'description' => lpg_clean_input(lpg_post_param('lpg_description'), 2000, true),
        'tags' => lpg_clean_input(lpg_post_param('lpg_tags'), 300),
        'alt' => lpg_clean_input(lpg_post_param('lpg_alt'), 200),
        'price' => lpg_clean_input(lpg_post_param('lpg_price'), 60),
    ];

    $metaValues = [];
    $rawMeta = $_POST['lpg_meta'] ?? [];
    if (is_array($rawMeta)) {
        foreach ($rawMeta as $k => $v) {
            $metaValues[(int) $k] = is_scalar($v) ? lpg_clean_input((string) $v, 200) : '';
        }
    }

    if (!lpg_update_sidecar($absDir . lpg_sidecar_name($file), $fields, $metaValues)) {
        return lpg_render_info_form(
            $relPath, $absDir, $images, $idx, $perPage,
            'Could not save. The information file may be broken or not writable (see help/help.htm).',
            $fields + ['meta' => $metaValues]
        );
    }

    header('Location: ' . $sn . '?' . $su . '&lpg_view=photo&lpg_item=' . $idx . '&lpg_page=' . $page, true, 303);
    exit;
}
