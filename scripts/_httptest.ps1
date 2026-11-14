$ErrorActionPreference = 'Continue'
$php = 'D:\LenovoSoftstore\PHP\php.exe'
$docroot = 'D:\LenovoSoftstore\Xampp Projects'
$base = 'd:\LenovoSoftstore\Xampp Projects\ivorypos\scripts'
$port = 8123

$out = Join-Path $base '_php_out.txt'
$err = Join-Path $base '_php_err.txt'
$proc = Start-Process -FilePath $php -ArgumentList @('-S', "127.0.0.1:$port", '-t', $docroot) -PassThru -NoNewWindow -RedirectStandardOutput $out -RedirectStandardError $err
Start-Sleep -Seconds 3

$results = @()
try {
    $r = Invoke-WebRequest -Uri "http://127.0.0.1:$port/ivorypos/modules/auth/login.php" -UseBasicParsing -TimeoutSec 15
    $html = $r.Content
    $results += "LOGIN status: $($r.StatusCode)"
    $results += "correct asset URL present: " + ($html -match [regex]::Escape("http://127.0.0.1:$port/ivorypos/assets/css/tailwind.min.css"))
    $results += "wrong localhost/ivorypos present: " + ($html -match 'localhost/ivorypos')
    $i = $html.IndexOf('tailwind.min.css')
    if ($i -ge 0) { $results += 'ASSET SNIPPET: ' + $html.Substring([Math]::Max(0, $i - 110), 190) }
} catch { $results += "LOGIN ERROR: $($_.Exception.Message)" }

try {
    $r2 = Invoke-WebRequest -Uri "http://127.0.0.1:$port/ivorypos/modules/auth/logout.php" -UseBasicParsing -TimeoutSec 15
    $results += "LOGOUT final status: $($r2.StatusCode) final url: $($r2.BaseResponse.ResponseUri)"
} catch { $results += "LOGOUT ERROR: $($_.Exception.Message)" }

try {
    $r3 = Invoke-WebRequest -Uri "http://127.0.0.1:$port/ivorypos/" -UseBasicParsing -TimeoutSec 15
    $results += "ROOT /ivorypos/ final status: $($r3.StatusCode) url: $($r3.BaseResponse.ResponseUri)"
} catch { $results += "ROOT ERROR: $($_.Exception.Message)" }

foreach ($asset in @('sw.js', 'manifest.json', 'offline.html', 'assets/img/icon.svg')) {
    try {
        $ra = Invoke-WebRequest -Uri "http://127.0.0.1:$port/ivorypos/$asset" -UseBasicParsing -TimeoutSec 15
        $results += "$asset status: $($ra.StatusCode) type: $($ra.Headers['Content-Type'])"
    } catch { $results += "$asset ERROR: $($_.Exception.Message)" }
}

Stop-Process -Id $proc.Id -Force -ErrorAction SilentlyContinue
$results -join "`r`n" | Out-File (Join-Path $base '_http_test.txt') -Encoding utf8
