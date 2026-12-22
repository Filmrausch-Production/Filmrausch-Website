<?php
// includes/components/navbar.php – Dynamische, mehrstufige CMS-Navigationsleiste (inkl. Unter- & Unter-Unterpunkte)
$nav_base = (strpos(str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? ''), '/admin/') !== false) ? '../' : '/';

/** @var PDO|null $pdo */
$navPdo = (isset($pdo) && $pdo instanceof PDO)
    ? $pdo
    : (($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : null);

$navItems = [];
if ($navPdo !== null) {
    try {
        $stmt = $navPdo->query("
            SELECT n.*, p.slug AS linked_page_slug
            FROM navbar_items n
            LEFT JOIN pages p ON n.page_id = p.id
            WHERE n.is_visible = 1
            ORDER BY n.sort_order ASC, n.id ASC
        ");
        $navItems = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (Throwable $e) {
        $navItems = [];
    }
}

// Rückwärtskompatibler Fallback, falls Tabelle leer/nicht erreichbar
if (empty($navItems)) {
    $navItems = [
        ['id' => 1, 'parent_id' => null, 'label' => 'Projekte',      'action_type' => 'page',   'target' => '/screening-room',                               'linked_page_slug' => 'screening-room', 'is_highlight' => 0, 'open_new_tab' => 0],
        ['id' => 2, 'parent_id' => null, 'label' => 'Über uns',      'action_type' => 'page',   'target' => '/ueber-uns',                                    'linked_page_slug' => 'ueber-uns',      'is_highlight' => 0, 'open_new_tab' => 0],
        ['id' => 3, 'parent_id' => null, 'label' => 'Kontakt',       'action_type' => 'scroll', 'target' => '#frame-5',                                      'linked_page_slug' => null,             'is_highlight' => 0, 'open_new_tab' => 0],
        ['id' => 4, 'parent_id' => null, 'label' => 'Termin buchen', 'action_type' => 'url',    'target' => 'https://calendar.app.google/9WKEB1dGEfzeYQnq8', 'linked_page_slug' => null,             'is_highlight' => 1, 'open_new_tab' => 1],
    ];
}

// Hierarchischen Baum bis Ebene 3 (Hauptpunkt -> Unterpunkt -> Unter-Unterpunkt) aufbauen
$navById = [];
foreach ($navItems as $row) {
    $row['children'] = [];
    $navById[(int)$row['id']] = $row;
}
$navTree = [];
foreach ($navById as $id => &$node) {
    $pid = !empty($node['parent_id']) ? (int)$node['parent_id'] : 0;
    if ($pid > 0 && isset($navById[$pid]) && $pid !== $id) {
        $navById[$pid]['children'][] = &$node;
    } else {
        $navTree[] = &$node;
    }
}
unset($node);

$renderNavAnchor = static function (array $item) use ($nav_base): string {
    $label = trim((string)($item['label'] ?? ''));
    if ($label === '') {
        return '';
    }
    $actionType = (string)($item['action_type'] ?? 'page');
    $rawTarget  = trim((string)($item['target'] ?? ''));
    $isGold     = !empty($item['is_highlight']);
    $newTab     = !empty($item['open_new_tab']);
    $styleAttr  = $isGold ? ' style="color: var(--gold);"' : '';
    $targetAttr = $newTab ? ' target="_blank" rel="noopener noreferrer"' : '';

    if ($actionType === 'popup') {
        $popupId = preg_replace('/[^a-zA-Z0-9_-]/', '', ltrim($rawTarget, '#'));
        return '<a href="#" role="button" data-popup-open="' . htmlspecialchars($popupId, ENT_QUOTES, 'UTF-8') . '" onclick="closeMenu()"' . $styleAttr . '>'
            . htmlspecialchars($label, ENT_QUOTES, 'UTF-8')
            . '</a>';
    }
    if ($actionType === 'scroll') {
        $hash   = '#' . ltrim($rawTarget !== '' ? $rawTarget : 'frame-5', '#');
        $href   = ($nav_base !== '' ? $nav_base . 'index.php' : '/') . $hash;
        $jsHash = htmlspecialchars(json_encode($hash), ENT_QUOTES, 'UTF-8');
        return '<a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '" onclick="handleNavbarScrollClick(event, ' . $jsHash . ')"' . $styleAttr . '>'
            . htmlspecialchars($label, ENT_QUOTES, 'UTF-8')
            . '</a>';
    }
    if ($actionType === 'page') {
        $slug = !empty($item['linked_page_slug'])
            ? trim((string)$item['linked_page_slug'], '/')
            : trim($rawTarget, '/');
        $href = ($slug === '' || $slug === 'home')
            ? ($nav_base !== '' ? $nav_base . 'index.php' : '/')
            : ($nav_base !== '' ? $nav_base . $slug : '/' . $slug);
        return '<a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '"' . $targetAttr . $styleAttr . '>'
            . htmlspecialchars($label, ENT_QUOTES, 'UTF-8')
            . '</a>';
    }
    $safeHref = function_exists('sanitize_url') ? sanitize_url($rawTarget, '#') : ($rawTarget !== '' ? $rawTarget : '#');
    return '<a href="' . htmlspecialchars($safeHref, ENT_QUOTES, 'UTF-8') . '"' . $targetAttr . $styleAttr . '>'
        . htmlspecialchars($label, ENT_QUOTES, 'UTF-8')
        . '</a>';
};

$renderNavNodes = null;
$renderNavNodes = static function (array $nodes, int $depth = 0) use (&$renderNavNodes, $renderNavAnchor): string {
    $out = '';
    foreach ($nodes as $node) {
        $anchor = $renderNavAnchor($node);
        if ($anchor === '') {
            continue;
        }
        $hasChildren = !empty($node['children']) && $depth < 2;
        if (!$hasChildren) {
            $out .= '<div class="nav-item nav-depth-' . $depth . '">' . $anchor . '</div>';
            continue;
        }

        $wrapClass = $depth === 0 ? 'nav-item has-dropdown nav-depth-0' : 'nav-item has-subdropdown nav-depth-1';
        $menuClass = $depth === 0 ? 'nav-dropdown' : 'nav-subdropdown';
        $chevron   = $depth === 0 ? '▾' : '▸';

        $out .= '<div class="' . $wrapClass . '">'
            . '<div class="nav-item-head">'
            .   $anchor
            .   '<button type="button" class="nav-sub-toggle" aria-expanded="false" aria-label="Untermenü öffnen">' . $chevron . '</button>'
            . '</div>'
            . '<div class="' . $menuClass . '">'
            .   $renderNavNodes($node['children'], $depth + 1)
            . '</div>'
            . '</div>';
    }
    return $out;
};

$homeHref = $nav_base !== '' ? ($nav_base . 'index.php') : '/';
?>
<nav class="navbar" id="navbar">
    <a href="<?php echo htmlspecialchars($homeHref, ENT_QUOTES, 'UTF-8'); ?>" class="navbar-brand">
        <img src="<?php echo $nav_base; ?>assets/img/system/Filmrausch Icon Gold Transparent.svg" alt="Filmrausch Production">
        <span>Filmrausch Production</span>
    </a>

    <div class="hamburger" id="hamburger">
        <span></span>
        <span></span>
        <span></span>
    </div>

    <div class="navbar-links" id="navbar-links">
        <?php echo $renderNavNodes($navTree, 0); ?>
    </div>
</nav>
