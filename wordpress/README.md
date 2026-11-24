# Fyntix on WordPress

The WordPress build renders the **original Fyntix site 1:1**. It uses the same rendered markup, the same
stylesheets, the same images and videos, and the same client code (Three.js particles, GSAP motion,
carousels, cookie consent, navigation) as the React/Vite site in this repo.

## Install

1. Upload and activate **`release/fyntix-blocks.zip`** (Plugins → Add New → Upload). It is about 4.3 MB.
2. Upload and activate **`release/fyntix-theme.zip`** (Appearance → Themes → Add New → Upload).
3. On the first request after activation the plugin builds the whole site:
   - **Home** (front page) with every original home section, in order, plus its footer.
   - **Every other original route** (91 in total, from `src/data/routes.json`) with the same URLs:
     `/work/`, the 7 case studies (`/work/<client>/<slug>/`), `/services/` and its 5 detail pages,
     `/about/`, `/careers/`, `/contact/`, `/privacy-policy/`, `/terms/`, `/cookie-policy/`,
     `/data-protection/`, and the archived pages (`/agent-mesh/`, `/brand/`, `/compare/…`, `/industries/…`,
     `/webinars/…` – these are `noindex` like the original).
   - **Blog at `/feed/`**: the 59 original articles are imported as Posts at `/feed/<slug>/`.
     New posts you write appear first on `/feed/` in the original card/list design.
   - **Permalinks** `/feed/%postname%/` (RSS moves to `/rss/`), unknown URLs return the original
     "Page not found" view. URL-only parents such as `/work/smartrent/` are placeholder pages that 404,
     as on the original. WordPress' sample post/page are removed on a fresh install.
4. **Media**: images and videos are not inside the zip. The plugin imports them (351 files, ~30 MB) into
   `wp-content/uploads/fyntix-media/` and the Media Library in the background (WP-Cron), or immediately via
   the **Import now** button in the admin notice. Until that finishes they load from
   `https://fyntixtest.vercel.app` (change with `define( 'FYNTIX_MEDIA_SOURCE', 'https://…' );`).

## Editing

- Each page is a list of blocks. Original sections are **Fyntix: Original section** blocks (home uses named
  blocks such as **Fyntix: Hero**). Select one and the sidebar shows every **text**, **image**
  (with *Replace image* from the Media Library) and **link** in it. Blocks can be added (inserter →
  "Fyntix"), moved and removed like any block; *Section → Original section to show* picks any section
  of any original page (e.g. a CTA or a footer) for a new page. Pages without a footer section get
  the default footer automatically.
- **Fyntix SEO** panel (Page/Post sidebar): SEO title and meta description per page.
- **Forms** (contact: project / join the team / everything else, webinars) post to
  `/wp-json/fyntix/v1/enquiry`. Each enquiry is saved under **Enquiries** in the admin and emailed with
  `wp_mail` to the admin email (or the `fyntix_enquiry_email` option). Install an SMTP plugin on hosts
  where PHP mail does not deliver. Uploaded CVs go to a private, non-guessable folder.
- If the plugin is deactivated the theme still shows readable pages (title, text, blog list) and an
  admin notice asks for the plugin.

## How it works

| Piece | What it does |
|---|---|
| `fyntix-blocks/pages/<route>/<n>.html` + `.json` | The original rendered markup of every section of every route (`public/page-data/*.json`) and its editable fields |
| `fyntix/section` block | Renders one of those sections, swapping edited texts, images and links on the server (all copy stays in the HTML) |
| `fyntix-blocks/blocks/<section>/` | The home page sections as named blocks |
| `fyntix/app` block | The DOM shell from `src/main.tsx`; picks the route's scene, navigation state, main classes and background |
| `assets/app/fyntix-app.js` / `.css` | Built from `wordpress/frontend/wp-main.tsx`, which calls the original `connectMotion`, `connectContent`, `Navigation`, `CookieConsent` and `VideoDialog`. Three.js is a single shared chunk |
| Navigation | Server-rendered from the React component at build time for every route, then hydrated |
| SEO | `includes/seo.php` is a port of `src/seo.ts`: title, description, robots, Open Graph, Twitter, article times, canonical and JSON-LD (Organization, WebSite, page type, BlogPosting/Article, breadcrumbs). Off when Yoast, Rank Math, SEOPress or AIOSEO is active |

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
