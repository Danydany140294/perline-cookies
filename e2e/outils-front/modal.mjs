import { chromium } from '@playwright/test';
const b = await chromium.launch({ channel: 'chrome' });
const c = await b.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, deviceScaleFactor: 2 });
await c.addInitScript(() => localStorage.setItem('cookies_choice', 'compris'));
const p = await c.newPage();
await p.goto('http://127.0.0.1:8001/box'); await p.waitForTimeout(800);
await p.evaluate(() => openModalBoxPerso()); await p.waitForTimeout(2500);
await p.waitForTimeout(800);
const r = await p.evaluate(() => {
  const m = document.getElementById('modalBoxPerso');
  const out = [];
  for (const e of m.querySelectorAll('*')) { const r = e.getBoundingClientRect(); if (r.right > innerWidth + 1 && r.width > 0) out.push(`${e.tagName}.${(e.className||'').toString().slice(0,40)} left=${Math.round(r.left)} right=${Math.round(r.right)} w=${Math.round(r.width)}`); }
  const w = m.querySelector('.modal-wrapper'); const rw = w.getBoundingClientRect();
  return { viewport: innerWidth, docW: document.documentElement.scrollWidth, wrapper: [Math.round(rw.left), Math.round(rw.right)], modalDisplay: getComputedStyle(m).display, out: out.slice(0, 12) };
});
console.log(JSON.stringify(r, null, 1));
await p.screenshot({ path: 'C:/Users/Dany1/AppData/Local/Temp/modal-mobile.png' });
await b.close();
