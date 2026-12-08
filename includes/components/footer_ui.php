<?php
$footer_base = (strpos(str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? ''), '/admin/') !== false) ? '../' : '';
?>
<footer class="site-footer">
    <div class="footer-content">
        <div class="footer-section">
            <div class="footer-brand">
                <h4>Filmrausch Production</h4>
            </div>
            <p>Shiva &amp; Kaya</p>
            <p>Rostock, Mecklenburg-Vorpommern</p>
            <p><a href="mailto:anfrage@filmrausch-production.com">anfrage@filmrausch-production.com</a></p>
        </div>
        <div class="footer-section">
            <h4>Rechtliches</h4>
            <a href="<?php echo $footer_base; ?>impressum.php">Impressum</a>
            <a href="<?php echo $footer_base; ?>datenschutz.php">Datenschutz</a>
            <a href="<?php echo $footer_base; ?>agb.php">AGB</a>
        </div>
        <div class="footer-section">
            <h4>Social Media</h4>
            <a href="https://instagram.com/filmrausch_production" target="_blank">Instagram</a>
            <a href="https://youtube.com/@filmrauschproduction" target="_blank">YouTube</a>
            <a href="https://vimeo.com/user255892985" target="_blank">Vimeo</a>
        </div>
    </div>
    <div class="footer-bottom">
        <p>&copy; <?php echo date('Y'); ?> Filmrausch Production. Alle Rechte vorbehalten.</p>
    </div>
</footer>
