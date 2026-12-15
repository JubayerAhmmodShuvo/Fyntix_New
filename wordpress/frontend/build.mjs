// Builds the Fyntix WordPress plugin assets + blocks from the original site source.
//   node wordpress/frontend/build.mjs
import { build } from 'vite';
import fs from 'fs';
import path from 'path';
import { pathToFileURL } from 'url';

const here = path.dirname(new URL(import.meta.url).pathname);
const repo = path.resolve(here, '../..');
const plugin = path.resolve(here, '../fyntix-blocks');
const pub = path.join(repo, 'public');
// Heavy media (images, videos) is not shipped in the plugin: it is imported into the
// Media Library on setup (includes/media.php) and served from the original host until then.
const MEDIA_DIRS = ['content-media', '_nuxt', 'images'];
const ASSET_DIRS = ['content-media', 'assets', 'service-assets', '_nuxt', 'brand-assets', 'fonts', 'images', 'media', 'videos', 'particle-data'].filter((d) => fs.existsSync(path.join(pub, d)));

// ---------- 1. client bundle ----------
await build({ configFile: path.join(here, 'vite.config.mjs'), logLevel: 'warn' });
const appDir = path.join(plugin, 'assets/app');
const used = new Set();
const dirAlt = ASSET_DIRS.map((d) => d.replace(/[-_]/g, (c) => '\\' + c)).join('|');
for (const f of fs.readdirSync(appDir)) {
  const file = path.join(appDir, f);
  let s = fs.readFileSync(file, 'utf8');
  if (f.endsWith('.css')) {
    s = s.replace(new RegExp(`url\\((["']?)/(${dirAlt})/([^)"']+)\\1\\)`, 'g'), (m, q, d, rest) => { used.add(`/${d}/${rest}`); return `url(${q}../../public/${d}/${rest}${q})`; });
  } else if (f.endsWith('.js')) {
    // string literals pointing at /public assets -> runtime prefix
    const base = (d) => MEDIA_DIRS.includes(d) ? 'window.__FYNTIX_MEDIA__' : 'window.__FYNTIX_PUBLIC__';
    s = s.replace(new RegExp(`(["'])/(${dirAlt})/([^"'\\s]*)`, 'g'), (m, q, d, rest) => { used.add(`/${d}/${rest}`); return `(${base(d)}||"")+${q}/${d}/${rest}`; });
    // template literals: url(/content-media/...${x}...)
    s = s.replace(new RegExp(`(url\\(|\`)/(${dirAlt})/`, 'g'), (m, pre, d) => `${pre}\${${base(d)}||""}/${d}/`);
  }
  fs.writeFileSync(file, s);
}

// ---------- 2. SSR navigation ----------
const ssrOut = path.join(here, '.ssr');
await build({ configFile: false, root: here, logLevel: 'warn', plugins: [(await import('@vitejs/plugin-react')).default()],
  build: { ssr: path.join(here, 'ssr-nav.tsx'), outDir: ssrOut, emptyOutDir: true, rollupOptions: { output: { format: 'es', entryFileNames: 'ssr-nav.mjs' } } } });
const ssr = await import(pathToFileURL(path.join(ssrOut, 'ssr-nav.mjs')).href + '?t=' + Date.now());
const chrome = path.join(plugin, 'chrome');
fs.mkdirSync(chrome, { recursive: true });
const strip = (h) => h.replace(/^<link[^>]*>/, '').replace(/<img src="([^"]*)"([^>]*?)\/?>/g, '<img$2 src="$1"/>');
fs.writeFileSync(path.join(chrome, 'nav-home-intro.html'), strip(ssr.render('/', true)));
fs.writeFileSync(path.join(chrome, 'nav-home.html'), strip(ssr.render('/', false)));
fs.writeFileSync(path.join(chrome, 'nav-feed.html'), strip(ssr.render('/feed', false)));
fs.writeFileSync(path.join(chrome, 'defs.html'), ssr.defs());
// navigation for every original route (active link differs per path), deduplicated
const allRoutes = JSON.parse(fs.readFileSync(path.join(repo, 'src/data/routes.json'), 'utf8'));
const navDir = path.join(chrome, 'nav'); fs.rmSync(navDir, { recursive: true, force: true }); fs.mkdirSync(navDir);
const navFor = {}, bgFor = {};
const crypto = await import('crypto');
for (const p of [...Object.keys(allRoutes), '/feed/__post', '/__none']) {
  const html = strip(ssr.render(p, false)); const h = crypto.createHash('md5').update(html).digest('hex').slice(0, 10);
  fs.writeFileSync(path.join(navDir, h + '.html'), html); navFor[p] = h; bgFor[p] = ssr.backgroundFor(p);
}
fs.rmSync(ssrOut, { recursive: true, force: true });
used.add('/brand-assets/logos/wordmark/fyntix-navbar.png');
// head icons, manifest icons and the social preview image (index.html / site.webmanifest / seo.ts)
for (const f of ['fyntix-y-transparent-16.png', 'fyntix-y-transparent-32.png', 'fyntix-y-transparent-180.png', 'fyntix-y-transparent-192.png', 'fyntix-y-transparent-512.png', 'fyntix-social.png']) used.add('/brand-assets/' + f);

