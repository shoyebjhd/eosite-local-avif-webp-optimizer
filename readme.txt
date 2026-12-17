=== EOSITE Local Image Optimizer ===
Contributors: abdullahalshoyeb
Tags: webp, avif, image compression, image optimization, core web vitals
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 3.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Convert JPEG & PNG images locally to AVIF & WebP via Imagick or GD with content-aware quality, responsive picture tags, LCP audit & server rewrites.

== Description ==

**EOSITE Local Image Optimizer** converts JPEG and PNG uploads (along with every registered WordPress and WooCommerce thumbnail size, unscaled `-scaled` originals, Media Editor crops/rotations, and active theme asset folders) directly into next-generation **AVIF** and **WebP** files on your own web server using native PHP **Imagick** or **GD** codecs.

There are **zero monthly image credits, zero megabyte caps, zero API keys, and zero external cloud roundtrips**. Unlike freemium optimizers that paywall AVIF, bulk queues, theme folders, or background processing, every capability runs 100% locally on your server with full transparency.

### What Makes EOSITE Local Image Optimizer Stand Out

* **Full-Site Block Theme (FSE), WooCommerce & Interactivity API Lightbox Safety:** Hooks `the_content`, `render_block`, `post_thumbnail_html`, `wp_get_attachment_image`, `woocommerce_single_product_image_thumbnail_html`, and `elementor/widget/render_content` so Block Theme headers, footers, WooCommerce galleries, and featured images serve `<picture>` elements with responsive `srcset` and `sizes`—while automatically keeping WordPress Core's Interactivity API Lightbox (`core/image`) intact and avoiding false LCP promotion on small logos/avatars.
* **Content-Aware Graphic PNG, GD EXIF Orientation & ICC Color Profile Guard:** Automatically detects transparent or palette-indexed PNG logos/UI graphics and boosts encoding precision to prevent banding, preserves Display-P3 / AdobeRGB ICC color profiles in Imagick while stripping bloated camera EXIF/GPS metadata, auto-orients smartphone JPEGs in PHP GD fallback, and detects/skips animated PNGs (`acTL`).
* **Visual Before / After Split-Slider Inspector:** Pick any recent attachment or enter an ID in **Media -> Local Optimizer -> Visual Inspector & CWV Audit** to drag or keyboard-scrub a live split-screen divider comparing **Original vs. AVIF vs. WebP**, complete with per-format byte reduction bars and 1-click re-encoding.
* **Built-In Core Web Vitals (LCP & CLS) Image Auditor:** Scans rendered front-page markup to verify AVIF/WebP readiness, hero `fetchpriority="high"` promotion, lazy-load conflicts on above-the-fold images, and missing `width`/`height` attributes (auto-injecting intrinsic dimensions and `decoding="async"` to eliminate Cumulative Layout Shift).
* **Theme & Custom Folder Optimizer (`uploads/eosite-lio-cache/`):** Compress static JPEG and PNG assets inside your active theme, child theme, or approved upload subfolders via the Studio UI or `wp eosite-lio optimize-folders`—storing all generated theme variants safely inside `wp_upload_dir()` (`uploads/eosite-lio-cache/`) so theme and plugin updates never overwrite or lose optimized files, protected by strict `realpath()` containment checks.
* **1-Click Safe `uploads/.htaccess` + Nginx / Caddy v2 / Cloudflare Rules:** Enable or remove zero-PHP Apache/LiteSpeed rewrite rules (including `AddType image/avif .avif`, `AddType image/webp .webp`, and `Header append Vary Accept`) inside `wp-content/uploads/.htaccess` via WordPress's native `insert_with_markers()` API, or copy verified Nginx, Caddy v2, and Cloudflare `Vary: Accept` configurations.
* **WordPress Site Health & 6.9+ Abilities API Ready:** Registers diagnostic checks under **Tools -> Site Health**, a compact WP-Admin Dashboard widget, and 4 permission-checked WordPress Abilities (`eosite-lio/status`, `eosite-lio/optimize-attachment`, `eosite-lio/cleanup-orphans`, `eosite-lio/audit-cwv`) under the `eosite-image-optimization` category.

### Additional Core Capabilities

* **Unlimited Local AVIF & WebP Conversion:** Atomic temp-file encoding checks output byte size immediately after conversion and automatically discards any variant equal to or larger than the source file.
* **Native Media Library Bulk Actions + Cursor-Based Bulk Studio:** Select attachments in **Media -> Library** and choose **Optimize AVIF/WebP (EOSITE)** or **Restore Originals (EOSITE)**, run cursor-based REST streaming (**Unoptimized** or **Force re-encode all**), pause/resume, or enable hands-free 5-attachment WP-Cron batches every 5 minutes.
* **Non-Destructive Originals, Disk Recount & 1-Click Revert:** Original JPEG and PNG files are never overwritten or deleted. Restore individual attachments from row actions, recalculate stats directly from disk (`Recalculate Stats from Disk` / `wp eosite-lio recount`), or remove all generated `.avif`/`.webp` variants cleanly from the Diagnostics tab.
* **Progressive CSS `image-set()` Backgrounds:** Safely upgrades inline `style="background-image: url(...)"` rules using quote-safe progressive CSS `image-set()` while leaving `<script>`, `<style>`, `<code>`, `<pre>`, and `<textarea>` blocks untouched.

