{{-- Halaman error sederhana (design.md §9). Tanpa detail teknis dan tanpa aset Vite agar tetap tampil saat aplikasi bermasalah. --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') - {{ config('app.name', 'SELARAS') }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; background: #EEF1F4; font-family: 'Plus Jakarta Sans', system-ui, sans-serif; color: #1C2530; }
        main { max-width: 420px; margin: 24px; padding: 32px; background: #fff; border: 1px solid #D9DEE4; border-radius: 12px; }
        .kode { margin: 0; font-size: 13px; font-weight: 600; color: #5A6573; }
        h1 { margin: 4px 0 8px; font-size: 22px; line-height: 30px; }
        p { margin: 0 0 20px; font-size: 15px; line-height: 22px; color: #3B4652; }
        a { display: inline-block; padding: 10px 16px; border-radius: 8px; background: #0E5E4E; color: #fff; font-weight: 600; font-size: 14px; text-decoration: none; }
        a:focus-visible { outline: 3px solid #F2B705; outline-offset: 2px; }
    </style>
</head>
<body>
    <main>
        <p class="kode">Kode @yield('code')</p>
        <h1>@yield('title')</h1>
        <p>@yield('message')</p>
        <a href="{{ url('/') }}">Kembali ke Dasbor</a>
    </main>
</body>
</html>
