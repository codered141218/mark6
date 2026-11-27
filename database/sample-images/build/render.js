// Renders database/sample-images/build/svg/<kind>/*.svg to database/sample-images/<kind>/*.webp (400x300) with headless Chromium.
//   node database/sample-images/build/render.js motoparts
const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright');

(async () => {
  const kind = process.argv[2] || 'motoparts';
  const src = path.join(__dirname, 'svg', kind);
  const out = path.join(__dirname, '..', kind);
  fs.mkdirSync(out, { recursive: true });
  const browser = await chromium.launch();
  const page = await browser.newPage();
  await page.setContent('<canvas id="c" width="400" height="300"></canvas>');
  let n = 0;
  for (const file of fs.readdirSync(src).filter((f) => f.endsWith('.svg')).sort()) {
    const svg = fs.readFileSync(path.join(src, file), 'utf8');
    const dataUrl = await page.evaluate(async (svgText) => {
      const img = new Image();
      img.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svgText);
      await img.decode();
      const c = document.getElementById('c');
      const ctx = c.getContext('2d');
      ctx.clearRect(0, 0, c.width, c.height);
      ctx.drawImage(img, 0, 0, c.width, c.height);
      return c.toDataURL('image/webp', 0.86);
    }, svg);
    fs.writeFileSync(path.join(out, file.replace(/\.svg$/, '.webp')), Buffer.from(dataUrl.split(',')[1], 'base64'));
    n++;
  }
  await browser.close();
  console.log(`${n} pictures written to ${out}`);
})();
