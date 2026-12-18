<?php
// health.php – Leichtgewichtiger Service-Health-Check (geeignet für externes Monitoring z. B. UptimeRobot)
require_once __DIR__ . '/includes/maintenance.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$maint = frGetMaintenanceConfig();
$checks = [
    'php' => [
        'ok'      => true,
        'version' => PHP_VERSION,
    ],
    'database' => [
        'ok'         => false,
        'latency_ms' => null,
    ],
    'uploads_media' => [
        'ok' => is_dir(__DIR__ . '/uploads/media') && is_writable(__DIR__ . '/uploads/media'),
    ],
    'cache_dir' => [
        'ok' => is_dir(__DIR__ . '/cache') && is_writable(__DIR__ . '/cache'),
    ],
    'home_backup' => [
        'ok' => is_file(__DIR__ . '/cache/index_backup.html') && filesize(__DIR__ . '/cache/index_backup.html') > 200,
    ],
];

$t0 = microtime(true);
try {
    require_once __DIR__ . '/includes/db.php';
    if (isset($pdo) && $pdo instanceof PDO) {
        $pdo->query('SELECT 1');
        $checks['database']['ok']         = true;
        $checks['database']['latency_ms'] = round((microtime(true) - $t0) * 1000, 1);
    }
} catch (\Throwable $e) {
    $checks['database']['ok'] = false;
}

$allCoreOk = $checks['database']['ok'] && $checks['uploads_media']['ok'] && $checks['cache_dir']['ok'];
$status    = !empty($maint['full_db']) ? 'maintenance' : ($allCoreOk ? 'ok' : 'degraded');

http_response_code($allCoreOk ? 200 : 503);
echo json_encode([
    'status'      => $status,
    'timestamp'   => date('c'),
    'maintenance' => [
        'full_db' => !empty($maint['full_db']),
        'scopes'  => $maint['scopes'],
    ],
    'checks'      => $checks,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
