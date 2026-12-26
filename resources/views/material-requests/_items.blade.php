{{-- HP: tabel item berubah jadi kartu per item (tanpa geser samping). Web tetap tabel. --}}
@php
    $jenisList = $jenisList ?? collect();
    // [material_id => [jenis_mto_id, ...]] dari MTO Actual aktif hull ini
    $jenisMap = $jenisMap ?? [];
    // ['material_id-jenis_id' => ['plan' => .., 'req' => ..]] Qty Plan dan total yang sudah di-request
    $qtyPlan = $qtyPlan ?? [];
    // [material_id => ['status', 'jumlah', 'url', ...]] material hull ini yang sudah punya BA
    $baMaterial = $baMaterial ?? [];

    // Satu request = satu jenis MTO, dipilih sekali di atas.
    // Pengecualian: request lama yang isinya campur jenis tetap diatur per item
    $jenisBaris = collect($rows)->pluck('jenis_mto_id')->filter()->map(fn($v) => (int) $v)->unique()->values();
    $campur = isset($mr) && !session()->hasOldInput('jenis_mto_id') && $jenisBaris->count() > 1;

    $jenisAda = collect($jenisMap)->flatten()->unique();
    $jenisPilih = (int) (old('jenis_mto_id') ?? ($jenisBaris->first() ?? ($jenisAda->count() === 1 ? $jenisAda->first() : 0)));

    // Pilihan dropdown: hanya jenis yang ada di MTO Plan aktif hull ini
    $jenisPilihan = collect($jenisList)
        ->filter(fn($j) => $jenisAda->contains($j->id) || $j->id === $jenisPilih)
        ->values();

    // Daftar material dikirim sekali saja, bukan diulang di tiap baris
    $materialPilihan = collect($materials)
        ->map(fn($m) => ['id' => (string) $m->id, 'kode' => $m->item_code, 'nama' => $m->deskripsi])
        ->values();
@endphp

<style>
    /* HP: tiap item jadi kartu ringkas dua kolom */
    @media (max-width: 767px) {
        .rq-table,
        .rq-table tbody {
            display: block;
            min-width: 0 !important;
            width: 100%;
        }

        .rq-table thead {
            display: none;
        }

        .rq-table tbody tr {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0.5rem;
            position: relative;
            padding: 0.75rem;
        }

        .rq-table td {
            padding: 0 !important;
            min-width: 0;
        }

        .rq-table td.rq-lebar {
            grid-column: 1 / -1;
        }

        .rq-table td[data-label]::before {
            content: attr(data-label);
            display: block;
            margin-bottom: 2px;
            font-size: 11px;
            color: #64748b;
        }

        .rq-table td.rq-del {
            position: absolute;
            top: 0.25rem;
            right: 0.5rem;
        }

        .rq-table td.rq-del button {
            width: 1.75rem;
            height: 1.75rem;
        }
    }
</style>

