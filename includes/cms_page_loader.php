<?php
// includes/cms_page_loader.php
// Zentrale Hilfsfunktionen zum Laden & Rendern von CMS-Seiten und technischen Systemseiten im Live-Frontend.

require_once __DIR__ . '/maintenance.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/renderer.php';

/**
 * Prüft leichtgewichtig (ohne Session-Zwang für normale Besucher), ob aktuell ein Backend-Admin eingeloggt ist.
 */
function isCurrentVisitorLoggedInAdmin(): bool
{
    if (empty($_COOKIE['FR_ADMIN_SESS'])) {
        return false;
    }
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        session_name('FR_ADMIN_SESS');
        @session_start();
    }
    return !empty($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true && !empty($_SESSION['admin_user_id']);
}

/**
 * Prüft, ob der globale Wartungsmodus aktiv ist.
 */
function isSiteMaintenanceModeActive(?PDO $pdo): bool
{
    $cfg = frGetMaintenanceConfig();
    if (!empty($cfg['full_db'])) {
        return true;
    }
    if (!($pdo instanceof PDO)) {
        return false;
    }
    try {
        $stmt = $pdo->prepare("SELECT content_value FROM site_content WHERE section_key = 'site_maintenance_mode' LIMIT 1");
        $stmt->execute();
        return trim((string)$stmt->fetchColumn()) === '1';
    } catch (\Throwable $e) {
        return false;
    }
}

/**
 * Prüft, ob eine Seite selbst oder eine ihrer übergeordneten Elternseiten (parent_id) im Wartungsmodus steht.
 */
