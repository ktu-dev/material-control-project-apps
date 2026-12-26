{{--
    Modal "Buat Berita Acara".
    Pakai: @include('berita-acara._modal')                       -> setelah simpan, halaman di-reload
           @include('berita-acara._modal', ['after' => 'detail']) -> setelah simpan, buka popup detail BA
    Dibuka lewat event: $dispatch('buat-ba', { project, material })
    Update BA: $dispatch('buat-ba', { project, ganti: { id, status, keterangan, fileName, panel, materials: [{id, code}] } })
               -> BA baru dibuat, BA lama pindah ke Riwayat
    atau otomatis lewat alamat ?buat=1&project=..&material=..
    Urutan isian: Lokasi -> Hull -> Material -> Keterangan & PDF
    Status material dihitung seperti Summary (MTO Actual aktif, semua panel dijumlahkan).
--}}
@php
    $baData = \App\Http\Controllers\BeritaAcaraController::modalData();
    $baInit = [
        'projects' => $baData['projects'],
        'preset' => $baData['preset'],
        'after' => $after ?? 'reload',
        'materialsUrl' => url('/berita-acara/materials'),
    ];

    $baCtl =
        'block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-slate-900 focus:outline-none focus:ring-2 focus:ring-slate-900/10 disabled:cursor-not-allowed disabled:bg-slate-50 disabled:text-slate-400';
    $baLbl = 'mb-1 block text-xs font-semibold text-slate-700';
@endphp

