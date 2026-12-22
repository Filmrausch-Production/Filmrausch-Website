<?php require_once __DIR__ . '/../../includes/helpers.php'; ?>
<!DOCTYPE html>
<html lang="de">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Filmrausch CMS | Backend</title>
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" type="image/png" sizes="96x96" href="../assets/img/system/favicon-96x96.png">
    <link rel="stylesheet" href="<?php echo htmlspecialchars(asset_url('assets/css/fonts.css', '../'), ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="stylesheet" href="<?php echo htmlspecialchars(asset_url('assets/css/variables.css', '../'), ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="stylesheet" href="<?php echo htmlspecialchars(asset_url('assets/css/admin.css', '../'), ENT_QUOTES, 'UTF-8'); ?>">
    <meta name="csrf-token" content="<?php echo htmlspecialchars($admin_csrf_token ?? '', ENT_QUOTES, 'UTF-8'); ?>">
    <script>
    (function () {
        const meta = document.querySelector('meta[name="csrf-token"]');
        const token = meta ? meta.getAttribute('content') || '' : '';
        if (!token) return;
        window.FR_CSRF_TOKEN = token;

        const origFetch = window.fetch.bind(window);
        window.fetch = function (input, init) {
            const opts = init ? Object.assign({}, init) : {};
            const method = String(opts.method || (input && input.method) || 'GET').toUpperCase();
            const urlStr = typeof input === 'string' ? input : (input && input.url ? input.url : '');
            const isSameOrigin = !/^https?:\/\//i.test(urlStr) || urlStr.indexOf(window.location.origin) === 0;

            if (method !== 'GET' && method !== 'HEAD' && isSameOrigin) {
                const headers = new Headers(opts.headers || {});
                if (!headers.has('X-CSRF-Token')) {
                    headers.set('X-CSRF-Token', token);
                }
                opts.headers = headers;
            }
            return origFetch(input, opts);
        };

        document.addEventListener('submit', function (e) {
            const form = e.target;
            if (!form || String(form.method || 'GET').toUpperCase() !== 'POST') return;
            const action = form.getAttribute('action') || '';
            if (/^https?:\/\//i.test(action) && action.indexOf(window.location.origin) !== 0) return;
            if (!form.querySelector('input[name="csrf_token"]')) {
                const inp = document.createElement('input');
                inp.type = 'hidden';
                inp.name = 'csrf_token';
                inp.value = token;
                form.appendChild(inp);
            }
        }, true);
    })();
    </script>
</head>

<body class="admin-body">
    <?php
    $current_page   = basename($_SERVER['PHP_SELF']);
    $logoutCsrfUrl  = 'logout.php' . (isset($admin_csrf_token) && $admin_csrf_token !== '' ? '?csrf=' . rawurlencode($admin_csrf_token) : '');
    ?>
    <aside class="admin-sidebar">
        <a href="dashboard.php" class="admin-sidebar-brand">
            <img src="../assets/img/system/Filmrausch Icon Gold Transparent.svg" alt="Filmrausch">
            <span>Filmrausch CMS</span>
        </a>

        <div class="admin-nav-section">Verwaltung</div>
        <a href="dashboard.php" class="<?php echo ($current_page === 'dashboard.php') ? 'active' : ''; ?>">Dashboard</a>
        <a href="manage_pages.php" class="<?php echo ($current_page === 'manage_pages.php' || $current_page === 'edit_page.php') ? 'active' : ''; ?>">Seiten &amp; Builder</a>
        <a href="manage_navbar.php" class="<?php echo ($current_page === 'manage_navbar.php') ? 'active' : ''; ?>">Navigation &amp; Footer</a>
        <a href="manage_projects.php" class="<?php echo ($current_page === 'manage_projects.php') ? 'active' : ''; ?>">Projekte (Portfolio)</a>
        <button type="button" class="sidebar-nav-btn" onclick="openStandaloneMediaLibrary()">Medienbibliothek</button>
        <?php
        $unreadInquiries = 0;
        if (isset($pdo) && $pdo instanceof PDO) {
            try {
                $unreadInquiries = (int)$pdo->query("SELECT COUNT(*) FROM contact_inquiries WHERE status = 'new'")->fetchColumn();
            } catch (\Throwable $e) {
                $unreadInquiries = 0;
            }
        }
        ?>
        <a href="manage_inquiries.php" class="<?php echo ($current_page === 'manage_inquiries.php') ? 'active' : ''; ?>" style="display:flex;align-items:center;justify-content:space-between;">
            <span>Anfragen</span>
            <?php if ($unreadInquiries > 0): ?>
                <span class="admin-badge admin-badge-gold" style="padding:1px 7px;font-size:0.72rem;"><?php echo $unreadInquiries; ?></span>
            <?php endif; ?>
        </a>
        <a href="manage_content.php" class="<?php echo ($current_page === 'manage_content.php') ? 'active' : ''; ?>">Globale Texte</a>

        <div class="sidebar-footer">
            <a href="/" target="_blank" rel="noopener noreferrer">↗ Live-Website öffnen</a>
            <a href="manage_users.php" class="<?php echo ($current_page === 'manage_users.php') ? 'active' : ''; ?>">Benutzerkonten</a>
            <a href="<?php echo htmlspecialchars($logoutCsrfUrl, ENT_QUOTES, 'UTF-8'); ?>" class="logout-btn">Abmelden</a>
        </div>
    </aside>

    <div class="admin-main-content">
