import assert from 'node:assert/strict';
import {mkdir, readFile} from 'node:fs/promises';
import path from 'node:path';
import {pathToFileURL} from 'node:url';

const {chromium} = await import(pathToFileURL(process.env.PLAYWRIGHT_MODULE).href);
const folder = path.resolve('storage/framework/testing/exam-tv'), out = path.resolve('storage/logs/exam-tv-statistik');
const fixture = name => readFile(path.join(folder, name), 'utf8');
const html = await fixture('index.html'), webHtml = await fixture('hasil-statistik.html');
const aktif = JSON.parse(await fixture('aktif.json')), skor = JSON.parse(await fixture('statistik.json'));
const browser = await chromium.launch({headless:true, channel:process.env.PLAYWRIGHT_CHANNEL || undefined});
const results = [];
await mkdir(out, {recursive:true});

async function asset(route, pathname) {
    const publicPath = path.resolve('public'), file = path.resolve(publicPath, '.' + pathname);
    if (!file.startsWith(publicPath + path.sep)) return route.abort();
    const types = {'.js':'application/javascript', '.css':'text/css', '.png':'image/png', '.woff2':'font/woff2', '.svg':'image/svg+xml'};
    try { return route.fulfill({contentType:types[path.extname(file)] || 'application/octet-stream', body:await readFile(file)}); }
    catch { return route.fulfill({status:404, body:''}); }
}

