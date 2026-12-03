# LPGallery – Folder-based JPEG gallery plugin for CMSimple_XH

A lightweight, folder-based JPEG gallery plugin for [CMSimple_XH](https://www.cmsimple-xh.org/) (tested on CMSimple_XH 1.8 and PHP 8.3.6). Place `.jpg` or `.jpeg` photos in a folder under `userfiles/gallery/` and embed the gallery on any page. Thumbnails and `.json` sidecar files are created automatically.

## Features
- **Folder-based galleries:** Automatic thumbnail generation (`_thumbs/`) with optional square crop and configurable JPEG quality.
- **On-the-fly viewer & watermark:** Scales large photos safely with `ETag` / `Cache-Control` caching and draws customizable TrueType or bitmap watermarks.
- **JSON sidecar metadata:** Store title, description (with hover overlay), tags, alt text, price, custom metadata fields, and visitor comments per photo.
- **Front-end admin editing & moderation:** Logged-in administrators can edit photo metadata and delete visitor comments directly from the gallery (CSRF-protected).
- **Spam protection:** Arithmetic CAPTCHA, server-side input length limits, and exclusive file locking (`flock`) for concurrent comments.

## Installation
1. Unzip `LPGallery.zip` and copy the `LPGallery` folder into `plugins/` so the files reside in `plugins/LPGallery/`.
2. Ensure `userfiles/gallery/` exists and is writable by the web server (see `addendum.txt` for server permissions).
3. Embed a gallery on any page using:
   ```html
   {{{LPGallery('userfiles/gallery/test')}}}
   ```
   *(If your host uses ModSecurity, use HTML entities: `&#123;&#123;&#123;LPGallery('userfiles/gallery/test')&#125;&#125;&#125;`)*
4. Configure grid size, thumbnails, watermark, metadata keys, and comments under **Plugins > LPGallery > Settings**.

## Changelog

### 1.06 (2026-12-03)
- Added `ETag` and `Cache-Control` HTTP caching (`304 Not Modified`) to `stream.php` so watermarked viewer images are cached by browsers.
- Added a 25-megapixel image dimension limit in `stream.php` before GD decoding to prevent memory exhaustion (DoS).
- Enforced `POST`-only requests for saving photo info, posting comments, and deleting comments.
- Added server-side input sanitization and length limits (`lpg_clean_input`) on visitor comment submissions.
- Added exclusive file locking (`flock`) during JSON sidecar reads and writes to prevent race conditions.
- Added CSRF-protected comment deletion (`[Delete]`) for logged-in administrators.
- Validated CSS color and font-size settings (`tags_color`, `tags_font_size`) and null-byte path checks.

### 1.05 (2026-12-03)
- Logged-in administrators can edit a photo's title, description, tags, alt text, price, and metadata values from an *Edit information* link on each thumbnail in the grid and above the large photo.

### 1.04
- Added watermark transparency setting (`wm_opacity`, 0 to 100).

### 1.03
- Added `tags` and `alt` fields to the `.json` sidecar file.

### 1.02
- Added CSS hover overlay showing the photo's description over thumbnails.

## License
Copyright (C) 2026 Lambert Peeters. Licensed under the GNU General Public License v3.0 (GPL-3.0). See `LICENSE` for details.
