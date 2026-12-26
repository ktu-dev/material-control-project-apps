{{--
    Tombol "Log Activity" + popup-nya.
    Pakai: @include('log-activity._tombol', ['modul' => 'Berita Acara'])
--}}
<div x-data="logActivity({{ \Illuminate\Support\Js::from(url('/log-activity') . '?' . http_build_query(['modul' => $modul])) }}, {{ in_array($modul, ['Request Material', 'MTO Breakdown'], true) ? 'true' : 'false' }})">
    <button type="button" @click="buka()"
        class="inline-flex w-full items-center justify-center gap-2 rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition-colors hover:bg-slate-100">
        <i class="bi bi-clock-history"></i> Log Activity
    </button>

    <dialog x-ref="logDlg" @click="if ($event.target === $refs.logDlg) $refs.logDlg.close()"
        class="w-[calc(100%-1.5rem)] max-w-lg rounded-xl p-0 text-left shadow-xl backdrop:bg-black/40"
        style="border:0; outline:none; position:fixed; top:50%; left:50%; margin:0; transform:translate(-50%,-50%); max-height:88vh; overflow:hidden;">
        <div class="flex max-h-[88vh] flex-col">
            <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-3.5">
                <p class="text-base font-semibold text-slate-900">Log Activity {{ $modul }}</p>
                <button type="button" @click="$refs.logDlg.close()" aria-label="Tutup"
                    class="grid size-8 shrink-0 place-items-center rounded-md text-slate-400 hover:bg-slate-100 hover:text-slate-700">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>

            <div class="overflow-y-auto px-5 py-4">
                <template x-for="(l, i) in list" :key="l.id">
                    <div>
                        {{-- Tanggal cukup sekali untuk semua aktivitas di hari yang sama --}}
                        <p x-show="i === 0 || hari(list[i - 1]) !== hari(l)" class="la-hari" x-text="hari(l)"></p>

                        <div class="la-item">
                            <span class="la-titik"></span>

                            <div class="la-judul">
                                <p>
                                    <b x-text="l.oleh"></b>
                                    <span x-text="kata[l.aksi] || l.aksi"></span>
                                    <b x-text="l.keterangan"></b>
                                </p>
                                <span class="la-jam" x-text="l.tanggal.slice(-5)"></span>
                            </div>

                            {{-- Lebih dari 3 perubahan: ringkasannya dulu, detail dibuka kalau perlu --}}
                            <p x-show="l.rincian.length > 3" class="la-ringkas">
                                <span x-show="l.aksi === 'Ubah'" x-text="ringkas(l.rincian) + ' ·'"></span>
                                <button type="button" @click="l.buka = !l.buka"
                                    x-text="l.buka ? 'Tutup detail' : 'Lihat detail'"></button>
                            </p>
                            <template x-if="l.rincian.length && (l.rincian.length <= 3 || l.buka)">
                                {{-- Request & MTO: daftar material + qty di kanan. Menu lain: nama kolom + isinya --}}
                                <div class="la-detail {{ in_array($modul, ['Request Material', 'MTO Plan', 'MTO Breakdown'], true) ? 'la-daftar' : '' }}">
                                    <template x-for="(r, n) in l.rincian" :key="n">
                                        <div>
                                            <span><span x-text="nama(r.label)"></span><i
                                                    x-text="panel(r.label)"></i></span>
                                            <span x-text="isi(r, l.aksi)"></span>
                                        </div>
                                    </template>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>

                <p x-show="loading" class="p-4 text-center text-xs text-slate-400">Memuat...</p>
                <p x-show="gagal" class="p-4 text-center text-xs text-red-600">Log gagal dimuat. Tutup lalu buka lagi.
                </p>
                <p x-show="!loading && !gagal && !list.length" class="p-4 text-center text-xs text-slate-400">Belum ada
                    aktivitas.</p>
                <div x-show="lagi && !loading" class="py-3 text-center">
                    <button type="button" @click="muat()" class="text-xs font-semibold text-slate-700 underline">Muat
                        lagi</button>
                </div>
            </div>
        </div>
    </dialog>
</div>