<div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
    {{-- Jenis MTO berlaku untuk semua item --}}
    <div class="flex items-center gap-3 border-b border-slate-200 p-3">
        @if ($campur)
            <p class="text-sm text-amber-800">Request lama ini berisi beberapa jenis MTO, jadi jenisnya diatur per item.</p>
        @else
            <label for="rq-jenis" class="shrink-0 text-sm font-medium text-slate-700">Jenis MTO</label>
            <div class="min-w-0 flex-1 sm:max-w-xs">
                <select id="rq-jenis" name="jenis_mto_id" class="{{ $field }}">
                    <option value="">Pilih jenis MTO</option>
                    @foreach ($jenisPilihan as $j)
                        <option value="{{ $j->id }}" @selected($j->id === $jenisPilih)>{{ $j->nama_jenis_mto }}</option>
                    @endforeach
                </select>
            </div>
        @endif
    </div>

    <div class="overflow-x-auto">
        <table class="rq-table w-full divide-y divide-slate-200 text-sm" style="min-width: 820px">
            <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                <tr>
                    <th class="px-3 py-2">Material</th>
                    <th class="w-44 px-3 py-2">Panel</th>
                    @if ($campur)
                        <th class="w-40 px-3 py-2">Jenis MTO</th>
                    @endif
                    <th class="w-28 px-3 py-2 text-right">Sisa Plan</th>
                    <th class="w-28 px-3 py-2 text-right">Qty</th>
                    <th class="w-44 px-3 py-2">Remark</th>
                    <th class="w-12 px-3 py-2"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($rows as $i => $row)
                    <tr class="align-top">
                        <td class="rq-lebar px-3 py-2" data-label="Material">
                            {{-- Ketik kode atau nama untuk mencari; nilai yang dikirim ada di input tersembunyi --}}
                            <div class="relative min-w-0" x-data="cariMaterial()" @click.outside="mTutup()"
                                @change.window="if ($event.target.id === 'rq-jenis') mGantiJenis()"
                                @scroll.window.capture="mPosisi()"
                                @resize.window="mPosisi()">
                                <input type="hidden" name="items[{{ $i }}][material_id]" data-material x-ref="mNilai"
                                    value="{{ $row['material_id'] ?? '' }}">
                                <input type="text" role="combobox" autocomplete="off" aria-label="Material" data-cari-material
                                    :aria-expanded="mOpen" :disabled="!mSiap" :value="mOpen ? mq : mLabel" :title="mLabel"
                                    :placeholder="mSiap ? 'Pilih material' : 'Pilih jenis MTO dulu'"
                                    @focus="mBuka($el)" @click="mBuka($el)" @input="mKetik($el)"
                                    @keydown.arrow-down.prevent="mGeser(1)" @keydown.arrow-up.prevent="mGeser(-1)"
                                    @keydown.enter.prevent="mEnter($el)" @keydown.tab="mTutup()"
                                    @keydown.escape="mTutup()"
                                    class="{{ $field }} truncate disabled:cursor-not-allowed disabled:bg-slate-100"
                                    style="padding-right:2rem;">
                                <i
                                    class="bi bi-search pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400"></i>

                                <div x-show="mOpen" x-cloak data-dd :style="mPos"
                                    class="fixed z-[100] flex flex-col overflow-hidden rounded-lg border border-slate-200 bg-white shadow-xl">
                                    <div x-ref="mList" class="min-h-0 flex-1 overflow-y-auto overscroll-contain py-1">
                                        <template x-for="(m, i) in mHasil" :key="m.id">
                                            <button type="button" :data-i="i" @mousedown.prevent="mPilih(m)"
                                                @mousemove="mHi = i" :class="mHi === i ? 'bg-brand-700/10' : ''"
                                                class="flex w-full flex-col gap-0.5 px-3 py-2 text-left sm:flex-row sm:items-center sm:gap-3">
                                                <span
                                                    class="text-sm font-semibold text-slate-900 sm:w-44 sm:shrink-0 sm:truncate"
                                                    x-text="m.kode"></span>
                                                <span class="text-xs text-slate-500 sm:min-w-0 sm:flex-1 sm:text-sm"
                                                    x-text="m.nama"></span>
                                            </button>
                                        </template>
                                        <p x-show="!mHasil.length" class="px-3 py-3 text-sm text-slate-400">Material tidak
                                            ditemukan</p>
                                    </div>
                                    <p x-show="mTotal > mHasil.length"
                                        class="shrink-0 border-t border-slate-100 bg-slate-50 px-3 py-1.5 text-xs text-slate-500">
                                        <span x-text="mHasil.length"></span> dari <span x-text="mTotal"></span> material,
                                        ketik untuk mencari
                                    </p>
                                </div>
                            </div>
                            {{-- Muncul kalau material yang dipilih sudah punya BA; dibuka di tab baru supaya isian tidak hilang --}}
                            <a data-ba href="#" target="_blank" style="display:none"
                                class="mt-1 text-xs font-semibold text-red-600 hover:underline">
                                <i class="bi bi-file-earmark-pdf"></i> <span></span>
                            </a>
                        </td>

                        <td class="rq-lebar px-3 py-2" data-label="Panel">
                            <select name="items[{{ $i }}][panel_id]" class="{{ $field }}">
                                <option value="">Pilih panel</option>
                                @foreach ($panels as $pn)
                                    <option value="{{ $pn->id }}" @selected((string) ($row['panel_id'] ?? '') === (string) $pn->id)>
                                        {{ $pn->nama_panel }}
                                    </option>
                                @endforeach
                            </select>
                        </td>

                        @if ($campur)
                            <td class="rq-lebar px-3 py-2" data-label="Jenis MTO">
                                <select name="items[{{ $i }}][jenis_mto_id]" data-jenis
                                    class="{{ $field }}">
                                    <option value="">Pilih jenis</option>
                                    @foreach ($jenisList as $j)
                                        <option value="{{ $j->id }}" @selected((string) ($row['jenis_mto_id'] ?? '') === (string) $j->id)>
                                            {{ $j->nama_jenis_mto }}
                                        </option>
                                    @endforeach
                                </select>
                            </td>
                        @endif

                        {{-- Sisa Qty Plan = plan - sudah di-request - qty di form ini (material yang sama, semua panel) --}}
                        <td class="px-3 py-2" data-label="Sisa Plan">
                            <div data-sisa
                                class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-right text-sm font-semibold text-slate-600">
                                -</div>
                        </td>

                        <td class="px-3 py-2" data-label="Qty">
                            <input type="number" step="1" min="1" inputmode="numeric" data-qty
                                name="items[{{ $i }}][qty]" value="{{ $row['qty'] ?? '' }}" placeholder="0"
                                class="{{ $field }} text-right">
                        </td>

                        <td class="rq-lebar px-3 py-2" data-label="Remark">
                            <input type="text" maxlength="255" name="items[{{ $i }}][remark]"
                                value="{{ $row['remark'] ?? '' }}" placeholder="Opsional" class="{{ $field }}">
                        </td>

                        <td class="rq-del px-3 py-2 text-right">
                            @if (count($rows) > 1)
                                <button type="submit" name="remove" value="{{ $i }}"
                                    class="grid size-9 place-items-center rounded-lg text-slate-400 hover:bg-red-50 hover:text-red-600"
                                    aria-label="Hapus baris">
                                    <i class="bi bi-trash"></i>
                                </button>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="border-t border-slate-200 p-3">
        <button type="submit" name="action" value="add"
            class="inline-flex w-full items-center justify-center gap-2 rounded-lg border border-dashed border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-100 sm:w-auto">
            <i class="bi bi-plus-lg"></i> Tambah Item
        </button>
    </div>