<div x-data="baModal({{ \Illuminate\Support\Js::from($baInit) }})" @buat-ba.window="openWith($event.detail || {})">
    <dialog x-ref="dlg" @click="if ($event.target === $refs.dlg && !submitting) close()"
        @cancel="if (submitting) $event.preventDefault()" @close="cleanUrl()"
        class="w-[calc(100%-1.5rem)] max-w-lg rounded-xl p-0 shadow-xl backdrop:bg-black/40"
        style="border:0; position:fixed; top:50%; left:50%; margin:0; transform:translate(-50%,-50%); max-height:92vh; overflow:hidden;">
        <form x-ref="form" method="POST" action="{{ url('/berita-acara') }}" enctype="multipart/form-data"
            @submit.prevent="submit()" class="flex max-h-[92vh] flex-col">
            @csrf

            {{-- Kepala --}}
            <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-3.5">
                <p class="text-base font-semibold text-slate-900"
                    x-text="ganti ? 'Update Berita Acara' : 'Buat Berita Acara'"></p>
                <button type="button" @click="close()" :disabled="submitting" aria-label="Tutup"
                    class="grid size-8 shrink-0 place-items-center rounded-md text-slate-400 hover:bg-slate-100 hover:text-slate-700">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>

            {{-- Isi --}}
            <div x-ref="body" class="space-y-4 overflow-y-auto px-5 py-4">
                {{-- Error dari server --}}
                <div x-show="errors.length" x-cloak
                    class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">
                    <template x-for="(e, i) in errors" :key="i">
                        <p x-text="e"></p>
                    </template>
                </div>

                {{-- Mode Update --}}
                <template x-if="ganti">
                    <div class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-600">
                        <input type="hidden" name="ganti_id" :value="ganti.id">
                        <input type="hidden" name="project_id" :value="projectId">
                        <p>BA lama tidak hilang, tetap bisa dilihat di tab Riwayat.</p>
                        <p x-show="terlewat.length" class="mt-1 font-semibold text-red-600"
                            x-text="'Tidak ikut dipilih karena statusnya sudah berubah atau sudah punya BA lain: ' + terlewat.join(', ')">
                        </p>
                    </div>
                </template>

                {{-- Lokasi & Hull (terkunci saat Update) --}}
                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label class="{{ $baLbl }}">Lokasi</label>
                        <select x-model="lokasiId" @change="onLokasi()" :disabled="!!ganti"
                            class="{{ $baCtl }}">
                            <option value="">Pilih lokasi</option>
                            @foreach ($baData['lokasis'] as $l)
                                <option value="{{ $l->id }}">{{ $l->nama_lokasi }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="{{ $baLbl }}">Hull</label>
                        <select name="project_id" x-model="projectId" @change="onProject()"
                            :disabled="!lokasiId || !!ganti" required class="{{ $baCtl }}">
                            <option value="" x-text="lokasiId ? 'Pilih hull' : 'Pilih lokasi dulu'"></option>
                            <template x-for="p in hulls" :key="p.id">
                                <option :value="p.id" x-text="p.label" :selected="p.id === projectId"></option>
                            </template>
                        </select>
                        <p x-show="jenisKapal" x-cloak class="mt-1 text-[11px] text-slate-500"
                            x-text="'Jenis kapal: ' + jenisKapal"></p>
                    </div>
                </div>

                {{-- Material --}}
                <div>
                    <div class="mb-1 flex items-center justify-between gap-2">
                        <label class="{{ $baLbl }} !mb-0">Material</label>
                        {{-- Jenis BA otomatis dari status material yang dipilih --}}
                        <span x-show="status" x-cloak class="flex items-center gap-1.5 text-xs text-slate-500">
                            Jenis BA:
                            <span class="rounded px-1.5 py-0.5 text-[10px] font-bold uppercase"
                                :style="statStyle[status]" x-text="status"></span>
                        </span>
                    </div>

                    {{-- Dikirim ke server --}}
                    <template x-for="m in chosenList" :key="m.id">
                        <input type="hidden" name="material_ids[]" :value="m.id">
                    </template>

                    <div class="overflow-hidden rounded-lg border border-slate-300"
                        :class="!projectId && 'bg-slate-50'">
                        <div class="relative border-b border-slate-200">
                            <i class="bi bi-search absolute left-3 top-1/2 -translate-y-1/2 text-xs text-slate-400"></i>
                            <input type="text" x-model="search" :disabled="!projectId"
                                placeholder="Cari item code / material"
                                class="block h-9 w-full border-0 bg-transparent pl-8 pr-3 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-0 disabled:cursor-not-allowed">
                        </div>

                        <div class="max-h-56 overflow-y-auto">
                            <p x-show="!projectId" class="p-4 text-center text-xs text-slate-400">Pilih hull dulu.</p>
                            <p x-show="projectId && loading" x-cloak class="p-4 text-center text-xs text-slate-400">
                                Memuat material...</p>
                            <p x-show="projectId && !loading && !list.length" x-cloak
                                class="p-4 text-center text-xs text-slate-400">Tidak ada material Boros / Kurang Req
                                yang
                                belum punya BA.</p>
                            <p x-show="projectId && !loading && list.length && !filtered.length" x-cloak
                                class="p-4 text-center text-xs text-slate-400">Tidak ada yang cocok.</p>

                            <template x-for="m in filtered" :key="m.id">
                                <button type="button" @click="toggle(m)" :disabled="!canPick(m)"
                                    :title="canPick(m) ? '' : 'Status berbeda dengan material yang sudah dipilih'"
                                    class="flex w-full items-center gap-3 border-b border-slate-100 px-3 py-2 text-left last:border-b-0 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent"
                                    :class="isChosen(m.id) && 'bg-slate-50'">
                                    <span
                                        class="grid size-4 shrink-0 place-items-center rounded border text-[10px] text-white"
                                        :class="isChosen(m.id) ? 'border-slate-900 bg-slate-900' : 'border-slate-300 bg-white'">
                                        <i x-show="isChosen(m.id)" class="bi bi-check-lg"></i>
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-sm font-medium text-slate-900"
                                            x-text="m.code"></span>
                                        <span class="block truncate text-xs text-slate-500" x-text="m.desc"></span>
                                    </span>
                                    <span class="shrink-0 rounded px-1.5 py-0.5 text-[10px] font-bold uppercase"
                                        :style="statStyle[m.status]" x-text="m.status"></span>
                                </button>
                            </template>
                        </div>
                    </div>
                    <p x-show="chosenList.length" x-cloak class="mt-1.5 text-xs text-slate-500">
                        <span class="font-semibold text-slate-700" x-text="chosenList.length"></span> material dipilih
                        &middot; <button type="button" @click="chosen = {}"
                            class="underline hover:text-red-600">hapus pilihan</button>
                    </p>
                </div>

                {{-- Keterangan & PDF: terbuka setelah ada material yang dipilih --}}
                <fieldset :disabled="!chosenList.length" class="space-y-4">
                    <div>
                        <label class="{{ $baLbl }}">Keterangan</label>
                        <textarea x-ref="ket" name="keterangan" rows="3" maxlength="2000" required
                            :placeholder="!chosenList.length ? 'Pilih material dulu' : (status === 'KURANG REQ' ?
                                'Jelaskan kenapa kurang request' : 'Jelaskan kenapa boros')"
                            class="{{ $baCtl }}"></textarea>
                    </div>
                    <div>
                        <label class="{{ $baLbl }}">File BA <span class="font-normal text-slate-400">(PDF,
                                maks. 10
                                MB)</span></label>
                        <input x-ref="file" type="file" name="file" accept="application/pdf,.pdf"
                            :required="!ganti"
                            class="block w-full rounded-lg border border-slate-300 bg-white text-sm text-slate-700 file:mr-3 file:cursor-pointer file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-sm file:font-semibold file:text-slate-700 hover:file:bg-slate-200 disabled:cursor-not-allowed disabled:bg-slate-50 disabled:text-slate-400">
                        <p x-show="ganti" x-cloak class="mt-1 break-words text-[11px] text-slate-500"
                            x-text="ganti ? 'Kosongkan kalau PDF tidak berubah. PDF sekarang: ' + ganti.fileName : ''">
                        </p>
                    </div>
                </fieldset>
            </div>

            {{-- Aksi --}}
            <div class="flex justify-end gap-2 border-t border-slate-200 px-5 py-3">
                <button type="button" @click="close()" :disabled="submitting"
                    class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-100">
                    Batal
                </button>
                <button type="submit" :disabled="submitting || !chosenList.length"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700 disabled:cursor-not-allowed disabled:opacity-50">
                    <span x-text="submitting ? 'Menyimpan...' : (ganti ? 'Simpan Update' : 'Simpan BA')"></span>
                </button>
            </div>
        </form>
    </dialog>
