@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    @php
        $fmt = fn($n) => rtrim(rtrim(number_format((float) $n, 3, ',', '.'), '0'), ',');
        $total = $boros + $kurang + $sesuai;
        $pctOf = fn($n) => $total ? round(($n / $total) * 100) : 0;

        // Query filter yang dibawa ke halaman lain
        $base = array_filter([
            'lokasi' => $lokasiId,
            'jenis' => $jenisId,
            'project' => $projectId,
            'dari' => $dari,
            'sampai' => $sampai,
        ]);
        $dashUrl = fn($extra = []) => url('/dashboard?' . http_build_query(array_filter(array_merge($base, $extra))));
        $statusUrl = fn($s) => $dashUrl(['status' => $s]);
        $summaryUrl = fn($r) => url(
            '/summary?' . http_build_query(['project' => $r->project_id, 'material' => $r->material_id]),
        );
        $panelUrl = fn($projectId, $panelId) => url(
            '/material-requests?' .
                http_build_query(
                    array_filter([
                        'project' => $projectId,
                        'panel' => $panelId,
                        'dari' => $dari,
                        'sampai' => $sampai,
                    ]),
                ),
        );

        /*
         | DATA CHART
         | $chartItems (dari controller) = semua item tanpa pagination, ikut filter status.
         | Kalau tidak dikirim, chart memakai item di halaman daftar yang sedang tampil.
         */
        $src = collect($chartItems ?? $list->items());
        $scope = isset($chartItems) ? 'Semua item' : 'Plate di halaman ini';
        if ($status) {
            $scope .= ' · ' . ($status === 'BOROS' ? 'Boros' : 'Kurang Req');
        }
        $num = fn($n) => round((float) $n, 3);

        // 1. MTO vs request: per hull, atau per material kalau hanya ada satu hull
        $multiHull = $src->pluck('project_id')->unique()->count() > 1;
        $compare = $src
            ->groupBy($multiHull ? 'project_id' : 'material_id')
            ->map(
                fn($g) => [
                    'label' => $multiHull ? 'Hull ' . $g->first()->hull_no : (string) $g->first()->item_code,
                    'mto' => $num($g->sum('qty_mto')),
                    'req' => $num($g->sum('qty_req')),
                    'url' => $multiHull
                        ? $dashUrl(['project' => $g->first()->project_id, 'status' => $status])
                        : $summaryUrl($g->first()),
                ],
            )
            ->sortByDesc(fn($x) => max($x['mto'], $x['req']))
            ->take(10)
            ->values();

        // 2. Panel dengan request terbanyak
        $panelTop = $src
            ->flatMap(
                fn($r) => collect($r->panels ?? [])->map(
                    fn($pn) => [
                        'key' => $r->project_id . '-' . $pn->id,
                        'label' => $multiHull ? [(string) $pn->nama, 'Hull ' . $r->hull_no] : [(string) $pn->nama],
                        'qty' => (float) $pn->qty,
                        'url' => $panelUrl($r->project_id, $pn->id),
                    ],
                ),
            )
            ->groupBy('key')
            ->map(fn($g) => array_merge($g->first(), ['qty' => $num($g->sum('qty'))]))
            ->sortByDesc('qty')
            ->take(8)
            ->values();

        $dash = [
            'status' => [
                'labels' => ['Kurang Req', 'Sesuai MTO', 'Boros'],
                'data' => [(int) $kurang, (int) $sesuai, (int) $boros],
                'urls' => [$statusUrl('KURANG REQ'), null, $statusUrl('BOROS')],
            ],
            'compare' => $compare,
            'panel' => $panelTop,
        ];

        $barH = fn($rows) => 'height:' . (max($rows, 2) * 40 + 40) . 'px';
        $maxQty = max((float) $totalMto, (float) $totalReq, 1);
        $selisih = (float) $totalReq - (float) $totalMto;
    @endphp

    {{-- CSS ditulis di sini (scope .dx) supaya tidak bergantung pada build Tailwind --}}
    <style>
        .dx { --ink: #0f172a; --ink2: #475569; --ink3: #64748b; --line: #e2e8f0; --soft: #f1f5f9; color: var(--ink); }
        .dx * { box-sizing: border-box; }
        .dx-grid { display: grid; grid-template-columns: repeat(12, minmax(0, 1fr)); gap: 1rem; }
        .dx-grid + .dx-grid { margin-top: 1rem; }
        .dx-3, .dx-4, .dx-8, .dx-12 { grid-column: span 12; min-width: 0; }

        .dx-card { border: 1px solid var(--line); border-radius: 1rem; padding: 1.25rem; display: flex; flex-direction: column; }
        .dx-card:not(.dx-hero) { background: #fff; }
        .dx-head { display: flex; align-items: flex-start; justify-content: space-between; gap: .75rem; margin-bottom: 1rem; }
        .dx-head h2 { font-size: .9375rem; font-weight: 600; line-height: 1.3; }
        .dx-sub { font-size: .75rem; color: var(--ink3); margin-top: .2rem; line-height: 1.45; }
        .dx-btn { flex: none; font-size: .75rem; font-weight: 500; color: var(--ink2); border: 1px solid var(--line); border-radius: .5rem; padding: .3rem .6rem; background: #fff; cursor: pointer; }
        .dx-btn:hover { background: var(--soft); }
        .dx a:focus-visible, .dx button:focus-visible { outline: 2px solid #0284c7; outline-offset: 2px; }

        .dx-legend { display: flex; flex-wrap: wrap; gap: .35rem 1rem; font-size: .75rem; color: var(--ink2); margin-bottom: .75rem; }
        .dx-legend span { display: inline-flex; align-items: center; gap: .4rem; }
        .dx-dot { display: inline-block; flex: none; width: .625rem; height: .625rem; border-radius: 3px; }

        .dx-plot { position: relative; width: 100%; min-width: 0; }
        .dx-fill { flex: 1 1 auto; min-height: 280px; }
        .dx-empty { display: flex; flex: 1; align-items: center; justify-content: center; min-height: 180px; text-align: center; font-size: .8125rem; color: var(--ink3); }
        .dx-table { overflow: auto; max-height: 360px; }
        .dx-table table { width: 100%; border-collapse: collapse; font-size: .75rem; }
        .dx-table th, .dx-table td { padding: .5rem; border-bottom: 1px solid var(--line); text-align: right; font-variant-numeric: tabular-nums; }
        .dx-table th { color: var(--ink3); font-weight: 600; }
        .dx-table th:first-child, .dx-table td:first-child { text-align: left; }
        .dx [hidden] { display: none !important; }

        .dx-kpi { justify-content: space-between; }
        .dx-kpi-label { font-size: .8125rem; font-weight: 500; color: var(--ink2); }
        .dx-kpi-val { font-size: 1.875rem; font-weight: 700; letter-spacing: -.025em; line-height: 1.1; margin: .75rem 0; overflow-wrap: anywhere; }
        .dx-meter { height: .5rem; border-radius: 99px; background: var(--soft); overflow: hidden; }
        .dx-meter > i { display: block; height: 100%; border-radius: 99px; }
        .dx-kpi .dx-sub { margin-top: .6rem; }
        .dx-hero { border: 0; color: #fff; }
        .dx-hero .dx-kpi-label, .dx-hero .dx-sub { color: rgba(255, 255, 255, .88); }
        .dx-hero .dx-meter { background: rgba(255, 255, 255, .25); }
        .dx-hero .dx-meter > i { background: #fff; }

        /* Cover: bingkai bulat di belakang donut */
        .dx-donut-cover { width: fit-content; margin: .25rem auto 1.25rem; padding: 4px; border-radius: 50%; background: #f8fafc; box-shadow: inset 0 0 0 1px #eef2f6; }
        .dx-donut { position: relative; width: 190px; height: 190px; }
        .dx-donut canvas { position: relative; z-index: 1; filter: drop-shadow(0 2px 3px rgba(15, 23, 42, .1)); }
        .dx-donut-mid { position: absolute; inset: 32px; display: flex; flex-direction: column; align-items: center; justify-content: center; pointer-events: none; }
        .dx-donut-cover .dx-empty { width: 190px; height: 190px; padding: 1.5rem; }
        .dx-donut-mid b { font-size: 1.875rem; line-height: 1.1; }
        .dx-donut-mid span { font-size: .75rem; color: var(--ink3); }
        .dx-stat { display: flex; align-items: center; justify-content: space-between; gap: .5rem; padding: .65rem .75rem; border-radius: .625rem; font-size: .8125rem; color: var(--ink2); }
        .dx-stat + .dx-stat { margin-top: .125rem; }
        a.dx-stat:hover, .dx-stat.is-on { background: var(--soft); }
        .dx-stat > span { display: inline-flex; align-items: center; gap: .55rem; }
        .dx-stat b { font-size: 1.0625rem; color: var(--ink); }
        .dx-stat small { min-width: 2.4rem; text-align: right; color: var(--ink3); font-size: .75rem; }

        .dx-tabs { display: inline-flex; flex-wrap: wrap; gap: .2rem; padding: .2rem; border-radius: .625rem; background: var(--soft); }
        .dx-tabs a { padding: .35rem .75rem; border-radius: .45rem; font-size: .75rem; font-weight: 500; color: var(--ink2); }
        .dx-tabs a.is-on { background: #fff; color: var(--ink); font-weight: 600; box-shadow: 0 1px 2px rgba(15, 23, 42, .12); }
        .dx-list-head { flex-wrap: wrap; padding: 1.25rem 1.25rem 0; }
        .dx-row { padding: .95rem 1.25rem; border-top: 1px solid var(--soft); }
        .dx-row:hover { background: #f8fafc; }
        .dx-row-main { display: grid; gap: .65rem 1.5rem; align-items: center; grid-template-columns: minmax(0, 1fr) auto; }
        .dx-row-prog { grid-column: 1 / -1; order: 1; }
        .dx-row-prog p { display: flex; justify-content: space-between; gap: .75rem; font-size: .75rem; color: var(--ink3); margin-bottom: .35rem; }
        .dx-row-prog p b { color: var(--ink); }
        .dx-code { font-size: .75rem; color: var(--ink3); }
        .dx-desc { font-size: .875rem; font-weight: 500; overflow-wrap: anywhere; }
        .dx-badge { justify-self: end; white-space: nowrap; border-radius: 99px; padding: .25rem .65rem; font-size: .75rem; font-weight: 600; }
        .dx-badge.boros { background: #fef2f2; color: #b91c1c; }
        .dx-badge.kurang { background: #fffbeb; color: #92400e; }
        .dx-panels { display: flex; flex-wrap: wrap; gap: .375rem; margin-top: .65rem; }

        .dash-filter { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }
        .dash-filter > div, .dash-filter > a { flex: 1 1 0%; min-width: 7.5rem; }
        .dash-filter select, .dash-filter input[type="date"], .dash-filter > a { height: 2.375rem; width: 100%; min-width: 0; border: 1px solid #cbd5e1; border-radius: .5rem; background-color: #fff; font-size: .75rem; color: var(--ink); }
        .dash-filter select, .dash-filter input[type="date"] { padding: 0 .6rem; }
        .dash-filter select:focus, .dash-filter input:focus { outline: 2px solid #0284c7; outline-offset: 1px; }
        .dash-filter > a { display: inline-flex; align-items: center; justify-content: center; font-weight: 600; color: var(--ink3); }
        .dash-filter > a:hover { background: var(--soft); }
        .dash-filter > a.is-on { border-color: #fecaca; color: #dc2626; }

        @media (max-width: 639px) {
            .dash-filter { flex-direction: column; align-items: stretch; flex-wrap: nowrap; }
            .dash-filter > div, .dash-filter > a { flex: none; width: 100%; min-width: 0; }
        }
        @media (min-width: 640px) {
            .dx-3 { grid-column: span 6; }
        }
        @media (min-width: 1024px) {
            .dx-3 { grid-column: span 3; }
            .dx-4 { grid-column: span 4; }
            .dx-8 { grid-column: span 8; }
            .dx-row-main { grid-template-columns: minmax(0, 1fr) minmax(0, 22rem) 9rem; }
            .dx-row-prog { grid-column: auto; order: 0; }
            .dx-kpi { min-height: 9.25rem; }
        }
    </style>

    <div class="dx -m-4 min-h-full bg-slate-50 p-4 sm:-m-6 sm:p-6">
        {{-- Header --}}
        <div class="mb-5">
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">Dashboard</h1>
            <p class="mt-1 text-xs text-slate-500">
                Pemakaian material terhadap MTO aktif
                @if (!$filtered)
                    &middot; semua hull
                @endif
            </p>
        </div>

        {{-- Filter --}}
        <form method="GET" action="{{ url('/dashboard') }}" class="dash-filter mb-4">
            <div>
                <select name="lokasi" aria-label="Lokasi" onchange="this.form.project.value=''; this.form.submit()">
                    <option value="">Semua lokasi</option>
                    @foreach ($lokasis as $l)
                        <option value="{{ $l->id }}" @selected($l->id === $lokasiId)>{{ $l->nama_lokasi }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <select name="jenis" aria-label="Jenis kapal"
                    onchange="this.form.project.value=''; this.form.submit()">
                    <option value="">Semua jenis</option>
                    @foreach ($jenisKapals as $j)
                        <option value="{{ $j->id }}" @selected($j->id === $jenisId)>{{ $j->nama_jenis_kapal }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <select name="project" aria-label="Hull" onchange="this.form.submit()">
                    <option value="">Semua hull</option>
                    @foreach ($projects as $p)
                        <option value="{{ $p->id }}" @selected($p->id === $projectId)>Hull {{ $p->hull_no }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <input name="dari" type="date" value="{{ $dari }}" title="Dari tanggal" aria-label="Dari tanggal"
                    onchange="this.form.submit()">
            </div>
            <div>
                <input name="sampai" type="date" value="{{ $sampai }}" title="Sampai tanggal"
                    aria-label="Sampai tanggal" onchange="this.form.submit()">
            </div>
            <a href="{{ url('/dashboard') }}" class="{{ $filtered ? 'is-on' : '' }}">Reset</a>

            @if ($status)
                <input type="hidden" name="status" value="{{ $status }}">
            @endif
            <noscript><button type="submit" class="dx-btn">OK</button></noscript>
        </form>

        {{-- KPI --}}
        <div class="dx-grid">
            <div class="dx-3 dx-card dx-kpi dx-hero bg-gradient-to-br from-brand-700 to-brand-600">
                <p class="dx-kpi-label">Request terhadap MTO</p>
                <p class="dx-kpi-val">{{ $fmt($progress) }}%</p>
                <div>
                    <div class="dx-meter"><i style="width: {{ max(0, min($progress, 100)) }}%"></i></div>
                    <p class="dx-sub">
                        @isset($fulfilled)
                            {{ $fmt($fulfilled) }} dari {{ $fmt($totalMto) }} sudah terpenuhi
                        @endisset
                    </p>
                </div>
            </div>
            <div class="dx-3 dx-card dx-kpi">
                <p class="dx-kpi-label">Total MTO</p>
                <p class="dx-kpi-val">{{ $fmt($totalMto) }}</p>
                <div>
                    <div class="dx-meter"><i style="width: {{ ($totalMto / $maxQty) * 100 }}%; background: #94a3b8"></i></div>
                    <p class="dx-sub">Kebutuhan menurut MTO aktif</p>
                </div>
            </div>
            <div class="dx-3 dx-card dx-kpi">
                <p class="dx-kpi-label">Total Request</p>
                <p class="dx-kpi-val">{{ $fmt($totalReq) }}</p>
                <div>
                    <div class="dx-meter"><i style="width: {{ ($totalReq / $maxQty) * 100 }}%; background: #0284c7"></i></div>
                    <p class="dx-sub">
                        @if ($selisih > 0)
                            {{ $fmt($selisih) }} di atas MTO
                        @elseif ($selisih < 0)
                            {{ $fmt(abs($selisih)) }} di bawah MTO
                        @else
                            Sama dengan MTO
                        @endif
                    </p>
                </div>
            </div>
            <div class="dx-3 dx-card dx-kpi">
                <p class="dx-kpi-label">Item perlu tindakan</p>
                <p class="dx-kpi-val">{{ $fmt($kurang + $boros) }}</p>
                <div>
                    <div class="dx-meter"><i style="width: {{ $total ? (($kurang + $boros) / $total) * 100 : 0 }}%; background: #475569"></i></div>
                    <p class="dx-sub">{{ $pctOf($kurang + $boros) }}% dari {{ $fmt($total) }} item</p>
                </div>
            </div>
        </div>

        {{-- MTO vs request + status --}}
        <div class="dx-grid">
            <section class="dx-8 dx-card" data-card>
                <div class="dx-head">
                    <div>
                        <h2>MTO dan request per {{ $multiHull ? 'hull' : 'material' }}</h2>
                        <p class="dx-sub">{{ $scope }} &middot; maksimal 10 terbesar</p>
                    </div>
                </div>
                <div class="dx-legend">
                    <span><i class="dx-dot" style="background:#94a3b8"></i>MTO</span>
                    <span><i class="dx-dot" style="background:#0284c7"></i>Request</span>
                </div>
                <div class="dx-plot dx-fill"><canvas id="dx-compare" role="img"
                        aria-label="Grafik batang MTO dan request"></canvas></div>
            </section>

            <section class="dx-4 dx-card">
                <div class="dx-head">
                    <div>
                        <h2>Status item</h2>
                        <p class="dx-sub">Klik Kurang Req atau Boros untuk memfilter</p>
                    </div>
                </div>
                <div class="dx-donut-cover">
                    <div class="dx-donut">
                        <canvas id="dx-status" role="img"
                            aria-label="Kurang Req {{ $kurang }}, Sesuai MTO {{ $sesuai }}, Boros {{ $boros }}"></canvas>
                        <div class="dx-donut-mid"><b>{{ $fmt($total) }}</b><span>total item</span></div>
                    </div>
                </div>
                <div>
                    @foreach ([['KURANG REQ', 'Kurang Req', '#f59e0b', $kurang], ['SESUAI MTO', 'Sesuai MTO', '#10b981', $sesuai], ['BOROS', 'Boros', '#ef4444', $boros]] as [$key, $name, $color, $n])
                        @php $tag = $key === 'SESUAI MTO' ? 'div' : 'a'; @endphp
                        <{{ $tag }} class="dx-stat {{ $status === $key ? 'is-on' : '' }}"
                            @if ($tag === 'a') href="{{ $statusUrl($key) }}" @endif>
                            <span><i class="dx-dot" style="background:{{ $color }}"></i>{{ $name }}</span>
                            <span><b>{{ $fmt($n) }}</b><small>{{ $pctOf($n) }}%</small></span>
                            </{{ $tag }}>
                    @endforeach
                </div>
            </section>
        </div>

        {{-- Daftar bermasalah --}}
        <div class="dx-grid">
            <section class="dx-12 dx-card" style="padding:0; overflow:hidden">
                <div class="dx-head dx-list-head">
                    <div>
                        <h2>Plate bermasalah</h2>
                        <p class="dx-sub">{{ $fmt($list->total()) }} item &middot; klik item untuk buka Summary, klik panel
                            untuk lihat request-nya</p>
                    </div>
                    <nav class="dx-tabs" aria-label="Filter status">
                        @foreach (['' => 'Semua', 'KURANG REQ' => 'Kurang Req', 'BOROS' => 'Boros'] as $key => $name)
                            <a href="{{ $statusUrl($key) }}" class="{{ (string) $status === $key ? 'is-on' : '' }}"
                                @if ((string) $status === $key) aria-current="true" @endif>{{ $name }}</a>
                        @endforeach
                    </nav>
                </div>

                <ul>
                    @forelse ($list as $r)
                        @php
                            $isBoros = $r->status === 'BOROS';
                            $pct = $r->qty_mto > 0 ? round(($r->qty_req / $r->qty_mto) * 100) : null;
                        @endphp
                        <li class="dx-row">
                            <a href="{{ $summaryUrl($r) }}" class="dx-row-main">
                                <div style="min-width:0">
                                    <p class="dx-code">Hull {{ $r->hull_no }} &middot; {{ $r->item_code }}</p>
                                    <p class="dx-desc">{{ $r->deskripsi }}</p>
                                </div>
                                <div class="dx-row-prog">
                                    <p>
                                        <span>Diminta <b>{{ $fmt($r->qty_req) }}</b> dari MTO
                                            <b>{{ $fmt($r->qty_mto) }}</b></span>
                                        <b>{{ $pct === null ? 'Tanpa MTO' : $pct . '%' }}</b>
                                    </p>
                                    <div class="dx-meter"><i
                                            style="width: {{ min($pct ?? 100, 100) }}%; background: {{ $isBoros ? '#ef4444' : '#f59e0b' }}"></i>
                                    </div>
                                </div>
                                <span class="dx-badge {{ $isBoros ? 'boros' : 'kurang' }}">
                                    {{ $isBoros ? 'Boros' : 'Kurang' }} {{ $fmt(abs($r->sisa)) }}</span>
                            </a>

                            @if ($r->panels->isNotEmpty())
                                <div class="dx-panels">
                                    @foreach ($r->panels as $pn)
                                        <a href="{{ $panelUrl($r->project_id, $pn->id) }}"
                                            class="rounded-md bg-slate-100 px-2 py-1 text-[11px] font-medium text-slate-600 hover:bg-brand-50 hover:text-brand-700">
                                            {{ $pn->nama }}: <b>{{ $fmt($pn->qty) }}</b>
                                        </a>
                                    @endforeach
                                </div>
                            @endif
                        </li>
                    @empty
                        <li class="dx-row dx-empty">Tidak ada plate yang boros atau kurang request.</li>
                    @endforelse
                </ul>

                @if ($list->hasPages())
                    <div class="border-t border-slate-100 px-5 py-3">{{ $list->links() }}</div>
                @endif
            </section>
        </div>

        {{-- Panel: paling bawah --}}
        <div class="dx-grid">
            <section class="dx-12 dx-card" data-card>
                <div class="dx-head">
                    <div>
                        <h2>Panel dengan request terbanyak</h2>
                        <p class="dx-sub">{{ $scope }} &middot; klik batang untuk lihat request</p>
                    </div>
                </div>
                <div class="dx-plot" style="{{ $barH($panelTop->count()) }}"><canvas id="dx-panel" role="img"
                        aria-label="Grafik jumlah request per panel"></canvas></div>
            </section>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.9/dist/chart.umd.js"></script>
    <script>
        (() => {
            const D = @json($dash);
            const C = { kurang: '#f59e0b', sesuai: '#10b981', boros: '#ef4444', mto: '#94a3b8', req: '#0284c7' };
            const nf = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 3 });
            const compact = new Intl.NumberFormat('id-ID', { notation: 'compact', maximumFractionDigits: 1 });
            const el = id => document.getElementById(id);
            const flat = l => Array.isArray(l) ? l.join(' · ') : l;

            const message = (canvas, text) => {
                const box = document.createElement('div');
                box.className = 'dx-empty';
                box.textContent = text;
                canvas.parentElement.replaceWith(box);
            };

            if (!window.Chart) {
                document.querySelectorAll('.dx [data-card] canvas').forEach(c =>
                    message(c, 'Grafik gagal dimuat. Periksa koneksi internet lalu muat ulang halaman.'));
                return;
            }

            Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
            Chart.defaults.font.size = 11;
            Chart.defaults.color = '#64748b';
            Chart.defaults.maintainAspectRatio = false;
            Chart.defaults.plugins.legend.display = false;
            if (matchMedia('(prefers-reduced-motion: reduce)').matches) Chart.defaults.animation = false;
            Object.assign(Chart.defaults.plugins.tooltip, {
                backgroundColor: '#0f172a', padding: 10, cornerRadius: 8, boxPadding: 4, usePointStyle: true,
            });

            // Angka di ujung batang horizontal
            Chart.register({
                id: 'endLabels',
                afterDatasetsDraw(ch, _, opt) {
                    if (!opt.on) return;
                    const { ctx, data } = ch;
                    ctx.save();
                    ctx.font = '600 11px ' + Chart.defaults.font.family;
                    ctx.fillStyle = '#334155';
                    ctx.textBaseline = 'middle';
                    ch.getDatasetMeta(data.datasets.length - 1).data.forEach((bar, i) => {
                        const v = data.datasets.reduce((s, d) => s + d.data[i], 0);
                        ctx.textAlign = v < 0 ? 'right' : 'left';
                        ctx.fillText(nf.format(Math.abs(v)), bar.x + (v < 0 ? -6 : 6), bar.y);
                    });
                    ctx.restore();
                },
            });

            const chart = (id, hasData, cfg, table, urls) => {
                const canvas = el(id);
                if (!canvas) return;
                if (!hasData) return message(canvas, 'Belum ada data untuk filter ini.');

                if (urls) {
                    cfg.options.onClick = (_, hit) => { if (hit.length && urls[hit[0].index]) location.href = urls[hit[0].index]; };
                    cfg.options.onHover = (e, hit) => {
                        e.native.target.style.cursor = hit.length && urls[hit[0].index] ? 'pointer' : 'default';
                    };
                }
                new Chart(canvas, cfg);
                if (table) addTable(canvas, table);
            };

            // Tombol Tabel / Grafik di setiap kartu
            const addTable = (canvas, { head, rows }) => {
                const card = canvas.closest('[data-card]');
                const plot = canvas.parentElement;
                const wrap = document.createElement('div');
                wrap.className = 'dx-table';
                wrap.hidden = true;
                const t = wrap.appendChild(document.createElement('table'));
                [head, ...rows].forEach((r, i) => {
                    const tr = t.insertRow();
                    r.forEach(v => {
                        const c = tr.appendChild(document.createElement(i ? 'td' : 'th'));
                        c.textContent = typeof v === 'number' ? nf.format(v) : v;
                    });
                });
                plot.after(wrap);
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'dx-btn';
                btn.textContent = 'Tabel';
                btn.onclick = () => {
                    wrap.hidden = !wrap.hidden;
                    plot.hidden = !wrap.hidden;
                    btn.textContent = wrap.hidden ? 'Tabel' : 'Grafik';
                };
                card.querySelector('.dx-head').append(btn);
            };

            const grid = { color: '#eef2f6', drawTicks: false };
            const valueAxis = (extra = {}) => ({
                beginAtZero: true, grid, border: { display: false },
                ticks: { padding: 8, maxTicksLimit: 6, callback: v => compact.format(v) }, ...extra,
            });
            const catAxis = (extra = {}) => ({ grid: { display: false }, border: { color: '#cbd5e1' }, ...extra });
            const tip = {
                title: i => flat(i[0].chart.data.labels[i[0].dataIndex]),
                label: i => ` ${i.dataset.label}: ${nf.format(Math.abs(i.raw))}`,
            };
            const bar = { maxBarThickness: 20, borderRadius: 4 };
            const col = (rows, k) => rows.map(r => r[k]);

            // Status
            const s = D.status;
            chart('dx-status', s.data.some(Boolean), {
                type: 'doughnut',
                data: { labels: s.labels, datasets: [{ label: 'Item', data: s.data, backgroundColor: [C.kurang, C.sesuai, C.boros], borderWidth: 0, spacing: 2, hoverOffset: 4 }] },
                options: { cutout: '74%', layout: { padding: 4 }, plugins: { tooltip: { callbacks: { label: i => ` ${nf.format(i.raw)} item` } } } },
            }, null, s.urls);

            // MTO vs request
            chart('dx-compare', D.compare.length, {
                type: 'bar',
                data: { labels: col(D.compare, 'label'), datasets: [
                    { label: 'MTO', data: col(D.compare, 'mto'), backgroundColor: C.mto, ...bar, maxBarThickness: 36 },
                    { label: 'Request', data: col(D.compare, 'req'), backgroundColor: C.req, ...bar, maxBarThickness: 36 },
                ] },
                options: {
                    interaction: { mode: 'index', intersect: false },
                    datasets: { bar: { categoryPercentage: .7, barPercentage: .9 } },
                    scales: { x: catAxis(), y: valueAxis() },
                    plugins: { tooltip: { callbacks: { ...tip, footer: i => i[0].raw > 0 ? `Request ${nf.format(Math.round(i[1].raw / i[0].raw * 100))}% dari MTO` : 'Tanpa MTO' } } },
                },
            }, { head: ['Nama', 'MTO', 'Request'], rows: D.compare.map(r => [r.label, r.mto, r.req]) }, col(D.compare, 'url'));

            // Panel
            chart('dx-panel', D.panel.length, {
                type: 'bar',
                data: { labels: col(D.panel, 'label'), datasets: [{ label: 'Request', data: col(D.panel, 'qty'), backgroundColor: C.req, ...bar }] },
                options: {
                    indexAxis: 'y',
                    interaction: { mode: 'index', axis: 'y', intersect: false },
                    scales: { x: valueAxis({ grace: '15%' }), y: catAxis({ ticks: { autoSkip: false } }) },
                    plugins: { endLabels: { on: true }, tooltip: { callbacks: tip } },
                },
            }, { head: ['Panel', 'Request'], rows: D.panel.map(r => [flat(r.label), r.qty]) }, col(D.panel, 'url'));
        })();
    </script>
@endsection
