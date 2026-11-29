// Fixture: NUSA_CAPTURE_NILAI_UI=1 php artisan test --filter=test_tabel_kolektif_menampilkan_kontrol_layar_penuh
import assert from 'node:assert/strict';
import {mkdir, readFile} from 'node:fs/promises';
import {extname, resolve, sep} from 'node:path';
import {pathToFileURL} from 'node:url';

const {chromium} = await import(process.env.PLAYWRIGHT_MODULE ? pathToFileURL(process.env.PLAYWRIGHT_MODULE).href : 'playwright');
const fixtures = resolve('storage/framework/testing/input-nilai');
const assets = resolve('public');
const output = resolve('storage/logs/input-nilai-audit');
const html = await readFile(resolve(fixtures, 'kolektif-lebar.html'), 'utf8');
const browser = await chromium.launch({headless: true, channel: process.env.PLAYWRIGHT_CHANNEL || undefined});

try {
    await mkdir(output, {recursive: true});
    for (const [width, height, mode] of [[1280, 720, 'native'], [1366, 768, 'native'], [1024, 600, 'viewport'], [390, 740, 'viewport']]) {
        const page = await browser.newPage({viewport: {width, height}});
        const errors = [], posted = [];
        page.on('pageerror', error => errors.push(error.message));
        if (mode === 'viewport') {
            await page.addInitScript(() => {
                Object.defineProperty(document, 'fullscreenEnabled', {get: () => true});
                Element.prototype.requestFullscreen = async () => { throw new Error('Permintaan ditolak'); };
            });
        }
        await page.route('**/*', async route => {
            const request = route.request(), url = new URL(request.url());
            if (url.origin !== 'http://localhost') return route.abort();
            if (url.pathname === '/input-nilai/kolektif' && request.method() === 'POST') {
                posted.push(request.postDataJSON());
                return route.fulfill({json: {jumlah: 2, message: '2 nilai disimpan sebagai draf.'}});
            }
            if (url.pathname === '/uji-kolektif') return route.fulfill({contentType: 'text/html', body: html});
            const path = resolve(assets, '.' + decodeURIComponent(url.pathname));
            if (!path.startsWith(assets + sep)) return route.abort();
            const types = {'.css': 'text/css', '.js': 'text/javascript', '.svg': 'image/svg+xml', '.woff2': 'font/woff2', '.png': 'image/png'};
            try { return route.fulfill({contentType: types[extname(path)] || 'application/octet-stream', body: await readFile(path)}); }
            catch { return route.fulfill({status: 404, body: ''}); }
        });

        await page.goto('http://localhost/uji-kolektif');
        const workspace = page.locator('[data-bulk-workspace]');
        const toggle = page.locator('[data-bulk-fullscreen-toggle]');
        const scroller = workspace.locator('.bulk-grade-scroll');
        const save = workspace.locator('[data-bulk-save]');
        const cells = workspace.locator('[data-bulk-cell]');
        const original = await scroller.evaluate(el => [el.clientWidth, el.clientHeight]);
        await page.evaluate(() => { window.formAwalUji = document.querySelector('[data-bulk-form]'); });
        await cells.first().fill('83,5');
        await toggle.click();
        await workspace.filter({has: page.getByRole('button', {name: 'Keluar layar penuh'})}).waitFor();
        assert.equal(await workspace.getAttribute('data-bulk-fullscreen'), mode);
        assert.equal(await cells.first().inputValue(), '83,5');
        assert.equal(await page.locator('[data-bulk-context]').evaluate(el => el.inert), true);
        assert.equal(posted.length, 0);

        const visible = await workspace.evaluate(el => {
            const area = el.getBoundingClientRect();
            const saveBox = el.querySelector('[data-bulk-save]').getBoundingClientRect();
            const scroll = el.querySelector('.bulk-grade-scroll');
            return {
                coversViewport: area.top === 0 && area.left === 0 && Math.abs(area.width - innerWidth) <= 1 && Math.abs(area.height - innerHeight) <= 1,
                saveInView: saveBox.bottom <= innerHeight && saveBox.right <= innerWidth,
                containsViewport: el.contains(document.elementFromPoint(4, 4)),
                tableWidth: scroll.clientWidth,
                tableHeight: scroll.clientHeight,
            };
        });
        assert.ok(visible.coversViewport && visible.containsViewport && visible.saveInView, JSON.stringify({width, ...visible}));
        assert.ok(visible.tableWidth > original[0]);
        if (width >= 1024) assert.ok(visible.tableHeight > original[1]);
        await page.screenshot({path: resolve(output, `kolektif-layar-penuh-${width}.png`)});

        const pinned = await scroller.evaluate(el => {
            el.scrollTo(420, 310);
            const area = el.getBoundingClientRect();
            const heading = el.querySelector('thead th').getBoundingClientRect();
            const name = el.querySelector('tbody tr:nth-child(10) th').getBoundingClientRect();
            return el.scrollLeft > 0 && el.scrollTop > 0 && Math.abs(heading.top - area.top) <= 1 && Math.abs(name.left - area.left) <= 1;
        });
        assert.equal(pinned, true, `Judul baris atau kolom ikut bergeser pada ${width}px`);
        await cells.nth(1).fill('91');
        if (mode === 'native') await toggle.click();
        else await page.keyboard.press('Escape');
        await page.getByRole('button', {name: 'Layar penuh', exact: true}).waitFor();
        assert.equal(await workspace.getAttribute('data-bulk-fullscreen'), null);
        assert.equal(await page.locator('[data-bulk-context]').evaluate(el => el.inert), false);
        assert.equal(await cells.first().inputValue(), '83,5');
        assert.equal(await cells.nth(1).inputValue(), '91');
        assert.equal(await workspace.locator('[data-bulk-status]').innerText(), '2 nilai belum disimpan.');
        assert.equal(await page.evaluate(() => window.formAwalUji === document.querySelector('[data-bulk-form]')), true);

        await toggle.click();
        await page.getByRole('button', {name: 'Keluar layar penuh'}).waitFor();
        await save.click();
        await workspace.getByText('2 nilai disimpan sebagai draf.', {exact: true}).waitFor();
        assert.deepEqual(posted.map(body => body.perubahan.map(cell => cell.nilai)), [['83,5', '91']]);
        assert.ok(await save.isDisabled());
        if (mode === 'native') await page.evaluate(() => document.exitFullscreen());
        else await toggle.click();
        await page.getByRole('button', {name: 'Layar penuh', exact: true}).waitFor();
        assert.deepEqual(errors, []);
        await page.close();
    }
    console.log('Layar penuh tabel: 4 viewport lulus, termasuk fullscreen browser, mode jendela, pengguliran, dan penyimpanan draf.');
} finally {
    await browser.close();
}
