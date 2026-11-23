import { chromium } from '@playwright/test';
const b = await chromium.launch({ channel: 'chrome' });
const css = {
  A_transform: '@media (max-width:768px){.nav-links{right:0 !important; transform:translateX(100%); visibility:hidden; transition:transform .4s, visibility 0s .4s !important} .nav-links.active{transform:none; visibility:visible; transition:transform .4s, visibility 0s !important}}',
  B_clip: '@media (max-width:768px){.nav-links{right:0 !important; clip-path: inset(0 0 0 100%); visibility:hidden; transition:clip-path .4s, visibility 0s .4s !important} .nav-links.active{clip-path: inset(0); visibility:visible; transition:clip-path .4s, visibility 0s !important}}',
};
for (const [nom, regle] of Object.entries(css)) {
  const c = await b.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true });
  await c.addInitScript(() => localStorage.setItem('cookies_choice', 'compris'));
  const p = await c.newPage();
  await p.goto('http://127.0.0.1:8001/'); await p.addStyleTag({ content: regle }); await p.waitForTimeout(600);
  const ferme = await p.evaluate(() => innerWidth);
  await p.click('#burgerMenu'); await p.waitForTimeout(700);
  const ouvert = await p.evaluate(() => { const r = document.getElementById('navLinks').getBoundingClientRect(); return [innerWidth, Math.round(r.left), Math.round(r.right), getComputedStyle(document.getElementById('navLinks')).visibility]; });
  console.log(nom, 'fermé innerWidth=', ferme, 'ouvert=', JSON.stringify(ouvert));
  await c.close();
}
await b.close();
