=== ImageForge - Local AVIF & WebP Optimizer ===
Contributors: abdullahalshoyeb
Tags: image optimization, webp, avif, core web vitals, performance
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Unlimited zero-API local AVIF & WebP image converter using PHP GD/Imagick codecs, AJAX bulk Media optimizer, <picture> delivery & WP-CLI.

== Description ==

**ImageForge** eliminates monthly compression credits, external SaaS API queues, and image size caps by generating next-gen **AVIF** and **WebP** derivatives locally on your PHP 8.1+ server using native `Imagick` and `GD` encoders.

= Key Features =

* **Unlimited Local Conversions (Zero API Quotas):** Encode JPEG and PNG uploads + generated WordPress thumbnails into `.avif` and `.webp` locally using server `Imagick` or `GD` (`imageavif` / `imagewebp`).
* **Automatic Size-Regression Guard:** Compares encoded bytes against the original file and deletes any `.avif`/`.webp` output that ends up larger than the source image.
* **Semantic `<picture>` Delivery:** Optionally wraps local `<img>` tags in `the_content` with native `<picture><source type="image/avif"><source type="image/webp">...</picture>` fallback markup.
* **Chunked AJAX Bulk Optimizer + WP-CLI:** Bulk-convert existing JPEG/PNG attachments under **Media -> ImageForge** or over SSH with `wp eosite-images`.
* **Automatic Cleanup:** Deletes generated `.avif` and `.webp` sibling files cleanly whenever a Media Library attachment is permanently removed.

== Installation ==

1. Upload `imageforge` to `/wp-content/plugins/` or install `imageforge.zip` via **Plugins -> Add New**.
2. Visit **Media -> ImageForge** to verify server `Imagick` / `GD` WebP & AVIF codec status and start bulk conversion.

== Frequently Asked Questions ==

= Does ImageForge require an API key or paid account? =
No. All conversions run 100% locally on your origin PHP runtime with unlimited monthly volume.

= What happens if my PHP build supports WebP but not AVIF? =
ImageForge probes `Imagick::queryFormats()`, `imagewebp()`, and `imageavif()` automatically and generates every supported format safely without throwing errors.

= Does it bloat wp_options with per-image serialized metadata? =
No. Upload stats stay in a single small non-autoloaded option, and per-attachment tracking uses standard lightweight post meta deleted cleanly on uninstall.

== Changelog ==

= 1.0.1 =
* Standalone WordPress.org naming (`ImageForge`), Plugin Check hygiene, and clean `readme.txt` updates.

= 1.0.0 =
* Initial release with local GD/Imagick conversion, size-regression guard, `<picture>` rewrite filter, AJAX bulk optimizer, and `wp eosite-images`.
