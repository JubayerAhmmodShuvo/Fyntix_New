# Fyntix on WordPress

The WordPress build renders the **original Fyntix site 1:1**. It uses the same rendered markup, the same
stylesheets, the same images and videos, and the same client code (Three.js particles, GSAP motion,
carousels, cookie consent, navigation) as the React/Vite site in this repo.

## Install

1. Upload and activate **`release/fyntix-blocks.zip`** (Plugins → Add New → Upload). It is about 16 MB
   because it bundles the original images and short videos from `public/`. If your host's upload
   limit is lower, upload the unzipped `fyntix-blocks` folder over SFTP instead.
2. Upload and activate **`release/fyntix-theme.zip`** (Appearance → Themes → Add New → Upload).
3. When the plugin is activated it creates the **Home** page with every section in the original order,
   creates the **Blog** page, and sets Settings → Reading (static front page plus posts page).
   Then set Settings → Permalinks to "Post name".

## How it works

| Piece | What it does |
|---|---|
| `fyntix-blocks/blocks/<section>/template.html` | The original section markup, taken from `public/page-data/home.json` (the exact HTML the React app renders) |
| `fields.json` + block attributes | Every text and image in a section is a block attribute you can edit in the block sidebar. Edited values replace the original strings on the server, so all text stays in the HTML for SEO |
| `fyntix/app` block | Reproduces the DOM shell from `src/main.tsx`: `#root`, `#canvas-wrapper`, `.replica-shell > main#main-content`, the navigation and the overlays |
| `assets/app/fyntix-app.js` / `.css` | Built from `wordpress/frontend/wp-main.tsx`, which calls the original `connectMotion`, `connectContent`, `Navigation`, `CookieConsent` and `VideoDialog`. Three.js is a single shared chunk (`fyntix-three.js`) |
| Navigation | Server-rendered from the React component at build time, then hydrated |
| Blog | `fyntix/blog-index` and `fyntix/blog-article` output the original `/feed` and article markup (`blogs.css`) with WordPress posts |
| SEO | Server-side title, description, Open Graph, Twitter and JSON-LD (the same fields as `src/seo.ts`). Turned off automatically when Yoast, Rank Math, SEOPress or AIOSEO is active |

## Rebuild after changing the original site

```bash
npm ci                     # repo root
cd wordpress && ./build-zips.sh
```

`frontend/build.mjs` rebuilds the bundle, regenerates the section blocks from `public/page-data/home.json`,
copies only the referenced `public/` assets, and `frontend/zip.py` writes both zips to `release/`.
Re-running auto-setup is not needed; existing pages keep their block attributes.

## Notes

* Links inside sections (`/work`, `/services`, `/contact`, …) point at pages that exist on the React site.
  Create WordPress pages with those slugs, or edit the links.
* The testimonial videos load from Vimeo after cookie consent, the same as on the original site.
