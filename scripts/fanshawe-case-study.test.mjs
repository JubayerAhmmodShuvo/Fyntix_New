import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile, access } from 'node:fs/promises';

const readJson = async path => JSON.parse(await readFile(path, 'utf8'));
const report = await readJson('content/work/fanshawe-driving-school.json');
const route = '/work/fanshawe-driving-school/paid-media-growth';
const manifest = await readJson('src/data/routes.json');
const page = await readJson(`public${manifest[route].file}`);
const html = page.sections.map(section => section.html).join('');
const total = key => report.months.reduce((sum, month) => sum + (month[key] ?? 0), 0);
const cents = value => Math.round(value * 100);

test('case-study inputs reconcile to the supplied report and use weighted Google return', () => {
  assert.equal(report.months.length, 7);
  assert.equal(cents(total('net')), 90975445);
  assert.equal(total('orders'), 1804);
  assert.equal(cents(total('googleSpend')), 2994000);
  assert.equal(cents(total('googleValue')), 61276154);
  assert.equal(cents(total('googleConversions')), 121315);
  assert.equal((total('googleValue') / total('googleSpend')).toFixed(2), '20.47');
  assert.equal((total('googleSpend') / total('googleConversions')).toFixed(2), '24.68');
  assert.equal(report.months[0].metaSpend, null, 'Unavailable February Meta spend must remain missing');
  assert.equal(cents(total('googleSpend') + total('metaSpend')), 3885650);
  assert.equal(cents(report.months[3].net), 11672916, 'May uses the detailed reconciled net figure');
});

test('the new route is indexed and linked exactly once from the Work page', async () => {
  assert.equal(page.path, route);
  assert.ok(!manifest[route].archived);
  assert.equal((html.match(/<h1\b/g) ?? []).length, 1);
  const work = await readJson('public/page-data/work.json');
  assert.equal(work.sections[0].html.split(`href="${route}"`).length - 1, 1);
  const built = await readFile(`dist${route}/index.html`, 'utf8');
  const sitemap = await readFile('dist/sitemap.xml', 'utf8');
  assert.ok(built.includes(manifest[route].title));
  assert.ok(sitemap.includes(`${route}/</loc>`));
});

test('month tabs and sections have complete, unique accessible targets', () => {
  const ids = Array.from(html.matchAll(/\bid="([^"]+)"/g), match => match[1]);
  assert.equal(ids.length, new Set(ids).size, 'No duplicate element IDs');
  const tabs = Array.from(html.matchAll(/<button\b[^>]*role="tab"[^>]*>/g), match => match[0]);
  assert.equal(tabs.length, 7);
  assert.equal(tabs.filter(tab => tab.includes('aria-selected="true"')).length, 1);
  report.months.forEach((month, i) => {
    const tab = tabs[i];
    assert.ok(tab.includes(`aria-controls="fds-panel-${i}"`));
    assert.ok(tab.includes(`aria-label="${month.name} 2026"`));
    assert.ok(ids.includes(`fds-panel-${i}`));
    assert.ok(html.includes(`aria-labelledby="fds-tab-${i}"`));
  });
  for (const match of html.matchAll(/href="#([^"]+)"/g)) assert.ok(ids.includes(match[1]), `Missing anchor ${match[1]}`);
});

test('all source-evidence and page images exist in the deployable output', async () => {
  const images = Array.from(html.matchAll(/<img\b[^>]*src="(\/[^"?#]+)"/g), match => match[1]);
  assert.equal(images.filter(path => path.includes('/work/fanshawe-driving-school/')).length, 4);
  await Promise.all(images.map(path => access(`dist${path}`)));
  const sourceNotes = html.slice(html.indexOf('class="fds-source-note"'));
  assert.ok(sourceNotes.includes('14 September 2026'));
  assert.ok(html.includes('rather than assumed to be zero'));
  assert.ok(html.includes('These are proposed follow-up actions'));
});