@once
    <style>
        .la-hari {
            padding-bottom: 10px;
            font-size: 12px;
            font-weight: 600;
            color: #64748b;
        }

        /* Garis yang menyambung tiap aktivitas */
        .la-item {
            position: relative;
            margin-left: 5px;
            padding: 0 0 20px 20px;
            border-left: 2px solid #e2e8f0;
            font-size: 14px;
            line-height: 1.4;
            color: #0f172a;
        }

        .la-titik {
            position: absolute;
            left: -5px;
            top: 6px;
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #94a3b8;
        }

        .la-judul {
            display: flex;
            justify-content: space-between;
            gap: 12px;
        }

        .la-judul p {
            min-width: 0;
            overflow-wrap: anywhere;
        }

        .la-judul p span {
            color: #64748b;
        }

        .la-judul b {
            font-weight: 600;
        }

        .la-jam {
            flex: none;
            font-size: 12px;
            line-height: 20px;
            color: #94a3b8;
        }

        .la-ringkas {
            margin-top: 2px;
            font-size: 12px;
            color: #64748b;
        }

        .la-ringkas button {
            color: #334155;
            text-decoration: underline;
            text-underline-offset: 2px;
        }

        /* Nama data di kiri, isinya di kanan, sejajar */
        .la-detail {
            display: grid;
            grid-template-columns: fit-content(45%) 1fr;
            gap: 3px 14px;
            margin-top: 6px;
            font-size: 12px;
        }

        .la-detail>div {
            display: contents;
        }

        .la-detail>div>span {
            overflow-wrap: anywhere;
            color: #334155;
        }

        .la-detail>div>span:first-child {
            color: #94a3b8;
        }

        /* Daftar material: nama selebar mungkin, qty rata kanan sejajar dengan jam */
        .la-daftar {
            display: block;
        }

        .la-daftar>div {
            display: flex;
            justify-content: space-between;
            gap: 14px;
            padding: 2px 0;
        }

        .la-daftar>div>span:first-child {
            min-width: 0;
            color: #475569;
        }

        .la-daftar>div>span:last-child {
            flex: none;
            max-width: 75%;
            text-align: right;
            color: #0f172a;
        }

        .la-daftar i {
            font-style: normal;
            color: #94a3b8;
        }
    </style>
    <script>
        // berpanel: material di menu ini punya panel
        function logActivity(url, berpanel) {
            return {
                list: [],
                lagi: false,
                loading: false,
                gagal: false,
                kata: {
                    Tambah: 'menambah',
                    Ubah: 'mengubah',
                    Hapus: 'menghapus'
                },

                // Selalu dimuat ulang saat dibuka supaya isinya terbaru
                buka() {
                    this.$refs.logDlg.showModal();
                    if (this.loading) return;
                    this.list = [];
                    this.muat();
                },

                async muat() {
                    this.loading = true;
                    this.gagal = false;
                    this.lagi = false;
                    const akhir = this.list.length ? '&sebelum=' + this.list[this.list.length - 1].id : '';
                    try {
                        const res = await fetch(url + akhir, {
                            headers: {
                                'Accept': 'application/json'
                            }
                        });
                        if (!res.ok) throw new Error(res.status);
                        const j = await res.json();
                        this.list = this.list.concat(j.data.map(l => ({
                            ...l,
                            buka: false
                        })));
                        this.lagi = j.lagi;
                    } catch (e) {
                        this.gagal = true;
                    }
                    this.loading = false;
                },

                // "Plate 8 mm (Cutting Web)" -> nama "Plate 8 mm", panel " · Cutting Web"
                nama(label) {
                    return berpanel ? label.replace(/ \([^()]*\)$/, '') : label;
                },
                panel(label) {
                    const p = berpanel ? label.match(/ \(([^()]*)\)$/) : null;
                    return p ? ' · ' + p[1] : '';
                },

                // "26 Dec 2026 09:10" -> "26 Dec 2026"
                hari(l) {
                    return l.tanggal.slice(0, -6);
                },

                // Ubah: "lama menjadi baru"; tambah / hapus: isinya saja
                isi(r, aksi) {
                    const lama = r.lama ?? '',
                        baru = r.baru ?? '';
                    if (aksi !== 'Ubah') return baru || lama || '-';
                    if (lama === '') return baru + ' (ditambah)';
                    if (baru === '') return lama + ' (dihapus)';
                    return lama + ' menjadi ' + baru;
                },

                // Contoh: "2 ditambah, 3 diubah, 1 dihapus"
                ringkas(rincian) {
                    const kosong = v => (v ?? '') === '';
                    const tambah = rincian.filter(r => kosong(r.lama)).length;
                    const hapus = rincian.filter(r => !kosong(r.lama) && kosong(r.baru)).length;
                    const ubah = rincian.length - tambah - hapus;
                    return [
                        [tambah, 'ditambah'],
                        [ubah, 'diubah'],
                        [hapus, 'dihapus']
                    ].filter(x => x[0]).map(x => x.join(' ')).join(', ');
                },
            };
        }
    </script>
@endonce
