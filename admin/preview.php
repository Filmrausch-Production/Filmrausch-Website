<?php
// admin/preview.php – Authentifizierte Echtzeit-Frontend-Vorschau (schreibgeschützt, 100 % Live-Verhalten)
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/renderer.php';

/** @var PDO|null $pdo */
$pdo = $pdo ?? null;
if (!($pdo instanceof PDO)) {
    die('Datenbankverbindung nicht verfügbar.');
}

// Alle bekannten CMS-Slugs laden, damit interne Links innerhalb der Live-Vorschau nahtlos geroutet werden
$cmsPagesMap = [];
foreach ($pdo->query("SELECT id, title, slug FROM pages") as $pRow) {
    if (!empty($pRow['slug'])) {
        $cmsPagesMap[$pRow['slug']] = (int)$pRow['id'];
    }
}

$page               = null;
$tree               = [];
$use_frames         = false;
$hide_navbar_on_top = false;
$pageContext        = ['title' => 'Vorschau', 'slug' => '', 'description' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tree_json'])) {
    // 1. Sofort-Vorschau direkt aus dem Page Builder (inkl. noch ungespeicherter Änderungen!)
    $page_id = isset($_POST['page_id']) ? (int)$_POST['page_id'] : 0;
    if ($page_id > 0) {
        $stmt = $pdo->prepare("SELECT * FROM pages WHERE id = ? LIMIT 1");
        $stmt->execute([$page_id]);
        $page = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    if ($page) {
        $pSettings   = !empty($page['settings_json']) ? (json_decode((string)$page['settings_json'], true) ?: []) : [];
        $pageContext = [
            'title'       => (string)($page['title'] ?? ''),
            'slug'        => (string)($page['slug'] ?? ''),
            'description' => (string)($pSettings['description'] ?? ''),
        ];
    }

    $decodedTree        = json_decode((string)$_POST['tree_json'], true);
    $tree               = is_array($decodedTree) ? $decodedTree : [];
    $use_frames         = !empty($_POST['use_frames']);
    $hide_navbar_on_top = !empty($_POST['hide_navbar_on_top']);
} else {
    // 2. Gespeicherte CMS-Seite per page_id oder slug laden (z. B. beim Navigieren durch die Website in der Vorschau)
    $page_id = isset($_GET['page_id']) ? (int)$_GET['page_id'] : 0;
    $slug    = isset($_GET['slug']) ? trim((string)$_GET['slug'], '/ ') : '';

    if ($page_id > 0) {
        $stmt = $pdo->prepare("SELECT * FROM pages WHERE id = ? LIMIT 1");
        $stmt->execute([$page_id]);
        $page = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } elseif ($slug !== '') {
        $stmt = $pdo->prepare("SELECT * FROM pages WHERE slug = ? LIMIT 1");
        $stmt->execute([$slug]);
        $page = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } else {
        $stmt = $pdo->query("SELECT * FROM pages ORDER BY id ASC LIMIT 1");
        $page = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    if ($page) {
        $decodedSettings    = !empty($page['settings_json']) ? json_decode($page['settings_json'], true) : [];
        $pageContext = [
            'title'       => (string)($page['title'] ?? ''),
            'slug'        => (string)($page['slug'] ?? ''),
            'description' => (string)($decodedSettings['description'] ?? ''),
        ];
        $decodedTree        = !empty($page['content_json']) ? json_decode($page['content_json'], true) : [];
        $tree               = is_array($decodedTree) ? $decodedTree : [];
        $use_frames         = !empty($decodedSettings['use_frames']);
        $hide_navbar_on_top = !empty($decodedSettings['hide_navbar_on_top']);
    }
}

// Steuert in includes/header.php die Body-Klassen ('page-home' vs. 'page-sub', Navbar-Modus) sowie SEO-Tags
$is_home             = (bool)$use_frames;
$hide_navbar_on_top  = (bool)$hide_navbar_on_top;
$is_admin_preview    = true;
$page_title_override = $pageContext['title'] !== '' ? $pageContext['title'] : 'Live-Vorschau';
$base_path           = '../';

$loadedSettings = (!empty($page['settings_json'])) ? (json_decode((string)$page['settings_json'], true) ?: []) : [];
$page_seo       = (isset($loadedSettings['seo']) && is_array($loadedSettings['seo'])) ? $loadedSettings['seo'] : [];
$page_seo['noindex']           = 1; // Backend-Vorschau niemals indexieren
$page_seo['disable_canonical'] = true;

include __DIR__ . '/../includes/header.php';
?>

<main class="cms-page-content" id="cms-preview-root">
    <?php if (!empty($tree)): ?>
        <?php echo renderPageTree($tree, $pageContext); ?>
    <?php else: ?>
        <section style="min-height: 60vh; display: flex; flex-direction: column; justify-content: center; align-items: center; text-align: center; padding: 40px;">
            <h2 style="color: var(--gold); font-size: 2rem; margin-bottom: 10px;">
                <?php echo htmlspecialchars($pageContext['title'], ENT_QUOTES, 'UTF-8'); ?>
            </h2>
            <p style="opacity: 0.65;">Diese Seite enthält aktuell noch keine gespeicherten Inhaltsblöcke.</p>
        </section>
    <?php endif; ?>
</main>

<script>
// Routet interne Links bekannter CMS-Slugs innerhalb der Backend-Live-Vorschau nahtlos über preview.php,
// sodass auch unveröffentlichte Seiten und die Blenden-Animation (.trigger-aperture) komplett testbar sind.
(function() {
    const cmsSlugs = <?php echo json_encode($cmsPagesMap, JSON_UNESCAPED_UNICODE); ?>;
    document.querySelectorAll('a[href]').forEach((a) => {
        const rawHref = a.getAttribute('href') || '';
        if (!rawHref || rawHref.startsWith('#') || rawHref.startsWith('mailto:') || rawHref.startsWith('tel:') || /^https?:\/\//i.test(rawHref)) {
            return;
        }
        const clean = rawHref.split('#')[0].split('?')[0]
            .replace(/^(\.\.\/|\.\/|\/)+/, '')
            .replace(/\.php$/i, '');
        const hashPart = rawHref.includes('#') ? '#' + rawHref.split('#')[1] : '';

        if (clean && Object.prototype.hasOwnProperty.call(cmsSlugs, clean)) {
            a.setAttribute('href', 'preview.php?page_id=' + cmsSlugs[clean] + hashPart);
        }
    });
})();
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
