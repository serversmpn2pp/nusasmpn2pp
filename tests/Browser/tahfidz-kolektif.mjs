import assert from 'node:assert/strict';
import {readFile, mkdir} from 'node:fs/promises';
import {resolve, sep, extname} from 'node:path';
import {pathToFileURL} from 'node:url';

const {chromium} = await import(process.env.PLAYWRIGHT_MODULE ? pathToFileURL(process.env.PLAYWRIGHT_MODULE).href : 'playwright');
const browser = await chromium.launch({headless: true, channel: process.env.PLAYWRIGHT_CHANNEL || undefined});
const fixtures = resolve('storage/framework/testing/tahfidz-kolektif');
const output = resolve('storage/logs/tahfidz-kolektif-qa');
const assets = resolve('public');
const errors = [];
const dialogs = [];
const submissions = [];
let screenshots = 0;

try {
    await mkdir(output, {recursive: true});
    const page = await browser.newPage();
    page.on('pageerror', error => errors.push(error.message));
    page.on('dialog', dialog => {
        dialogs.push(dialog.message());
        return dialog.accept();
    });
    await page.route('**/*', async route => {
        const request = route.request();
        const url = new URL(request.url());
        assert.equal(url.hostname, 'localhost');
        if (request.method() === 'POST') {
            assert.match(url.pathname, /^\/tahfidz\/\d+\/pertemuan\/\d+\/kolektif(?:\/edit)?$/);
            submissions.push(new URLSearchParams(request.postData()));
            return route.fulfill({contentType: 'text/html', body: '<title>Batch received</title><p>Batch received</p>'});
        }
        const fixture = url.pathname.match(/^\/_tf-batch-qa\/([a-z]+)$/)?.[1];
        if (fixture) return route.fulfill({contentType: 'text/html', body: await readFile(resolve(fixtures, fixture + '.html'))});
        if (url.pathname === '/notifikasi/ringkasan') return route.fulfill({json: {jumlah_belum_dibaca: 0, notifikasi: []}});
        const asset = resolve(assets, '.' + decodeURIComponent(url.pathname));
        assert.ok(asset.startsWith(assets + sep));
        const types = {'.css': 'text/css', '.js': 'text/javascript', '.svg': 'image/svg+xml', '.png': 'image/png', '.webp': 'image/webp', '.woff2': 'font/woff2'};
        try {
            return route.fulfill({contentType: types[extname(asset)] || 'application/octet-stream', body: await readFile(asset)});
        } catch {
            return route.fulfill({status: 404, body: ''});
        }
    });
    for (const [width, height] of [[320, 740], [390, 844], [768, 1024], [1024, 768], [1440, 900]]) {
        await page.setViewportSize({width, height});
        for (const fixture of ['empty', 'table', 'student', 'reference', 'invalid', 'full', 'koreksi', 'koreksipenuh']) {
            await page.goto('http://localhost/_tf-batch-qa/' + fixture);
            const root = page.locator('.tf-page');
            await root.waitFor();
            assert.ok(await root.evaluate(el => el.scrollWidth <= el.clientWidth + 1), width + ' ' + fixture + ' page overflow');
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
            assert.ok(await page.evaluate(() => document.body.scrollWidth <= innerWidth + 1), width + ' ' + fixture + ' body overflow');
            assert.equal(await page.locator('[data-sidebar-item][data-sidebar-search-text="akademik penilaian tahfidz"][aria-current="page"]').count(), 1);
            if (fixture === 'empty') {
                const filter = root.locator('[data-tf-batch-filter]');
                const all = filter.getByRole('checkbox', {name: 'Centang semua surah', exact: true});
                assert.equal(await root.locator('[data-bulk-fullscreen-toggle]').count(), 0);
                assert.equal(await filter.locator('input[name="surah[]"]').count(), 37);
                await all.check();
                assert.equal(await filter.locator('input[name="surah[]"]:checked').count(), 37);
                await filter.getByRole('checkbox', {name: '112. Al-Ikhlas', exact: true}).uncheck();
                assert.equal(await filter.locator('[data-tf-surah-count]').textContent(), '36/37');
                assert.equal(await all.evaluate(el => el.indeterminate), true);
                await all.check();
                await all.uncheck();
                assert.equal(await filter.locator('[data-tf-surah-count]').textContent(), '0/37');
            } else if (fixture === 'koreksi' || fixture === 'koreksipenuh') {
                const cells = root.locator('[data-tf-batch-cell]');
                const save = root.getByRole('button', {name: 'Simpan koreksi', exact: true});
                assert.ok(await save.isDisabled());
                assert.equal(await cells.count(), fixture === 'koreksi' ? 3 : 444);
                const form = root.locator('[data-tf-batch-form]');
                assert.ok(await form.evaluate(el => [...new FormData(el)].length < 1000));
                if (fixture === 'koreksi') {
                    assert.equal(await cells.first().inputValue(), '85');
                    assert.ok(await root.getByText('Tidak ada setoran', {exact: true}).isVisible());
                    assert.equal(await root.getByRole('button', {name: 'Selesaikan pertemuan'}).count(), 0);
                    const filter = root.locator('[data-tf-batch-filter]');
                    await filter.locator('summary').click();
                    const all = filter.getByRole('checkbox', {name: 'Centang semua surah', exact: true});
                    assert.ok(await all.evaluate(el => el.indeterminate));
                    await all.check();
                    assert.equal(await filter.locator('[data-tf-surah-count]').textContent(), '37/37');
                    await filter.locator('summary').click();
                    await cells.first().fill('0');
                    assert.equal(await root.locator('[data-tf-batch-count]').textContent(), '1 nilai diubah');
                    assert.ok(await save.isEnabled());
                    await cells.first().fill('85,00');
                    assert.ok(await save.isDisabled());
                }
            } else {
                const table = root.locator('.tf-kolektif-table');
                const cells = root.locator('[data-tf-batch-cell]');
                const save = root.getByRole('button', {name: 'Simpan kolektif', exact: true});
                assert.ok(await save.isVisible());
                assert.equal(await cells.count(), fixture === 'full' ? 555 : fixture === 'student' ? 2 : 6);
                if (fixture === 'reference') {
                    assert.ok(await root.getByText('90,25', {exact: true}).count() > 0);
                    assert.equal(await cells.first().inputValue(), '');
                    await cells.first().fill('0');
                    await root.getByRole('button', {name: 'Selesaikan pertemuan', exact: true}).click();
                    assert.ok(dialogs.includes('Masih ada nilai yang belum disimpan. Simpan nilai terlebih dahulu.'));
                    assert.equal(submissions.length, 0);
                    await cells.first().fill('');
                }
                if (fixture === 'full') {
                    const region = root.getByRole('region', {name: 'Tabel setoran baru', exact: true});
                    assert.ok(await region.evaluate(el => el.scrollWidth > el.clientWidth));
                    await region.evaluate(el => { el.scrollLeft = 300; });
                    assert.ok(await table.locator('.tf-kolektif-student').first().evaluate(el => {
                        const parent = el.closest('[role="region"]').getBoundingClientRect();
                        return Math.abs(el.getBoundingClientRect().left - parent.left) < 3;
                    }));
                }
                if (fixture === 'table') {
                    assert.ok(await save.isDisabled());
                    await cells.first().fill('0');
                    assert.equal(await root.locator('[data-tf-batch-count]').textContent(), '1 setoran baru');
                    assert.ok(await save.isEnabled());
                    await cells.nth(1).fill('101');
                    assert.equal(await cells.nth(1).evaluate(el => el.checkValidity()), false);
                    await cells.nth(1).fill('90,25');
                    assert.equal(await cells.nth(1).evaluate(el => el.checkValidity()), true);
                    await cells.first().focus();
                    await cells.first().press('Enter');
                    assert.ok(await cells.nth(1).evaluate(el => el === document.activeElement));
                    await cells.first().fill('');
                    await cells.nth(1).fill('');
                    assert.ok(await save.isDisabled());
                }
            }
            const clipped = await root.locator('h1, h2, .button, .tf-kolektif-reference').evaluateAll(elements => elements
                .filter(el => el.clientWidth && el.scrollWidth > el.clientWidth + 2).map(el => el.textContent));
            assert.deepEqual(clipped, [], width + ' ' + fixture + ' clipped text');
            const png = await page.screenshot({path: resolve(output, fixture + '-' + width + '.png'), fullPage: true});
            assert.equal(png.readUInt32BE(16), width, width + ' ' + fixture + ' screenshot overflow');
            screenshots++;
        }
    }

    for (const [fixture, width, height, mode] of [
        ['full', 1366, 768, 'native'],
        ['koreksipenuh', 1280, 720, 'viewport'],
        ['full', 390, 844, 'viewport'],
        ['koreksipenuh', 320, 568, 'viewport'],
    ]) {
        await page.setViewportSize({width, height});
        await page.goto('http://localhost/_tf-batch-qa/' + fixture);
        if (mode === 'viewport') {
            await page.evaluate(() => Object.defineProperty(document, 'fullscreenEnabled', {value: false}));
        }
        const workspace = page.locator('#tabel-nilai-tahfidz');
        const toggle = workspace.locator('[data-bulk-fullscreen-toggle]');
        const scroll = workspace.locator('.tf-kolektif-scroll');
        const fields = workspace.locator('[data-tf-batch-cell]');
        const filter = page.locator('[data-tf-batch-filter]');
        const reason = workspace.getByLabel('Alasan koreksi');
        const correction = fixture === 'koreksipenuh';
        const original = [await fields.first().inputValue(), await fields.nth(1).inputValue()];
        const originalWidth = await scroll.evaluate(el => el.clientWidth);
        await page.evaluate(() => { window.originalTahfidzForm = document.querySelector('[data-tf-batch-form]'); });
        await fields.first().fill('0');
        if (correction) await reason.fill('Pengecekan ulang setoran siswa.');
        await toggle.click();
        await workspace.getByRole('button', {name: 'Keluar layar penuh', exact: true}).waitFor();
        assert.equal(await workspace.getAttribute('data-bulk-fullscreen'), mode);
        assert.equal(await fields.first().inputValue(), '0');
        assert.equal(await filter.evaluate(el => el.inert), true);
        assert.equal(await workspace.getAttribute('aria-modal'), 'true');
        assert.ok(await workspace.locator('.tf-kolektif-fullscreen-context').isVisible());
        assert.equal(submissions.length, 0);

        const area = await workspace.evaluate(el => {
            const panel = el.getBoundingClientRect();
            const scroll = el.querySelector('.tf-kolektif-scroll').getBoundingClientRect();
            const save = el.querySelector('[data-tf-batch-save]').getBoundingClientRect();
            const reason = el.querySelector('[name="alasan"]')?.getBoundingClientRect();
            return {
                fillsViewport: Math.abs(panel.top) <= 1 && Math.abs(panel.left) <= 1 &&
                    Math.abs(panel.right - innerWidth) <= 1 && Math.abs(panel.bottom - innerHeight) <= 1,
                scrollWidth: scroll.width,
                scrollHeight: scroll.height,
                tableUsable: scroll.height >= 150 && scroll.bottom <= save.top &&
                    (!reason || (scroll.bottom <= reason.top && reason.bottom <= save.top)),
                saveVisible: save.top >= 0 && save.left >= 0 && save.bottom <= innerHeight && save.right <= innerWidth,
            };
        });
        assert.ok(area.fillsViewport && area.tableUsable && area.saveVisible, JSON.stringify({fixture, width, area}));
        if (width >= 1280) assert.ok(area.scrollWidth > originalWidth + 100, 'Tabel belum melebar di laptop');

        await fields.nth(1).fill('91,5');
        await fields.first().focus();
        await fields.first().press('Enter');
        assert.ok(await fields.nth(1).evaluate(el => el === document.activeElement));
        const sticky = await scroll.evaluate(el => {
            el.scrollLeft = 360;
            el.scrollTop = 240;
            const bounds = el.getBoundingClientRect();
            const column = el.querySelector('thead th').getBoundingClientRect();
            const student = el.querySelector('tbody tr:nth-child(5) th').getBoundingClientRect();
            return el.scrollLeft > 0 && el.scrollTop > 0 &&
                Math.abs(column.top - bounds.top) <= 2 && Math.abs(student.left - bounds.left) <= 2;
        });
        assert.ok(sticky, 'Judul surah atau nama siswa ikut bergeser');
        const png = await page.screenshot({path: resolve(output, 'layar-penuh-' + fixture + '-' + width + '.png')});
        assert.equal(png.readUInt32BE(16), width);
        assert.equal(png.readUInt32BE(20), height);
        screenshots++;

        if (mode === 'native') await toggle.click();
        else await fields.nth(1).press('Escape');
        await workspace.getByRole('button', {name: 'Layar penuh', exact: true}).waitFor();
        assert.equal(await workspace.getAttribute('data-bulk-fullscreen'), null);
        assert.equal(await workspace.getAttribute('aria-modal'), null);
        assert.equal(await filter.evaluate(el => el.inert), false);
        assert.equal(await page.evaluate(() => window.originalTahfidzForm === document.querySelector('[data-tf-batch-form]')), true);
        assert.equal(await fields.first().inputValue(), '0');
        assert.equal(await fields.nth(1).inputValue(), '91,5');
        assert.equal(await workspace.locator('[data-tf-batch-count]').textContent(), correction ? '2 nilai diubah' : '2 setoran baru');
        if (correction) assert.equal(await reason.inputValue(), 'Pengecekan ulang setoran siswa.');
        await fields.first().fill(original[0]);
        await fields.nth(1).fill(original[1]);
    }

    await page.goto('http://localhost/_tf-batch-qa/table');
    const fields = page.locator('[data-tf-batch-cell]');
    await page.getByRole('button', {name: 'Layar penuh', exact: true}).click();
    await page.getByRole('button', {name: 'Keluar layar penuh', exact: true}).waitFor();
    await fields.first().fill('0');
    await fields.nth(1).fill('90,25');
    await page.getByRole('button', {name: 'Simpan kolektif'}).click();
    await page.getByText('Batch received', {exact: true}).waitFor();
    assert.equal(submissions.length, 1);
    assert.equal(submissions[0].getAll('surah[]').length, 3);
    const values = [...submissions[0]].filter(([key]) => key.startsWith('nilai[')).map(([, value]) => value);
    assert.deepEqual(values, ['0', '90,25', '', '', '', '']);
    assert.ok(submissions[0].get('token_batch'));

    await page.goto('http://localhost/_tf-batch-qa/koreksi');
    await page.getByRole('button', {name: 'Layar penuh', exact: true}).click();
    await page.getByRole('button', {name: 'Keluar layar penuh', exact: true}).waitFor();
    await fields.first().fill('87,25');
    await fields.last().fill('0');
    await page.getByLabel('Alasan koreksi').fill('Pemeriksaan ulang nilai setoran.');
    await page.getByRole('button', {name: 'Simpan koreksi'}).click();
    await page.getByText('Batch received', {exact: true}).waitFor();
    assert.equal(submissions.length, 2);
    assert.equal(submissions[1].get('_method'), 'PATCH');
    assert.equal(submissions[1].get('alasan'), 'Pemeriksaan ulang nilai setoran.');
    const updates = [...submissions[1]].filter(([key]) => /^koreksi\[\d+\]\[nilai\]$/.test(key)).map(([, value]) => value);
    assert.deepEqual(updates, ['87,25', '82', '0']);
    assert.deepEqual(errors, []);
    console.log(JSON.stringify({screenshots, fullscreenCases: 4, submissions: submissions.length, errors}));
} finally {
    await browser.close();
}