function isPageOrAncestorInMaintenance(PDO $pdo, array $page): bool
{
    $visited = [];
    $current = $page;
    while ($current && count($visited) < 20) {
        $cid = (int)($current['id'] ?? 0);
        if ($cid <= 0 || isset($visited[$cid])) {
            break;
        }
        $visited[$cid] = true;

        $s = !empty($current['settings_json']) ? json_decode((string)$current['settings_json'], true) : [];
        if (is_array($s) && !empty($s['maintenance_mode'])) {
            return true;
        }

        $pid = !empty($current['parent_id']) ? (int)$current['parent_id'] : 0;
        if ($pid <= 0) {
            break;
        }
        $pStmt = $pdo->prepare('SELECT id, parent_id, settings_json FROM pages WHERE id = ? LIMIT 1');
        $pStmt->execute([$pid]);
        $current = $pStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    return false;
}

/**
 * Liefert die Standard-Definitionen aller technischen Systemseiten (404, 403, 500, Wartung).
 */
function getCmsSystemPageDefinitions(): array
{
    $makeTree = static function (string $kicker, string $heading, string $bodyHtml, bool $withHomeBtn = true): array {
        $children = [
            [
                'id'       => 'blk_kicker_' . substr(md5($kicker), 0, 8),
                'type'     => 'text',
                'settings' => [
                    'content' => '<p style="text-align:center;color:var(--gold);letter-spacing:3px;text-transform:uppercase;font-size:0.85rem;">' . $kicker . '</p>',
                ],
                'children' => [],
            ],
            [
                'id'       => 'blk_head_' . substr(md5($heading), 0, 8),
                'type'     => 'heading',
                'settings' => [
                    'text'  => $heading,
                    'tag'   => 'h1',
                    'align' => 'center',
                    'color' => 'gold',
                ],
                'children' => [],
            ],
            [
                'id'       => 'blk_body_' . substr(md5($bodyHtml), 0, 8),
                'type'     => 'text',
                'settings' => [
                    'content' => '<p style="text-align:center;max-width:620px;margin:0 auto;opacity:0.85;">' . $bodyHtml . '</p>',
                ],
                'children' => [],
            ],
        ];
        if ($withHomeBtn) {
            $children[] = [
                'id'       => 'blk_btn_' . substr(md5($kicker . 'btn'), 0, 8),
                'type'     => 'button',
                'settings' => [
                    'text'  => 'Zurück zur Startseite',
                    'url'   => '/',
                    'style' => 'solid',
                ],
                'children' => [],
            ];
        }
        return [
            [
                'id'       => 'sec_sys_' . substr(md5($kicker), 0, 8),
                'type'     => 'section',
                'settings' => [
                    'bg_color'      => 'navy',
                    'is_fullscreen' => true,
                    'padding_y'     => 'py-40',
                ],
                'children' => [
                    [
                        'id'       => 'flex_sys_' . substr(md5($kicker), 0, 8),
                        'type'     => 'flexbox',
                        'settings' => [
                            'direction' => 'flex-col',
                            'justify'   => 'justify-center',
                            'align'     => 'align-center',
                            'gap'       => 'gap-20',
                        ],
                        'children' => $children,
                    ],
                ],
            ],
        ];
    };

    return [
        '404' => [
            'slug'        => 'system-404',
            'title'       => '404 – Seite nicht gefunden',
            'description' => 'Wird angezeigt, wenn eine URL nicht existiert.',
            'http_code'   => 404,
            'meta_title'  => '404 – Szene nicht gefunden | Filmrausch Production',
            'tree'        => $makeTree(
                'Frame Missing · 404',
                'Diese Szene wurde geschnitten.',
                'Die aufgerufene Adresse existiert leider nicht oder wurde verschoben.'
            ),
        ],
        '403' => [
            'slug'        => 'system-403',
            'title'       => '403 – Zugriff verweigert',
            'description' => 'Wird bei geschützten Bereichen ohne Berechtigung angezeigt.',
            'http_code'   => 403,
            'meta_title'  => '403 – Zugriff verweigert | Filmrausch Production',
            'tree'        => $makeTree(
                'Restricted Area · 403',
                'Kein Zutritt zu diesem Set.',
                'Für diesen Bereich liegt leider keine Zugriffsberechtigung vor.'
            ),
        ],
        '500' => [
            'slug'        => 'system-500',
            'title'       => '500 – Technischer Fehler',
            'description' => 'Wird bei unerwarteten Serverfehlern angezeigt (statischer Fallback: error_500.html).',
            'http_code'   => 500,
            'meta_title'  => '500 – Technischer Fehler | Filmrausch Production',
            'tree'        => $makeTree(
                'Technical Pause · 500',
                'Kurze technische Pause am Set.',
                'Es ist ein unerwarteter Fehler aufgetreten. Bitte versuche es in einem Moment erneut.'
            ),
        ],
        'maintenance' => [
            'slug'        => 'system-wartung',
            'title'       => 'Wartungsmodus',
            'description' => 'Wird normalen Besuchern angezeigt, solange der Wartungsmodus aktiviert ist.',
            'http_code'   => 503,
            'meta_title'  => 'Wartungsarbeiten | Filmrausch Production',
            'tree'        => $makeTree(
                'Backstage · Wartungsarbeiten',
                'Wir schneiden gerade die nächste Szene.',
                'Unsere Website wird kurz aktualisiert und ist in wenigen Minuten wieder für dich da.',
                false
            ),
        ],
        'coming_soon' => [
            'slug'        => 'system-coming-soon',
            'title'       => 'Coming Soon / Pre-Launch',
            'description' => 'Alternative 503-Vorlage für den Pre-Launch, solange Inhalte noch aufgebaut werden.',
            'http_code'   => 503,
            'meta_title'  => 'Coming Soon | Filmrausch Production',
            'tree'        => $makeTree(
                'Pre-Launch · Coming Soon',
                'Hier entsteht etwas Großes.',
                'Unsere neue Website befindet sich gerade im Feinschliff. Schreib uns gerne direkt an anfrage@filmrausch-production.com.',
                false
            ),
        ],
    ];
}

/**
 * Stellt sicher, dass alle 4 technischen Systemseiten (404, 403, 500, Wartung) einmalig in der Datenbank existieren.
 */
function ensureCmsSystemPagesExist(?PDO $pdo): void
{
    if (!($pdo instanceof PDO)) {
        return;
    }
    try {
        $defs = getCmsSystemPageDefinitions();
        $existingSlugs = [];
        $existingRoles = [];
        foreach ($pdo->query("SELECT id, slug, settings_json FROM pages")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $existingSlugs[(string)$r['slug']] = (int)$r['id'];
            $s = !empty($r['settings_json']) ? json_decode((string)$r['settings_json'], true) : [];
            if (is_array($s) && !empty($s['system_role'])) {
                $existingRoles[(string)$s['system_role']] = (int)$r['id'];
            }
        }

        $ins = $pdo->prepare("INSERT INTO pages (title, slug, is_visible, parent_id, settings_json, content_json) VALUES (?, ?, 1, NULL, ?, ?)");
        foreach ($defs as $role => $def) {
            if (isset($existingRoles[$role]) || isset($existingSlugs[$def['slug']])) {
                continue;
            }
            $settingsJson = json_encode([
                'system_role'        => $role,
                'use_frames'         => 0,
                'hide_navbar_on_top' => 0,
                'seo'                => [
                    'meta_title'       => $def['meta_title'],
                    'meta_description' => $def['description'],
                    'noindex'          => 1,
                ],
            ], JSON_UNESCAPED_UNICODE);
            $contentJson = json_encode($def['tree'], JSON_UNESCAPED_UNICODE);
            $ins->execute([$def['title'], $def['slug'], $settingsJson, $contentJson]);
        }
    } catch (\Throwable $e) {
        error_log('ensureCmsSystemPagesExist error: ' . $e->getMessage());
    }
}

/**
 * Sucht eine Systemseite anhand ihrer Rolle ('404', '403', '500', 'maintenance').
 */
function findCmsSystemPageByRole(PDO $pdo, string $role): ?array
{
    $defs = getCmsSystemPageDefinitions();
    $fallbackSlug = $defs[$role]['slug'] ?? '';

    $stmt = $pdo->query("SELECT * FROM pages");
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $s = !empty($row['settings_json']) ? json_decode((string)$row['settings_json'], true) : [];
        if (is_array($s) && ($s['system_role'] ?? '') === $role) {
            return $row;
        }
    }
    if ($fallbackSlug !== '') {
        $s2 = $pdo->prepare("SELECT * FROM pages WHERE slug = ? LIMIT 1");
        $s2->execute([$fallbackSlug]);
        $found = $s2->fetch(PDO::FETCH_ASSOC);
        if ($found) {
            return $found;
        }
    }
    return null;
}

