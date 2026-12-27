# Memindahkan data SELARAS dari laptop ke database versi online, lalu mengganti kata sandi semua akun.
# Kata sandi baru dibuat acak dan disimpan di UAS\akun-online-selaras.txt (di luar repo).
# Database laptop hanya dibaca. Jalankan dari folder selaras:
#   powershell -ExecutionPolicy Bypass -File deploy\pindah-data.ps1

$ErrorActionPreference = 'Stop'
Set-Location (Split-Path $PSScriptRoot -Parent)

function Stop-WithMessage($message) {
    Write-Host "BERHENTI: $message" -ForegroundColor Red
    exit 1
}

function Read-EnvValue($name) {
    $line = Get-Content .env | Where-Object { $_ -match "^$name=" } | Select-Object -First 1
    if ($line) { return ($line -replace "^$name=", '').Trim().Trim('"') }
    return ''
}

$bin = 'C:\Program Files\PostgreSQL\16\bin'
if (-not (Test-Path "$bin\pg_dump.exe")) { Stop-WithMessage "pg_dump tidak ditemukan di $bin." }

# Dua pemantau dengan dua database akan berebut mengubah stok Shopify, jadi yang di laptop harus mati dulu
$watcher = Get-CimInstance Win32_Process -Filter "name='php.exe'" | Where-Object { $_.CommandLine -match 'selaras:shopify-sync' }
if ($watcher) { Stop-WithMessage 'Pemantau Shopify di laptop masih berjalan. Tekan Ctrl+C di terminalnya, lalu ulangi.' }

Write-Host 'Tempel DATABASE_PUBLIC_URL dari Railway (Postgres > Variables), lalu Enter. Isinya tidak akan tampil.'
$secure = Read-Host 'DATABASE_PUBLIC_URL' -AsSecureString
$url = (New-Object System.Net.NetworkCredential('', $secure)).Password.Trim()
if ($url -notmatch '^postgres(ql)?://[^:]+:[^@]+@([^:/]+):\d+/.+$') { Stop-WithMessage 'Alamat database tidak dikenali.' }
if ($Matches[2] -match 'railway\.internal$') { Stop-WithMessage 'Itu alamat internal. Pakai DATABASE_PUBLIC_URL, bukan DATABASE_URL.' }

$dump = Join-Path $env:TEMP "selaras-pindah-$(Get-Date -Format yyyyMMdd-HHmmss).dump"

try {
    # Kata sandi lewat variabel lingkungan, bukan argumen, agar tidak terlihat di daftar proses
    $uri = [Uri]$url
    $user, $pass = $uri.UserInfo.Split(':', 2) | ForEach-Object { [Uri]::UnescapeDataString($_) }
    $online = @('-h', $uri.Host, '-p', $uri.Port, '-U', $user, '-d', $uri.AbsolutePath.TrimStart('/'))

    $env:PGCONNECT_TIMEOUT = '20'
    $env:PGPASSWORD = $pass
    $ready = & "$bin\psql.exe" @online -Atc "select to_regclass('public.shopify_connections') is not null"
    if ($LASTEXITCODE -ne 0) { Stop-WithMessage 'Database online tidak bisa dihubungi.' }
    if ($ready -ne 't') { Stop-WithMessage 'Tabel di database online belum ada. Tunggu sampai deploy SELARAS berhasil.' }

    $existing = & "$bin\psql.exe" @online -Atc 'select (select count(*) from products) + (select count(*) from orders)'
    if ($LASTEXITCODE -ne 0) { Stop-WithMessage 'Isi database online tidak bisa diperiksa.' }
    if ([int]$existing -gt 0) {
        Write-Host 'Database online SUDAH berisi data. Melanjutkan akan MENGHAPUS isinya dan menggantinya dengan data laptop.' -ForegroundColor Yellow
        if ((Read-Host 'Ketik TIMPA untuk melanjutkan') -cne 'TIMPA') { Stop-WithMessage 'Dibatalkan. Tidak ada yang berubah.' }
    }

    Write-Host '1/3 Menyalin data laptop...'
    $env:PGPASSWORD = Read-EnvValue 'DB_PASSWORD'
    & "$bin\pg_dump.exe" -h (Read-EnvValue 'DB_HOST') -p (Read-EnvValue 'DB_PORT') -U (Read-EnvValue 'DB_USERNAME') -d (Read-EnvValue 'DB_DATABASE') `
        -Fc --no-owner --no-acl `
        --exclude-table-data=cache --exclude-table-data=cache_locks --exclude-table-data=sessions `
        --exclude-table-data=jobs --exclude-table-data=job_batches --exclude-table-data=failed_jobs --exclude-table-data=password_reset_tokens `
        -f $dump
    if ($LASTEXITCODE -ne 0) { Stop-WithMessage 'Data laptop gagal disalin.' }

    Write-Host '2/3 Mengisi database online...'
    $env:PGPASSWORD = $pass
    & "$bin\pg_restore.exe" @online --clean --if-exists --no-owner --no-acl --single-transaction --exit-on-error $dump
    if ($LASTEXITCODE -ne 0) { Stop-WithMessage 'Database online gagal diisi. Isinya tidak berubah.' }

    Write-Host '3/3 Mengganti kata sandi akun online. Akun di laptop tidak berubah.'
    $env:DB_URL = $url
    $accounts = Join-Path (Split-Path (Get-Location) -Parent) 'akun-online-selaras.txt'
    php artisan selaras:ganti-sandi $accounts
    if ($LASTEXITCODE -ne 0) { Stop-WithMessage 'Data sudah pindah, tetapi kata sandi BELUM diganti. Jalankan ulang skrip ini.' }

    Write-Host 'Selesai. Jangan nyalakan lagi pemantau di laptop selama versi online berjalan.' -ForegroundColor Green
}
finally {
    Remove-Item $dump -ErrorAction SilentlyContinue
    Remove-Item Env:PGPASSWORD, Env:DB_URL, Env:PGCONNECT_TIMEOUT -ErrorAction SilentlyContinue
}