### WP-CLI & REST API Reference

Inspect codec support, bulk optimize, recalculate disk stats, audit Core Web Vitals, or clean up variants from SSH or CI/CD:

`wp eosite-lio status`
`wp eosite-lio optimize [--force] [--batch=100]`
`wp eosite-lio optimize-folders [--force]`
`wp eosite-lio audit`
`wp eosite-lio recount`
`wp eosite-lio cleanup-orphans`
`wp eosite-lio revert`

Authenticated administrators (`manage_options`) can also use `/wp-json/eosite-lio/v1/` endpoints: `/bulk-step`, `/bulk-pause`, `/convert-single`, `/preview-compare`, `/optimize-folders`, `/audit-cwv`, `/htaccess-toggle`, `/recount-stats`, `/toggle-cron`, `/cleanup-orphans`, `/revert-all`, and `/blueprint`.

### Privacy & External Services

This plugin executes **100% locally** on your web server. It makes **zero outbound requests to external third-party APIs** and transmits **zero images, URLs, or telemetry** outside your WordPress installation. (The front-page Core Web Vitals auditor fetches your own site's `home_url('/')` locally on demand when triggered by an administrator.)

== Installation ==

1. Upload the `eosite-local-image-optimizer` folder to `/wp-content/plugins/` or install the ZIP via **Plugins -> Add New -> Upload Plugin**.
2. Activate the plugin and open **Media -> Local Optimizer**.
3. Check the **Optimization Readiness Checklist** and **Server Codecs** card to confirm local `AVIF` and/or `WebP` support via Imagick or PHP GD.
4. Open the **Compression & Delivery** tab to pick a preset (**Ultra Slim 72/58**, **Balanced 82/68**, or **Studio Crisp 90/78**), adjust quality sliders, configure **Content-Aware Graphic PNG Boost**, **Preserve ICC Color Profiles**, **Full-Site FSE Blocks & WooCommerce**, and **Auto CLS Dimensions**, then click **Save Compression Settings**.
5. Return to **Bulk Queue & Folders** and click **Run Bulk Optimization** (or enable the **Background WP-Cron queue**), and optionally click **Optimize Theme & Folders**. You can also select specific images in **Media -> Library** and use the **Optimize AVIF/WebP (EOSITE)** bulk action.
6. Open **Visual Inspector & CWV Audit** to inspect any attachment with the interactive split-slider and run **Run Front-Page Image Audit** to verify your LCP and CLS score.

== Frequently Asked Questions ==

= Does this plugin require a paid API key or monthly image quota? =
No. All AVIF and WebP conversions execute locally using your hosting server's PHP `Imagick` or `GD` extension. Both WebP and AVIF, bulk processing, background queuing, and theme folder optimization are completely free.

= Does EOSITE Local Image Optimizer overwrite my original JPEG and PNG files? =
Never. Original uploads remain untouched as fallback files. Deleting an attachment—or clicking **Restore Original**—automatically deletes all generated `.avif` and `.webp` sibling files across the full image, `-scaled` original, and every thumbnail size.

= What happens if a converted WebP or AVIF file is larger than the original? =
The engine encodes to a temporary file, compares byte sizes immediately, and deletes the temporary output if it is equal to or larger than the source file.

= Will wrapping images in `<picture>` break the WordPress Core Image Lightbox? =
No. When **Full-Site FSE Blocks & WooCommerce** inspects `core/image` blocks, it automatically detects WordPress Interactivity API Lightbox attributes (`data-wp-interactive="core/image"` / `wp-lightbox-container`) and leaves the lightbox `<img>` DOM intact while still applying `decoding="async"`, CLS `width`/`height`, and LCP `fetchpriority="high"`.

= How can I serve AVIF and WebP without modifying HTML `<picture>` tags? =
Disable **Native `<picture>` Delivery** under **Compression & Delivery**, then open **Zero-PHP Server Rules** and click **Enable Uploads .htaccess Rules** (Apache/LiteSpeed) or copy the provided Nginx or Caddy v2 configuration.

= What if my hosting server supports WebP but not AVIF yet? =
The plugin probes your PHP `Imagick` and `GD` extensions automatically. If AVIF is unavailable, it generates WebP variants cleanly and omits AVIF `<source>` elements without errors.

== Screenshots ==

1. EOSITE Local Image Optimizer dashboard with readiness checklist, library coverage ring, reclaimed bandwidth KPIs, and bulk queue stream.
2. Visual Before / After Split-Slider Inspector and Core Web Vitals (LCP & CLS) Image Auditor.
3. Compression & Delivery settings with quality presets, content-aware PNG boost, ICC color profile protection, and FSE block controls.
4. Zero-PHP Server Rules tab with 1-click uploads `.htaccess` toggle plus Nginx, Caddy v2, and Cloudflare guidance.
5. Diagnostics, WP-CLI matrix, orphan cleanup, disk stats recount, and JSON blueprint export/import.

== Changelog ==

= 3.1.1 =
* Stored all generated theme and custom-folder AVIF/WebP variants inside a dedicated `wp_upload_dir()` subfolder (`uploads/eosite-lio-cache/`) instead of writing into theme or content directories, preserving variants across theme updates.
* Removed remaining internal `WP_CONTENT_DIR`, direct `rename()`, and direct `parse_url()` calls in favor of WordPress core directory APIs (`wp_upload_dir()`, `get_theme_root()`, `get_stylesheet_directory()`, `get_template_directory()`), `WP_Filesystem::move()`, and `wp_parse_url()`.
* Updated `<picture>`, CSS `image-set()`, Core Web Vitals Auditor, orphan cleanup, and `uninstall.php` to resolve and clean up cached theme variants inside `uploads/eosite-lio-cache/`.

= 3.1.0 =
* Renamed plugin cleanly to **EOSITE Local Image Optimizer** (`eosite-local-image-optimizer`).
* Added **Visual Before / After Split-Slider Inspector** with quick attachment picker, accessible keyboard/pointer scrubber, format toggle, 1-click re-encode, and byte comparison bars.
* Added **Core Web Vitals (LCP & CLS) Image Auditor** (`POST /eosite-lio/v1/audit-cwv` & `wp eosite-lio audit`) plus automatic missing `width`/`height` & `decoding="async"` injection and smart logo/avatar exclusion from LCP hints.
* Added **Full-Site FSE Block, WooCommerce & Elementor Delivery** (`render_block`, `post_thumbnail_html`, `wp_get_attachment_image`, `woocommerce_single_product_image_thumbnail_html`, `elementor/widget/render_content`) with **WordPress Interactivity API Lightbox** protection.
* Added **Native Media Library Bulk Actions** (`Optimize AVIF/WebP (EOSITE)` & `Restore Originals (EOSITE)`) and automatic variant generation after Media Editor crops/rotations (`wp_update_attachment_metadata`).
* Added **Content-Aware Graphic PNG Boost**, **ICC Color Profile Preservation** while stripping EXIF/GPS metadata, **PHP GD EXIF Orientation** auto-rotation, and **Animated PNG (`acTL`) Skip Protection**.
* Added **Theme & Custom `wp-content` Folder Optimizer** (`POST /eosite-lio/v1/optimize-folders` & `wp eosite-lio optimize-folders`) with dynamic URL-to-disk mapping.
* Added **1-Click Safe `uploads/.htaccess` Marker Toggle** (`insert_with_markers()`, including `AddType` MIME types and `Vary: Accept`), **Caddy v2** & **Cloudflare** rules, and quote-safe progressive CSS `image-set()` background rewriting.
* Added **WordPress Site Health** checks/debug info, **WP-Admin Dashboard Widget**, **WordPress 6.9+ Abilities API** category & abilities registration, cursor-based **Force Re-Encode** bulk mode, and disk-verified stats recalculation (`POST /eosite-lio/v1/recount-stats` & `wp eosite-lio recount`).

= 3.0.0 =
* Added Media Library Attachment Modal savings field, Pause/Resume bulk controls, and inline CSS background-image rewriting.

= 2.6.0 =
* Added responsive `<source srcset>` & `sizes` rewriting, pre-conversion max-width downscale, orphan variant cleanup, and settings blueprint JSON export/import.

= 2.5.0 =
* Added Before / After Compression Inspector REST endpoint (`POST /eosite-lio/v1/preview-compare`).

== Upgrade Notice ==

= 3.1.1 =
Routes all non-library theme image variants safely into `wp_upload_dir()` (`uploads/eosite-lio-cache/`) and replaces remaining internal directory constants and filesystem calls with WordPress core APIs.

= 3.1.0 =
Major update adding the Visual Split-Slider Inspector, Core Web Vitals LCP/CLS Auditor, FSE Block & Lightbox-safe delivery, Media Library Bulk Actions, Content-Aware PNG & ICC protection, GD EXIF orientation, Theme Folder Optimizer, 1-click uploads .htaccess toggle, Site Health, and WordPress Abilities API support.
