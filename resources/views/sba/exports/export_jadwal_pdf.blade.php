<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Jadwal Pelaksanaan Smart Based Assessment (SBA)</title>
    <style>
        @page {
            margin: 14mm 12mm 14mm 12mm;
        }
        body {
            font-family: 'DejaVu Sans', Arial, Helvetica, sans-serif;
            font-size: 9.5pt;
            color: #1f2937;
            margin: 0;
            padding: 0;
        }
        .header-box {
            text-align: center;
            border-bottom: 2px solid #1e293b;
            padding-bottom: 8px;
            margin-bottom: 10px;
        }
        .header-box h2 {
            margin: 0 0 3px 0;
            font-size: 13pt;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #0f172a;
        }
        .header-box p {
            margin: 0;
            font-size: 8.5pt;
            color: #475569;
        }
        .meta-bar {
            width: 100%;
            margin-bottom: 8px;
            font-size: 8pt;
            color: #334155;
        }
        .meta-bar td {
            padding: 2px 0;
        }
        table.jadwal-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 4px;
        }
        table.jadwal-table th {
            background-color: #1e293b;
            color: #ffffff;
            font-weight: bold;
            font-size: 8pt;
            text-transform: uppercase;
            padding: 7px 6px;
            border: 1px solid #1e293b;
            text-align: left;
        }
        table.jadwal-table th.text-center,
        table.jadwal-table td.text-center {
            text-align: center;
        }
        table.jadwal-table td {
            padding: 6px 6px;
            border: 1px solid #cbd5e1;
            font-size: 8.5pt;
            vertical-align: top;
        }
        table.jadwal-table tr:nth-child(even) td {
            background-color: #f8fafc;
        }
        .kode-badge {
            display: inline-block;
            background-color: #e2e8f0;
            color: #0f172a;
            font-weight: bold;
            font-family: monospace;
            font-size: 9pt;
            padding: 2px 6px;
            border-radius: 3px;
            letter-spacing: 0.8px;
        }
        .hari-text {
            font-weight: bold;
            color: #0f172a;
            display: block;
        }
        .tgl-text {
            font-size: 8pt;
            color: #475569;
        }
        .mapel-text {
            font-weight: bold;
            color: #0f172a;
            display: block;
        }
        .judul-text {
            font-size: 8pt;
            color: #334155;
        }
        .kat-pill {
            display: inline-block;
            font-size: 7.5pt;
            font-weight: bold;
            padding: 1px 5px;
            border: 1px solid #94a3b8;
            border-radius: 3px;
            color: #1e293b;
            background-color: #f1f5f9;
        }
        .status-published {
            color: #15803d;
            font-weight: bold;
        }
        .status-draft {
            color: #64748b;
            font-weight: bold;
        }
        .status-closed {
            color: #b91c1c;
            font-weight: bold;
        }
        .footer-note {
            margin-top: 10px;
            font-size: 7.5pt;
            color: #64748b;
            text-align: right;
        }
    </style>
</head>
<body>

    <div class="header-box">
        <h2>Jadwal Pelaksanaan Smart Based Assessment (SBA)</h2>
        <p>{{ $filterSummary }}</p>
    </div>

    <table class="meta-bar">
        <tr>
            <td><strong>Total Jadwal:</strong> {{ count($rows) }} Asesmen</td>
            <td style="text-align: right;"><strong>Dicetak pada:</strong> {{ $printedAt }} WIB</td>
        </tr>
    </table>

    <table class="jadwal-table">
        <thead>
            <tr>
                <th class="text-center" width="4%">No</th>
                <th width="16%">Hari / Tanggal</th>
                <th width="14%">Waktu & Durasi</th>
                <th class="text-center" width="10%">Kode Uji</th>
                <th width="25%">Mata Pelajaran & Judul</th>
                <th width="15%">Sasaran Kelas</th>
                <th width="10%">Pembuat Soal</th>
                <th class="text-center" width="6%">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $idx => $item)
                <tr>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td>
                        <span class="hari-text">{{ $item['hari_label'] }}</span>
                        <span class="tgl-text">{{ $item['tanggal_label'] }}</span>
                    </td>
                    <td>
                        <span class="hari-text">{{ $item['jam_label'] }}</span>
                        <span class="tgl-text">Durasi: {{ $item['durasi_label'] }}</span>
                    </td>
                    <td class="text-center">
                        <span class="kode-badge">{{ $item['kode_uji'] }}</span>
                    </td>
                    <td>
                        <span class="mapel-text">
                            {{ $item['nama_mapel'] }}
                            <span class="kat-pill">{{ $item['kategori_uji'] }}</span>
                        </span>
                        <span class="judul-text">{{ $item['judul'] }}</span>
                    </td>
                    <td>{{ $item['sasaran_kelas'] }}</td>
                    <td>{{ $item['author_name'] }}</td>
                    <td class="text-center">
                        @if($item['status_raw'] === 'published')
                            <span class="status-published">Published</span>
                        @elseif($item['status_raw'] === 'closed')
                            <span class="status-closed">Closed</span>
                        @else
                            <span class="status-draft">Draft</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="text-center" style="padding: 18px; color: #64748b;">
                        Tidak ada data jadwal asesmen yang sesuai dengan filter saat ini.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer-note">
        Dokumen ini dihasilkan otomatis oleh sistem Smart Based Assessment (SBA) — Diurutkan berdasarkan Tanggal & Waktu Pelaksanaan.
    </div>

</body>
</html>