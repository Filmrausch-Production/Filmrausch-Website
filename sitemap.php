<?php
// sitemap.php – Dynamische XML-Sitemap aller veröffentlichten, indexierbaren CMS-Seiten
require_once __DIR__ . '/includes/db.php';

header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: public, max-age=3600');

/** @var PDO|null $pdo */
$pdo = $pdo ?? null;

$isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
    || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443
    || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
$host = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
$origin = $host !== ''
    ? (($isHttps ? 'https://' : 'http://') . $host)
    : 'https://www.filmrausch-production.com';

$urls = [];
$legalSlugs = ['impressum', 'datenschutz', 'agb'];

if ($pdo instanceof PDO) {
    try {
        $stmt = $pdo->query("
            SELECT slug, is_homepage, settings_json, updated_at, created_at
            FROM pages
            WHERE status = 'published'
            ORDER BY is_homepage DESC, id ASC
        ");
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $settings = [];
            if (!empty($row['settings_json'])) {
                $decoded = json_decode((string)$row['settings_json'], true);
                if (is_array($decoded)) {
                    $settings = $decoded;
                }
            }

            // System-/Fehlerseiten & noindex-Seiten ausschließen
            if (!empty($settings['system_role']) || !empty($settings['seo']['noindex'])) {
                continue;
            }

            $slug   = trim((string)($row['slug'] ?? ''), '/');
            $isHome = !empty($row['is_homepage']) || $slug === 'home';
            $loc    = $isHome ? ($origin . '/') : ($origin . '/' . rawurlencode($slug));

            $rawDate = (string)($row['updated_at'] ?? $row['created_at'] ?? '');
            $ts      = $rawDate !== '' ? strtotime($rawDate) : false;
            $lastmod = $ts ? date('Y-m-d', $ts) : date('Y-m-d');

            $priority   = $isHome ? '1.0' : (in_array(strtolower($slug), $legalSlugs, true) ? '0.3' : '0.8');
            $changefreq = $isHome ? 'weekly' : (in_array(strtolower($slug), $legalSlugs, true) ? 'yearly' : 'monthly');

            $urls[] = [
                'loc'        => $loc,
                'lastmod'    => $lastmod,
                'changefreq' => $changefreq,
                'priority'   => $priority,
            ];
        }
    } catch (\Throwable $e) {
        error_log('sitemap.php DB error: ' . $e->getMessage());
    }
}

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as $u) {
    echo "  <url>\n";
    echo '    <loc>' . htmlspecialchars($u['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</loc>\n";
    echo '    <lastmod>' . htmlspecialchars($u['lastmod'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</lastmod>\n";
    echo '    <changefreq>' . htmlspecialchars($u['changefreq'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</changefreq>\n";
    echo '    <priority>' . htmlspecialchars($u['priority'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</priority>\n";
    echo "  </url>\n";
}
echo "</urlset>\n";
