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

        /* Setiap BA mulai di halaman baru */
        .page+.page {
            break-before: page;
            page-break-before: always;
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

        /* Info BA: label biasa, isi tebal dengan garis bawah (seperti template) */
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
            word-break: break-word;
        }

        table.meta td.gap {
            width: 6%;
        }

        table.items {
            width: 100%;
            table-layout: fixed;
            border-collapse: collapse;
        }

        table.items th,
        table.items td {
            border: 1px solid #000;
            padding: 0.8mm 1.2mm;
            line-height: 1.15;
            font-size: 9.5pt;
        }

        table.items th {
            font-weight: bold;
            text-align: center;
            background: #fff;
            font-size: 9pt;
        }

        table.items td {
            height: 5.5mm;
            word-wrap: break-word;
        }

        table.items thead {
            display: table-header-group;
        }

        table.items tr {
            page-break-inside: avoid;
        }

        /* Keterangan BA */
        .ket {
            margin-top: 5mm;
            page-break-inside: avoid;
        }

        .ket-label {
            font-weight: bold;
            font-size: 10pt;
            margin-bottom: 1mm;
        }

        .ket-box {
            border: 1px solid #000;
            padding: 2mm 2.5mm;
            min-height: 22mm;
            font-size: 10pt;
            line-height: 1.3;
            white-space: pre-line;
            word-wrap: break-word;
        }

        /* Pembuat BA */
        .sign {
            margin-top: 6mm;
            width: 60mm;
            margin-left: auto;
            text-align: center;
            font-size: 10pt;
            page-break-inside: avoid;
        }

        .sign .space {
            height: 18mm;
        }

        .sign .name {
            font-weight: bold;
            border-bottom: 1px solid #000;
            padding-bottom: 0.5mm;
        }

        /* Info jumlah BA: hanya tampil di layar, tidak ikut ter-print */
        .info {
            margin: 4mm 12mm 0;
            padding: 2mm 3mm;
            border: 1px solid #fcd34d;
            background: #fffbeb;
            font-size: 10pt;
        }

        @media print {
            .info {
                display: none;
            }
        }
    </style>
</head>

<body>

    @if ($total > $bas->count())
        <div class="info">
            Menampilkan {{ $bas->count() }} dari {{ $total }} Berita Acara (maksimal {{ $maks }} sekali
            print).
            Persempit filter untuk mencetak sisanya.
        </div>
    @endif

    {{-- Footer (posisi fixed: tampil di bawah setiap halaman) --}}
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

    {{-- Satu BA = satu blok halaman --}}
    @foreach ($bas as $ba)
        @php $mats = $ba->materials->sortBy('item_code')->values(); @endphp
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
                            BERITA ACARA<br>
                            REKAPAN / SELISIH PEMAKAIAN MATERIAL
                            {{-- BA dari Riwayat diberi tanda supaya tidak dikira masih berlaku --}}
                            @if ($ba->trashed())
                                <div style="font-size:9pt;margin-top:1mm;">({{ $ba->labelArsip() }}
                                    {{ $ba->deleted_at->format('d F Y') }})</div>
                            @endif
                        </div>

                        {{-- Info BA. Tanggal ada di bagian tanda tangan --}}
                        <table class="meta">
                            <tr>
                                <td width="14%">Jenis Kapal</td>
                                <td class="v" width="40%">:
                                    {{ $ba->project->jenisKapal->nama_jenis_kapal ?? '-' }}</td>
                                <td class="gap"></td>
                                <td width="14%">Hull Number</td>
                                <td class="v">: {{ $ba->project->hull_no ?? '-' }}</td>
                            </tr>
                            <tr>
                                <td>Ukuran</td>
                                {{-- "Ft" hanya kalau ukurannya angka --}}
                                <td class="v">:
                                    {{ $ba->project->ukuran_kapal ?? '-' }}{{ is_numeric($ba->project->ukuran_kapal ?? null) ? ' Ft' : '' }}
                                </td>
                                <td class="gap"></td>
                                <td>Jenis BA</td>
                                <td class="v">: {{ $ba->status }}</td>
                            </tr>
                        </table>

                        {{-- Material (1 BA bisa banyak material) --}}
                        <table class="items">
                            <colgroup>
                                <col style="width:7%">
                                <col style="width:18%">
                                <col>
                            </colgroup>
                            <thead>
                                <tr>
                                    <th>NO.</th>
                                    <th>CODE</th>
                                    <th>MATERIAL</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($mats as $m)
                                    <tr>
                                        <td align="center">{{ $loop->iteration }}</td>
                                        <td align="center">{{ $m->item_code }}</td>
                                        <td>{{ $m->deskripsi ?? '-' }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="3" align="center">Tidak ada material.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>

                        <div class="ket">
                            <div class="ket-label">Keterangan</div>
                            <div class="ket-box">{{ $ba->keterangan }}</div>
                        </div>

                        <div class="sign">
                            <div>Dibuat oleh,</div>
                            <div class="space"></div>
                            <div class="name">{{ $ba->creator->username ?? '-' }}</div>
                            <div style="font-size:9pt;margin-top:0.5mm;">{{ $ba->created_at->format('d F Y') }}</div>
                        </div>

                    </td>
                </tr>
            </tbody>
        </table>
    @endforeach

    <script>
        window.addEventListener('load', () => setTimeout(() => window.print(), 300));
    </script>
</body>

</html>
