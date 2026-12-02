// Exercise the actual page scripts, using the existing block-checker's jsdom dependency.
import assert from 'node:assert/strict';
import { readFileSync, mkdirSync, writeFileSync, copyFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';
import { join, dirname } from 'node:path';

const require = createRequire(new URL('../check-blocks/package.json', import.meta.url));
const { JSDOM } = require('jsdom');
const repo = fileURLToPath(new URL('../../', import.meta.url));
const script = readFileSync(join(repo, 'theme/lfar/assets/js/adopt.js'), 'utf8');
const instagram = readFileSync(join(repo, 'theme/lfar/assets/js/instagram.js'), 'utf8');
let checks = 0;
for (const live of [false, true]) {
  for (const count of [6, 7, 9]) {
    const profile = 'https://www.instagram.com/losfelizanimalrescue/';
    const stories = Array.from({ length: count }, (_, i) => `<li class="story"${i >= 3 ? ' hidden' : ''}>Story ${i}</li>`).join('');
    const dom = new JSDOM(`<section id="stories"><ul class="stories"${live ? ` data-ig="${profile}"` : ''}>${stories}</ul><div class="stories-close"><button id="tails-btn">See more Happy Tails</button></div></section>`, { url: 'https://example.test/adopt/', runScripts: 'outside-only', pretendToBeVisual: true });
    const w = dom.window;
    w.matchMedia = () => ({ matches: true, addListener() {}, removeListener() {} });
    w.scrollTo = () => {};
    w.eval(script);
    if (live) w.eval(instagram);
    let shown = 3;
    while (w.document.getElementById('tails-btn')) {
      w.document.getElementById('tails-btn').click();
      await new Promise((resolve) => w.setTimeout(resolve, 10));
      shown = Math.min(count, shown + 3);
      assert.equal(w.document.querySelectorAll('.story:not([hidden])').length, shown);
      checks++;
    }
    const link = w.document.querySelector('.stories-close a');
    assert.equal(link.textContent, live ? 'See more on Instagram' : 'See all #happytails on Instagram');
    assert.equal(link.getAttribute('href'), live ? profile : '#');
    checks += 2;
    w.close();
  }
}

// Feed the exact migrated block markup into the repository's WordPress validator.
const privateDir = join(repo, 'wordpress-exports/happy-tails-build');
const fixtures = join(privateDir, 'migrated-blocks');
mkdirSync(fixtures, { recursive: true });
// The checker discovers custom block metadata beside the patterns folder.
const customBlock = join(privateDir, 'blocks/featured-pet');
mkdirSync(customBlock, { recursive: true });
copyFileSync(join(repo, 'theme/lfar/blocks/featured-pet/block.json'), join(customBlock, 'block.json'));
for (const [input, output] of [['adopt-after.html', 'page-adopt.php'], ['home-saved-after.html', 'page-home.php']]) {
  writeFileSync(join(fixtures, output), '<?php /* Private integration fixture. */ ?>\n' + readFileSync(join(privateDir, input), 'utf8'));
}
console.log(`PASS: ${checks} DOM assertions for renamed See more controls, partial final batches, and live Instagram links.`);
