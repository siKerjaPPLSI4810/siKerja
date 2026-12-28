<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Pemantauan Kesesuaian Gaji</title>
</head>
<body>
    <main>
        <h1>Pemantauan Kesesuaian Gaji</h1>
        <p role="alert">{{ $message }}</p>
        @if ($retry)
            <p><a href="{{ route('government.salary-compliance-monitoring.index') }}">Muat ulang pemantauan</a></p>
        @endif
    </main>
</body>
</html>