try {
    for (const [width,height] of [[1920,1080],[1366,768],[390,844],[320,568]]) {
        const page = await browser.newPage({viewport:{width,height}});
        page.setDefaultTimeout(6000);
        await page.clock.install({time:new Date(skor.diperbarui_pada)});
        const errors = [], queries = [];
        let ended = false, status = 200, next = structuredClone(skor);
        const other = {id:'a'.repeat(64), nama:'Informatika', jam:'07:00 - 08:00', tanggal:skor.ujian.tanggal};
        next.pilihan_ujian.push({id:other.id,label:'Informatika | 07:00'});
        page.on('pageerror', error => errors.push(error.message));
        await page.route('http://localhost/**', async route => {
            const url = new URL(route.request().url());
            if (url.pathname === '/monitoring-ujian-tv') return route.fulfill({contentType:'text/html', body:html});
            if (url.pathname === '/monitoring-ujian-tv/data') {
                assert.equal(route.request().method(), 'GET');
                queries.push(url.search);
                if (url.searchParams.get('mode') !== 'statistik') return route.fulfill({json:aktif});
                const json = !ended ? {...next,ujian:null,tingkat:[],pilihan_ujian:[]}
                    : url.searchParams.get('ujian_nilai') === other.id ? {...next,ujian:other,tingkat:[next.tingkat[1]]} : next;
                return route.fulfill({status,json:status === 200 ? json : {}});
            }
            return asset(route,url.pathname);
        });

        await page.goto('http://localhost/monitoring-ujian-tv');
        await page.getByRole('button',{name:'Statistik Nilai',exact:true}).click();
        await page.getByText('Belum ada jadwal ujian yang berakhir pada kegiatan ini.',{exact:true}).waitFor();
        assert.equal(await page.locator('.score-card').count(), 0);
        ended = true;
        await page.clock.fastForward(5000);
        await page.getByRole('heading',{name:'Tingkat VIII',exact:true}).waitFor();
        assert.equal(await page.locator('.score-card').count(), 2);
        assert.equal(await page.locator('.score-card .tag').allTextContents().then(values => values.join('/')), 'Sementara/Final');
        assert.ok((await page.locator('#score-view').textContent()).includes('1 menunggu koreksi'));
        assert.ok(!(await page.locator('#score-view').textContent()).includes('Siswa Uji Monitoring'));
        assert.equal(await page.locator('#score-view [data-exam-detail]').count(), 0);
        const chart = page.locator('#score-chart');
        assert.ok(await chart.evaluate(canvas => {
            const pixels = canvas.getContext('2d').getImageData(0,0,canvas.width,canvas.height).data;
            let rendered = 0;
            for (let i=3; i<pixels.length; i+=4) if (pixels[i]) rendered++;
            return rendered > 150;
        }), 'Grafik batang kosong');
        const geometry = await page.evaluate(() => ({width:document.documentElement.scrollWidth,height:document.documentElement.scrollHeight}));
        assert.ok(geometry.width <= width + 1);
        if (width >= 1366) assert.ok(geometry.height <= height + 1, 'Tampilan tingkat perlu muat dalam satu layar');
        await page.screenshot({path:path.join(out,width+'x'+height+'-tingkat.png'),fullPage:true});

        await page.getByRole('button',{name:'Per Kelas',exact:true}).click();
        assert.ok(await page.getByRole('heading',{name:'VIII.A Bilingual',exact:true}).isVisible());
        assert.equal(await page.locator('.score-card').count(), 2);
        const kelas = page.getByLabel('Sebaran kelas',{exact:true});
        await kelas.selectOption({label:'VIII.B'});
        assert.match(await chart.getAttribute('aria-label'), /VIII\.B/);
        const idKelas = await kelas.inputValue();
        next.tingkat[0].kelas[1].ringkasan.rata_rata = 86.25;
        await page.clock.fastForward(5000);
        await page.getByText('86,25',{exact:true}).waitFor();
        assert.equal(await kelas.inputValue(),idKelas);
        assert.equal(await page.locator('body').evaluate(body => body.scrollWidth),width);
        if (width === 1920) {
            await page.getByLabel('Tingkat',{exact:true}).selectOption({label:'Tingkat IX'});
            assert.equal(await page.locator('.score-card').count(),5);
            await page.screenshot({path:path.join(out,'1920x1080-kelas.png')});
            assert.ok(await page.locator('.score-dist').evaluate(e => e.getBoundingClientRect().bottom <= 1080));
            assert.ok(await page.evaluate(() => document.documentElement.scrollHeight <= 1080));
        }

        await page.getByLabel('Ujian selesai',{exact:true}).selectOption(other.id);
        await page.getByRole('heading',{name:'Informatika',exact:true}).waitFor();
        assert.ok(queries.includes('?mode=statistik&ujian_nilai='+other.id));
        await page.getByRole('button',{name:'Semua Ruang Aktif',exact:true}).click();
        await page.locator('.active-room').first().waitFor();
        assert.equal(await page.locator('#score-view').isVisible(),false);
        await page.getByRole('button',{name:'Statistik Nilai',exact:true}).click();
        await page.getByRole('heading',{name:'Informatika',exact:true}).waitFor();
        status = 403;
        await page.clock.fastForward(5000);
        await page.getByText('Akses tidak aktif',{exact:true}).waitFor();
        assert.equal(await page.locator('.score-card').count(),0);
        assert.equal(await page.locator('#score-exam option').count(),0);
        assert.deepEqual(errors, []);
        results.push({width,height,geometry,queries:queries.length});
        await page.close();
    }

    const page = await browser.newPage({viewport:{width:1366,height:768}});
    page.setDefaultTimeout(6000);
    await page.route('http://localhost/**', route => {
        const {pathname} = new URL(route.request().url());
        return pathname === '/ujian-cbt/1/hasil' ? route.fulfill({contentType:'text/html',body:webHtml}) : asset(route,pathname);
    });
    await page.goto('http://localhost/ujian-cbt/1/hasil');
    const dialog = page.locator('#hasil-nilai-dialog'), rows = dialog.locator('tbody tr');
    await page.locator('[data-nilai-detail="tertinggi"]').click();
    assert.equal(await rows.count(),2,'Semua siswa dengan nilai tertinggi yang sama');
    assert.ok((await rows.allTextContents()).every(text => text.includes('100,00')));
    await page.screenshot({path:path.join(out,'hasil-web-tertinggi.png')});
    await page.keyboard.press('Escape');
    await dialog.waitFor({state:'hidden'});
    await page.locator('[data-nilai-detail="terendah"]').click();
    assert.equal(await rows.count(),1);
    assert.equal(await rows.first().locator('td').nth(2).textContent(),'0,00');
    await page.getByRole('button',{name:'Tutup rincian nilai',exact:true}).click();
    await page.locator('[data-nilai-detail="hingga100"]').click();
    assert.equal(await rows.count(),3);
    assert.ok(!(await dialog.textContent()).includes('Siswa Uji Monitoring 8'));
    await page.close();
} finally {
    await browser.close();
}
console.log(JSON.stringify({viewports:results.length, detailWeb:true, results}));