/**
 * Sucht eine CMS-Seite anhand ihres Slugs (unterstützt auch verschachtelte Pfade wie "projekte/mein-film").
 */
function findCmsPageBySlug(PDO $pdo, string $rawSlug): ?array
{
    $cleanPath = trim($rawSlug, "/ \t\n\r\0\x0B");
    if ($cleanPath === '') {
        return null;
    }

    // Zuerst exakten Slug prüfen
    $stmt = $pdo->prepare('SELECT * FROM pages WHERE slug = ? LIMIT 1');
    $stmt->execute([$cleanPath]);
    $page = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($page) {
        return $page;
    }

    // Bei verschachtelten URLs (parent/child): nur auflösen, wenn die gesamte Eltern-Hierarchie (parent_id) exakt passt
    if (strpos($cleanPath, '/') !== false) {
        $segments = array_values(array_filter(explode('/', $cleanPath), 'strlen'));
        $leafSlug = end($segments);
        if (is_string($leafSlug) && $leafSlug !== '') {
            $stmt->execute([$leafSlug]);
            $leafPage = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($leafPage) {
                // Reale Slug-Kette über parent_id bis zur Wurzel nachbauen
                $chain   = [trim((string)$leafPage['slug'], '/')];
                $visited = [(int)$leafPage['id'] => true];
                $curPid  = !empty($leafPage['parent_id']) ? (int)$leafPage['parent_id'] : 0;
                $pStmt   = $pdo->prepare('SELECT id, slug, parent_id FROM pages WHERE id = ? LIMIT 1');

                while ($curPid > 0 && !isset($visited[$curPid]) && count($visited) < 20) {
                    $visited[$curPid] = true;
                    $pStmt->execute([$curPid]);
                    $pRow = $pStmt->fetch(PDO::FETCH_ASSOC);
                    if (!$pRow) {
                        break;
                    }
                    array_unshift($chain, trim((string)$pRow['slug'], '/'));
                    $curPid = !empty($pRow['parent_id']) ? (int)$pRow['parent_id'] : 0;
                }

                if (implode('/', $chain) === implode('/', $segments)) {
                    return $leafPage;
                }
            }
        }
    }

    return null;
}

