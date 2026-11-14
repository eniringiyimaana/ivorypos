<?php
/**
 * IvoryPOS - System & Offline Readiness Check
 *
 * A small diagnostic page that verifies the standalone PHP + MariaDB setup:
 *   - PHP version and required extensions
 *   - Auto-detected BASE_URL (so links/redirects go to the right place)
 *   - Database connection and table count
 *   - Writable uploads folder
 *   - Presence of the local (offline) assets, service worker and manifest
 *   - Any remaining external (http/https) resource references
 *
 * Run it in the browser:
 *   http://127.0.0.1:8080/ivorypos/scripts/system_check.php
 * or from the command line:
 *   php scripts/system_check.php
 *
 * For safety it only runs from the local machine or the CLI.
 */

$isCli = (PHP_SAPI === 'cli');
$remote = $_SERVER['REMOTE_ADDR'] ?? '';
$serverName = $_SERVER['SERVER_NAME'] ?? '';
$isLocal = $isCli
    || in_array($remote, ['127.0.0.1', '::1', 'localhost'], true)
    || in_array($serverName, ['127.0.0.1', 'localhost'], true);

require_once __DIR__ . '/../includes/config.php';

if (!$isLocal) {
    http_response_code(403);
    exit('This diagnostic tool is only available from the local machine.');
}

$root = dirname(__DIR__);
$checks = [];

function check_add(&$checks, $label, $status, $detail = '') {
    $checks[] = ['label' => $label, 'status' => $status, 'detail' => $detail];
}

// ---------------------------------------------------------------------------
// PHP environment
// ---------------------------------------------------------------------------
$phpOk = version_compare(PHP_VERSION, '7.4.0', '>=');
check_add($checks, 'PHP version', $phpOk ? 'ok' : 'fail', PHP_VERSION . ' (' . PHP_SAPI . ')');

foreach (['pdo_mysql'] as $ext) {
    $loaded = extension_loaded($ext);
    check_add($checks, 'Extension: ' . $ext, $loaded ? 'ok' : 'fail', $loaded ? 'loaded' : 'MISSING - enable it in php.ini');
}
foreach (['mbstring', 'json', 'session', 'openssl', 'gd', 'curl', 'mysqli'] as $ext) {
    $loaded = extension_loaded($ext);
    check_add($checks, 'Extension: ' . $ext . ' (optional)', $loaded ? 'ok' : 'warn', $loaded ? 'loaded' : 'not loaded');
}

// ---------------------------------------------------------------------------
// Base URL / paths
// ---------------------------------------------------------------------------
check_add($checks, 'Detected BASE_URL', 'info', BASE_URL);
check_add($checks, 'Entry point', 'info', BASE_URL . '/index.php  (use this URL in the browser)');
check_add($checks, 'Application root', 'info', str_replace('\\', '/', $root));

$uploads = rtrim(UPLOAD_PATH, '/\\');
$uploadsOk = is_dir($uploads) && is_writable($uploads);
check_add($checks, 'Uploads folder writable', $uploadsOk ? 'ok' : 'warn', str_replace('\\', '/', $uploads));

// ---------------------------------------------------------------------------
// Database
// ---------------------------------------------------------------------------
$dbDetail = 'host=' . DB_HOST . ':' . DB_PORT . ' db=' . DB_NAME . ' user=' . DB_USER;
try {
    $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_TIMEOUT => 5,
    ]);
    $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $count = count($tables);
    $status = $count > 0 ? 'ok' : 'warn';
    $detail = 'Connected to ' . $version . ' - ' . $count . ' tables';
    if ($count === 0) {
        $detail .= ' (import the schema from database/*.sql)';
    }
    check_add($checks, 'Database connection', $status, $detail . ' [' . $dbDetail . ']');
} catch (Throwable $e) {
    check_add($checks, 'Database connection', 'fail', $e->getMessage() . ' [' . $dbDetail . ']');
}

// ---------------------------------------------------------------------------
// Offline assets
// ---------------------------------------------------------------------------
$offlineAssets = [
    'assets/css/tailwind.min.css'        => 'Tailwind CSS (local)',
    'assets/css/all.min.css'             => 'Font Awesome CSS (local)',
    'assets/js/chart.min.js'             => 'Chart.js (local)',
    'assets/webfonts/fa-solid-900.woff2' => 'Font Awesome solid font',
    'assets/webfonts/fa-regular-400.woff2' => 'Font Awesome regular font',
    'assets/webfonts/fa-brands-400.woff2'  => 'Font Awesome brands font',
    'assets/img/icon.svg'                => 'App icon',
    'sw.js'                              => 'Service worker',
    'manifest.json'                      => 'Web app manifest',
    'offline.html'                       => 'Offline fallback page',
];
foreach ($offlineAssets as $rel => $label) {
    $exists = file_exists($root . '/' . $rel);
    check_add($checks, $label, $exists ? 'ok' : 'fail', $rel);
}

