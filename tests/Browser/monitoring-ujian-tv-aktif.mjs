import assert from 'node:assert/strict';
import {mkdir, readFile} from 'node:fs/promises';
import path from 'node:path';
import {pathToFileURL} from 'node:url';

const {chromium} = await import(pathToFileURL(process.env.PLAYWRIGHT_MODULE).href);
const root = process.cwd(), folder = path.join(root,'storage/framework/testing/exam-tv'), out = path.join(root,'storage/logs/exam-tv-aktif');
const readFixture = name => readFile(path.join(folder,name),'utf8').then(JSON.parse);
const html = await readFile(path.join(folder,'index.html'),'utf8');
const fixture = await readFixture('aktif.json'), details = await readFixture('aktif-rincian.json'), schedule = await readFixture('data.json');
const types = {'.js':'application/javascript','.css':'text/css','.png':'image/png','.woff2':'font/woff2'};
await mkdir(out,{recursive:true});
const browser = await chromium.launch({headless:true,channel:process.env.PLAYWRIGHT_CHANNEL||undefined});
const results = [];

try {
    for (const [width,height] of [[1920,1080],[1366,768],[390,844],[320,568]]) {
        const page = await browser.newPage({viewport:{width,height}});
        await page.clock.install({time:new Date(fixture.diperbarui_pada)});
        const errors = [], requests = [];
        let active = structuredClone(fixture), rooms = structuredClone(details), status = 200, inFlight = 0, peak = 0;
        page.on('pageerror',error => errors.push(error.message));
        await page.route('http://localhost/**',async route => {
            const url = new URL(route.request().url());
            assert.equal(route.request().method(),'GET');
            if (url.pathname === '/monitoring-ujian-tv') return route.fulfill({contentType:'text/html',body:html});
            if (url.pathname === '/monitoring-ujian-tv/data') {
                requests.push(url.search);
                const isActive = url.searchParams.get('mode') === 'aktif';
                const detail = rooms[url.searchParams.get('ruang_id')];
                const body = isActive ? {...active,rincian:detail && active.jadwal_aktif.some(g => g.jadwal.id === detail.jadwal.id) ? detail : null} : schedule;
                inFlight++; peak = Math.max(peak,inFlight);
                await route.fulfill({status,json:status === 200 ? body : {}});
                inFlight--;
                return;
            }
            const file = path.resolve(root,'public','.'+url.pathname);
            if (!file.startsWith(path.join(root,'public')+path.sep)) return route.abort();
            try { return route.fulfill({body:await readFile(file),contentType:types[path.extname(file)] || 'application/octet-stream'}); }
            catch { return route.fulfill({status:404,body:''}); }
        });

        await page.goto('http://localhost/monitoring-ujian-tv');
        const cards = page.locator('.active-room');
        await cards.last().waitFor();
        assert.equal(await cards.count(),13);
        assert.equal(await page.locator('#active-stat-peserta').textContent(),'244');
        assert.equal(await page.getByRole('heading',{name:'Tingkat VIII'}).count(),1);
        assert.equal(await page.getByRole('heading',{name:'Tingkat IX'}).count(),1);
        assert.match(await page.locator('#server-clock').textContent(),/^\d{2}:\d{2}:\d{2}$/);
        assert.equal(await page.locator('#schedule-layout').isVisible(),false);
        assert.ok(!(await page.locator('#active-view').textContent()).includes('Siswa Uji Monitoring'));
        assert.ok(requests.every(q => q === '?mode=aktif'));

        const layout = await page.evaluate(() => ({
            width:document.documentElement.scrollWidth, height:document.documentElement.scrollHeight,
            cardBottom:Math.max(...[...document.querySelectorAll('.active-room')].map(card => Math.ceil(card.getBoundingClientRect().bottom))),
            overflow:[...document.querySelectorAll('.active-room')].filter(card => card.scrollWidth > card.clientWidth + 1 || card.scrollHeight > card.clientHeight + 1).length,
        }));
        assert.ok(layout.width <= width + 1,`Layar meluber: ${width} ${JSON.stringify(layout)}`);
        assert.equal(layout.overflow,0);
        if (width === 1920) assert.ok(layout.height <= height + 1 && layout.cardBottom <= height,'Semua ruang harus terlihat tanpa gulir di Full HD');
        await page.screenshot({path:path.join(out,`${width}x${height}-aktif.png`),fullPage:true});

        const room = active.jadwal_aktif[1].ruang[0], roomId = room.id;
        const selected = page.locator(`[data-active-room-id="${roomId}"]`), dialog = page.getByRole('dialog');
        await selected.click();
        await page.locator('#exam-detail-rows tr').first().waitFor();
        assert.ok(await dialog.isVisible());
        assert.equal(await page.locator('#exam-detail-rows tr').count(),rooms[roomId].peserta.length);
        assert.match(await page.locator('#exam-detail-subtitle').textContent(),/Tingkat 9/);
        assert.equal(await page.locator('#exam-detail-room-filter').isVisible(),false);
        assert.equal(await page.locator('#active-detail-summary').isVisible(),true);
        assert.ok((await page.locator('#exam-detail-rows').textContent()).includes('IX.A'));
        assert.ok(!(await page.locator('#exam-detail-rows').textContent()).includes('VIII.A'));
        assert.ok(requests.some(q => q === `?mode=aktif&ruang_id=${roomId}`));
        await page.screenshot({path:path.join(out,`${width}x${height}-rincian.png`)});

        const previous = requests.length;
        rooms[roomId].peserta[0].nama = 'Peserta Pembaruan Uji';
        room.ringkasan.selesai++;
        rooms[roomId].ruang[0].ringkasan.selesai = room.ringkasan.selesai;
        await page.clock.fastForward(5000);
        await page.getByText('Peserta Pembaruan Uji',{exact:true}).waitFor();
        assert.ok(requests.length > previous);
        assert.equal(await page.locator('#active-detail-selesai').textContent(),String(room.ringkasan.selesai));
        assert.equal(await cards.count(),13);
        await page.keyboard.press('Escape');
        await dialog.waitFor({state:'hidden'});
        await page.waitForFunction(id => document.activeElement.dataset.activeRoomId === String(id),roomId);
        await page.clock.fastForward(5000);
        await page.waitForFunction(() => document.getElementById('connection').textContent === 'Terhubung');
        assert.equal(requests.at(-1),'?mode=aktif');

        await selected.click();
        await page.locator('#exam-detail-rows tr').first().waitFor();
        active.jadwal_aktif = [active.jadwal_aktif[0]];
        active.ringkasan.ruang = 6;
        await page.clock.fastForward(5000);
        await dialog.waitFor({state:'hidden'});
        assert.equal(await cards.count(),6);

        await page.getByRole('button',{name:'Per Jadwal',exact:true}).click();
        await page.waitForFunction(() => document.getElementById('stat-total').textContent === '48');
        assert.equal(await page.locator('#schedule-layout').isVisible(),true);
        assert.equal(await page.locator('#active-view').isVisible(),false);
        await page.getByRole('button',{name:'Semua Ruang Aktif',exact:true}).click();
        await cards.last().waitFor();
        active.jadwal_aktif = [];
        active.ringkasan = {ruang:0,peserta:0,selesai:0,ruang_perlu_perhatian:0};
        await page.clock.fastForward(5000);
        await page.getByText('Tidak ada jadwal ujian yang sedang berlangsung.',{exact:true}).waitFor();
        assert.equal(await cards.count(),0);

        active = structuredClone(fixture);
        await page.clock.fastForward(5000);
        await selected.click();
        await page.locator('#exam-detail-rows tr').first().waitFor();
        status = 403;
        await page.clock.fastForward(5000);
        await page.getByText('Akses tidak aktif',{exact:true}).waitFor();
        assert.equal(await cards.count(),0);
        assert.equal(await dialog.isVisible(),false);
        assert.equal(await page.locator('#exam-detail-rows tr').count(),0);
        const stopped = requests.length;
        await page.clock.fastForward(10000);
        assert.equal(requests.length,stopped);
        assert.equal(peak,1);
        assert.deepEqual(errors,[]);
        results.push({width,height,layout,requests:requests.length});
        await page.close();
    }
} finally {
    await browser.close();
}
console.log(JSON.stringify({viewports:results.length,results}));
