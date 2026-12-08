=== EOSITE ImageForge – Local AVIF & WebP Optimizer ===
Contributors: abdullahalshoyeb
Tags: webp, avif, image compression, image optimization, core web vitals
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 3.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Unlimited local AVIF & WebP image optimizer using Imagick/GD codecs, EXIF stripping, Before/After inspector, WP-Cron queuing & <picture> delivery.

== Description ==

**EOSITE ImageForge – Local AVIF & WebP Optimizer** converts JPEG and PNG uploads (along with every registered WordPress and WooCommerce thumbnail size) directly into next-generation **AVIF** and **WebP** files on your own server using native PHP **Imagick** or **GD** codecs.

There are **zero monthly image credits, zero megabyte caps, zero API keys, and zero external cloud roundtrips**. Your photography, product catalog, and client uploads stay 100% private on your hosting server while cutting image payloads by 40%–80% to accelerate **Largest Contentful Paint (LCP)** and overall **Core Web Vitals**.

### Ideal Use Cases

* **WooCommerce Product Catalogs:** Optimize thousands of product gallery images and cropped catalog thumbnails locally without hitting per-image cloud billing tiers.
* **High-Traffic Content Publishers & Blogs:** Serve ultra-lightweight AVIF to Chrome, Firefox, Edge, and Safari while delivering WebP fallbacks and preserving original JPEG/PNG files safely on disk.
* **Privacy-Conscious Agencies & Enterprise Sites:** Meet strict data residency and compliance rules by encoding every image exclusively inside your own PHP runtime with zero external SaaS transfers.
* **Core Web Vitals Optimization:** Pair next-gen `<picture>` delivery with automatic hero `fetchpriority="high"` hints and server-level `.htaccess` or Nginx rewrite rules for near-zero TTFB overhead.

### Key Capabilities

* **Unlimited Local AVIF & WebP Conversion:** Automatically generates `.avif` and `.webp` sibling files on upload across full-size images and every intermediate thumbnail (`medium`, `large`, `woocommerce_thumbnail`, custom theme crops). Strips bloated EXIF/ICC camera metadata and discards any converted variant that turns out larger than the original file.
* **Before / After Compression Inspector (New in 2.5.0):** Inspect exact Original vs. WebP vs. AVIF byte sizes and net percentage savings for any Media Library attachment directly inside the Studio via `POST /eosite-lio/v1/preview-compare`.
* **Interactive Bulk Studio + Background WP-Cron Queue:** Optimize existing Media Libraries smoothly via real-time REST streaming inside **Media -> ImageForge**, or toggle the hands-free **Background WP-Cron Queue** to convert 5 unoptimized attachments every 5 minutes without stalling PHP workers.
* **Non-Destructive Originals & 1-Click Revert:** Original JPEG and PNG uploads are never overwritten or altered. Restore individual attachments from the Media Library row actions, or safely delete all generated `.avif`/`.webp` variants across full images and thumbnails in one click.
* **Native `<picture>` Delivery & LCP Priority Boost:** Wraps local `<img>` tags in standards-compliant `<picture>` elements with `<source type="image/avif">` and `<source type="image/webp">` fallbacks, strips `loading="lazy"` and adds `fetchpriority="high"` to the first content hero image, and honors custom exclusion classes (`no-imageforge`, `skip-avif`).
* **Zero-PHP Apache / LiteSpeed & Nginx Rewrite Rules:** Prefer transparent server-level content negotiation? Copy verified `.htaccess` and Nginx `Accept`-header rewrite blocks with `Vary: Accept` directly from the Studio.
* **Media Library Savings Column & WP-CLI Automation:** View exact `AVIF + WebP (-XX KB)` badges per attachment inside **Media -> Library** and integrate bulk encoding into deployment pipelines using WP-CLI.

### WP-CLI & REST API Reference

Inspect server codec capabilities or run headless bulk optimization from SSH or CI/CD:

