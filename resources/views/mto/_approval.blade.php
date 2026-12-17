{{-- Pop up approval MTO (superadmin): satu kartu per revisi, Sebelum vs Sesudah --}}
@if (auth()->user()->role === 'superadmin')
    @php
        $fmtA = fn($n) => rtrim(rtrim(number_format((float) $n, 3, ',', '.'), '0'), ',');
        $ctlA =
            'h-9 w-full min-w-0 rounded-md border border-slate-300 bg-white px-2 text-xs text-slate-900 focus:border-slate-900 focus:outline-none focus:ring-2 focus:ring-slate-900/10';
    @endphp

    <dialog id="approvalModal" class="m-auto w-[95vw] max-w-4xl rounded-xl p-0 shadow-xl backdrop:bg-slate-900/50">
        <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3">
            <h2 class="text-base font-semibold text-slate-900">Approval Perubahan MTO
                <span class="ml-1 text-sm font-normal text-slate-500">({{ $pendingEdits->count() }} menunggu)</span>
            </h2>
            <button type="button" onclick="document.getElementById('approvalModal').close()"
                class="text-slate-400 hover:text-slate-800" aria-label="Tutup">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>

        <div class="max-h-[75vh] space-y-4 overflow-y-auto bg-slate-50 p-4">
            @if (session('success'))
                <div class="rounded-lg border border-green-200 bg-green-50 px-3 py-2 text-sm text-green-800">
                    {{ session('success') }}
                </div>
            @endif

            @forelse ($pendingEdits as $edit)
                @php
                    $rev = $edit->revision;
                    $isBreakdown = $rev?->tipe === 'breakdown';
                    $sections = [
                        ['title' => 'Sebelum', 'rows' => $edit->old_items ?? [], 'tone' => 'text-slate-500'],
                        ['title' => 'Sesudah', 'rows' => $edit->items ?? [], 'tone' => 'text-blue-700'],
                    ];
                @endphp

                <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-200 bg-slate-50 px-4 py-2.5">
                        <p class="text-sm font-bold text-brand-700">
                            MTO {{ $isBreakdown ? 'Breakdown' : 'Actual' }} Rev {{ $rev->revisi ?? '-' }}
                            <span class="ml-1 font-medium text-slate-500">&middot; Hull
                                {{ $rev->project->hull_no ?? '-' }}</span>
                        </p>
                        <p class="text-xs text-slate-500">
                            Diajukan oleh <strong>{{ $edit->requester->username ?? '-' }}</strong>
                            &middot; {{ $edit->created_at->format('d M Y H:i') }}
                            &middot; {{ count($edit->old_items ?? []) }} &rarr; {{ count($edit->items ?? []) }} item
                        </p>
                    </div>

                    <div class="grid grid-cols-1 gap-3 p-3 md:grid-cols-2">
                        @foreach ($sections as $sec)
                            <div class="min-w-0">
                                <p class="mb-1 text-xs font-semibold uppercase tracking-wider {{ $sec['tone'] }}">
                                    {{ $sec['title'] }}
                                    <span class="ml-1 font-normal normal-case text-slate-400">{{ count($sec['rows']) }}
                                        item</span>
                                </p>
                                <div class="max-h-72 overflow-auto rounded-lg border border-slate-200">
                                    <table class="w-full divide-y divide-slate-200 text-xs">
                                        <thead class="sticky top-0 bg-slate-50 text-left font-semibold text-slate-500">
                                            <tr>
                                                <th class="px-2 py-1.5">Material</th>
                                                {{-- Breakdown tidak lagi memakai Jenis MTO --}}
                                                @unless ($isBreakdown)
                                                    <th class="px-2 py-1.5">Jenis</th>
                                                @endunless
                                                @if ($isBreakdown)
                                                    <th class="px-2 py-1.5">Panel</th>
                                                @endif
                                                <th class="px-2 py-1.5 text-right">Qty</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-100">
                                            @forelse ($sec['rows'] as $row)
                                                @php $m = $editMaterials[$row['material_id']] ?? null; @endphp
                                                <tr>
                                                    <td class="px-2 py-1.5">
                                                        <span
                                                            class="font-medium text-slate-900">{{ $m->item_code ?? '-' }}</span>
                                                        <span
                                                            class="block text-slate-500">{{ $m->deskripsi ?? '' }}</span>
                                                    </td>
                                                    @unless ($isBreakdown)
                                                        <td class="whitespace-nowrap px-2 py-1.5 text-slate-700">
                                                            {{ $editJenis[$row['jenis_mto_id'] ?? 0] ?? '-' }}</td>
                                                    @endunless
                                                    @if ($isBreakdown)
                                                        <td class="whitespace-nowrap px-2 py-1.5 text-slate-700">
                                                            {{ $editPanels[$row['panel_id'] ?? 0] ?? '-' }}</td>
                                                    @endif
                                                    <td
                                                        class="whitespace-nowrap px-2 py-1.5 text-right font-semibold text-slate-900">
                                                        {{ $fmtA($row['qty_mto']) }}</td>
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td colspan="3" class="px-2 py-3 text-center text-slate-400">
                                                        Tidak ada item</td>
                                                </tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div
                        class="flex flex-col gap-2 border-t border-slate-200 bg-slate-50 px-3 py-2.5 sm:flex-row sm:items-center sm:justify-between">
                        <form method="POST" action="{{ url('/mto/approvals/' . $edit->id . '/reject') }}"
                            class="flex min-w-0 flex-1 items-center gap-2">
                            @csrf
                            <input type="text" name="review_note" maxlength="255"
                                placeholder="Catatan penolakan (opsional)" class="{{ $ctlA }}">
                            <button type="submit"
                                class="inline-flex h-9 shrink-0 items-center gap-1 rounded-md border border-red-200 bg-white px-3 text-xs font-semibold text-red-600 transition-colors hover:bg-red-50">
                                <i class="bi bi-x-lg"></i> Tolak
                            </button>
                        </form>

                        <form method="POST" action="{{ url('/mto/approvals/' . $edit->id . '/approve') }}"
                            onsubmit="return confirm('Setujui perubahan Rev {{ $rev->revisi ?? '' }}? Semua item revisi ini akan diganti.')">
                            @csrf
                            <button type="submit"
                                class="inline-flex h-9 w-full items-center justify-center gap-1 rounded-md bg-brand-700 px-4 text-xs font-semibold text-white transition-colors hover:bg-brand-600 sm:w-auto">
                                <i class="bi bi-check-lg"></i> Setujui
                            </button>
                        </form>
                    </div>
                </div>
            @empty
                <p class="py-8 text-center text-sm text-slate-400">Tidak ada pengajuan yang menunggu approval.</p>
            @endforelse
        </div>
    </dialog>

    @if (session('open_approval'))
        <script>
            document.getElementById('approvalModal').showModal();
        </script>
    @endif
@endif
