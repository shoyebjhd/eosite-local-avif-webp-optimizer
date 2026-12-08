# EOSITE ImageForge – Local AVIF & WebP Optimizer

![WordPress 6.2–7.1](https://img.shields.io/badge/WordPress-6.2%E2%80%937.1-21759b?style=flat-square)
![PHP 7.4–8.3](https://img.shields.io/badge/PHP-7.4%E2%80%938.3-777bb4?style=flat-square)
![License GPLv2+](https://img.shields.io/badge/License-GPLv2%2B-10b981?style=flat-square)
![Release v2.6.0](https://img.shields.io/badge/Release-v2.6.0-6366f1?style=flat-square)

Unlimited local AVIF & WebP optimizer with responsive srcset rewriting, max-width downscale, orphan cleaner, Before/After inspector & blueprint JSON.

- **Direct WordPress Install ZIP (v2.6.0):** [eosite-local-image-optimizer.zip](https://github.com/shoyebjhd/eosite-local-avif-webp-optimizer/releases/latest/download/eosite-local-image-optimizer.zip)
- **Try Live in Browser (WordPress Playground):** [Launch Interactive Demo](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/shoyebjhd/eosite-local-avif-webp-optimizer/main/.wordpress-org/blueprints/blueprint.json)
- **EOSITE Open-Source Hub & Companion Tools:** [https://eosite.com/open-source/#eosite-local-image-optimizer](https://eosite.com/open-source/#eosite-local-image-optimizer)
- **Plugin Slug / Text Domain:** `eosite-local-image-optimizer`
- **Author:** [Abdullah Al Shoyeb](https://eosite.com/about/) (`@abdullahalshoyeb` / `@shoyebjhd`)

## Highlights in v2.6.0

- New in v2.6.0: **Full Responsive `srcset` + `sizes` `<picture>` Rewriting** across all generated `-WxH` sub-size AVIF/WebP variants
- New in v2.6.0: **Configurable Max-Width Downscaling**, **Orphan `.avif`/`.webp` Variant Cleaner** (`wp eosite-lio cleanup-orphans`), and **JSON Blueprint Export/Import**
- Unlimited local Imagick/GD AVIF & WebP encoding with EXIF `autoOrient()`, background WP-Cron queuing, and Before/After Compression Inspector
- WordPress 7.1 + PHP 8.3 verified: 0 PCP errors, 0 warnings

## Quick Installation

1. Download the ready-to-install ZIP from the [Latest Release](https://github.com/shoyebjhd/eosite-local-avif-webp-optimizer/releases/latest/download/eosite-local-image-optimizer.zip).
2. In your WordPress Admin, open **Plugins -> Add New -> Upload Plugin**.
3. Upload `eosite-local-image-optimizer.zip`, click **Install Now**, and activate.

For full documentation, FAQs, WP-CLI commands, and External Services disclosures, see [`readme.txt`](./readme.txt).

## License

Licensed under the [GNU General Public License v2 or later](https://www.gnu.org/licenses/gpl-2.0.html).