/**
 * Rendert eine vollständige CMS-Seite inkl. Header, dynamischer SEO/OpenGraph-Tags, Block-Baum und Footer.
 */
function renderCmsPageBySlug(?PDO $pdo, string $slug, bool $allowAdminDraft = true): bool
{
    if (!($pdo instanceof PDO)) {
        return false;
    }

    // Globaler Wartungsmodus: normale Besucher sehen die gewählte 503-/Wartungsseite (HTTP 503)
    $isAdmin      = isCurrentVisitorLoggedInAdmin();
    $hasBypass    = $isAdmin || frHasMaintenanceBypassAccess();
    if (!$hasBypass && isSiteMaintenanceModeActive($pdo)) {
        renderCmsSystemPage($pdo, 'maintenance', 503);
        return true;
    }

    $page = findCmsPageBySlug($pdo, $slug);
    if (!$page) {
        return false;
    }

    // Bereichs- & Seiten-Wartungsmodus (inkl. Vererbung von Elternseiten über parent_id)
    if (!$hasBypass && isPageOrAncestorInMaintenance($pdo, $page)) {
        renderCmsSystemPage($pdo, 'maintenance', 503);
        return true;
    }

    $settings = !empty($page['settings_json']) ? (json_decode((string)$page['settings_json'], true) ?: []) : [];

    // Systemseiten nicht als reguläre öffentliche Inhaltsseiten über ihren Slug ausliefern (außer für Admins)
    if (!empty($settings['system_role']) && !$isAdmin) {
        return false;
    }

    $isVisible   = !empty($page['is_visible']);
    $isAdminView = false;

    if (!$isVisible) {
        if ($allowAdminDraft && $isAdmin) {
            $isAdminView = true;
        } else {
            return false;
        }
    }

    $tree               = !empty($page['content_json']) ? (json_decode((string)$page['content_json'], true) ?: []) : [];
    $use_frames         = !empty($settings['use_frames']);
    $hide_navbar_on_top = !empty($settings['hide_navbar_on_top']);

    $pageContext = [
        'title'       => (string)($page['title'] ?? ''),
        'slug'        => (string)($page['slug'] ?? ''),
        'description' => (string)($settings['description'] ?? ''),
    ];

    $is_home             = $use_frames;
    $page_title_override = $pageContext['title'];
    $base_path           = '/';
    $page_seo            = (isset($settings['seo']) && is_array($settings['seo'])) ? $settings['seo'] : [];
    if (empty($page_seo['meta_description']) && $pageContext['description'] !== '') {
        $page_seo['meta_description'] = $pageContext['description'];
    }
    $page_seo['canonical_path'] = ($pageContext['slug'] === 'home') ? '/' : ('/' . ltrim($pageContext['slug'], '/'));

    if ($isAdminView || !empty($settings['system_role'])) {
        $page_seo['noindex'] = 1;
    }

    $cms_current_page_id = (int)$page['id'];
    $cms_is_draft_view   = $isAdminView;

    // Anonyme, cookie-freie Besucher-Statistik für reguläre öffentliche Seitenaufrufe
    if (!$isAdmin && !$isAdminView && empty($settings['system_role']) && empty($GLOBALS['fr_snapshot_render_mode'])) {
        if (is_file(__DIR__ . '/analytics.php')) {
            require_once __DIR__ . '/analytics.php';
            frTrackPageView($pdo, $pageContext['slug']);
        }
    }

    include __DIR__ . '/header.php';

    echo '<main class="cms-page-content">';
    if (is_array($tree) && !empty($tree)) {
        echo renderPageTree($tree, $pageContext);
    } else {
        echo '<section style="min-height: 60vh; display: flex; flex-direction: column; justify-content: center; align-items: center; text-align: center; padding: 60px 20px;">'
            . '<h1 style="color: var(--gold); font-size: 2.4rem; margin-bottom: 12px;">' . htmlspecialchars($pageContext['title'], ENT_QUOTES, 'UTF-8') . '</h1>'
            . '<p style="opacity: 0.7;">Diese Seite befindet sich aktuell im Aufbau.</p>'
            . '</section>';
    }
    echo '</main>';

    include __DIR__ . '/footer.php';
    return true;
}

