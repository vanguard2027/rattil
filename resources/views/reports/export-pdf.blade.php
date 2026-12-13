<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<title>{{ $title }}</title>
<style>
    body { font-family: 'DejaVu Sans', sans-serif; color: #10201a; font-size: {{ count($headers) > 14 ? '7.5pt' : '10pt' }}; }
    h1 { font-size: 16pt; margin: 0 0 4pt; text-align: center; }
    .center { text-align: center; color: #41554b; margin: 0 0 2pt; }
    table { width: 100%; border-collapse: collapse; margin-top: 10pt; }
    th, td { border: 1px solid #b9c9c0; padding: 4pt 5pt; text-align: right; word-wrap: break-word; }
    th { background: #166a4a; color: #fff; }
    tr:nth-child(even) td { background: #eef4f0; }
</style>
</head>
<body>
<h1>{{ $title }}</h1>
<p class="center">{{ $centerName }}</p>
<p class="center">الفترة: {{ $period }} · صُدِّر في: {{ $exportedAt }}</p>
<table>
    <thead>
        <tr>
            @foreach($headers as $header)
                <th>{{ $header }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @forelse($rows as $row)
            <tr>
                @foreach($row as $cell)
                    <td>{{ $cell === null || $cell === '' ? '—' : $cell }}</td>
                @endforeach
            </tr>
        @empty
            <tr><td colspan="{{ count($headers) }}">لا توجد بيانات في نطاق التصفية الحالية.</td></tr>
        @endforelse
    </tbody>
</table>
</body>
</html>
