<?php
// includes/components/footer_ui.php – Dynamische, global im CMS verwaltbare Fußzeile
$footer_base = (strpos(str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? ''), '/admin/') !== false) ? '../' : '';

$defaultFooterConfig = [
    'brand_title' => 'Filmrausch Production',
    'info_line_1' => 'Shiva & Kaya',
    'info_line_2' => 'Rostock, Mecklenburg-Vorpommern',
    'email'       => 'anfrage@filmrausch-production.com',
    'col2_title'  => 'Rechtliches',
    'col2_links'  => [
        ['label' => 'Impressum',   'url' => '/impressum',   'new_tab' => false],
        ['label' => 'Datenschutz', 'url' => '/datenschutz', 'new_tab' => false],
        ['label' => 'AGB',         'url' => '/agb',         'new_tab' => false],
    ],
    'col3_title'  => 'Social Media',
    'col3_links'  => [
        ['label' => 'Instagram', 'url' => 'https://instagram.com/filmrausch_production', 'new_tab' => true],
        ['label' => 'YouTube',   'url' => 'https://youtube.com/@filmrauschproduction',   'new_tab' => true],
        ['label' => 'Vimeo',     'url' => 'https://vimeo.com/user255892985',             'new_tab' => true],
    ],
    'copyright'   => '© {{year}} Filmrausch Production. Alle Rechte vorbehalten.',
];

/** @var PDO|null $pdo */
$footerPdo = (isset($pdo) && $pdo instanceof PDO)
    ? $pdo
    : (($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : null);

$footerCfg = $defaultFooterConfig;
if ($footerPdo !== null) {
    try {
        $fStmt = $footerPdo->prepare("SELECT content_value FROM site_content WHERE section_key = 'footer_config_json' LIMIT 1");
        $fStmt->execute();
        $rawFooterJson = $fStmt->fetchColumn();
        if (is_string($rawFooterJson) && $rawFooterJson !== '') {
            $decoded = json_decode($rawFooterJson, true);
            if (is_array($decoded)) {
                $footerCfg = array_merge($defaultFooterConfig, $decoded);
            }
        }
    } catch (Throwable $e) {
        // Fallback auf Standard-Footer
    }
}

$resolveFooterHref = static function (string $url) use ($footer_base): string {
    $u = function_exists('sanitize_url') ? sanitize_url($url, '#') : trim($url);
    if ($u === '' || $u === '#') {
        return '#';
    }
    if (preg_match('/^(https?:\/\/|mailto:|tel:|#)/i', $u)) {
        return $u;
    }
    return $footer_base !== '' ? ($footer_base . ltrim($u, '/')) : ('/' . ltrim($u, '/'));
};

$copyrightRendered = str_replace('{{year}}', date('Y'), (string)($footerCfg['copyright'] ?? ''));
?>
<footer class="site-footer">
    <div class="footer-content">
        <div class="footer-section">
            <?php if (trim((string)$footerCfg['brand_title']) !== ''): ?>
                <div class="footer-brand">
                    <h4><?php echo htmlspecialchars((string)$footerCfg['brand_title'], ENT_QUOTES, 'UTF-8'); ?></h4>
                </div>
            <?php endif; ?>
            <?php if (trim((string)$footerCfg['info_line_1']) !== ''): ?>
                <p><?php echo htmlspecialchars((string)$footerCfg['info_line_1'], ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif; ?>
            <?php if (trim((string)$footerCfg['info_line_2']) !== ''): ?>
                <p><?php echo htmlspecialchars((string)$footerCfg['info_line_2'], ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif; ?>
            <?php if (trim((string)$footerCfg['email']) !== ''): ?>
                <p>
                    <a href="mailto:<?php echo htmlspecialchars((string)$footerCfg['email'], ENT_QUOTES, 'UTF-8'); ?>">
                        <?php echo htmlspecialchars((string)$footerCfg['email'], ENT_QUOTES, 'UTF-8'); ?>
                    </a>
                </p>
            <?php endif; ?>
        </div>

        <div class="footer-section">
            <h4><?php echo htmlspecialchars((string)($footerCfg['col2_title'] ?? 'Rechtliches'), ENT_QUOTES, 'UTF-8'); ?></h4>
            <?php foreach ((array)($footerCfg['col2_links'] ?? []) as $lnk): ?>
                <?php
                $lText = trim((string)($lnk['label'] ?? ''));
                $lUrl  = $resolveFooterHref((string)($lnk['url'] ?? ''));
                if ($lText === '') continue;
                $lNew  = !empty($lnk['new_tab']) ? ' target="_blank" rel="noopener noreferrer"' : '';
                ?>
                <a href="<?php echo htmlspecialchars($lUrl, ENT_QUOTES, 'UTF-8'); ?>"<?php echo $lNew; ?>>
                    <?php echo htmlspecialchars($lText, ENT_QUOTES, 'UTF-8'); ?>
                </a>
            <?php endforeach; ?>
        </div>

        <div class="footer-section">
            <h4><?php echo htmlspecialchars((string)($footerCfg['col3_title'] ?? 'Social Media'), ENT_QUOTES, 'UTF-8'); ?></h4>
            <?php foreach ((array)($footerCfg['col3_links'] ?? []) as $lnk): ?>
                <?php
                $lText = trim((string)($lnk['label'] ?? ''));
                $lUrl  = $resolveFooterHref((string)($lnk['url'] ?? ''));
                if ($lText === '') continue;
                $lNew  = !empty($lnk['new_tab']) ? ' target="_blank" rel="noopener noreferrer"' : '';
                ?>
                <a href="<?php echo htmlspecialchars($lUrl, ENT_QUOTES, 'UTF-8'); ?>"<?php echo $lNew; ?>>
                    <?php echo htmlspecialchars($lText, ENT_QUOTES, 'UTF-8'); ?>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="footer-bottom">
        <p><?php echo htmlspecialchars($copyrightRendered, ENT_QUOTES, 'UTF-8'); ?></p>
    </div>
</footer>
