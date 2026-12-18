<?php
// includes/analytics.php – 100 % lokale, DSGVO-freie Besucher-Statistik (keine Cookies, keine IP-Speicherung, nur Tages-Zähler)

function frEnsureAnalyticsTable(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS page_analytics_daily (
            id INT AUTO_INCREMENT PRIMARY KEY,
            stat_date DATE NOT NULL,
            page_slug VARCHAR(180) NOT NULL,
            device_type ENUM('desktop','mobile','tablet') NOT NULL DEFAULT 'desktop',
            referrer_host VARCHAR(180) NOT NULL DEFAULT 'direct',
            views INT UNSIGNED NOT NULL DEFAULT 1,
            UNIQUE KEY uq_day_page_dev_ref (stat_date, page_slug, device_type, referrer_host),
            INDEX idx_stat_date (stat_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

function frDetectDeviceType(string $ua): string
{
    $u = strtolower($ua);
    if (preg_match('/ipad|tablet|playbook|silk|(android(?!.*mobile))/i', $u)) {
        return 'tablet';
    }
    if (preg_match('/mobile|iphone|ipod|android.*mobile|windows phone|blackberry/i', $u)) {
        return 'mobile';
    }
    return 'desktop';
}

function frExtractReferrerHost(string $rawRef, string $ownHost): string
{
    $rawRef = trim($rawRef);
    if ($rawRef === '') {
        return 'direct';
    }
    $parsed = parse_url($rawRef);
    $host   = strtolower(trim((string)($parsed['host'] ?? '')));
    if ($host === '') {
        return 'direct';
    }
    $cleanHost = preg_replace('/^www\./', '', $host);
    $cleanOwn  = preg_replace('/^www\./', '', strtolower(preg_replace('/:\d+$/', '', $ownHost)));
    if ($cleanHost === '' || $cleanHost === $cleanOwn) {
        return 'direct';
    }
    return mb_substr((string)$cleanHost, 0, 180);
}

/**
 * Zählt einen anonymen Seitenaufruf (ignoriert Bots, eingeloggte Admins, Vorschau-Modus und Snapshot-Rendering).
 */
function frTrackPageView(?PDO $pdo, string $slug): void
{
    if (
        !($pdo instanceof PDO)
        || PHP_SAPI === 'cli'
        || !empty($GLOBALS['fr_snapshot_render_mode'])
        || strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET'
    ) {
        return;
    }

    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    if ($ua === '' || preg_match('/bot|crawl|spider|slurp|mediapartners|bingpreview|facebookexternalhit|whatsapp|lighthouse|headless|curl|wget|python|uptime|pingdom|ahrefs|semrush/i', $ua)) {
        return;
    }

    $cleanSlug = trim($slug, '/ ');
    if ($cleanSlug === '') {
        $cleanSlug = 'home';
    }
    $cleanSlug = mb_substr($cleanSlug, 0, 180);
    $device    = frDetectDeviceType($ua);
    $refHost   = frExtractReferrerHost((string)($_SERVER['HTTP_REFERER'] ?? ''), (string)($_SERVER['HTTP_HOST'] ?? ''));
    $today     = date('Y-m-d');

    try {
        frEnsureAnalyticsTable($pdo);
        $stmt = $pdo->prepare("
            INSERT INTO page_analytics_daily (stat_date, page_slug, device_type, referrer_host, views)
            VALUES (?, ?, ?, ?, 1)
            ON DUPLICATE KEY UPDATE views = views + 1
        ");
        $stmt->execute([$today, $cleanSlug, $device, $refHost]);
    } catch (\Throwable $e) {
        // Statistik-Fehler dürfen das Frontend niemals blockieren
    }
}

/**
 * Aggregiert Kennzahlen & Zeitreihen (30-Tage-Verlauf + 12-Monats-Verlauf) für das CMS-Dashboard.
 */
function frGetAnalyticsSummary(?PDO $pdo): array
{
    $empty = [
        'today'          => 0,
        'last7'          => 0,
        'last30'         => 0,
        'all_time'       => 0,
        'devices'        => ['desktop' => 0, 'mobile' => 0, 'tablet' => 0],
        'top_pages'      => [],
        'top_refs'       => [],
        'daily_series'   => [],
        'monthly_series' => [],
    ];
    if (!($pdo instanceof PDO)) {
        return $empty;
    }
    try {
        frEnsureAnalyticsTable($pdo);
        $today = date('Y-m-d');
        $d7    = date('Y-m-d', strtotime('-6 days'));
        $d30   = date('Y-m-d', strtotime('-29 days'));

        $s1 = $pdo->prepare("SELECT COALESCE(SUM(views), 0) FROM page_analytics_daily WHERE stat_date = ?");
        $s1->execute([$today]);
        $empty['today'] = (int)$s1->fetchColumn();

        $s7 = $pdo->prepare("SELECT COALESCE(SUM(views), 0) FROM page_analytics_daily WHERE stat_date >= ?");
        $s7->execute([$d7]);
        $empty['last7'] = (int)$s7->fetchColumn();

        $s30 = $pdo->prepare("SELECT COALESCE(SUM(views), 0) FROM page_analytics_daily WHERE stat_date >= ?");
        $s30->execute([$d30]);
        $empty['last30'] = (int)$s30->fetchColumn();

        $empty['all_time'] = (int)$pdo->query("SELECT COALESCE(SUM(views), 0) FROM page_analytics_daily")->fetchColumn();

        $sDev = $pdo->prepare("SELECT device_type, COALESCE(SUM(views), 0) AS cnt FROM page_analytics_daily WHERE stat_date >= ? GROUP BY device_type");
        $sDev->execute([$d30]);
        foreach ($sDev->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $k = (string)$r['device_type'];
            if (isset($empty['devices'][$k])) {
                $empty['devices'][$k] = (int)$r['cnt'];
            }
        }

        $sPg = $pdo->prepare("SELECT page_slug, COALESCE(SUM(views), 0) AS cnt FROM page_analytics_daily WHERE stat_date >= ? GROUP BY page_slug ORDER BY cnt DESC LIMIT 6");
        $sPg->execute([$d30]);
        $empty['top_pages'] = $sPg->fetchAll(PDO::FETCH_ASSOC);

        $sRef = $pdo->prepare("SELECT referrer_host, COALESCE(SUM(views), 0) AS cnt FROM page_analytics_daily WHERE stat_date >= ? GROUP BY referrer_host ORDER BY cnt DESC LIMIT 6");
        $sRef->execute([$d30]);
        $empty['top_refs'] = $sRef->fetchAll(PDO::FETCH_ASSOC);

        // 30-Tage-Tagesverlauf (lückenlos mit 0-Tagen aufgefüllt)
        $dailyMap = [];
        $sDay = $pdo->prepare("SELECT stat_date, COALESCE(SUM(views), 0) AS cnt FROM page_analytics_daily WHERE stat_date >= ? GROUP BY stat_date ORDER BY stat_date ASC");
        $sDay->execute([$d30]);
        foreach ($sDay->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $dailyMap[(string)$row['stat_date']] = (int)$row['cnt'];
        }
        for ($i = 29; $i >= 0; $i--) {
            $ts  = strtotime("-{$i} days");
            $key = date('Y-m-d', $ts);
            $empty['daily_series'][] = [
                'key'   => $key,
                'label' => date('d.m.', $ts),
                'full'  => date('d.m.Y', $ts),
                'views' => $dailyMap[$key] ?? 0,
            ];
        }

        // 12-Monats-Verlauf (lückenlos mit 0-Monaten aufgefüllt)
        $monthNames = [1 => 'Jan', 'Feb', 'Mär', 'Apr', 'Mai', 'Jun', 'Jul', 'Aug', 'Sep', 'Okt', 'Nov', 'Dez'];
        $firstMonth = date('Y-m-01', strtotime('-11 months'));
        $monthMap   = [];
        $sMon = $pdo->prepare("SELECT DATE_FORMAT(stat_date, '%Y-%m') AS ym, COALESCE(SUM(views), 0) AS cnt FROM page_analytics_daily WHERE stat_date >= ? GROUP BY ym ORDER BY ym ASC");
        $sMon->execute([$firstMonth]);
        foreach ($sMon->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $monthMap[(string)$row['ym']] = (int)$row['cnt'];
        }
        for ($i = 11; $i >= 0; $i--) {
            $ts  = strtotime(date('Y-m-01') . " -{$i} months");
            $ym  = date('Y-m', $ts);
            $mNo = (int)date('n', $ts);
            $yr  = date('y', $ts);
            $empty['monthly_series'][] = [
                'key'   => $ym,
                'label' => ($monthNames[$mNo] ?? $ym) . ' ' . $yr,
                'full'  => ($monthNames[$mNo] ?? $ym) . ' ' . date('Y', $ts),
                'views' => $monthMap[$ym] ?? 0,
            ];
        }

        return $empty;
    } catch (\Throwable $e) {
        return $empty;
    }
}
