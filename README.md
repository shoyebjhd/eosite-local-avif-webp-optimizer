# EOSITE ImageForge – Local AVIF & WebP Optimizer

[![Plugin CI](https://github.com/shoyebjhd/eosite-local-avif-webp-optimizer/actions/workflows/ci.yml/badge.svg)](https://github.com/shoyebjhd/eosite-local-avif-webp-optimizer/actions/workflows/ci.yml)
![WordPress 6.2–7.2](https://img.shields.io/badge/WordPress-6.2%E2%80%937.2-21759b?style=flat-square)
![PHP 7.4–8.3](https://img.shields.io/badge/PHP-7.4%E2%80%938.3-777bb4?style=flat-square)
![License GPLv2+](https://img.shields.io/badge/License-GPLv2%2B-10b981?style=flat-square)
![Release v3.0.0](https://img.shields.io/badge/Release-v3.0.0-6366f1?style=flat-square)

Unlimited local AVIF & WebP optimizer with Media modal savings card, Pause/Resume bulk queue, CSS background-image WebP/AVIF & full srcset rewriting.

- **Direct WordPress Install ZIP (v3.0.0):** [eosite-local-image-optimizer.zip](https://github.com/shoyebjhd/eosite-local-avif-webp-optimizer/releases/latest/download/eosite-local-image-optimizer.zip)
- **Try Live in Browser (WordPress Playground):** [Launch Interactive Demo](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/shoyebjhd/eosite-local-avif-webp-optimizer/main/.wordpress-org/blueprints/blueprint.json)
- **EOSITE Open-Source Hub & Companion Tools:** [https://eosite.com/open-source/#eosite-local-image-optimizer](https://eosite.com/open-source/#eosite-local-image-optimizer)
- **Plugin Slug / Text Domain:** `eosite-local-image-optimizer`
- **Author:** [Abdullah Al Shoyeb](https://eosite.com/about/) (`@abdullahalshoyeb` / `@shoyebjhd`)

## Highlights in v3.0.0

- New in v3.0.0: **Media Library Modal Savings Card** (`attachment_fields_to_edit`), **Pause/Resume Bulk Optimization Queue** (`POST /eosite-lio/v1/bulk-pause`), and **Inline CSS `background-image: url(...)` WebP/AVIF Rewriting**
- Full responsive `<source srcset>` + `sizes` `<picture>` rewriting, max-width downscaling, orphan variant cleaner, Before/After Inspector, and JSON blueprints
- GitHub Actions PHP 7.4–8.3 CI + CORS-safe WordPress Playground live demo blueprint
- WordPress 7.2 + PHP 8.3 verified: 0 PCP errors, 0 warnings

## Quick Installation

1. Download the ready-to-install ZIP from the [Latest Release](https://github.com/shoyebjhd/eosite-local-avif-webp-optimizer/releases/latest/download/eosite-local-image-optimizer.zip).
2. In your WordPress Admin, open **Plugins -> Add New -> Upload Plugin**.
3. Upload `eosite-local-image-optimizer.zip`, click **Install Now**, and activate.

For full documentation, FAQs, WP-CLI commands, and External Services disclosures, see [`readme.txt`](./readme.txt).

## License

Licensed under the [GNU General Public License v2 or later](https://www.gnu.org/licenses/gpl-2.0.html).
