import fs from 'node:fs';
import path from 'node:path';
const RACINE = process.env.E2E_RACINE;
const PAGES = [['accueil', '/'], ['produits', '/produits'], ['box', '/box'], ['panier', '/panier'], ['contact', '/contact'], ['connexion', '/login'], ['cgv', '/conditions-generales-de-vente']];
(async () => {
  const lighthouse = (await import('lighthouse')).default;
  const chromeLauncher = await import('chrome-launcher');
  const resultats = [];
  for (const mode of ['mobile', 'ordinateur']) {
    const chrome = await chromeLauncher.launch({ chromePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', chromeFlags: ['--headless=new', '--no-sandbox'] });
    for (const [nom, chemin] of PAGES) {
      const config = mode === 'ordinateur'
        ? { extends: 'lighthouse:default', settings: { formFactor: 'desktop', screenEmulation: { mobile: false, width: 1350, height: 940, deviceScaleFactor: 1, disabled: false }, throttlingMethod: 'simulate' } }
        : { extends: 'lighthouse:default', settings: { formFactor: 'mobile' } };
      try {
        const r = await lighthouse(process.env.E2E_BASE_URL + chemin, { port: chrome.port, output: 'json', logLevel: 'error' }, config);
        const l = r.lhr;
        const a = l.audits;
        resultats.push({
          mode, page: nom,
          scores: Object.fromEntries(Object.entries(l.categories).map(([k, c]) => [k, Math.round((c.score ?? 0) * 100)])),
          metriques: { FCP: a['first-contentful-paint'].displayValue, LCP: a['largest-contentful-paint'].displayValue, TBT: a['total-blocking-time'].displayValue, CLS: a['cumulative-layout-shift'].displayValue, SpeedIndex: a['speed-index'].displayValue },
          poidsTotalKo: Math.round((a['total-byte-weight'].numericValue ?? 0) / 1024),
          requetes: a['network-requests']?.details?.items?.length,
          problemes: Object.values(a).filter((x) => x.score !== null && x.score < 0.9 && x.scoreDisplayMode !== 'informative' && x.scoreDisplayMode !== 'notApplicable').map((x) => `${x.id}: ${x.title}`).slice(0, 25),
          imagesEconomie: a['uses-optimized-images']?.displayValue ?? a['modern-image-formats']?.displayValue ?? null,
          formatsModernes: a['modern-image-formats']?.displayValue ?? null,
          imagesTaille: a['uses-responsive-images']?.displayValue ?? null,
          renduBloquant: a['render-blocking-resources']?.displayValue ?? null,
          jsInutilise: a['unused-javascript']?.displayValue ?? null,
          cssInutilise: a['unused-css-rules']?.displayValue ?? null,
        });
      } catch (e) { resultats.push({ mode, page: nom, erreur: String(e.message).slice(0, 200) }); }
    }
    await chrome.kill();
  }
  fs.writeFileSync(path.join(RACINE, 'docs', 'front', 'lighthouse.json'), JSON.stringify({ date: new Date().toISOString(), resultats }, null, 1));
})();
