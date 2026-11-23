import { chromium } from '@playwright/test';
const b = await chromium.launch({ channel: 'chrome' });
const p = await (await b.newContext({ viewport: { width: 1440, height: 900 } })).newPage();
for (const [id, url] of [['view-transitions','https://caniuse.com/view-transitions'],['scroll-timeline','https://caniuse.com/mdn-css_properties_animation-timeline_scroll'],['container-queries','https://caniuse.com/css-container-queries'],['avif','https://caniuse.com/avif'],['webp','https://caniuse.com/webp'],['dialog','https://caniuse.com/dialog'],['color-scheme','https://caniuse.com/prefers-color-scheme'],['content-visibility','https://caniuse.com/css-content-visibility'],['has','https://caniuse.com/css-has']]) {
  await p.goto(url, { waitUntil: 'domcontentloaded' }); await p.waitForTimeout(3500);
  const t = await p.evaluate(() => { const g = (sel) => [...document.querySelectorAll(sel)].map((e) => e.innerText.replace(/\s+/g, ' ').trim()).filter(Boolean); return { global: document.body.innerText.match(/Global\s*[\d.]+%/)?.[0] ?? null, ios: [...document.querySelectorAll('.stats .browser-name, .support-stats')].length }; });
  const texte = await p.evaluate(() => document.body.innerText);
  const m = texte.match(/Global\s*\n?\s*[\d.]+%/) ?? texte.match(/[\d.]+%/);
  const iOS = texte.match(/iOS Safari[\s\S]{0,60}/)?.[0]?.replace(/\s+/g, ' ');
  const sf = texte.match(/\nSafari\n[\s\S]{0,80}/)?.[0]?.replace(/\s+/g, ' ');
  console.log(id, '|', m?.[0]?.replace(/\s+/g,' '), '|', iOS, '|', sf);
}
await b.close();