/**
 * Rendert eine im Page-Builder gestaltbare Systemseite (404, 403, 500, maintenance) mit passendem HTTP-Statuscode.
 */
function renderCmsSystemPage(?PDO $pdo, string $role = '404', int $httpCode = 404): void
{
    if (!headers_sent()) {
        http_response_code($httpCode);
        if ($httpCode === 503) {
            header('Retry-After: 3600');
        }
    }

    $defs = getCmsSystemPageDefinitions();
    $def  = $defs[$role] ?? $defs['404'];
    $page = null;
    if ($pdo instanceof PDO) {
        if ($role === 'maintenance') {
            $mCfg = frGetMaintenanceConfig();
            $activeSlug = trim((string)($mCfg['active_503_slug'] ?? ''));
            if ($activeSlug !== '') {
                $page = findCmsPageBySlug($pdo, $activeSlug);
            }
        }
        if (!$page) {
            $page = findCmsSystemPageByRole($pdo, $role);
        }
    }

    if ($page) {
        $settings           = !empty($page['settings_json']) ? (json_decode((string)$page['settings_json'], true) ?: []) : [];
        $tree               = !empty($page['content_json']) ? (json_decode((string)$page['content_json'], true) ?: []) : [];
        $is_home            = !empty($settings['use_frames']);
        $hide_navbar_on_top = !empty($settings['hide_navbar_on_top']);
        $page_title_override = (string)($page['title'] ?? $def['title']);
        $base_path          = '/';
        $page_seo           = (isset($settings['seo']) && is_array($settings['seo'])) ? $settings['seo'] : [];
        $page_seo['noindex']           = 1;
        $page_seo['disable_canonical'] = true;
        $cms_current_page_id           = (int)$page['id'];

        $pageContext = [
            'title'       => $page_title_override,
            'slug'        => (string)($page['slug'] ?? $def['slug']),
            'description' => (string)($settings['description'] ?? $def['description']),
        ];

        include __DIR__ . '/header.php';
        echo '<main class="cms-page-content">';
        echo renderPageTree(is_array($tree) && !empty($tree) ? $tree : $def['tree'], $pageContext);
        echo '</main>';
        include __DIR__ . '/footer.php';
        return;
    }

    // Fallback ohne Datenbank-Seite
    $is_home             = false;
    $hide_navbar_on_top  = false;
    $page_title_override = $def['title'];
    $base_path           = '/';
    $page_seo            = [
        'meta_title'        => $def['meta_title'],
        'meta_description'  => $def['description'],
        'noindex'           => 1,
        'disable_canonical' => true,
    ];

    include __DIR__ . '/header.php';
    echo '<main class="cms-page-content">';
    echo renderPageTree($def['tree'], ['title' => $def['title'], 'slug' => $def['slug']]);
    echo '</main>';
    include __DIR__ . '/footer.php';
}

/**
 * Rückwärtskompatibler Wrapper für die 404-Fehlerseite.
 */
function renderCms404Page(?PDO $pdo = null): void
{
    $conn = ($pdo instanceof PDO)
        ? $pdo
        : (($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : null);
    renderCmsSystemPage($conn, '404', 404);
}