`wp eosite-lio status`
`wp eosite-lio optimize`
`wp eosite-lio cleanup-orphans`

Authenticated administrators (`manage_options`) can also query `POST /wp-json/eosite-lio/v1/preview-compare`, `POST /wp-json/eosite-lio/v1/bulk-step`, `POST /wp-json/eosite-lio/v1/convert-single`, `POST /wp-json/eosite-lio/v1/toggle-cron`, `POST /wp-json/eosite-lio/v1/revert-all`, `POST /wp-json/eosite-lio/v1/cleanup-orphans`, and `GET/POST /wp-json/eosite-lio/v1/blueprint`.

### Privacy & External Services

This plugin executes **100% locally** on your web server. It makes **zero outbound HTTP requests** and transmits **zero images, URLs, or telemetry** to any third-party cloud optimization service.

== Installation ==

1. Upload the `eosite-local-image-optimizer` folder to `/wp-content/plugins/` or install the ZIP via **Plugins -> Add New -> Upload Plugin**.
2. Activate the plugin and navigate to **Media -> ImageForge**.
3. Confirm your server's `AVIF` and `WebP` codec indicators are active under **Server Codecs**.
4. Pick a preset (**Ultra Slim 72/58**, **Balanced 82/68**, or **Studio Crisp 90/78**) or tune your quality sliders under **Compression & Delivery**, then save.
5. Click **Run Bulk Library Optimization** (or enable **Background WP-Cron Queue**) and test any attachment in the **Before / After Compression Inspector**.

== Frequently Asked Questions ==

= Does this plugin require a paid API key or monthly image quota? =
No. All AVIF and WebP conversions execute locally using your hosting server's PHP `Imagick` or `GD` extension. You can optimize unlimited full-size images and thumbnails completely free.

= Does ImageForge delete or overwrite my original JPEG and PNG files? =
Never. Original uploads stay untouched as fallback files. When you delete an attachment in WordPress—or click **Restore Original**—ImageForge automatically cleans up all generated `.avif` and `.webp` sibling files across the full image and every thumbnail size.

= What happens if a converted WebP or AVIF file is larger than the original? =
ImageForge compares the encoded file size against the original immediately after conversion and automatically removes any `.avif` or `.webp` sibling that is equal to or larger than the source file.

= Can I compare Original vs. WebP vs. AVIF byte savings for a specific image? =
Yes. In **Media -> ImageForge -> Bulk Studio & Live Stream**, enter any attachment ID (or leave blank for your latest upload) in the **Before / After Compression Inspector** and click **Compare Formats** to see exact KB sizes and percentage reduction.

= Can I serve AVIF and WebP without wrapping images in `<picture>` HTML tags? =
Yes. Disable **Native `<picture>` Content Delivery** under **Compression & Delivery**, then copy the ready-to-paste Apache `.htaccess` or Nginx configuration under **Server Rewrite Rules** to serve `.avif` and `.webp` transparently using HTTP `Accept` headers with `Vary: Accept`.

= How does ImageForge improve Largest Contentful Paint (LCP)? =
When **LCP Hero `fetchpriority="high"`** is active, ImageForge removes `loading="lazy"` and adds `fetchpriority="high"` on the first content image while serving compact AVIF/WebP payloads so browsers prioritize hero discovery immediately.

= Does it work with CDNs and page caching plugins? =
Yes. `<picture>` markup works out of the box with every CDN and page cache without needing cache-key variations. If you use Apache/Nginx `Accept` header rewrites instead, ensure your CDN respects `Vary: Accept`.

= What if my hosting server supports WebP but not AVIF yet? =
ImageForge automatically detects your server's active `Imagick` and `GD` codecs. If AVIF encoding is unavailable on your PHP build, ImageForge seamlessly builds WebP variants and omits empty AVIF sources without throwing errors.

== Screenshots ==