// ---------- 3. blocks from the original page data ----------
const decode = (s) => s.replace(/&(#x[0-9a-f]+|#\d+|amp|lt|gt|quot|apos|nbsp|#39);/gi, (m, e) => {
  const k = e.toLowerCase();
  if (k[0] === '#') return String.fromCodePoint(k[1] === 'x' ? parseInt(k.slice(2), 16) : parseInt(k.slice(1), 10));
  return { amp: '&', lt: '<', gt: '>', quot: '"', apos: "'", nbsp: '\u00a0' }[k];
});
const slug = (s) => s.toLowerCase().normalize('NFKD').replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '').split('_').slice(0, 6).join('_').slice(0, 40) || 'text';
function collectAssets(html) {
  for (const m of html.matchAll(/(?:src|poster|href|data-[a-z-]+)="(\/[^"]+)"/g)) used.add(m[1].split(/[?#]/)[0]);
  for (const m of html.matchAll(/srcset="([^"]+)"/g)) for (const p of m[1].split(',')) used.add(p.trim().split(/\s+/)[0]);
  for (const m of html.matchAll(/url\((?:&quot;|["'])?(\/[^)"&']+)/g)) used.add(m[1]);
}
function sectionHtml(sec) {
  const attrs = Object.entries(sec.attributes).sort(([a], [b]) => (a === 'class' || a === 'style') - (b === 'class' || b === 'style')).map(([k, v]) => v === '' ? ` ${k}=""` : ` ${k}="${v.replace(/&/g, '&amp;').replace(/"/g, '&quot;')}"`).join('');
  return `<${sec.tag}${attrs}>${sec.html}</${sec.tag}>`;
}
function fieldsOf(html) {
  const noSvg = html.replace(/<svg[\s\S]*?<\/svg>/g, '');
  const texts = {}; const seen = new Map();
  for (const m of noSvg.matchAll(/>([^<]+)</g)) {
    const t = decode(m[1]).replace(/\s+/g, ' ').trim();
    if (!/[\p{L}\p{N}]/u.test(t) || seen.has(t)) continue;
    let key = 't_' + slug(t), n = 2; while (texts[key] !== undefined) key = `t_${slug(t)}_${n++}`;
    texts[key] = t; seen.set(t, key);
  }
  const images = {};
  for (const m of html.matchAll(/<img\b[^>]*?\ssrc="([^"]+)"/g)) {
    const src = m[1]; if (Object.values(images).includes(src)) continue;
    let key = 'img_' + slug(path.basename(src).replace(/\.[a-z0-9]+$/i, '')), n = 2; while (images[key]) key = `img_${slug(path.basename(src))}_${n++}`;
    images[key] = src;
  }
  const links = {};
  for (const m of html.matchAll(/<a\b[^>]*?\shref="([^"]+)"/g)) {
    const href = m[1]; if (Object.values(links).includes(href)) continue;
    let key = 'a_' + slug(href.replace(/^https?:\/\//, '')) , n = 2; if (key === 'a_') key = 'a_link'; const k0 = key; while (links[key]) key = `${k0}_${n++}`;
    links[key] = href;
  }
  return { texts, images, links };
}
const blocks = {
  home: [
    ['hero', 'Hero', 0], ['logo-strip', 'Client logos', 1], ['growth-stats', 'Growth stats', 2], ['platform-results', 'Platform results', 3],
    ['our-work', 'Our work', 4], ['services', 'Services', 5], ['timeline', '90-day process', 6], ['report', 'Weekly report', 7],
    ['testimonials', 'Stories (testimonials)', 8], ['company', 'Our company', 9], ['site-footer', 'Site footer', 10],
  ],
};
const home = JSON.parse(fs.readFileSync(path.join(pub, 'page-data/home.json'), 'utf8'));
const blocksDir = path.join(plugin, 'blocks');
fs.rmSync(blocksDir, { recursive: true, force: true });
fs.mkdirSync(blocksDir, { recursive: true });
const manifest = [];
for (const [name, title, index] of blocks.home) {
  const sec = home.sections[index];
  const html = sectionHtml(sec);
  collectAssets(html);
  const { texts, images, links } = fieldsOf(html);
  const dir = path.join(blocksDir, name); fs.mkdirSync(dir);
  fs.writeFileSync(path.join(dir, 'template.html'), html);
  fs.writeFileSync(path.join(dir, 'fields.json'), JSON.stringify({ texts, images, links }, null, 1));
  const attributes = {};
  for (const [k, v] of Object.entries(texts)) attributes[k] = { type: 'string', default: v };
  for (const [k, v] of Object.entries(images)) attributes[k] = { type: 'string', default: v };
  for (const [k, v] of Object.entries(links)) attributes[k] = { type: 'string', default: v };
  fs.writeFileSync(path.join(dir, 'block.json'), JSON.stringify({
    $schema: 'https://schemas.wp.org/trunk/block.json', apiVersion: 3, name: `fyntix/${name}`, title: `Fyntix: ${title}`,
    category: 'fyntix', icon: 'layout', description: `Original Fyntix "${title}" section, server-rendered with editable copy.`, textdomain: 'fyntix-blocks',
    attributes, supports: { html: false, className: false, customClassName: false, reusable: false },
    editorScript: 'fyntix-blocks-editor', render: 'file:./render.php',
  }, null, 1));
  fs.writeFileSync(path.join(dir, 'render.php'), `<?php\n/** Server render: original markup with block attribute substitutions. */\nif ( ! defined( 'ABSPATH' ) ) { exit; }\necho fyntix_render_section( __DIR__, $attributes ); // phpcs:ignore\n`);
  manifest.push({ name, title, texts: Object.keys(texts).length, images: Object.keys(images).length });
}
// every original route: section templates + fields (rendered by the generic fyntix/section block)
{
  const pagesDir = path.join(plugin, 'pages');
  fs.rmSync(pagesDir, { recursive: true, force: true }); fs.mkdirSync(pagesDir);
  const out = {};
  const label = (sec, html) => {
    if (/id="footer"/.test(html.slice(0, 400)) || /<footer\b/.test(html.slice(0, 600))) return 'Footer';
    const h = html.match(/<h([1-3])\b[^>]*>([\s\S]*?)<\/h\1>/);
    const t = h ? decode(h[2].replace(/<[^>]+>/g, ' ')).replace(/\s+/g, ' ').trim() : '';
    return (t || sec.attributes.id || 'Section').slice(0, 60);
  };
  for (const [p, meta] of Object.entries(allRoutes)) {
    const key = path.basename(meta.file, '.json');
    const data = JSON.parse(fs.readFileSync(path.join(pub, meta.file), 'utf8'));
    const dir = path.join(pagesDir, key); fs.mkdirSync(dir);
    const labels = [];
    data.sections.forEach((sec, i) => {
      const html = sectionHtml(sec); collectAssets(html);
      fs.writeFileSync(path.join(dir, `${i}.html`), html);
      fs.writeFileSync(path.join(dir, `${i}.json`), JSON.stringify(fieldsOf(html)));
      labels.push(label(sec, html));
    });
    out[p] = { key, title: meta.title, description: meta.description, archived: !!meta.archived, modified: meta.modified || '', classes: data.classes, sections: labels, nav: navFor[p], bg: bgFor[p] };
  }
  fs.writeFileSync(path.join(pagesDir, 'routes.json'), JSON.stringify({ routes: out, nav: { post: navFor['/feed/__post'], none: navFor['/__none'] }, bg: { post: bgFor['/feed/__post'], none: bgFor['/__none'] } }));
  // blog index cards / archive rows from the original /feed page (exact markup per post)
  const feed = JSON.parse(fs.readFileSync(path.join(pub, 'page-data/feed.json'), 'utf8')).sections[0].html;
  const posts = {}; let order = 0;
  for (const m of feed.matchAll(/<a class="blog-card" href="([^"]+)">[\s\S]*?<\/a>/g)) {
    const topic = decode((m[0].match(/blog-cover-topic">([^<]*)/) || [])[1] || '');
    const time = (m[0].match(/blog-card-meta">[^<]*?(\d+) min read/) || [])[1];
    posts[m[1]] = { card: m[0], featured: true, order: ++order, topic, minutes: +time };
  }
  for (const m of feed.matchAll(/<li><a href="([^"]+)">[\s\S]*?<\/a><\/li>/g)) {
    const topic = decode((m[0].match(/blog-archive-category">([^<]*)/) || [])[1] || '');
    const time = (m[0].match(/blog-archive-time">(\d+)/) || [])[1];
    posts[m[1]] = { item: m[0], featured: false, order: ++order, topic, minutes: +time };
  }
  fs.writeFileSync(path.join(pagesDir, 'blog.json'), JSON.stringify(posts));
}
// blog covers from the original feed page (per topic SVG + word)
{
  const feed = JSON.parse(fs.readFileSync(path.join(pub, 'page-data/feed.json'), 'utf8')).sections[0].html;
  const covers = {};
  for (const m of feed.matchAll(/<div class="blog-cover (blog-cover--[a-z-]+)" aria-hidden="true"><span class="blog-cover-topic">([^<]*)<\/span>(<svg[\s\S]*?<\/svg>)<span class="blog-cover-word">([^<]*)<\/span>/g)) covers[m[1]] ??= { topic: decode(m[2]), svg: m[3], word: decode(m[4]) };
  const header = feed.match(/<header class="blog-index-header">[\s\S]*?<\/header>/)[0];
  fs.writeFileSync(path.join(chrome, 'blog-covers.json'), JSON.stringify(covers, null, 1));
  fs.writeFileSync(path.join(chrome, 'blog-header.html'), header);
}
// SEO metadata (same values as src/seo.ts uses)
{
  const routes = JSON.parse(fs.readFileSync(path.join(repo, 'src/data/routes.json'), 'utf8'));
  const site = JSON.parse(fs.readFileSync(path.join(repo, 'src/data/site.json'), 'utf8'));
  fs.writeFileSync(path.join(chrome, 'seo.json'), JSON.stringify({ home: routes['/'], feed: routes['/feed'], site }, null, 1));
}
// site.webmanifest and robots.txt from the original public/ folder (served by includes/parity.php)
fs.copyFileSync(path.join(pub, 'site.webmanifest'), path.join(chrome, 'site.webmanifest'));
fs.copyFileSync(path.join(pub, 'robots.txt'), path.join(chrome, 'robots.txt'));
fs.copyFileSync(path.join(pub, 'llms.txt'), path.join(chrome, 'llms.txt'));
fs.copyFileSync(path.join(pub, 'llms-full.txt'), path.join(chrome, 'llms-full.txt'));
// keep the 3.1.2 privacy wording (no 'ChatGPT Sites website') in the bundled llms files
for (const f of ['llms.txt', 'llms-full.txt']) { const q = path.join(chrome, f); fs.writeFileSync(q, fs.readFileSync(q, 'utf8').replaceAll('delivers this ChatGPT Sites website', 'delivers this website')); }
// main classes for the shell
fs.writeFileSync(path.join(chrome, 'page-classes.json'), JSON.stringify({ home: home.classes, feed: JSON.parse(fs.readFileSync(path.join(pub, 'page-data/feed.json'), 'utf8')).classes }));
// home posters / logos used by motion.ts at runtime
for (const f of fs.readdirSync(path.join(pub, 'content-media/pages/home'))) used.add('/content-media/pages/home/' + f);

// particle models fetched at runtime
for (const f of fs.readdirSync(path.join(pub, 'particle-data'))) used.add('/particle-data/' + f);
// ---------- 4. copy public assets that are actually referenced ----------
const dest = path.join(plugin, 'public');
fs.rmSync(dest, { recursive: true, force: true });
let bytes = 0, missing = [], media = [], mediaBytes = 0;
for (const u of [...used].sort()) {
  const rel = decodeURIComponent(u.split(/[?#]/)[0]);
  if (!ASSET_DIRS.some((d) => rel.startsWith(`/${d}/`))) continue;
  const src = path.join(pub, rel);
  if (!fs.existsSync(src) || !fs.statSync(src).isFile()) { missing.push(rel); continue; }
  if (MEDIA_DIRS.some((d) => rel.startsWith(`/${d}/`))) { media.push([rel, fs.statSync(src).size]); mediaBytes += fs.statSync(src).size; continue; }
  const to = path.join(dest, rel); fs.mkdirSync(path.dirname(to), { recursive: true }); fs.copyFileSync(src, to); bytes += fs.statSync(src).size;
}
// all fonts (CSS may reference via @font-face only)
for (const f of fs.readdirSync(path.join(pub, 'fonts'))) { const to = path.join(dest, 'fonts', f); if (!fs.existsSync(to)) { fs.mkdirSync(path.dirname(to), { recursive: true }); fs.copyFileSync(path.join(pub, 'fonts', f), to); bytes += fs.statSync(to).size; } }
fs.writeFileSync(path.join(plugin, 'public/asset-dirs.json'), JSON.stringify(ASSET_DIRS));
fs.writeFileSync(path.join(plugin, 'public/media-dirs.json'), JSON.stringify(MEDIA_DIRS));
fs.writeFileSync(path.join(plugin, 'public/media.json'), JSON.stringify(media));
console.log(JSON.stringify({ blocks: manifest, assetBytes: bytes, mediaFiles: media.length, mediaBytes, missing }, null, 1));
