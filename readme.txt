=== ImageForge ===
Contributors: abdullahalshoyeb
Tags: webp, avif, image optimization, compression, pagespeed
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Unlimited zero-quota local AVIF & WebP optimizer with EXIF stripping, real-time bulk progress stream, Media Library badges & <picture> tags.

== Description ==

**ImageForge** converts JPEG/PNG uploads and thumbnails into next-generation **AVIF** and **WebP** locally on your own server using native Imagick or PHP GD — unlimited images, zero API keys, zero credit quotas.

= Key Features =

* **Visual Library Optimizer Studio:** Displays library optimization percentage ring, reclaimed bandwidth MB, server codec matrix (`AVIF`, `WebP`, `EXIF Strip`), and a real-time batch conversion stream.
* **EXIF Stripping & Size Safety:** Automatically strips bloated metadata via Imagick and deletes next-gen variants if they ever exceed original size.
* **Media Library Status Badges:** Shows live `AVIF + WebP (-XX KB)` savings column directly inside Media -> Library.
* **Native `<picture>` Delivery:** Wraps local `<img>` tags in `<picture>` with `<source type="image/avif">` and `WebP` fallbacks plus configurable skip classes.

== Installation ==

1. Upload `imageforge.zip` via **Plugins -> Add New -> Upload Plugin** and activate.
2. Open **Media -> ImageForge** to run bulk optimization or configure compression presets.

== Changelog ==

= 2.0.0 =
* Visual Studio dashboard with SVG library coverage ring, live batch conversion progress stream, 1-click quality presets, and Media Library savings column.
* Fixed text-domain alignment and WordPress 7.1 compatibility.
