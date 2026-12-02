// Perencanaan rute: pilihan "Lokasi saya sekarang" membaca posisi dari browser tepat sebelum form
// dikirim. Koordinat dibulatkan ke 4 desimal (sekitar 11 m) dan tidak disimpan di server.
const form = document.querySelector('[data-rencana-form]');

if (form) {
    const pilih = form.querySelector('[data-pilih-mulai]');
    const lat = form.querySelector('[data-lat]');
    const lng = form.querySelector('[data-lng]');
    const kabar = form.querySelector('[data-kabar-lokasi]');
    const tombol = form.querySelector('button[type="submit"]');
    const daftarTujuan = form.querySelector('[data-daftar-tujuan]');
    const cariTujuan = form.querySelector('[data-cari-tujuan]');
    const statusTujuan = form.querySelector('[data-tujuan-status]');
    const kosongkanTujuan = form.querySelector('[data-kosongkan-tujuan]');
    const pratinjauTujuan = form.closest('.rencana')?.querySelector('[data-pratinjau-daftar]');
    const pesanPratinjauKosong = form.closest('.rencana')?.querySelector('[data-pratinjau-kosong]');
    const radioDurasiKustom = form.querySelector('[data-durasi-custom-radio]');
    const inputDurasiKustom = form.querySelector('[data-durasi-custom-input]');

    const perbaruiPratinjauTujuan = () => {
        if (!daftarTujuan || !pratinjauTujuan) return;

        const terpilih = daftarTujuan.querySelectorAll('input[name="tujuan[]"]:checked');
        pratinjauTujuan.replaceChildren();

        terpilih.forEach((checkbox, index) => {
            const item = checkbox.closest('[data-tujuan-item]');
            if (!item) return;

            const baris = document.createElement('div');
            baris.className = 'slip__baris';
            const nama = document.createElement('span');
            nama.append(`${index + 1}. `);
            const tautan = document.createElement('a');
            tautan.href = item.dataset.tujuanUrl;
            tautan.textContent = item.dataset.tujuanNama;
            nama.append(tautan);

            const titik = document.createElement('span');
            titik.className = 'titik-titik';
            const kategori = document.createElement('span');
            kategori.className = 'kanan';
            kategori.textContent = item.dataset.tujuanKategori;
            baris.append(nama, titik, kategori);
            pratinjauTujuan.append(baris);
        });

        pratinjauTujuan.hidden = terpilih.length === 0;
        if (pesanPratinjauKosong) pesanPratinjauKosong.hidden = terpilih.length > 0;
    };

    if (daftarTujuan && pratinjauTujuan) {
        daftarTujuan.addEventListener('change', (event) => {
            if (event.target.matches('input[name="tujuan[]"]')) perbaruiPratinjauTujuan();
        });
        perbaruiPratinjauTujuan();
    }

    if (radioDurasiKustom && inputDurasiKustom) {
        radioDurasiKustom.addEventListener('change', () => {
            inputDurasiKustom.disabled = !radioDurasiKustom.checked;
        });
    }

    const tulis = (teks) => {
        kabar.hidden = !teks;
        kabar.textContent = teks;
    };

    const aturKabar = () => {
        if (pilih.value !== 'lokasi') {
            tulis('');
            return;
        }
        tulis(navigator.geolocation
            ? 'Browser akan meminta izin membaca lokasimu saat rute disusun.'
            : 'Browser ini tidak bisa membaca lokasi. Pilih tempat awal dari daftar.');
    };
    pilih.addEventListener('change', aturKabar);

    if (cariTujuan && daftarTujuan) {
        let timer = null;
        let controller = null;

        const tampilkanTujuan = (slugs = null) => {
            daftarTujuan.querySelectorAll('[data-tujuan-item]').forEach((item) => {
                item.hidden = slugs === null
                    ? !item.dataset.tujuanItem.includes(cariTujuan.value.trim().toLocaleLowerCase('id'))
                    : !slugs.has(item.dataset.tujuanSlug);
            });
        };

        cariTujuan.addEventListener('input', () => {
            const kata = cariTujuan.value.trim();
            if (timer !== null) clearTimeout(timer);
            controller?.abort();

            if (kata.length < 2) {
                if (statusTujuan) statusTujuan.textContent = '';
                tampilkanTujuan();
                return;
            }

            if (statusTujuan) statusTujuan.textContent = 'Mencari tempat yang cocok...';
            tampilkanTujuan(new Set());
            timer = setTimeout(async () => {
                controller = new AbortController();
                try {
                    const url = new URL(cariTujuan.dataset.url, window.location.origin);
                    url.searchParams.set('q', kata);
                    url.searchParams.set('jenis', 'tempat');
                    const response = await fetch(url, {
                        signal: controller.signal,
                        headers: { Accept: 'application/json' },
                    });
                    if (!response.ok) throw new Error(`HTTP ${response.status}`);
                    const data = await response.json();
                    const slugs = new Set((data.saran ?? []).map((saran) => saran.slug));
                    tampilkanTujuan(slugs);
                    if (statusTujuan) {
                        statusTujuan.textContent = slugs.size
                            ? `${slugs.size} tempat cocok ditemukan.`
                            : 'Belum ada tempat yang cocok.';
                    }
                } catch (error) {
                    if (error.name === 'AbortError') return;
                    tampilkanTujuan(new Set());
                    if (statusTujuan) statusTujuan.textContent = 'Pencarian tempat tidak tersedia. Coba lagi.';
                }
            }, 250);
        });

        kosongkanTujuan.addEventListener('click', () => {
            daftarTujuan.querySelectorAll('input[name="tujuan[]"]').forEach((checkbox) => {
                checkbox.checked = false;
            });
            perbaruiPratinjauTujuan();
            cariTujuan.value = '';
            if (statusTujuan) statusTujuan.textContent = '';
            if (timer !== null) clearTimeout(timer);
            controller?.abort();
            daftarTujuan.querySelectorAll('[data-tujuan-item]').forEach((item) => {
                item.hidden = false;
            });
            cariTujuan.focus();
        });
    }

    form.addEventListener('submit', (e) => {
        // tempat awal dari daftar: koordinat lama tidak ikut dikirim
        lat.disabled = lng.disabled = pilih.value !== 'lokasi';
        if (pilih.value !== 'lokasi') return;

        e.preventDefault();
        if (!navigator.geolocation) {
            aturKabar();
            pilih.focus();
            return;
        }

        tombol.disabled = true;
        tulis('Membaca lokasimu...');
        navigator.geolocation.getCurrentPosition(
            (pos) => {
                lat.value = pos.coords.latitude.toFixed(4);
                lng.value = pos.coords.longitude.toFixed(4);
                form.submit();
            },
            (galat) => {
                tombol.disabled = false;
                tulis(galat.code === galat.PERMISSION_DENIED
                    ? 'Izin lokasi ditolak. Izinkan akses lokasi di pengaturan browser, atau pilih tempat awal dari daftar.'
                    : 'Lokasimu belum terbaca. Coba lagi, atau pilih tempat awal dari daftar.');
                pilih.focus();
            },
            { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 },
        );
    });
}
