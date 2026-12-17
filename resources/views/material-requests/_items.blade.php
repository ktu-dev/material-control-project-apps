{{-- HP: tabel item berubah jadi kartu per item (tanpa geser samping). Web tetap tabel. --}}
@php
    $jenisList = $jenisList ?? collect();
    // [material_id => [jenis_mto_id, ...]] dari MTO Actual aktif hull ini
    $jenisMap = $jenisMap ?? [];
@endphp

<style>
    .rq-item-word {
        display: none;
    }

    @media (max-width: 767px) {
        .rq-table {
            display: block;
            min-width: 0 !important;
            width: 100% !important;
        }

        .rq-table thead {
            display: none;
        }

        .rq-table tbody {
            display: block;
        }

        .rq-table tbody tr {
            display: block;
            position: relative;
            padding: 0.75rem;
            border-bottom: 1px solid #e2e8f0;
        }

        .rq-table tbody tr:last-child {
            border-bottom: 0;
        }

        .rq-table td {
            display: block;
            width: auto !important;
            padding: 0.25rem 0 !important;
        }

        .rq-table td[data-label]::before {
            content: attr(data-label);
            display: block;
            margin-bottom: 2px;
            font-size: 10px;
            font-weight: 600;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            color: #94a3b8;
        }

        .rq-table td.rq-no {
            font-size: 12px;
            font-weight: 700;
            color: #475569;
            padding-bottom: 0.25rem !important;
        }

        .rq-item-word {
            display: inline;
        }

        .rq-table td.rq-del {
            position: absolute;
            top: 0.35rem;
            right: 0.5rem;
            padding: 0 !important;
        }
    }
</style>

<div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
    <div class="overflow-x-auto">
        <table class="rq-table w-full min-w-[900px] divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                <tr>
                    <th class="w-10 px-3 py-2.5">#</th>
                    <th class="px-3 py-2.5">Material</th>
                    <th class="w-44 px-3 py-2.5">Lokasi / Panel</th>
                    <th class="w-40 px-3 py-2.5">Jenis MTO</th>
                    <th class="w-28 px-3 py-2.5">Qty Request</th>
                    <th class="w-48 px-3 py-2.5">Remark</th>
                    <th class="w-12 px-3 py-2.5"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($rows as $i => $row)
                    <tr class="align-top">
                        <td class="rq-no px-3 py-3 text-slate-500">
                            <span class="rq-item-word">Item </span>{{ $loop->iteration }}
                        </td>

                        <td class="px-3 py-2" data-label="Material">
                            <select name="items[{{ $i }}][material_id]" data-material
                                class="{{ $field }}">
                                <option value="">Pilih material</option>
                                @foreach ($materials as $m)
                                    <option value="{{ $m->id }}" @selected((string) ($row['material_id'] ?? '') === (string) $m->id)>
                                        {{ $m->item_code }} &mdash; {{ $m->deskripsi }}
                                    </option>
                                @endforeach
                            </select>
                        </td>

                        <td class="px-3 py-2" data-label="Lokasi / Panel">
                            <select name="items[{{ $i }}][panel_id]" class="{{ $field }}">
                                <option value="">Pilih panel</option>
                                @foreach ($panels as $pn)
                                    <option value="{{ $pn->id }}" @selected((string) ($row['panel_id'] ?? '') === (string) $pn->id)>
                                        {{ $pn->nama_panel }}
                                    </option>
                                @endforeach
                            </select>
                        </td>

                        <td class="px-3 py-2" data-label="Jenis MTO">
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

                        <td class="px-3 py-2" data-label="Qty Request">
                            <input type="number" step="1" min="1" inputmode="numeric"
                                name="items[{{ $i }}][qty]" value="{{ $row['qty'] ?? '' }}" placeholder="0"
                                class="{{ $field }}">
                        </td>

                        <td class="px-3 py-2" data-label="Remark">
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

    <div class="border-t border-slate-200 bg-slate-50 px-3 py-3">
        <button type="submit" name="action" value="add"
            class="inline-flex w-full items-center justify-center gap-2 rounded-lg border border-dashed border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-100 sm:w-auto">
            <i class="bi bi-plus-lg"></i> Tambah Item
        </button>
    </div>
</div>

{{-- Pilihan Jenis MTO menyempit sesuai material yang dipilih (menurut MTO hull ini) --}}
<script>
    (function() {
        const map = @json((object) $jenisMap); // {material_id: [jenis_id, ...]}

        const filter = (tr, materialChanged) => {
            const mat = tr.querySelector('select[data-material]').value;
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
            const m = tr.querySelector('select[data-material]');
            if (!m || !tr.querySelector('select[data-jenis]')) return;
            filter(tr, false);
            m.addEventListener('change', () => filter(tr, true));
        });
    })();
</script>
