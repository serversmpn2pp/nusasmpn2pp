(() => {
    document.querySelectorAll('[data-bulk-workspace]').forEach(pasangLayarPenuh);

    function pasangLayarPenuh(workspace) {
        const toggle = workspace.querySelector('[data-bulk-fullscreen-toggle]');
        if (!toggle) return;
        const buka = toggle.querySelector('[data-bulk-expand-label]');
        const tutup = toggle.querySelector('[data-bulk-exit-label]');
        const konten = workspace.closest('.app-content');
        const latar = [];
        let posisi;
        let berpindah = false;

        function tampilkan(mode) {
            if (workspace.dataset.bulkFullscreen === mode) return;
            if (mode) {
                // Keep the original table in place; make controls outside it unfocusable.
                for (let bagian = workspace; bagian !== document.body; bagian = bagian.parentElement) {
                    for (const saudara of bagian.parentElement.children) {
                        if (saudara !== bagian && !saudara.inert) {
                            saudara.inert = true;
                            latar.push(saudara);
                        }
                    }
                }
                workspace.dataset.bulkFullscreen = mode;
                workspace.setAttribute('role', 'dialog');
                workspace.setAttribute('aria-modal', 'true');
            } else {
                delete workspace.dataset.bulkFullscreen;
                workspace.removeAttribute('role');
                workspace.removeAttribute('aria-modal');
                latar.splice(0).forEach(element => { element.inert = false; });
                if (posisi) {
                    if (konten) konten.scrollTop = posisi.konten;
                    window.scrollTo(0, posisi.halaman);
                    posisi = null;
                }
            }
            buka.hidden = !!mode;
            tutup.hidden = !mode;
            toggle.title = mode ? 'Keluar layar penuh' : 'Layar penuh';
            toggle.focus({preventScroll: true});
        }

        toggle.hidden = false;
        toggle.addEventListener('click', async () => {
            if (berpindah) return;
            berpindah = true;
            try {
                if (document.fullscreenElement === workspace) {
                    await document.exitFullscreen().catch(() => {});
                } else if (workspace.dataset.bulkFullscreen) {
                    tampilkan(undefined);
                } else {
                    posisi = {konten: konten?.scrollTop, halaman: window.scrollY};
                    if (document.fullscreenEnabled && workspace.requestFullscreen) {
                        try {
                            await workspace.requestFullscreen();
                            return;
                        } catch {
                            // Embedded browsers can still fill the current viewport.
                        }
                    }
                    tampilkan('viewport');
                }
            } finally {
                berpindah = false;
            }
        });
        document.addEventListener('fullscreenchange', () => {
            if (document.fullscreenElement === workspace) tampilkan('native');
            else if (workspace.dataset.bulkFullscreen === 'native') tampilkan(undefined);
        });
        workspace.addEventListener('keydown', event => {
            if (!workspace.dataset.bulkFullscreen) return;
            event.stopPropagation();
            if (event.key === 'Escape' && !event.defaultPrevented) {
                event.preventDefault();
                toggle.click();
            }
        });
    }
})();