</div>

{{-- Kotak cari material per baris: hanya material yang ada di jenis terpilih (menurut MTO hull ini), maksimal 50 hasil --}}
<script>
    const daftarMaterial = @js($materialPilihan);
    const jenisMaterial = @json((object) $jenisMap); // {material_id: [jenis_id, ...]}
    const materialById = Object.fromEntries(daftarMaterial.map(m => {
        m.cari = (m.kode + ' ' + m.nama).toLowerCase();
        return [m.id, m];
    }));

    function cariMaterial() {
        const MAKS = 50;
        const inputJenis = document.getElementById('rq-jenis'); // null = jenis per item (request lama)
        const cocok = id => !inputJenis || (jenisMaterial[id] || []).map(String).includes(inputJenis.value);

        return {
            mId: '',
            mSiap: !inputJenis || inputJenis.value !== '',
            mOpen: false,
            mq: '',
            mHi: 0,
            mPos: '',
            mHasil: [],
            mTotal: 0,

            init() {
                const awal = this.$refs.mNilai.value;
                if (materialById[awal]) this.mId = awal;
                else this.$refs.mNilai.value = '';
            },
            get mLabel() {
                const m = materialById[this.mId];
                return m ? m.kode + ' — ' + m.nama : '';
            },
            // Ubah nilai dan beri tahu perhitungan Qty Plan, tanda BA, dan pilihan jenis
            mIsi(id) {
                this.mId = id;
                this.$refs.mNilai.value = id;
                this.$refs.mNilai.dispatchEvent(new Event('change', {
                    bubbles: true
                }));
            },
            // Ganti jenis: material yang tidak ada di jenis baru dikosongkan
            mGantiJenis() {
                this.mSiap = inputJenis.value !== '';
                if (this.mId && !cocok(this.mId)) this.mIsi('');
            },
            mCari() {
                const kata = this.mq.toLowerCase().split(/\s+/).filter(Boolean);
                const hasil = daftarMaterial.filter(m => cocok(m.id) && kata.every(k => m.cari.includes(k)));
                this.mTotal = hasil.length;
                this.mHasil = hasil.slice(0, MAKS);
                this.mHi = 0;
            },
            mBuka(el) {
                if (this.mOpen) return;
                this.mq = '';
                this.mCari();
                this.mOpen = true;
                this.mPosisi();
            },
            // Daftar mengikuti kotaknya saat halaman bergeser (mis. keyboard HP muncul)
            mPosisi() {
                if (!this.mOpen) return;
                const el = this.$root.querySelector('[data-cari-material]');
                const r = el.getBoundingClientRect();
                const lebar = Math.min(Math.max(r.width, window.innerWidth >= 640 ? 560 : r.width), window.innerWidth - 16);
                const kiri = Math.max(8, Math.min(r.left, window.innerWidth - lebar - 8));
                const bawah = window.innerHeight - r.bottom - 12;
                const keAtas = bawah < 220 && r.top - 12 > bawah;
                const tinggi = Math.max(140, Math.min(340, keAtas ? r.top - 12 : bawah));
                this.mPos = `left:${kiri}px;width:${lebar}px;max-height:${tinggi}px;` +
                    (keAtas ? `bottom:${window.innerHeight - r.top + 4}px;` : `top:${r.bottom + 4}px;`);
            },
            mKetik(el) {
                const teks = el.value;
                this.mBuka(el);
                this.mq = teks;
                this.mCari();
            },
            mTutup() {
                this.mOpen = false;
            },
            mGeser(arah) {
                if (!this.mOpen || !this.mHasil.length) return;
                this.mHi = (this.mHi + arah + this.mHasil.length) % this.mHasil.length;
                this.$nextTick(() => this.$refs.mList.querySelector(`[data-i="${this.mHi}"]`)?.scrollIntoView({
                    block: 'nearest'
                }));
            },
            mEnter(el) {
                if (!this.mOpen) {
                    this.mBuka(el);
                } else if (this.mHasil[this.mHi]) {
                    this.mPilih(this.mHasil[this.mHi]);
                }
            },
            mPilih(m) {
                this.mOpen = false;
                if (this.mId !== m.id) this.mIsi(m.id);
            },
        };
    }