1. EOSITE ImageForge Studio dashboard with readiness checklist, coverage ring gauge, bandwidth reclaimed KPIs, and live bulk optimization stream.
2. Compression & Delivery tab with quality presets, interactive WebP/AVIF sliders, live estimated byte-savings preview, and LCP priority controls.
3. Server Rewrite Rules tab with copy-ready Apache `.htaccess` and Nginx `Vary: Accept` configurations.
4. Maintenance & Diagnostics tab showing server codec detection, WP-CLI commands, and 1-click variant cleanup.

== Changelog ==

= 3.0.0 =
* Added **Media Library Attachment Modal Savings Card** (`attachment_fields_to_edit`) displaying live Original vs. WebP vs. AVIF KB and net `%` savings directly inside the WordPress Media Grid modal.
* Added **Pause / Resume Bulk Optimization Controls** (`POST /eosite-lio/v1/bulk-pause`) honored by both the live Studio batch stream and the background WP-Cron worker.
* Added **Inline CSS `background-image: url(...)` Next-Gen Rewriting** (`rewrite_css_bg`) automatically upgrading inline upload backgrounds to local `.webp`/`.avif` files when present on disk.

= 2.6.0 =
* Added **Responsive `<source srcset>` & `sizes` Rewriting** in `<picture>` delivery so every matching `-WxH` `.avif`/`.webp` thumbnail on disk preserves width/density descriptors (`300w`, `768w`, `2x`) and `sizes` attributes.
* Added **Pre-Conversion Max-Dimension Downscale** (`max_width` `0` or `800–4096` px) using Imagick Lanczos or GD `imagescale` to cap oversized `.avif`/`.webp` variants without altering original uploads.
* Added **Orphan Variant Cleanup** (`POST /eosite-lio/v1/cleanup-orphans` & `wp eosite-lio cleanup-orphans`) via `wp_delete_file()` and **Settings Blueprint JSON Export/Import** (`GET/POST /eosite-lio/v1/blueprint`).

= 2.5.0 =
* Added **Before / After Compression Inspector** panel in ImageForge Studio powered by the new `POST /eosite-lio/v1/preview-compare` REST endpoint displaying exact Original vs. WebP vs. AVIF KB and net percentage savings.
* Expanded plugin documentation, WP-CLI usage examples, and SEO metadata across the Studio and readme.
* Verified full WordPress 7.1 and PHP 8.3 compatibility with zero Plugin Check errors or warnings.

= 2.4.0 =
* Re-architected as modular **EOSITE ImageForge** (`eosite-local-image-optimizer`) with unified `eosite_lio_` prefixing, REST API endpoints, and WP-CLI commands (`wp eosite-lio status` / `optimize`).
* Added background WP-Cron batch optimization queue (`eosite_lio_cron_batch`), 1-click Restore Original per-image and bulk variant cleanup, and Apache/Nginx rewrite rule generator.
* Fixed settings persistence for `lcp_priority` and cleaned up `.avif`/`.webp` variants across all registered thumbnail sizes on attachment deletion.
* Upgraded UI to Studio v2 with interactive quality-savings preview sliders, readiness checklist, and accessible ARIA tabs.

= 2.3.1 =
* Hardened attachment path validation and AJAX capability checks.

= 2.3.0 =
* Added real-time bulk optimization stream, Media Library savings column, and `<picture>` LCP `fetchpriority="high"` hints.

== Upgrade Notice ==

= 3.0.0 =
Major v3.0 release adding Media Library modal savings cards, Pause/Resume bulk progress controls, and inline CSS background-image WebP/AVIF rewriting.

= 2.6.0 =
Adds responsive <source srcset> rewriting, pre-conversion max-width downscaling, orphan AVIF/WebP cleanup, and JSON blueprint export/import.

= 2.5.0 =
Adds the Before / After Compression Inspector (`POST /eosite-lio/v1/preview-compare`) for side-by-side Original vs. WebP vs. AVIF byte savings verification and full WordPress 7.1 compatibility.
