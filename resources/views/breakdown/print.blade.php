@php
    $fmt = fn($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
    // Remark dalam satu baris, tanggal di bulan yang sama digabung: "MR 17, 26 DEC, 3 JAN"
    $remark = fn($days) => collect($days)->isEmpty()
        ? '-'
        : 'MR ' .
            collect($days)
                ->groupBy(fn($d) => $d->format('Y-m'))
                ->map(
                    fn($g) => $g->map(fn($d) => $d->format('d'))->implode(', ') .
                        ' ' .
                        strtoupper($g->first()->format('M')),
                )
                ->implode(', ');
    // BA tanpa panel berlaku untuk semua panel
    $adaBa = fn($r) => collect($baMap[$r->material_id] ?? [])->contains(
        fn($ba) => $ba['panel_id'] === null || $ba['panel_id'] === (int) $r->panel_id,
    );
    // Kalau panel sudah dipilih, kolom PANEL tidak perlu (sudah ada di kop)
    $showPanel = !$panelNama;
    // Judul baris kedua: jenis MTO dari filter, kosong = semua MTO
    $namaJenis = $jenis ? strtoupper($jenis->nama_jenis_mto) : 'SEMUA MTO';
    // Warna status (sama dengan halaman): boros merah, kurang req kuning
    $statStyle = [
        'BOROS' => 'background:#dc2626;color:#fff;',
        'KURANG REQ' => 'background:#fde047;color:#0f172a;',
        'SESUAI MTO' => 'color:#475569;',
    ];
@endphp
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>&nbsp;</title>
    <style>
        /* margin 0 = header/footer bawaan Chrome (tanggal, judul, URL, nomor halaman) hilang */
        @page {
            size: A4 portrait;
            margin: 0;
        }

        * {
            box-sizing: border-box;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        html,
        body {
            margin: 0;
            padding: 0;
        }

        /* Template memakai Calibri (Carlito = pengganti yang metriknya sama) */
        body {
            font-family: Calibri, Carlito, "Segoe UI", Arial, sans-serif;
            font-size: 11pt;
            color: #000;
        }

        /* Margin kertas dibuat sendiri: samping lewat padding, atas-bawah lewat spacer
     (spacer di thead/tfoot ikut berulang di tiap halaman) */
        .page {
            width: 100%;
            border-collapse: collapse;
        }

        .page>thead>tr>td {
            height: 12mm;
            padding: 0;
            border: 0;
        }

        .page>tfoot>tr>td {
            height: 32mm;
            padding: 0;
            border: 0;
        }

        .page>tbody>tr>td {
            padding: 0 12mm;
            border: 0;
        }

        /* Logo di-crop lewat CSS (ruang putih PNG dibuang) supaya tepi kiri/kanannya presisi,
     lalu tulisan PT. KARYA TEKNIK UTAMA dibuat selebar logo */
        .brand {
            width: 46mm;
        }

        .logo-crop {
            position: relative;
            width: 46mm;
            height: 9.77mm;
            overflow: hidden;
        }

        .logo-crop img {
            position: absolute;
            left: -1.13mm;
            top: -1.88mm;
            width: 48.63mm;
            height: auto;
            max-width: none;
        }

        .company {
            display: block;
            width: 46mm;
            height: 4.31mm;
            margin-top: 1mm;
        }

        .title {
            text-align: center;
            font-weight: bold;
            font-size: 12pt;
            margin: 3mm 0 2mm;
            line-height: 1.05;
        }

        /* Baris kop: logo+tulisan di kiri, strip biru di kanan, atasnya sama-sama rata */
        .head {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
        }

        .strip {
            display: block;
            flex: none;
            width: 70mm;
            height: 14.2mm;
        }

        /* Footer: strip biru + alamat, tampil di bawah setiap halaman */
        .footer {
            font-family: Calibri, Carlito, "Segoe UI", Arial, sans-serif;
            position: fixed;
            bottom: 8mm;
            left: 12mm;
            right: 12mm;
            text-align: center;
        }

        .footer-band {
            position: relative;
            height: 8mm;
        }

        .footer-band svg {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            display: block;
        }

        .footer-band span {
            position: absolute;
            top: 0;
            height: 100%;
            display: flex;
            align-items: center;
            color: #fff;
            font-size: 8pt;
            letter-spacing: .2px;
        }

        .footer-band .l {
            left: 4mm;
        }

        .footer-band .r {
            right: 4mm;
        }

        .footer-addr {
            margin-top: 2.5mm;
            font-size: 8.5pt;
            line-height: 1.4;
            color: #222;
        }

        /* Info hull: label biasa, isi tebal dengan garis bawah (seperti template) */
        table.meta {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0 1.2mm;
            margin-bottom: 4mm;
        }

        table.meta td {
            padding: 0 2px;
            vertical-align: bottom;
        }

        table.meta td.v {
            font-weight: bold;
            border-bottom: 1px solid #000;
            padding-left: 4px;
        }

        table.meta td.gap {
            width: 8%;
        }

        table.items {
            width: 100%;
            table-layout: fixed;
            border-collapse: collapse;
        }

        table.items th,
        table.items td {
            border: 0.5pt solid #000;
            padding: 0.5mm 1mm;
            line-height: 1.1;
            font-size: 9pt;
            vertical-align: middle;
        }

        table.items th {
            font-weight: bold;
            text-align: center;
            background: #fff;
            padding: 1mm 0.5mm;
            white-space: nowrap;
        }

        table.items td {
            height: 4.6mm;
            word-wrap: break-word;
        }

        /* Kolom Rev dibuat kecil supaya tempatnya dipakai nama material */
        table.items th.rev,
        table.items td.rev {
            padding-left: 0.2mm;
            padding-right: 0.2mm;
            font-size: 8pt;
            text-align: center;
            white-space: normal;
        }

        /* Revisi aktif: kolom abu-abu */
        table.items th.aktif,
        table.items td.aktif {
            background: #e2e8f0;
            font-weight: bold;
        }

        table.items thead {
            display: table-header-group;
        }

        table.items tr {
            page-break-inside: avoid;
        }
    </style>
</head>

<body>

    {{-- Footer --}}
    <div class="footer">
        <div class="footer-band">
            <svg viewBox="0 0 1000 40" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                <defs>
                    <linearGradient id="fg" x1="0" x2="1" y1="0" y2="0">
                        <stop offset="0" stop-color="#2c5293" />
                        <stop offset="0.55" stop-color="#2f6bb3" />
                        <stop offset="1" stop-color="#7c97c9" />
                    </linearGradient>
                </defs>
                <rect width="1000" height="40" fill="url(#fg)" />
                <polygon points="470,0 640,0 570,40 400,40" fill="#4a7fc0" />
                <polygon points="640,0 800,0 730,40 570,40" fill="#7c97c9" />
                <polygon points="800,0 1000,0 1000,40 730,40" fill="#a9bde3" />
            </svg>
            <span class="l">www.ktushipyard.com</span>
            <span class="r">info@ktushipyard.com</span>
        </div>
        <div class="footer-addr">
            <b>Head Office:</b> Jl. Kali Besar Barat No.37, Jakarta Barat, Jakarta 11230<br>
            <b>Telephone:</b> (021) 6910382
        </div>
    </div>

    <table class="page">
        <thead>
            <tr>
                <td></td>
            </tr>
        </thead>
        <tfoot>
            <tr>
                <td></td>
            </tr>
        </tfoot>
        <tbody>
            <tr>
                <td>

                    <div class="head">
                        <div class="brand">
                            <div class="logo-crop">
                                <img src="{{ asset('images/logo_bluefont_side.png') }}" alt="KTU Shipyard">
                            </div>
                            <svg class="company" viewBox="0 0 704 66" xmlns="http://www.w3.org/2000/svg"
                                aria-label="PT. KARYA TEKNIK UTAMA">
                                <text x="0" y="52" textLength="704" lengthAdjust="spacingAndGlyphs"
                                    font-family="Calibri, Carlito, 'Segoe UI', Arial, sans-serif" font-size="56"
                                    font-weight="400" fill="#1a1a40">PT. KARYA TEKNIK UTAMA</text>
                            </svg>
                        </div>
                        <svg class="strip" viewBox="0 0 547 102" preserveAspectRatio="none"
                            xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                            <polygon points="0,0 217,0 282,102 67,102" fill="#2c5293" />
                            <polygon points="217,0 297,0 362,102 282,102" fill="#2f6bb3" />
                            <polygon points="297,0 382,0 449,102 362,102" fill="#7c97c9" />
                            <polygon points="382,0 547,0 547,102 449,102" fill="#a9bde3" />
                        </svg>
                    </div>

                    <div class="title">
                        BREAKDOWN MATERIAL TAKE OFF VS REQUEST<br>
                        {{ $namaJenis }}
                    </div>

                    <table class="meta">
                        <tr>
                            <td width="19%">Hull / Project No.</td>
                            <td class="v" width="39%">: HULL {{ $project->hull_no }}</td>
                            <td class="gap"></td>
                            <td width="9%">Date</td>
                            <td class="v">: {{ now()->format('d F Y') }}</td>
                        </tr>
                        <tr>
                            <td>Dimension</td>
                            <td class="v">: {{ $project->ukuran_kapal }}</td>
                            <td class="gap"></td>
                            <td>Rev.</td>
                            <td class="v">:
                                {{ $jenis ? $revisions->whereIn('id', $aktifIds)->pluck('revisi')->implode(', ') : $revLabel }}
                            </td>
                        </tr>
                        <tr>
                            <td>Jenis Kapal</td>
                            <td class="v">: {{ $project->jenisKapal->nama_jenis_kapal ?? '-' }}</td>
                            <td class="gap"></td>
                            <td>Status</td>
                            <td class="v">: {{ $hullStatusLabel }}</td>
                        </tr>
                        <tr>
                            <td>Lokasi</td>
                            <td class="v">: {{ $lokasiNama ?? '-' }}</td>
                            <td class="gap"></td>
                            <td>MR</td>
                            <td class="v">:
                                {{ $selectedMr ? 's/d ' . strtoupper($selectedMr->tanggal_request->format('d M Y H:i')) : 'Semua MR' }}
                            </td>
                        </tr>
                        <tr>
                            <td>Panel</td>
                            <td class="v">: {{ $panelNama ?? 'Semua panel' }}</td>
                            <td class="gap"></td>
                            <td>Total</td>
                            <td class="v">: {{ $list->count() }} baris</td>
                        </tr>
                    </table>

                    <table class="items">
                        <colgroup>
                            <col style="width:3.6%">
                            @if ($showPanel)
                                <col style="width:10%">
                            @endif
                            <col>
                            @foreach ($revisions as $rv)
                                <col style="width:{{ $jenis ? '3.9%' : '6.5%' }}">
                            @endforeach
                            <col style="width:4.6%">
                            <col style="width:4.6%">
                            <col style="width:4.6%">
                            <col style="width:10.2%">
                            <col style="width:14%">
                            <col style="width:5%">
                        </colgroup>
                        <thead>
                            <tr>
                                <th>NO.</th>
                                @if ($showPanel)
                                    <th>PANEL</th>
                                @endif
                                <th>ITEM</th>
                                @foreach ($revisions as $rv)
                                    <th class="rev {{ in_array($rv->id, $aktifIds, true) ? 'aktif' : '' }}">
                                        @unless ($jenis)
                                            {{ $rv->jenisMto->nama_jenis_mto ?? 'Tanpa jenis' }}<br>
                                        @endunless
                                        Rev {{ $rv->revisi }}
                                    </th>
                                @endforeach
                                <th>MTO</th>
                                <th>ACC.<br>REQ</th>
                                <th>SISA</th>
                                <th>STATUS</th>
                                <th>REMARK</th>
                                <th>BA</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($list as $r)
                                <tr>
                                    <td align="center">{{ $loop->iteration }}</td>
                                    @if ($showPanel)
                                        <td align="center" style="font-size:8.5pt;">{{ $r->panel }}</td>
                                    @endif
                                    <td>{{ $r->deskripsi ?? '-' }}</td>
                                    @foreach ($revisions as $rv)
                                        <td class="rev {{ in_array($rv->id, $aktifIds, true) ? 'aktif' : '' }}">
                                            {{ $fmt($r->revs[$rv->id] ?? 0) }}</td>
                                    @endforeach
                                    <td align="center">{{ $fmt($r->qty_mto) }}</td>
                                    <td align="center">{{ $fmt($r->qty_req) }}</td>
                                    <td align="center" style="{{ $r->sisa < 0 ? 'font-weight:bold;' : '' }}">
                                        {{ $fmt($r->sisa) }}</td>
                                    <td align="center"
                                        style="font-size:8.5pt;font-weight:bold;white-space:nowrap;padding-left:0;padding-right:0;{{ $statStyle[$r->status] ?? '' }}">
                                        {{ $r->status }}</td>
                                    <td class="remark">
                                        {{ $remark($r->days) }}
                                    </td>
                                    {{-- Sesuai MTO tidak perlu BA, jadi "-" --}}
                                    <td align="center" style="white-space:nowrap;padding-left:0;padding-right:0;">
                                        {{ $adaBa($r) ? 'Ada' : ($r->status === 'SESUAI MTO' ? '-' : 'Tidak') }}
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ ($showPanel ? 9 : 8) + $revisions->count() }}" align="center">
                                        Tidak ada data.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>

                    <p style="margin:2mm 0 0;font-size:8pt;color:#333;">
                        Kolom abu-abu = revisi aktif, dipakai untuk menghitung status.
                    </p>

                </td>
            </tr>
        </tbody>
    </table>

    <script>
        window.addEventListener('load', () => setTimeout(() => window.print(), 300));
    </script>
</body>

</html>
