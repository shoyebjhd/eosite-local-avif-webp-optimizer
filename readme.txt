=== ImageForge ===
Contributors: abdullahalshoyeb
Tags: webp, avif, image compression, image optimization, core web vitals
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Unlimited local AVIF & WebP image optimizer with EXIF stripping, bulk progress stream, per-image Media actions & native <picture> tags.

== Description ==

**ImageForge** automatically converts JPEG and PNG uploads (plus all generated thumbnail sizes) into next-generation **AVIF** and **WebP** files locally using Imagick or PHP GD — unlimited images, zero API keys, zero credit quotas, and zero cloud roundtrips.

### Key Features

* **Unlimited Local AVIF & WebP Generation:** Replaces paid monthly quota services with local server-side conversion, EXIF metadata stripping, and automatic rollback if a converted file is larger than original.
* **Per-Image Media Library Row Actions & Savings Column:** See exact `AVIF + WebP (-XX KB)` badges inside Media -> Library list view and forge single images in one click via **Forge AVIF/WebP**.
* **Real-Time Bulk Library Studio:** Live coverage gauge ring, bandwidth reclaimed tracker, codec detector matrix, and quality presets (`Ultra Slim`, `Balanced`, `Studio Crisp`).
* **Native `<picture>` Delivery Rewriter:** Wraps local content `<img>` tags in standards-compliant `<picture>` with `<source type="image/avif">` and `WebP` fallbacks.

== Installation ==

1. Upload `imageforge.zip` via **Plugins -> Add New -> Upload Plugin** and activate.
2. Open **Media -> ImageForge** to configure presets or convert your existing Media Library cleanly.

== Frequently Asked Questions ==

= Does ImageForge limit how many images I can optimize per month? =
No. All optimization executes locally via Imagick or PHP GD with zero API keys or usage limits.

= What happens to original JPEG and PNG files? =
Originals stay intact as universal fallback inside `<picture>` tags, and all generated `.avif`/`.webp` siblings are cleaned up automatically if you delete an attachment.

== Changelog ==

= 2.3.0 =
* Added automatic fetchpriority="high" hero LCP image optimization inside post content and lazy attribute cleanup.

= 2.2.0 =
* Added WP-Admin mobile & tablet responsiveness (`<= 782px`) for KPI gauges, presets, and batch conversion progress log.

= 2.1.0 =
* Added per-image 1-click "Forge AVIF/WebP" row action directly inside Media Library list table.

= 2.0.0 =
* Visual Studio dashboard with SVG library coverage ring, live batch conversion stream, quality presets, and Media Library savings column.