</script>

{{-- Request lama campur jenis: pilihan Jenis MTO menyempit sesuai material yang dipilih (menurut MTO hull ini) --}}
<script>
    (function() {
        const map = @json((object) $jenisMap); // {material_id: [jenis_id, ...]}

        const filter = (tr, materialChanged) => {
            const mat = tr.querySelector('[data-material]').value;
            const sel = tr.querySelector('select[data-jenis]');
            const allowed = (map[mat] || []).map(String);

            Array.from(sel.options).forEach(opt => {
                if (opt.value === '') return;
                const ok = allowed.includes(opt.value);
                opt.disabled = !ok;
                opt.hidden = !ok;
            });

            if (sel.value !== '' && !allowed.includes(sel.value)) {
                sel.value = '';
            }

            // Jenis cuma satu: langsung dipilihkan
            if (materialChanged && sel.value === '' && allowed.length === 1) {
                sel.value = allowed[0];
            }
        };

        document.querySelectorAll('tr').forEach(tr => {
            const m = tr.querySelector('[data-material]');
            if (!m || !tr.querySelector('select[data-jenis]')) return;
            filter(tr, false);
            m.addEventListener('change', () => filter(tr, true));
        });
    })();
</script>

{{-- Qty Plan per baris: merah kalau total request melebihi plan (hanya peringatan, tetap bisa dikirim) --}}
<script>
    (function() {
        const plan = @json((object) $qtyPlan); // {"material_id-jenis_id": {plan, req}}
        const ba = @json((object) $baMaterial); // {material_id: {status, jumlah, url}}
        const table = document.querySelector('.rq-table');
        const jenisAtas = document.getElementById('rq-jenis'); // null = jenis per item (request lama)
        const fmt = n => n.toLocaleString('id-ID', {
            maximumFractionDigits: 3
        });

        const hitung = () => {
            const rows = Array.from(table.querySelectorAll('tbody tr')).map(tr => {
                const mat = tr.querySelector('[data-material]').value;
                const jenis = (jenisAtas || tr.querySelector('select[data-jenis]')).value;
                const qty = tr.querySelector('input[data-qty]');
                return {
                    tr,
                    mat,
                    jenis,
                    qty,
                    key: mat && jenis ? mat + '-' + jenis : ''
                };
            });

            // Material + jenis yang sama di beberapa baris (beda panel) dijumlahkan
            const total = {};
            rows.forEach(r => {
                if (r.key) total[r.key] = (total[r.key] || 0) + (Number(r.qty.value) || 0);
            });

            rows.forEach(r => {
                const p = r.key ? plan[r.key] : null;
                let teks = '-';
                let info = '';
                let lebih = false;

                if (p) {
                    const sisa = Math.round((p.plan - p.req - total[r.key]) * 1000) / 1000;
                    lebih = sisa < 0;
                    teks = fmt(sisa);
                    info = 'Plan ' + fmt(p.plan) + ' · sudah request ' + fmt(p.req) +
                        (lebih ? ' · melebihi plan' : '');
                } else if (r.key) {
                    info = 'Tidak ada di MTO Plan aktif';
                    lebih = true;
                } else if (r.mat) {
                    info = 'Pilih jenis MTO dulu';
                }

                // Penanda material yang sudah punya BA
                const link = r.tr.querySelector('[data-ba]');
                const b = ba[r.mat];
                link.style.display = b ? 'inline-block' : 'none';
                if (b) {
                    link.href = b.url;
                    link.querySelector('span').textContent = 'Sudah ada ' + (b.jumlah > 1 ? b.jumlah + ' ' : '') + 'BA, lihat';
                    link.title = b.status;
                }

                const box = r.tr.querySelector('[data-sisa]');
                box.textContent = teks;
                box.title = info; // rincian muncul saat kursor diarahkan ke angkanya

                // Inline style supaya tidak tergantung build Tailwind
                [box, r.qty].forEach(el => {
                    el.style.borderColor = lebih ? '#ef4444' : '';
                    el.style.backgroundColor = lebih ? '#fef2f2' : '';
                });
                box.style.color = lebih ? '#dc2626' : '';
            });
        };

        if (jenisAtas) jenisAtas.addEventListener('change', hitung);
        table.addEventListener('input', hitung);
        table.addEventListener('change', hitung);
        hitung();
    })();
</script>
