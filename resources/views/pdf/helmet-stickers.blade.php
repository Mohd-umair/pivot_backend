<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Helmet stickers</title>
<style>
    @page { size: A4 portrait; margin: 10mm 7mm; }
    body { font-family: 'DejaVu Sans', sans-serif; margin: 0; color: #111; }
    table.sheet { width: 196mm; border-collapse: separate; border-spacing: 2mm 2mm; table-layout: fixed; }
    table.sheet.break { page-break-after: always; }
    td.sticker {
        width: 62mm; height: 38mm; border: 0.3mm dashed #9aa0a6; border-radius: 2mm;
        padding: 1.5mm; vertical-align: top; overflow: hidden;
    }
    td.empty { border: none; }
    .inner { width: 100%; border-collapse: collapse; table-layout: fixed; }
    .qr { width: 31mm; vertical-align: top; }
    .qr img { width: 30mm; height: 30mm; display: block; margin-top: 1mm; }
    .info { vertical-align: top; padding-left: 1.5mm; }
    .name { font-size: 7.5pt; font-weight: bold; line-height: 1.1; height: 7.6mm; overflow: hidden; }
    .no { font-size: 7pt; margin-top: 0.4mm; }
    .project { font-size: 6.5pt; color: #444; margin-top: 0.6mm; }
    .blood { margin-top: 1.5mm; border: 0.5mm solid #c5221f; color: #c5221f; border-radius: 1.5mm;
        font-size: 13pt; font-weight: bold; text-align: center; padding: 0.4mm 0; }
    .blood small { display: block; font-size: 5pt; font-weight: normal; letter-spacing: 0.3pt; }
    .foot { font-size: 5.2pt; color: #555; margin-top: 0.8mm; }
</style>
</head>
<body>
@foreach ($pages as $page)
    <table class="sheet{{ $loop->last ? '' : ' break' }}">
        @foreach ($page->values()->chunk(3) as $row)
            <tr>
                @foreach ($row as $s)
                    <td class="sticker">
                        <table class="inner">
                            <tr>
                                <td class="qr"><img src="{{ $s['qr'] }}" alt=""></td>
                                <td class="info">
                                    <div class="name">{{ \Illuminate\Support\Str::limit($s['full_name'], 30) }}</div>
                                    <div class="no">{{ $s['employee_no'] }}</div>
                                    <div class="project">{{ $s['project'] ?? '—' }}</div>
                                    <div class="blood"><small>BLOOD</small>{{ $s['blood_group'] ?? '—' }}</div>
                                </td>
                            </tr>
                        </table>
                        <div class="foot">{{ $company }} · scan in an emergency</div>
                    </td>
                @endforeach
                @for ($i = $row->count(); $i < 3; $i++)
                    <td class="sticker empty"></td>
                @endfor
            </tr>
        @endforeach
    </table>
@endforeach
</body>
</html>
