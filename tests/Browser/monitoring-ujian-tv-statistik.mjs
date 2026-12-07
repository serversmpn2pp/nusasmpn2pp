import assert from 'node:assert/strict';
import {mkdir, readFile} from 'node:fs/promises';
import path from 'node:path';
import {pathToFileURL} from 'node:url';

const {chromium} = await import(pathToFileURL(process.env.PLAYWRIGHT_MODULE).href);
const folder = path.resolve('storage/framework/testing/exam-tv'), out = path.resolve('storage/logs/exam-tv-statistik');
const fixture = name => readFile(path.join(folder, name), 'utf8');
const html = await fixture('index.html'), webHtml = await fixture('hasil-statistik.html');
const aktif = JSON.parse(await fixture('aktif.json')), skor = JSON.parse(await fixture('statistik.json'));
const peringkatTingkat = JSON.parse(await fixture('peringkat-tingkat.json')), peringkatKelas = JSON.parse(await fixture('peringkat-kelas.json'));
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
        const errors = [], queries = [], rankRequests = [];
        let ended = false, status = 200, rankStatus = 401, next = structuredClone(skor);
        const other = {id:'a'.repeat(64), nama:'Informatika', jam:'07:00 - 08:00', tanggal:skor.ujian.tanggal};
        next.pilihan_ujian.push({id:other.id,label:'Informatika | 07:00'});
        page.on('pageerror', error => errors.push(error.message));
        await page.route('http://localhost/**', async route => {
            const url = new URL(route.request().url());
            if (url.pathname === '/monitoring-ujian-tv') return route.fulfill({contentType:'text/html', body:html});
            if (url.pathname === '/monitoring-ujian-tv/peringkat') {
                assert.equal(route.request().method(), 'GET');
                rankRequests.push(url.searchParams);
                const json = rankStatus === 200 ? (url.searchParams.has('kelas_id') ? peringkatKelas : peringkatTingkat) : {message:'Dibatasi'};
                return route.fulfill({status:rankStatus,json});
            }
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
        assert.equal(rankRequests.length, 0);
        const chart = page.locator('#score-chart');
        assert.ok(await chart.evaluate(canvas => {
            const pixels = canvas.getContext('2d').getImageData(0,0,canvas.width,canvas.height).data;
            let rendered = 0;
            for (let i=3; i<pixels.length; i+=4) if (pixels[i]) rendered++;
            return rendered > 150;
        }), 'Grafik batang kosong');
        const geometry = await page.evaluate(() => ({width:document.documentElement.scrollWidth,height:document.documentElement.scrollHeight}));
        assert.ok(geometry.width <= width + 1);
        if (width >= 1366) assert.ok(geometry.height <= height + 1, `Tampilan tingkat perlu muat dalam satu layar: ${geometry.height}px pada ${width}x${height}`);
        await page.screenshot({path:path.join(out,width+'x'+height+'-tingkat.png'),fullPage:true});

        const rank = page.getByRole('dialog',{name:'Peringkat nilai',exact:true});
        const gradeButton = page.getByRole('button',{name:'Lihat peringkat Tingkat IX',exact:true});
        const rankRows = page.locator('[data-rank-row]');
        const positions = () => rankRows.locator('td:first-child').allTextContents();
        await gradeButton.click();
        await rank.getByText('Masuk dengan akun yang berizin untuk melihat peringkat.',{exact:true}).waitFor();
        assert.equal(await rank.getByRole('link',{name:'Masuk NUSA'}).getAttribute('target'),'_blank');
        assert.equal(await rankRows.count(),0);
        rankStatus = 200;
        await rank.getByRole('button',{name:'Periksa lagi'}).click();
        await rank.getByText('12 siswa di tengah tidak ditampilkan',{exact:true}).waitFor();
        assert.deepEqual(await positions(),['1','2','3','4','5','18','19','20']);
        assert.equal(await rank.locator('.score-rank-tie').count(),2);
        assert.equal(rankRequests.at(-1).get('jadwal_id'),String(skor.tingkat[1].id));
        assert.equal(rankRequests.at(-1).get('ujian_nilai'),skor.ujian.id);
        assert.equal(rankRequests.at(-1).get('kelas_id'),null);
        const modalFits = await rank.evaluate(dialog => {
            const bounds = dialog.getBoundingClientRect();
            return bounds.left >= 0 && bounds.right <= innerWidth && bounds.top >= 0 && bounds.bottom <= innerHeight
                && dialog.querySelector('.score-rank-scroll').scrollWidth <= dialog.querySelector('.score-rank-scroll').clientWidth + 1;
        });
        assert.ok(modalFits, 'Modal peringkat harus muat pada ukuran layar ini');
        await page.screenshot({path:path.join(out,width+'x'+height+'-peringkat.png')});
        const requestedRanks = rankRequests.length;
        next.tingkat[1].ringkasan.rata_rata = 87.19;
        await page.clock.fastForward(5000);
        await page.locator('#score-view').getByText('87,19',{exact:true}).waitFor();
        assert.equal(rankRequests.length, requestedRanks, 'Polling statistik tidak memuat rincian peringkat');
        assert.ok(!(await page.locator('#score-view').textContent()).includes('Siswa Uji Monitoring'));
        await page.keyboard.press('Escape');
        await rank.waitFor({state:'hidden'});
        assert.equal(await rankRows.count(),0, 'Nama harus dihapus dari DOM saat modal ditutup');
        assert.ok(await gradeButton.evaluate(button => document.activeElement === button));

        await page.getByRole('button',{name:'Per Kelas',exact:true}).click();
        assert.ok(await page.getByRole('heading',{name:'VIII.A Bilingual',exact:true}).isVisible());
        assert.equal(await page.locator('.score-card').count(), 2);
        const classButton = page.getByRole('button',{name:'Lihat peringkat VIII.B',exact:true});
        rankStatus = 403;
        await classButton.click();
        await rank.getByText('Akun ini tidak berizin melihat peringkat pada cakupan yang dipilih.',{exact:true}).waitFor();
        assert.equal(await rankRows.count(),0);
        await rank.getByRole('button',{name:'Tutup peringkat'}).click();
        rankStatus = 200;
        await classButton.click();
        await rank.getByText('3 teratas',{exact:true}).waitFor();
        assert.deepEqual(await positions(),['1','2','3']);
        assert.equal(rankRequests.at(-1).get('kelas_id'),String(skor.tingkat[0].kelas[1].id));
        assert.equal(rankRequests.at(-1).get('jadwal_id'),String(skor.tingkat[0].id));
        assert.ok(await rank.locator('#score-rank-gap').isHidden());
        assert.ok(await rank.locator('#score-rank-bottom').isHidden());
        await rank.getByRole('button',{name:'Tutup peringkat'}).click();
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
        await page.getByRole('button',{name:'Per Tingkat',exact:true}).click();
        await gradeButton.click();
        await rank.getByText('12 siswa di tengah tidak ditampilkan',{exact:true}).waitFor();
        status = 403;
        await page.clock.fastForward(5000);
        await page.getByText('Akses tidak aktif',{exact:true}).waitFor();
        assert.equal(await page.locator('.score-card').count(),0);
        assert.equal(await page.locator('#score-exam option').count(),0);
        assert.ok(await rank.isHidden());
        assert.equal(await rankRows.count(),0);
        assert.deepEqual(errors, []);
        results.push({width,height,geometry,queries:queries.length,rankRequests:rankRequests.length});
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
