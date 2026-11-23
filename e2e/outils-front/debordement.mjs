import { chromium } from '@playwright/test';
const b = await chromium.launch({ channel: 'chrome' });
const c = await b.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, deviceScaleFactor: 2 });
await c.addInitScript(() => localStorage.setItem('cookies_choice', 'compris'));
for (const url of ['/', '/produits', '/box', '/panier', '/contact', '/login']) {
  const p = await c.newPage();
  await p.goto('http://127.0.0.1:8001' + url); await p.waitForTimeout(1200);
  const r = await p.evaluate(() => {
    const W = 390; const out = [];
    for (const e of document.body.querySelectorAll('*')) {
      const s = getComputedStyle(e); if (s.display === 'none' || s.visibility === 'hidden') continue;
      const r = e.getBoundingClientRect();
      if (r.width > 0 && r.right > W + 2 && s.position !== 'fixed') out.push(`${e.tagName}#${e.id}.${(e.className || '').toString().slice(0, 35)} right=${Math.round(r.right)} pos=${s.position}`);
    }
    return { innerWidth, scrollWidth: document.documentElement.scrollWidth, suspects: out.slice(0, 8), total: out.length };
  });
  console.log(url, JSON.stringify(r));
  await p.close();
}
await b.close();