// ---------------------------------------------------------------------------
// Scan for external resource references (would break offline use)
// ---------------------------------------------------------------------------
$patterns = [
    '/(?:src|href)\s*=\s*["\']\s*(?:https?:)?\/\//i',
    '/@import\s+(?:url\()?\s*["\']?(?:https?:)?\/\//i',
    '/url\(\s*["\']?(?:https?:)?\/\//i',
];
$external = [];
$scanDirs = ['', 'includes', 'modules', 'ajax', 'scripts'];
$skipFiles = ['scripts/offline_converter.php', 'scripts/system_check.php'];
foreach ($scanDirs as $dir) {
    $path = $root . ($dir !== '' ? '/' . $dir : '');
    if (!is_dir($path)) {
        continue;
    }
    foreach (scandir($path) as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $full = $path . '/' . $item;
        if (!is_file($full)) {
            continue;
        }
        $ext = strtolower(pathinfo($item, PATHINFO_EXTENSION));
        if (!in_array($ext, ['php', 'html', 'htm'], true)) {
            continue;
        }
        $rel = ltrim(str_replace('\\', '/', substr($full, strlen($root))), '/');
        if (in_array($rel, $skipFiles, true)) {
            continue;
        }
        $content = @file_get_contents($full);
        if ($content === false) {
            continue;
        }
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $content)) {
                $external[] = $rel;
                break;
            }
        }
    }
}
if (empty($external)) {
    check_add($checks, 'No external (CDN) resource references', 'ok', 'All assets are local - fully offline-capable');
} else {
    check_add($checks, 'No external (CDN) resource references', 'warn', 'Found in: ' . implode(', ', array_unique($external)));
}

// ---------------------------------------------------------------------------
// Output
// ---------------------------------------------------------------------------
$failCount = count(array_filter($checks, function ($c) { return $c['status'] === 'fail'; }));
$warnCount = count(array_filter($checks, function ($c) { return $c['status'] === 'warn'; }));

if ($isCli) {
    foreach ($checks as $c) {
        printf("[%s] %-46s %s\n", strtoupper($c['status']), $c['label'], $c['detail']);
    }
    echo "\n";
    echo $failCount === 0 ? "All good.\n" : ($failCount . " problem(s) found.\n");
    exit($failCount === 0 ? 0 : 1);
}

$colors = ['ok' => '#16a34a', 'warn' => '#d97706', 'fail' => '#dc2626', 'info' => '#2563eb'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>IvoryPOS - System Check</title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f3f4f6; color: #111827; margin: 0; padding: 32px; }
        .wrap { max-width: 880px; margin: 0 auto; }
        h1 { font-size: 1.5rem; margin: 0 0 4px; }
        .sub { color: #6b7280; margin-bottom: 20px; }
        .summary { background: #fff; border-radius: 12px; padding: 16px 20px; margin-bottom: 20px; box-shadow: 0 1px 3px rgba(0,0,0,.08); }
        table { width: 100%; border-collapse: collapse; background: #fff; border-radius: 12px; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,.08); }
        th, td { text-align: left; padding: 10px 16px; border-bottom: 1px solid #f1f5f9; font-size: 14px; vertical-align: top; }
        th { background: #f9fafb; font-size: 12px; text-transform: uppercase; letter-spacing: .04em; color: #6b7280; }
        .badge { display: inline-block; padding: 2px 10px; border-radius: 999px; color: #fff; font-size: 12px; font-weight: 700; }
        code { background: #f3f4f6; padding: 1px 6px; border-radius: 6px; font-size: 13px; word-break: break-all; }
    </style>
</head>
<body>
<div class="wrap">
    <h1>IvoryPOS - System &amp; Offline Check</h1>
    <div class="sub">Detected app URL: <code><?php echo htmlspecialchars(BASE_URL . '/index.php'); ?></code></div>

    <div class="summary">
        <strong style="color:#dc2626;"><?php echo $failCount; ?></strong> problem(s) and
        <strong style="color:#d97706;"><?php echo $warnCount; ?></strong> warning(s) found.
    </div>

    <table>
        <thead>
            <tr><th>Check</th><th>Status</th><th>Detail</th></tr>
        </thead>
        <tbody>
        <?php foreach ($checks as $c): ?>
            <tr>
                <td><?php echo htmlspecialchars($c['label']); ?></td>
                <td><span class="badge" style="background: <?php echo $colors[$c['status']] ?? '#6b7280'; ?>;">
                    <?php echo strtoupper($c['status']); ?></span></td>
                <td><code><?php echo htmlspecialchars($c['detail']); ?></code></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
</body>
</html>
