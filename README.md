# EOSITE Local Image Optimizer

[![Plugin CI](https://github.com/shoyebjhd/eosite-local-avif-webp-optimizer/actions/workflows/ci.yml/badge.svg)](https://github.com/shoyebjhd/eosite-local-avif-webp-optimizer/actions/workflows/ci.yml)
![WordPress 6.2–7.2](https://img.shields.io/badge/WordPress-6.2%E2%80%937.2-21759b?style=flat-square)
![PHP 7.4–8.3](https://img.shields.io/badge/PHP-7.4%E2%80%938.3-777bb4?style=flat-square)
![License GPLv2+](https://img.shields.io/badge/License-GPLv2%2B-0d7a5f?style=flat-square)
![Release v3.1.1](https://img.shields.io/badge/Release-v3.1.1-11161d?style=flat-square)

**100% local WordPress AVIF and WebP optimizer** powered by native PHP **Imagick** or **GD** codecs—with **zero monthly image credits, zero MB caps, zero API keys, and zero external cloud roundtrips**.

- **WordPress.org Plugin Directory:** [`wordpress.org/plugins/eosite-local-image-optimizer`](https://wordpress.org/plugins/eosite-local-image-optimizer/)
- **Direct WordPress.org Install ZIP (v3.1.1):** [`eosite-local-image-optimizer.latest-stable.zip`](https://downloads.wordpress.org/plugin/eosite-local-image-optimizer.latest-stable.zip) ([GitHub Release](https://github.com/shoyebjhd/eosite-local-avif-webp-optimizer/releases/latest/download/eosite-local-image-optimizer.zip))
- **Try Live in Browser (WordPress Playground):** [Launch Interactive Demo](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/shoyebjhd/eosite-local-avif-webp-optimizer/main/.wordpress-org/blueprints/blueprint.json)
- **EOSITE Open-Source Hub:** [eosite.com/open-source/#eosite-local-image-optimizer](https://eosite.com/open-source/#eosite-local-image-optimizer)
- **Plugin Slug / Text Domain:** `eosite-local-image-optimizer`
- **Author:** [Abdullah Al Shoyeb](https://eosite.com/about/) (`@abdullahalshoyeb` / `@shoyebjhd`)

---

## Why EOSITE Local Image Optimizer?

| Capability | EOSITE Local Image Optimizer | CompressX | Converter for Media | Modern Image Formats (Core) | ShortPixel / Imagify |
| :--- | :---: | :---: | :---: | :---: | :---: |
| **Local AVIF & WebP (Zero Cloud Quota)** | Free | Free | AVIF Paywalled | Free | Credit-Limited SaaS |
| **Bulk Backlog Queue + Force Re-Encode** | Free | Free (Cron Pro) | Free | Missing | Credit-Limited |
| **Visual Split-Slider Before/After Inspector** | Built-In | — | — | — | Partial |
| **Built-In CWV (LCP & CLS) Image Auditor** | Built-In | — | — | — | — |
| **FSE Blocks + Core Lightbox Safety Guard** | Built-In | — | — | Core-Only | Partial |
| **Content-Aware Graphic PNG + ICC Guard** | Built-In | — | — | — | Cloud-Only |
| **Theme & Custom Folders (`uploads/eosite-lio-cache/`)** | Free | Free | Pro-Only | — | Pro / Extra |
| **1-Click `uploads/.htaccess` + Nginx + Caddy** | Built-In | Manual | `.htaccess` | — | — |
| **WordPress 6.9+ Abilities API & Site Health** | Built-In | — | — | — | — |

---

## Screenshots

### 1. Bulk Studio, Readiness Checklist & Theme Folder Optimizer
Live library coverage gauge, bandwidth reclaimed KPIs, cursor-based bulk streaming (`Unoptimized` or `Force re-encode`), WP-Cron background queue, and static theme/folder asset optimization (variants safely stored inside `wp_upload_dir()` at `uploads/eosite-lio-cache/`).

![Bulk Queue and Theme Folder Optimizer](.wordpress-org/screenshot-1.png)

### 2. Visual Before / After Split-Slider Inspector & CWV Auditor
Drag or keyboard-scrub (`ArrowLeft` / `ArrowRight`) the split-screen divider to inspect **Original vs. AVIF vs. WebP** side-by-side with per-format byte reduction bars and 1-click re-encoding.

![Visual Before and After Split-Slider Inspector](.wordpress-org/screenshot-2.png)

### 3. Compression Profiles, Content-Aware PNG & FSE Delivery Controls
Interactive WebP/AVIF quality sliders, three presets (`Ultra Slim`, `Balanced`, `Studio Crisp`), Content-Aware Graphic PNG Boost, ICC Color Profile preservation, FSE Lightbox-safe delivery, progressive CSS `image-set()`, LCP priority hints, and auto CLS `width`/`height` injection.

![Compression Profiles and Delivery Rules](.wordpress-org/screenshot-3.png)

### 4. Zero-PHP Server Rules (1-Click `uploads/.htaccess`, Nginx, Caddy v2 & Cloudflare)
Enable or remove Apache/LiteSpeed rewrite markers in `wp-content/uploads/.htaccess` via WordPress's native `insert_with_markers()` API (including `AddType` MIME types and `Vary: Accept`), or copy verified Nginx, Caddy v2, and Cloudflare edge rules.

![Zero-PHP Server Rules](.wordpress-org/screenshot-4.png)

### 5. Diagnostics, Site Health, Abilities API & JSON Blueprints
Full PHP codec matrix, WordPress 6.9+ Abilities API registration status, WP-CLI command reference, disk-verified stats recalculation, orphan variant cleanup, two-step variant removal, and JSON blueprint export/import.

![Diagnostics, WP-CLI and JSON Blueprint](.wordpress-org/screenshot-5.png)

---

## Quick Installation

1. Download [`eosite-local-image-optimizer.zip`](https://github.com/shoyebjhd/eosite-local-avif-webp-optimizer/releases/latest/download/eosite-local-image-optimizer.zip).
2. In WordPress Admin, go to **Plugins → Add New → Upload Plugin**, upload the ZIP, and activate.
3. Open **Media → Local Optimizer** to verify your server's **AVIF** and **WebP** codecs and run bulk optimization or enable the WP-Cron queue.

---

## Architecture & Key Features

- **Atomic Temp-File Encoding & Oversize Guard:** Encodes to `.tmp`, verifies output bytes (`> 0` and `< original`), moves atomically via `WP_Filesystem`, and automatically discards any variant larger than the source file.
- **Content-Aware PNG, ICC & EXIF Handling:**
  - Lifts encoding precision automatically for transparent/palette-indexed PNG logos and UI assets (`detect_graphic_png`).
  - Preserves Display-P3 / AdobeRGB ICC profiles in Imagick while stripping bloated camera EXIF/GPS metadata.
  - Auto-orients smartphone JPEGs via EXIF orientation in PHP GD fallback (`gd_auto_orient_jpeg`).
  - Detects animated PNGs (`acTL`) and multi-frame images to skip them safely without flattening animations.
- **Full-Site Block Theme (FSE), WooCommerce & Lightbox Safety:**
  - Hooks `the_content`, `render_block`, `post_thumbnail_html`, `wp_get_attachment_image`, `woocommerce_single_product_image_thumbnail_html`, and `elementor/widget/render_content`.
  - Automatically detects WordPress Core Interactivity API Lightbox (`data-wp-interactive="core/image"` / `wp-lightbox-container`) and leaves the lightbox `<img>` DOM intact.
  - Excludes small logos, avatars, and icons (`core/site-logo`, `custom-logo`, `avatar`, `< 300px` wide) from stealing LCP `fetchpriority="high"`.
  - Masks `<script>`, `<style>`, `<code>`, `<pre>`, and `<textarea>` blocks before HTML/CSS rewriting and uses quote-safe progressive CSS `image-set()` for inline `background-image: url(...)`.
- **Native Media Library Integration:** Adds a status & savings column, Media Grid modal savings card, single-image row actions, automatic variant generation after Media Editor crops/rotations (`wp_update_attachment_metadata`), and Media Library **Bulk Actions** (`Optimize AVIF/WebP (EOSITE)` & `Restore Originals (EOSITE)`).
- **Site Health & WordPress 6.9+ Abilities API:** Registers **Tools → Site Health** diagnostics, a WP-Admin Dashboard widget, and 4 permission-checked abilities under category `eosite-image-optimization`:
  - `eosite-lio/status`
  - `eosite-lio/optimize-attachment`
  - `eosite-lio/cleanup-orphans`
  - `eosite-lio/audit-cwv`

---

## WP-CLI Commands

```bash
wp eosite-lio status
wp eosite-lio optimize [--force] [--batch=100]
wp eosite-lio optimize-folders [--force]
wp eosite-lio audit
wp eosite-lio recount
wp eosite-lio cleanup-orphans
wp eosite-lio revert
```

## REST API Endpoints (`manage_options`)

All endpoints live under `/wp-json/eosite-lio/v1/`:
`POST /bulk-step` • `POST /bulk-pause` • `POST /convert-single` • `POST /preview-compare` • `POST /optimize-folders` • `POST /audit-cwv` • `POST /htaccess-toggle` • `POST /recount-stats` • `POST /toggle-cron` • `POST /cleanup-orphans` • `POST /revert-all` • `GET|POST /blueprint`

---

## Privacy & Local Execution

This plugin runs **100% locally** on your WordPress web server. It makes **zero outbound HTTP requests to external APIs** and sends zero images, URLs, or telemetry to any third-party service.

## License

Licensed under the [GNU General Public License v2 or later](https://www.gnu.org/licenses/gpl-2.0.html).