</div>

<script>
    function baModal(init) {
        return {
            projects: init.projects,
            after: init.after,
            lokasiId: '',
            projectId: '',
            list: [], // material Boros / Kurang Req: {id, code, desc, status}
            chosen: {}, // id => material
            pending: [], // id yang harus terpilih begitu daftar termuat
            ganti: null, // BA lama yang sedang di-update; null = buat BA baru
            terlewat: [], // kode material BA lama yang tidak bisa dipilih lagi
            search: '',
            loading: false,
            submitting: false,
            errors: [],
            statStyle: {
                'BOROS': 'background:#dc2626;color:#fff;',
                'KURANG REQ': 'background:#fde047;color:#0f172a;',
            },

            // Hull hanya dari lokasi yang dipilih
            get hulls() {
                return this.lokasiId ? this.projects.filter(p => p.lokasi_id === this.lokasiId) : [];
            },
            get jenisKapal() {
                const p = this.projects.find(p => p.id === this.projectId);
                return p ? p.jenis_kapal : '';
            },
            get chosenList() {
                return Object.values(this.chosen);
            },
            // Jenis BA = status material yang dipilih (semua harus sama)
            get status() {
                const m = this.chosenList[0];
                return m ? m.status : '';
            },
            get filtered() {
                const q = this.search.trim().toLowerCase();
                if (!q) return this.list;
                return this.list.filter(m => m.code.toLowerCase().includes(q) || (m.desc || '').toLowerCase()
                    .includes(q));
            },

            init() {
                if (init.preset) this.$nextTick(() => this.openWith(init.preset));
            },

            // Dipanggil dari event "buat-ba": {project, material} atau {project, ganti}
            openWith(d) {
                // Dikosongkan satu per satu: form.reset() ikut mengosongkan pilihan lokasi & hull lewat x-model
                this.ganti = d.ganti || null;
                this.terlewat = [];
                this.$refs.ket.value = this.ganti ? this.ganti.keterangan : '';
                this.$refs.file.value = '';
                this.errors = [];
                this.search = '';
                this.list = [];
                this.chosen = {};

                const pid = d.project ? String(d.project) : '';
                const p = this.projects.find(x => x.id === pid);
                this.lokasiId = p ? p.lokasi_id : '';
                this.projectId = p ? pid : '';
                this.pending = p && d.material ? [String(d.material)] : [];
                if (p && this.ganti) this.pending = this.ganti.materials.map(m => m.id);

                if (!this.$refs.dlg.open) this.$refs.dlg.showModal();
                if (this.projectId) this.loadMaterials();
            },

            close() {
                this.$refs.dlg.close();
            },

            // Parameter ?buat dibuang dari alamat supaya refresh tidak membuka modal lagi
            cleanUrl() {
                const u = new URL(window.location.href);
                if (u.searchParams.has('buat')) {
                    ['buat', 'material'].forEach(k => u.searchParams.delete(k));
                    window.history.replaceState(null, '', u.pathname + u.search);
                }
            },

            // Ganti lokasi: hull dan material dikosongkan
            onLokasi() {
                this.projectId = '';
                this.list = [];
                this.chosen = {};
                this.search = '';
            },
            // Ganti hull: material dikosongkan lalu dimuat ulang
            onProject() {
                this.chosen = {};
                this.search = '';
                this.loadMaterials();
            },

            async loadMaterials() {
                if (!this.projectId) {
                    this.list = [];
                    return;
                }
                this.loading = true;
                let ok = false;
                // Mode Update: material milik BA yang di-update tetap ikut tampil
                const query = this.ganti ? '?ganti=' + this.ganti.id + (this.ganti.panel ? '&panel=' + this.ganti
                    .panel : '') : '';
                try {
                    const res = await fetch(init.materialsUrl + '/' + this.projectId + query, {
                        headers: {
                            'Accept': 'application/json'
                        }
                    });
                    this.list = res.ok ? await res.json() : [];
                    ok = res.ok;
                } catch (e) {
                    this.list = [];
                }
                this.loading = false;

                // Material bawaan (dari tombol Buat BA di Summary/Breakdown) langsung dipilih kalau ada di daftar
                const byId = Object.fromEntries(this.list.map(m => [m.id, m]));
                const siap = this.pending.map(id => byId[id]).filter(Boolean);
                // Satu BA hanya untuk satu status: utamakan status BA lama, kalau tidak ada pakai yang pertama
                const st = this.ganti && siap.some(m => m.status === this.ganti.status) ?
                    this.ganti.status : (siap[0] ? siap[0].status : '');
                siap.filter(m => m.status === st).forEach(m => {
                    this.chosen[m.id] = m;
                });
                this.pending = [];
                if (ok && this.ganti) {
                    this.terlewat = this.ganti.materials.filter(m => !this.chosen[m.id]).map(m => m.code);
                }
            },

            isChosen(id) {
                return !!this.chosen[id];
            },
            // Setelah ada yang dipilih, hanya material dengan status sama yang bisa dipilih
            canPick(m) {
                return !this.status || m.status === this.status || this.isChosen(m.id);
            },
            toggle(m) {
                if (this.chosen[m.id]) {
                    delete this.chosen[m.id];
                } else if (this.canPick(m)) {
                    this.chosen[m.id] = m;
                }
            },

            async submit() {
                if (this.submitting || !this.chosenList.length) return;
                this.errors = [];
                this.submitting = true;

                try {
                    const res = await fetch(this.$refs.form.action, {
                        method: 'POST',
                        body: new FormData(this.$refs.form),
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                    });

                    if (res.ok) {
                        const j = await res.json();
                        if (this.after === 'detail') {
                            window.location.href = j.url;
                        } else {
                            window.location.reload();
                        }
                        return;
                    }

                    if (res.status === 422) {
                        const j = await res.json();
                        this.errors = Object.values(j.errors || {}).flat();
                        if (!this.errors.length) this.errors = [j.message || 'Data tidak valid.'];
                    } else if (res.status === 413) {
                        this.errors = ['Ukuran file terlalu besar.'];
                    } else if (res.status === 419) {
                        this.errors = ['Sesi sudah habis. Muat ulang halaman lalu coba lagi.'];
                    } else {
                        this.errors = ['Gagal menyimpan (kode ' + res.status + ').'];
                    }
                } catch (e) {
                    this.errors = ['Gagal terhubung ke server.'];
                }

                this.submitting = false;
                this.$refs.body.scrollTop = 0;
            },
        };
    }
</script>
