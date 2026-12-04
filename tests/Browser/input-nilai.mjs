// Fixtures: NUSA_CAPTURE_NILAI_UI=1 NUSA_CAPTURE_NILAI_EXPORT=1 php artisan test --filter='InputNilaiFilterTest|StsManualTest|RaporStsTest|ImportNilaiExcelTest'
import assert from 'node:assert/strict';
import {readFile, mkdir} from 'node:fs/promises';
import {resolve, sep, extname} from 'node:path';
import {pathToFileURL} from 'node:url';

const playwright = await import(process.env.PLAYWRIGHT_MODULE ? pathToFileURL(process.env.PLAYWRIGHT_MODULE).href : 'playwright');
const browser = await (playwright.chromium || playwright.default.chromium).launch({headless:true,channel:process.env.PLAYWRIGHT_CHANNEL || undefined});
const output = resolve('storage/logs/input-nilai-audit');
await mkdir(output,{recursive:true});
try {
    const page = await browser.newPage(), errors = [], submissions = [];
    let asesmenKelas = false;
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/*', async route => {
        const request = route.request(), url = new URL(request.url());
        let name = url.pathname.match(/^\/audit\/([a-z-]+)$/)?.[1];
        if (url.pathname === '/input-nilai') {
            submissions.push({method:request.method(),params:Object.fromEntries(url.searchParams),body:request.postData()});
            name = request.method() === 'POST' || url.searchParams.get('komponen_nilai_id') ? 'selected' : url.searchParams.get('jenis_komponen') === 'sas_saj' ? 'empty' : 'filtered';
        }
        if (url.pathname === '/komponen-nilai/kolektif' && request.method() === 'POST') {
            submissions.push({method:request.method(),body:request.postData()});
            return route.fulfill({contentType:'text/html',body:'<p>Komponen tersimpan</p>'});
        }
        if (url.pathname === '/input-nilai/kolektif' && request.method() === 'GET') {
            submissions.push({method:request.method(),params:url.searchParams});
            name = asesmenKelas ? 'kolektif-asesmen-cbt' : 'kolektif';
        }
        if (url.pathname === '/input-nilai/kolektif' && request.method() === 'POST' && asesmenKelas) {
            return route.fulfill({json:{jumlah:2,kembali_draf:false,message:'2 nilai disimpan sebagai draf.'}});
        }
        if (url.pathname === '/input-nilai/kolektif/urutan' && request.method() === 'POST') {
            return route.fulfill({status:302,headers:{location:'/audit/urutan-komponen-tersimpan'}});
        }
        if (url.pathname === '/input-nilai/kolektif/impor-excel') {
            if (request.method() === 'POST') {
                return route.fulfill({status:302,headers:{location:'/audit/impor-pratinjau'}});
            }
            name = 'impor';
        } else if (/^\/input-nilai\/kolektif\/impor-excel\/[a-zA-Z0-9]{40}$/.test(url.pathname) && request.method() === 'POST') {
            return route.fulfill({status:302,headers:{location:'/audit/kolektif'}});
        }
        if (url.pathname.startsWith('/publikasi-nilai/')) {
            submissions.push({method:request.method(),body:request.postData()});
            name = 'selected';
        }
        if (/^\/input-nilai\/\d+\/sts-manual$/.test(url.pathname)) {
            submissions.push({method:request.method(),body:request.postData()});
            name = 'manual-final';
        }
        if (/^\/input-nilai\/\d+\/remedial-asesmen-kelas$/.test(url.pathname)) {
            if (request.method() === 'POST') {
                return route.fulfill({status:302,headers:{location:'/audit/remedial-asesmen-kelas-tersimpan'}});
            }
            name = 'remedial-asesmen-kelas';
        }
        if (/^\/input-nilai\/\d+\/remedial-sts(?:\/(?:\d+|kolektif))?$/.test(url.pathname)) {
            if (request.method() === 'POST') {
                const location = url.pathname.endsWith('/kolektif') ? '/audit/remedial-kolektif-tersimpan' : '/audit/remedial-tersimpan';
                return route.fulfill({status:302,headers:{location}});
            }
            name = url.searchParams.get('mode') === 'kolektif' ? 'remedial-kolektif'
                : url.searchParams.has('anggota_id') ? 'remedial-formulir' : 'remedial-daftar';
        }
        if (name) return route.fulfill({contentType:'text/html',body:await readFile(`storage/framework/testing/input-nilai/${name}.html`,'utf8')});
        const root = resolve('public'), path = resolve(root, '.' + decodeURIComponent(url.pathname));
        if (!path.startsWith(root + sep)) return route.abort();
        try { return route.fulfill({body:await readFile(path),contentType:({'.js':'text/javascript','.css':'text/css','.png':'image/png','.jpg':'image/jpeg','.woff2':'font/woff2'})[extname(path)] || 'application/octet-stream'}); }
        catch { return route.fulfill({status:404,body:''}); }
    });
    const sizes = [[320,740],[390,844],[768,900],[901,900],[981,900],[1024,900],[1280,900],[1366,900],[1920,1080]];
    for (const [width,height] of sizes) {
        await page.setViewportSize({width,height});
        for (const name of ['index','filtered','empty','selected','published','unsaved','wide','wide-published','predikat','no-students','manual-draft','manual-final','manual-cbt','exam-locked','exam-replacement']) {
            await page.goto(`http://localhost/audit/${name}`);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `Halaman melebar ${name}@${width}`);
            assert.ok(await page.locator('.grade-filter').evaluate(el => el.scrollWidth <= el.clientWidth + 1), `Filter melebar ${name}@${width}`);
            assert.ok(await page.getByRole('button',{name:'Buka nilai',exact:true}).isVisible());
            assert.equal(await page.locator('[data-grade-filter]').count(),5);
            assert.equal(await page.locator('#komponen_nilai_id').evaluate(el => el.required),false);
            const clipped = await page.locator('.grade-filter .button:visible, .grade-filter label, .grade-component-count').evaluateAll(els => els.filter(el => el.scrollWidth > el.clientWidth + 2 || el.scrollHeight > el.clientHeight + 2).map(el => el.textContent.trim()));
            assert.deepEqual(clipped,[],`Teks terpotong ${name}@${width}`);
            if (['selected','published','unsaved','wide','wide-published','predikat','manual-draft','manual-final','manual-cbt','exam-locked','exam-replacement'].includes(name)) {
                assert.ok(await page.locator('[data-grade-form]').isVisible());
                assert.equal(await page.locator('[data-grade-form] [name^="filter["]').count(),5);
                assert.equal(await page.locator('[data-grade-unsaved]').isVisible(),name === 'unsaved');
                const layout = await page.locator('.grade-workspace').evaluate(workspace => {
                    const overview = workspace.querySelector('.grade-overview'), entry = workspace.querySelector('.grade-entry');
                    const overviewBox = overview.getBoundingClientRect(), entryBox = entry.getBoundingClientRect();
                    const wrap = entry.querySelector('.table-wrap');
                    return {below:entryBox.top >= overviewBox.bottom,fullWidth:Math.abs(entryBox.width - workspace.clientWidth) <= 2,noHorizontalScroll:wrap.scrollWidth <= wrap.clientWidth + 1};
                });
                assert.ok(layout.below && layout.fullWidth, `Tabel harus di bawah dan selebar halaman ${name}@${width}`);
                assert.ok(layout.noHorizontalScroll, `Tabel masih perlu gulir ke kanan ${name}@${width}`);
                const borders = await page.locator('.grade-overview').evaluate(overview => {
                    const card = getComputedStyle(overview);
                    const head = getComputedStyle(overview.querySelector('.grade-overview-head'));
                    const facts = getComputedStyle(overview.querySelector('.grade-facts'));
                    const second = getComputedStyle(overview.querySelector('.grade-facts > div:nth-child(2)'));
                    return {outer:[card.borderTopWidth,card.borderRightWidth,card.borderBottomWidth,card.borderLeftWidth],radius:card.borderRadius,background:card.backgroundColor,accent:head.borderLeftWidth,top:facts.borderTopWidth,bottom:facts.borderBottomWidth,separator:second.borderLeftWidth};
                });
                assert.deepEqual(borders.outer,['1px','1px','1px','1px']);
                assert.equal(borders.radius,'8px');
                assert.equal(borders.background,'rgb(255, 255, 255)');
                assert.equal(borders.accent,'3px');
                assert.equal(borders.top,'1px');
                assert.equal(borders.bottom,'1px');
                if (width > 1100) assert.equal(borders.separator,'1px');
                const clippedGrade = await page.locator('.grade-overview, .grade-entry-head, .grade-table td, .grade-table th, .grade-save-actions .button:visible').evaluateAll(els => els.filter(el => el.scrollWidth > el.clientWidth + 2 || el.scrollHeight > el.clientHeight + 2).map(el => el.textContent.trim().slice(0,80)));
                assert.deepEqual(clippedGrade,[],`Teks/kolom terpotong ${name}@${width}`);
                if (name === 'exam-locked') {
                    assert.equal(await page.locator('[data-grade-value]').count(), 0);
                    assert.equal(await page.getByRole('button',{name:'Simpan nilai pengganti'}).count(), 0);
                }
                if (width > 900 && name !== 'exam-locked') {
                    const bounds = await page.locator('.grade-table').evaluate(table => {
                        const value = table.querySelector('[data-grade-value]'), note = value.closest('tr').querySelector('[name^="catatan["]');
                        const tableRect = table.getBoundingClientRect();
                        return [value,note].every(el => {const rect = el.getBoundingClientRect();return rect.width >= 65 && rect.left >= tableRect.left && rect.right <= tableRect.right;});
                    });
                    assert.ok(bounds,`Nilai dan catatan harus tampak penuh ${name}@${width}`);
                }
            }
            if ([390,1366].includes(width) && ['index','selected','empty'].includes(name)) {
                await page.evaluate(() => document.querySelector('.app-content').scrollTop = 0);
                await page.screenshot({path:`${output}/${name}-${width}.png`});
            }
            if ([390,981,1366].includes(width) && ['wide','wide-published','predikat','manual-draft','manual-final','manual-cbt','exam-locked','exam-replacement'].includes(name)) {
                await page.evaluate(() => {
                    const parent = document.querySelector('.app-content'), summary = document.querySelector('.grade-overview'), topbar = document.querySelector('.app-topbar');
                    const distance = summary.getBoundingClientRect().top - topbar.getBoundingClientRect().height - 16;
                    if (getComputedStyle(parent).overflowY === 'auto') parent.scrollTop += distance;
                    else window.scrollBy(0,distance);
                });
                await page.screenshot({path:`${output}/${name}-${width}.png`});
                if (width === 390) {
                    await page.evaluate(() => {
                        const entry = document.querySelector('.grade-entry'), topbar = document.querySelector('.app-topbar');
                        window.scrollBy(0,entry.getBoundingClientRect().top - topbar.getBoundingClientRect().height - 16);
                    });
                    await page.screenshot({path:`${output}/${name}-table-${width}.png`});
                }
            }
        }
    }
    await page.goto('http://localhost/audit/index');
    let navigation = page.waitForURL('**/input-nilai?**');
    await page.locator('#kelas_id').selectOption({label:'VIII.A Bilingual'});
    await navigation;
    assert.equal(submissions.at(-1).method,'GET');
    assert.ok(submissions.at(-1).params.kelas_id);
    assert.equal(submissions.at(-1).params.komponen_nilai_id,'');
    await page.locator('#komponen_nilai_id').selectOption({index:1});
    assert.equal(await page.locator('[data-grade-form]').count(),0);
    navigation = page.waitForURL('**/input-nilai?**');
    await page.getByRole('button',{name:'Buka nilai',exact:true}).click();
    await navigation;
    assert.ok(submissions.at(-1).params.komponen_nilai_id);
    await page.goto('http://localhost/audit/selected');
    const selectedComponent = await page.locator('#komponen_nilai_id').inputValue();
    navigation = page.waitForURL('**/input-nilai?**');
    await page.locator('#urut_tanggal').selectOption('terlama');
    await navigation;
    assert.equal(submissions.at(-1).params.urut_tanggal,'terlama');
    assert.equal(submissions.at(-1).params.komponen_nilai_id,selectedComponent);
    await page.goto('http://localhost/audit/selected');
    navigation = page.waitForURL('**/input-nilai?**');
    await page.locator('#jenis_komponen').selectOption('sts');
    await navigation;
    assert.equal(submissions.at(-1).params.komponen_nilai_id,'');
    assert.equal(submissions.at(-1).params.jenis_komponen,'sts');
    await page.goto('http://localhost/audit/selected');
    navigation = page.waitForURL('**/input-nilai?**');
    await page.locator('#tahun_pelajaran_id').selectOption({label:'2025/2026'});
    await navigation;
    assert.equal(submissions.at(-1).params.kelas_id,'');
    assert.equal(submissions.at(-1).params.komponen_nilai_id,'');
    await page.goto('http://localhost/audit/selected');
    const values = await page.locator('#filter-input-nilai select').evaluateAll(els => els.map(el => el.value));
    const grade = page.locator('[name^="nilai["]').first();
    await grade.fill('87,50');
    await page.locator('[data-grade-unsaved]').waitFor({state:'visible'});
    assert.equal(await page.locator('[data-grade-unsaved]').innerText(),'1 perubahan belum disimpan');
    const lastCount = submissions.length;
    page.once('dialog', dialog => dialog.dismiss());
    await page.locator('#kelas_id').selectOption({label:'VIII.D'});
    assert.equal(submissions.length,lastCount);
    assert.deepEqual(await page.locator('#filter-input-nilai select').evaluateAll(els => els.map(el => el.value)),values);
    assert.equal(await grade.inputValue(),'87,50');
    page.once('dialog', dialog => dialog.dismiss());
    await page.getByRole('link',{name:'Reset',exact:true}).click();
    assert.equal(submissions.length,lastCount);
    page.once('dialog', dialog => dialog.dismiss());
    await page.getByRole('button',{name:'Publikasikan nilai',exact:true}).click();
    assert.equal(submissions.length,lastCount);
    await grade.fill('80,00');
    assert.equal(await page.locator('[data-grade-unsaved]').isVisible(),false);
    await grade.fill('87,50');
    await page.locator('[name^="catatan["]').first().fill('Perubahan catatan');
    assert.equal(await page.locator('[data-grade-unsaved]').innerText(),'2 perubahan belum disimpan');
    const post = page.waitForRequest(request => request.method() === 'POST' && new URL(request.url()).pathname === '/input-nilai');
    await page.getByRole('button',{name:'Simpan sebagai draf',exact:true}).click();
    const request = await post;
    const body = new URLSearchParams(request.postData());
    assert.ok(body.get('filter[kelas_id]'));
    assert.equal(body.get('filter[jenis_komponen]'),'formatif');
    assert.ok([...body].some(([key,value]) => key.startsWith('nilai[') && value === '87,50'));
    await page.goto('http://localhost/audit/selected');
    await page.locator('[name^="nilai["]').first().fill('101');
    assert.ok(!(await page.locator('[data-grade-form]').evaluate(el => el.checkValidity())));
    await page.locator('[name^="nilai["]').first().fill('88,50');
    page.once('dialog', dialog => dialog.accept());
    navigation = page.waitForURL('**/input-nilai?**');
    await page.locator('#jenis_komponen').selectOption('sas_saj');
    await navigation;
    await page.getByText('Tidak ada komponen nilai yang sesuai',{exact:true}).waitFor();
    await page.goto('http://localhost/audit/predikat');
    await page.locator('[name^="predikat["]').first().selectOption('SB');
    assert.equal(await page.locator('[data-grade-unsaved]').innerText(),'1 perubahan belum disimpan');
    const predikatPost = page.waitForRequest(request => request.method() === 'POST' && new URL(request.url()).pathname === '/input-nilai');
    await page.getByRole('button',{name:'Simpan sebagai draf',exact:true}).click();
    assert.ok([...new URLSearchParams((await predikatPost).postData())].some(([key,value]) => key.startsWith('predikat[') && value === 'SB'));
    await page.goto('http://localhost/audit/manual-draft');
    const finalButton = page.getByRole('button',{name:'Finalisasi STS manual',exact:true});
    assert.ok(await finalButton.isEnabled());
    const manualGrade = page.locator('[name^="nilai["]').first();
    await manualGrade.fill('89,75');
    assert.ok(await finalButton.isDisabled());
    assert.ok(await page.locator('[data-sts-unsaved]').isVisible());
    const beforeManual = submissions.length;
    const denied = await page.locator('[data-sts-manual-form]').evaluate(form => !form.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true})));
    assert.equal(denied,true);
    assert.equal(submissions.length,beforeManual);
    await manualGrade.fill('88,50');
    assert.ok(await finalButton.isEnabled());
    page.once('dialog',dialog => dialog.dismiss());
    await finalButton.click();
    assert.equal(submissions.length,beforeManual);
    page.once('dialog',dialog => dialog.accept());
    const manualPost = page.waitForRequest(request => /\/input-nilai\/\d+\/sts-manual$/.test(new URL(request.url()).pathname));
    await finalButton.click();
    const manualBody = new URLSearchParams((await manualPost).postData());
    assert.equal(manualBody.get('_method'),'PATCH');
    assert.equal(manualBody.get('difinalisasi'),'1');
    assert.match(manualBody.get('sidik'),/^[a-f0-9]{64}$/);
    assert.equal(manualBody.get('filter[jenis_komponen]'),'sts');
    await page.goto('http://localhost/audit/manual-final');
    assert.ok(await page.getByRole('button',{name:'Jadikan draf STS',exact:true}).isVisible());

    await page.goto('http://localhost/audit/exam-replacement');
    const replacementScore = page.getByRole('textbox', {name:'Nilai Bima Contoh'});
    const replacementReason = page.getByRole('textbox', {name:'Alasan nilai pengganti Bima Contoh'});
    assert.equal(await page.getByRole('textbox',{name:'Nilai Alya Contoh'}).count(), 0);
    await replacementScore.fill('0');
    await replacementReason.fill('Ujian pengganti di kelas.');
    const replacementPost = page.waitForRequest(request => request.method() === 'POST' && new URL(request.url()).pathname === '/input-nilai');
    await page.getByRole('button',{name:'Simpan nilai pengganti'}).click();
    const replacementBody = new URLSearchParams((await replacementPost).postData());
    assert.deepEqual([...replacementBody].filter(([key]) => key.startsWith('nilai[')).map(([, value]) => value), ['0']);
    assert.deepEqual([...replacementBody].filter(([key]) => key.startsWith('catatan[')).map(([, value]) => value), ['Ujian pengganti di kelas.']);

    await page.goto('http://localhost/audit/kolektif');
    const collectiveIds = await page.locator('[data-bulk-selected]').evaluateAll(inputs => inputs.map(input => input.value));
    navigation = page.waitForURL('**/input-nilai/kolektif?**');
    await page.locator('#bulk-urut-tanggal').selectOption('terlama');
    await navigation;
    assert.equal(submissions.at(-1).params.get('urut_tanggal'),'terlama');
    assert.deepEqual(submissions.at(-1).params.getAll('komponen[]'),collectiveIds);

    for (const [width,height] of [[320,740],[390,844],[1366,900]]) {
        await page.setViewportSize({width,height});
        await page.goto('http://localhost/audit/komponen-kelas');
        const checked = page.locator('[data-kelompok-kelas]:visible input[name="guru_mata_pelajaran_ids[]"]');
        const all = page.getByRole('checkbox',{name:'Pilih semua kelas yang diampu'});
        const save = page.getByRole('button',{name:'Simpan komponen'});
        assert.equal(await checked.count(),2);
        assert.equal(await page.locator('[name="urutan"]').count(),0);
        assert.ok(await save.isDisabled());
        await checked.first().check();
        assert.equal(await all.evaluate(input => input.indeterminate),true);
        await all.click();
        const ids = await checked.evaluateAll(inputs => inputs.filter(input => input.checked).map(input => input.value));
        assert.equal(ids.length,2);
        await page.locator('#komponen-tahun').selectOption({label:'2025/2026'});
        assert.equal(await checked.count(),1);
        assert.ok(await page.getByRole('checkbox',{name:'VII.A',exact:true}).isVisible());
        assert.ok(await save.isDisabled());
        await page.locator('#komponen-tahun').selectOption({label:'2026/2027 (aktif)'});
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `Form melebar pada ${width}px`);
        const clipped = await page.locator('[data-kelompok-kelas]:visible .status-toggle span').evaluateAll(labels => labels.filter(label => label.scrollWidth > label.clientWidth + 1).map(label => label.textContent));
        assert.deepEqual(clipped,[],`Nama kelas terpotong pada ${width}px`);
        if (width !== 320) await page.screenshot({path:`${output}/komponen-kelas-${width}.png`});

        await page.locator('#semester').selectOption('ganjil');
        await page.locator('#jenis_komponen').selectOption('formatif');
        await page.locator('#nama').fill('Proyek lintas kelas');
        const submit = page.waitForRequest(request => request.method() === 'POST' && new URL(request.url()).pathname === '/komponen-nilai/kolektif');
        await save.click();
        const data = new URLSearchParams((await submit).postData());
        assert.deepEqual(data.getAll('guru_mata_pelajaran_ids[]'), ids);
        assert.equal(data.get('nama'),'Proyek lintas kelas');
        assert.equal(data.get('tanggal_penilaian'),'2026-10-04');
        assert.ok(!data.has('urutan'));
    }
    for (const [width,height] of [[320,740],[390,844],[1366,900]]) {
        await page.setViewportSize({width,height});
        for (const name of ['impor','impor-pratinjau','impor-kesalahan']) {
            await page.goto(`http://localhost/audit/${name}`);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `Halaman melebar ${name}@${width}`);
            const clipped = await page.locator('.page-header .button, .nilai-impor-upload input, .nilai-impor-upload button, .nilai-impor-konteks dd').evaluateAll(els => els.filter(el => el.scrollWidth > el.clientWidth + 2).map(el => el.textContent.trim()));
            assert.deepEqual(clipped,[],`Form impor terpotong ${name}@${width}`);
            if (name === 'impor-kesalahan') {
                assert.ok(await page.getByRole('button',{name:'Simpan sebagai draf'}).isDisabled());
                assert.ok(await page.getByText('Dikelola melalui CBT.',{exact:false}).isVisible());
            }
            if (name === 'impor-pratinjau' && width < 900) {
                const [lama, baru] = await page.locator('.nilai-impor-tabel tbody tr').first().locator('.nilai-impor-skor')
                    .evaluateAll(cells => cells.map(cell => ({x: cell.offsetLeft, y: cell.offsetTop})));
                assert.equal(lama.y, baru.y);
                assert.ok(lama.x < baru.x);
            }
            if (width !== 320) await page.screenshot({path:`${output}/${name}-${width}.png`});
        }
    }
    await page.goto('http://localhost/audit/kolektif');
    await page.getByRole('link',{name:'Impor Excel',exact:true}).click();
    const file = page.getByLabel('File Excel ekspor NUSA');
    await file.setInputFiles('storage/framework/testing/input-nilai/export-nilai.xlsx');
    const upload = page.waitForRequest(request => request.method() === 'POST' && new URL(request.url()).pathname === '/input-nilai/kolektif/impor-excel');
    await page.getByRole('button',{name:'Pratinjau impor'}).click();
    assert.match((await upload).headers()['content-type'], /multipart\/form-data/);
    await page.waitForURL('**/audit/impor-pratinjau');
    assert.ok(await page.getByText('92,45',{exact:true}).isVisible());
    const confirmImport = page.waitForRequest(request => request.method() === 'POST' && /\/impor-excel\/[a-zA-Z0-9]{40}$/.test(new URL(request.url()).pathname));
    await page.getByRole('button',{name:'Simpan sebagai draf'}).click();
    assert.deepEqual([...new URLSearchParams((await confirmImport).postData()).keys()], ['_token']);

    for (const [width,height] of [[320,740],[390,844],[1366,900]]) {
        await page.setViewportSize({width,height});
        await page.goto('http://localhost/audit/remedial-input');
        await page.getByRole('link',{name:'Catat Remedial STS',exact:true}).click();
        await page.getByRole('link',{name:'Catat remedial Bima Contoh',exact:true}).click();
        const grade = page.getByLabel('Nilai remedial',{exact:true});
        await grade.fill('86,50');
        await page.getByLabel('Tanggal remedial',{exact:true}).fill('2026-09-22');
        await page.getByLabel('Alasan / catatan remedial').fill('Siswa mengikuti remedial tertulis di kelas.');
        assert.equal(await page.locator('[data-remedial-preview]').textContent(), '86,50');
        const clipped = await page.locator('#form-remedial label, #form-remedial input:visible, #form-remedial .button, #form-remedial dt, .remedial-table td').evaluateAll(els => els.filter(el => el.scrollWidth > el.clientWidth + 2).map(el => el.textContent.trim()));
        assert.deepEqual(clipped,[],`Form remedial terpotong ${width}px`);
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `Halaman remedial melebar ${width}px`);
        if (width !== 320) await page.screenshot({path:`${output}/remedial-formulir-${width}.png`});

        const post = page.waitForRequest(request => request.method() === 'POST' && /\/remedial-sts\/\d+$/.test(new URL(request.url()).pathname));
        await page.getByRole('button',{name:'Simpan remedial',exact:true}).click();
        const body = new URLSearchParams((await post).postData());
        assert.equal(body.get('aksi'), 'simpan');
        assert.equal(body.get('nilai_remedial'), '86,50');
        assert.equal(body.get('tanggal_remedial'), '2026-09-22');
        assert.match(body.get('sidik'), /^[0-9a-f]{64}$/);
        await page.waitForURL('**/audit/remedial-tersimpan');
        assert.ok(await page.getByText('Remedial disimpan. Nilai STS yang dipakai: 86,50.',{exact:false}).isVisible());
        assert.ok(await page.getByRole('heading',{name:'Riwayat remedial: Bima Contoh'}).isVisible());

        await page.getByRole('link',{name:'Catat kolektif',exact:true}).click();
        const batchSave = page.getByRole('button',{name:'Simpan kolektif',exact:true});
        await page.locator('[data-remedial-simpan]:disabled').waitFor({state:'visible'});
        assert.ok(await batchSave.isDisabled());
        await page.getByLabel('Nilai remedial Alya Contoh',{exact:true}).fill('0');
        await page.getByLabel('Nilai remedial Alya Contoh',{exact:true}).press('Enter');
        const nilaiBima = page.getByLabel('Nilai remedial Bima Contoh',{exact:true});
        assert.ok(await nilaiBima.evaluate(input => document.activeElement === input));
        await nilaiBima.fill('86,50');
        await page.getByLabel('Tanggal remedial',{exact:true}).fill('2026-09-22');
        await page.getByLabel('Alasan bersama',{exact:true}).fill('Siswa mengikuti remedial tertulis pada sesi yang sama.');
        assert.deepEqual(await page.locator('[data-remedial-kolektif] output').allTextContents(),['100,00','86,50']);
        assert.equal(await page.locator('[data-remedial-jumlah]').textContent(),'2 siswa diisi');
        const batchOverflow = await page.locator('.remedial-mode .button, [data-remedial-kolektif] label:visible, [data-remedial-kolektif] input:visible, [data-remedial-kolektif] td, [data-remedial-kolektif] .button').evaluateAll(els => els.filter(el => el.scrollWidth > el.clientWidth + 2).map(el => el.textContent.trim()));
        assert.deepEqual(batchOverflow,[],`Tabel remedial kolektif terpotong ${width}px`);
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `Halaman remedial kolektif melebar ${width}px`);
        if (width !== 320) await page.screenshot({path:`${output}/remedial-kolektif-${width}.png`});

        const batchPost = page.waitForRequest(request => request.method() === 'POST' && /\/remedial-sts\/kolektif$/.test(new URL(request.url()).pathname));
        await batchSave.click();
        const batchBody = new URLSearchParams((await batchPost).postData());
        assert.deepEqual([...batchBody].filter(([key]) => key.endsWith('[nilai_remedial]')).map(([,value]) => value), ['0','86,50']);
        assert.equal(batchBody.get('tanggal_remedial'), '2026-09-22');
        await page.waitForURL('**/audit/remedial-kolektif-tersimpan');
        assert.ok(await page.getByText('Remedial dicatat untuk 2 siswa. 1 nilai STS berubah.',{exact:false}).isVisible());

        await page.goto('http://localhost/audit/remedial-sumber-kolektif');
        const manual = page.getByRole('row').filter({hasText:'Bima Contoh'});
        const sumber = manual.locator('[data-label="Nilai awal"]');
        assert.match(await sumber.textContent(), /51,13\s+Nilai pengganti manual/);
        assert.ok(await manual.getByRole('textbox',{name:'Nilai remedial Bima Contoh'}).isVisible());
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `Sumber nilai melebar ${width}px`);
        if (width !== 320) await page.screenshot({path:`${output}/remedial-sumber-${width}.png`});

        await page.goto('http://localhost/audit/remedial-verifikasi-kolektif');
        const terkunci = page.getByRole('row').filter({hasText:'Bima Contoh'});
        assert.match(await terkunci.locator('[data-label="Nilai awal"]').textContent(), /51,13\s+Sumber belum terverifikasi/);
        assert.ok(await terkunci.getByText('Nilai awal berbeda dari hasil CBT. Perlu verifikasi.').isVisible());
        assert.equal(await terkunci.getByRole('textbox').count(), 0);
        const labelOverflow = await page.locator('.remedial-table td, .remedial-sumber').evaluateAll(els => els.filter(el => el.scrollWidth > el.clientWidth + 2).map(el => el.textContent.trim()));
        assert.deepEqual(labelOverflow,[],`Angka atau status verifikasi terpotong ${width}px`);
    }

    for (const [width,height] of [[320,740],[390,844],[1366,900]]) {
        await page.setViewportSize({width,height});
        await page.goto('http://localhost/audit/urutan-komponen');
        const buka = page.getByRole('button',{name:'Atur urutan',exact:true});
        const editor = page.getByRole('dialog',{name:'Atur urutan komponen',exact:true});
        const simpan = editor.getByRole('button',{name:'Simpan urutan',exact:true});
        const pageCell = page.locator('[data-bulk-cell]').first();
        const nilaiAwal = await pageCell.inputValue();
        await pageCell.fill(nilaiAwal === '26' ? '27' : '26');
        let warning;
        page.once('dialog', async dialog => { warning = dialog.message(); await dialog.accept(); });
        await buka.click();
        assert.match(warning, /nilai yang belum disimpan/);
        assert.equal(await editor.isVisible(), false);
        await pageCell.fill(nilaiAwal);

        await buka.click();
        assert.ok(await editor.isVisible());
        const order = () => editor.locator('input[name="urutan[]"]').evaluateAll(els => els.map(el => el.value));
        const awal = await order();
        assert.equal(awal.length,5);
        assert.equal(await editor.locator('input[type="number"]').count(),0);
        assert.ok(await simpan.isDisabled());
        assert.match(await editor.getByRole('link',{name:'Unduh panduan'}).getAttribute('href'), /\/panduan\/urutan-komponen-nilai\.txt$/);
        const formatif = editor.locator('[data-bulk-order-list]').first().locator('[data-bulk-order-item]');
        const sumatif = editor.locator('[data-bulk-order-list]').last().locator('[data-bulk-order-item]');
        assert.ok(await formatif.first().getByRole('button',{name:/ke kiri$/}).isDisabled());
        assert.ok(await formatif.last().getByRole('button',{name:/ke kanan$/}).isDisabled());
        if (width === 1366) {
            await formatif.last().locator('[data-bulk-order-grip]').dragTo(sumatif.first());
            assert.deepEqual(await order(),awal);
            await formatif.last().locator('[data-bulk-order-grip]').dragTo(formatif.nth(1),{targetPosition:{x:8,y:14}});
        } else {
            await formatif.last().getByRole('button',{name:/ke kiri$/}).click();
        }
        assert.deepEqual(await order(),[awal[0],awal[2],awal[1],awal[3],awal[4]]);
        assert.ok(await simpan.isEnabled());
        await editor.getByRole('button',{name:'Batal',exact:true}).click();
        await editor.waitFor({state:'hidden'});
        await buka.click();
        assert.deepEqual(await order(),awal);
        await formatif.last().getByRole('button',{name:/ke kiri$/}).click();
        await sumatif.last().getByRole('button',{name:/ke kiri$/}).click();
        assert.ok(await editor.evaluate(el => el.scrollWidth <= el.clientWidth + 1),`Editor urutan melebar pada ${width}px`);
        const terpotong = await editor.locator('.bulk-order-item-heading strong, h2, h3, .button:visible').evaluateAll(els => els.filter(el => el.clientWidth && el.scrollWidth > el.clientWidth + 2).map(el => el.textContent.trim()));
        assert.deepEqual(terpotong,[],`Isi editor urutan terpotong pada ${width}px`);
        if (width !== 320) await page.screenshot({path:`${output}/urutan-komponen-${width}.png`});
        const pulse = page.waitForRequest(request => request.method() === 'POST' && new URL(request.url()).pathname === '/input-nilai/kolektif/urutan');
        await simpan.click();
        const body = new URLSearchParams((await pulse).postData());
        assert.equal(body.get('_method'),'PATCH');
        assert.deepEqual(body.getAll('urutan[]'),[awal[0],awal[2],awal[1],awal[4],awal[3]]);
        await page.waitForURL('**/audit/urutan-komponen-tersimpan');
        assert.equal(await page.locator('#bulk-urut-tanggal').inputValue(),'tersimpan');
    }

    asesmenKelas = true;
    for (const [width,height] of [[390,844],[1366,900]]) {
        await page.setViewportSize({width,height});
        await page.goto('http://localhost/audit/kolektif-asesmen-pilih');
        const asesmen = page.getByRole('checkbox',{name:/Sumatif Bangun Ruang Sisi Lengkung/});
        const formatif = page.getByRole('checkbox',{name:/Bilangan Biner/});
        assert.ok(await asesmen.isEnabled());
        assert.ok(await page.getByRole('checkbox',{name:/Sumatif Tengah Semester/}).isDisabled());
        await asesmen.check();
        await formatif.check();
        const dipilih = await asesmen.inputValue();
        const navigasi = page.waitForRequest(req => req.method() === 'GET' && new URL(req.url()).pathname === '/input-nilai/kolektif');
        await page.getByRole('button',{name:'Buka tabel nilai',exact:true}).click();
        assert.ok(new URL((await navigasi).url()).searchParams.getAll('komponen[]').includes(dipilih));
        const nilai = page.locator('[data-bulk-cell][data-asesmen-kelas]');
        const alasan = page.getByRole('textbox',{name:/Alasan ujian manual/});
        const simpan = page.getByRole('button',{name:'Simpan semua sebagai draf',exact:true});
        await nilai.waitFor({state:'visible'});
        assert.equal(await nilai.count(),1);
        assert.ok(await page.getByText('Belum masuk nilai CBT',{exact:true}).isVisible());
        assert.ok(await page.getByText('CBT atau susulan aktif',{exact:true}).isVisible());
        await nilai.fill('0');
        await simpan.click();
        assert.equal(await page.evaluate(() => document.activeElement.hasAttribute('data-bulk-manual-reason')),true);
        await alasan.fill('Sudah mengerjakan ujian tertulis.');
        await page.locator('[data-bulk-cell]:not([data-asesmen-kelas])').first().fill('88');
        const pulse = page.waitForRequest(req => req.method() === 'POST' && new URL(req.url()).pathname === '/input-nilai/kolektif');
        await simpan.click();
        const {perubahan} = (await pulse).postDataJSON();
        assert.equal(perubahan.length,2);
        const selManual = perubahan.find(sel => sel.komponen_nilai_id === dipilih);
        assert.equal(selManual.nilai,'0');
        assert.equal(selManual.asesmen_kelas_id,await nilai.getAttribute('data-asesmen-kelas'));
        assert.equal(selManual.alasan_ujian_manual,'Sudah mengerjakan ujian tertulis.');
        await page.getByText('2 nilai disimpan sebagai draf.',{exact:true}).waitFor();
        assert.equal(await nilai.inputValue(),'0,00');
        assert.ok(await simpan.isDisabled());
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
        const terpotong = await page.locator('.bulk-grade-source span:not(.sr-only)').evaluateAll(
            els => els.filter(el => el.scrollWidth > el.clientWidth + 1).map(el => el.textContent.trim()),
        );
        assert.deepEqual(terpotong,[],`Status Asesmen Kelas terpotong pada ${width}px`);
        await nilai.scrollIntoViewIfNeeded();
        await page.screenshot({path:`${output}/kolektif-asesmen-cbt-${width}.png`});
    }

    for (const [width,height] of [[390,844],[1366,900]]) {
        await page.setViewportSize({width,height});
        await page.goto('http://localhost/audit/kolektif-asesmen-cbt');
        await page.getByRole('link',{name:/^Catat remedial kolektif:/}).click();
        const judul = page.getByRole('heading',{name:'Remedial Asesmen Kelas CBT',exact:true});
        assert.ok(await judul.isVisible());
        const alya = page.getByRole('textbox',{name:'Nilai remedial Alya Contoh'});
        const bima = page.getByRole('textbox',{name:'Nilai remedial Bima Contoh'});
        const simpan = page.getByRole('button',{name:'Simpan kolektif',exact:true});
        assert.ok(await simpan.isDisabled());
        assert.equal(await page.locator('[data-remedial-kolektif-nilai]').count(),2);
        assert.ok(await page.getByText('Nilai ini belum terverifikasi sebagai hasil CBT asesmen ini.',{exact:true}).isVisible());
        await alya.fill('82,25');
        await alya.press('Enter');
        assert.ok(await bima.evaluate(el => el === document.activeElement));
        await bima.fill('60');
        assert.equal(await page.getByRole('row').filter({hasText:'Alya Contoh'}).locator('output').textContent(),'82,25');
        assert.equal(await page.getByRole('row').filter({hasText:'Bima Contoh'}).locator('output').textContent(),'84,00');
        await page.getByRole('textbox',{name:'Alasan bersama'}).fill('Remedial tertulis di kelas.');
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),`Remedial kelas meluap pada ${width}px`);
        const clipped = await page.locator('.remedial-table td, .remedial-batch-fields label').evaluateAll(
            els => els.filter(el => el.scrollWidth > el.clientWidth + 2).map(el => el.textContent.trim()),
        );
        assert.deepEqual(clipped,[],`Teks remedial kelas terpotong pada ${width}px`);
        await judul.scrollIntoViewIfNeeded();
        await page.screenshot({path:`${output}/remedial-asesmen-kelas-${width}.png`});
        const pulse = page.waitForRequest(req => req.method() === 'POST' && /\/remedial-asesmen-kelas$/.test(new URL(req.url()).pathname));
        await simpan.click();
        const body = new URLSearchParams((await pulse).postData());
        assert.deepEqual([...body].filter(([key]) => key.endsWith('[nilai_remedial]')).map(([,value]) => value),['82,25','60']);
        await page.waitForURL('**/audit/remedial-asesmen-kelas-tersimpan');
        assert.ok(await page.getByText(/Remedial dicatat untuk 2 siswa/).isVisible());
        assert.ok(await page.getByRole('link',{name:'Riwayat remedial Alya Contoh'}).isVisible());
    }

    assert.deepEqual(errors,[]);
    console.log(JSON.stringify({result:'passed',widths:sizes.map(([width]) => width),pages:32,checks:['filters','direct-component','empty-state','no-overflow','horizontal-overview','full-width-table','no-table-horizontal-scroll','32-students','predikat-input','dependent-year-class','date-sort','collective-date-sort','component-creation','unsaved-cancel','unsaved-confirm','save-filters','decimal-input','publication-guard','sts-manual-dirty-guard','sts-manual-confirmation','sts-manual-submit','excel-upload','excel-preview','excel-confirmation','sts-remedial-preview','sts-remedial-submit','sts-remedial-kolektif','sts-remedial-sumber','sts-remedial-verifikasi','component-order-arrows','component-order-drag','component-order-guide','component-order-save','class-cbt-checkbox','class-cbt-locked-rows','class-cbt-manual-save','class-cbt-remedial-preview','class-cbt-remedial-batch-submit']}));
} finally { await browser.close(); }
