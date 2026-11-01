// Renders showcase images: node database/seeders/showcase/render/render.mjs [slug-prefix]
// Requires Google Chrome (headless screenshot) and cwebp. Output: ../images/*.webp (1600×1000).
import { execFileSync } from 'node:child_process';
import { mkdtempSync, writeFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { scenes } from './scenes.mjs';

const chrome = process.env.CHROME_BIN ?? '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
const out = fileURLToPath(new URL('../images/', import.meta.url));
const only = process.argv[2];
const work = mkdtempSync(join(tmpdir(), 'gv-showcase-'));

try {
    for (const scene of scenes.filter((s) => !only || s.file.startsWith(only))) {
        const html = join(work, `${scene.file}.html`);
        const png = join(work, `${scene.file}.png`);
        writeFileSync(html, scene.html);
        execFileSync(chrome, ['--headless=new', '--disable-gpu', '--hide-scrollbars', '--force-device-scale-factor=1', '--window-size=1600,1000', `--user-data-dir=${join(work, 'profile')}`, `--screenshot=${png}`, `file://${html}`], { stdio: 'ignore' });
        execFileSync('cwebp', ['-quiet', '-q', '84', '-m', '6', png, '-o', join(out, `${scene.file}.webp`)]);
        console.log(`✓ ${scene.file}.webp`);
    }
} finally {
    rmSync(work, { recursive: true, force: true });
}
