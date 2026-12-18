<?php
// includes/components/contact_form.php
require_once dirname(__DIR__) . '/maintenance.php';
static $contactFormSeq = 0;
$contactFormSeq++;
$cfUid        = 'cf_' . $contactFormSeq;
$privacyId    = 'privacyCheck_' . $cfUid;
$captchaId    = 'captchaCheck_' . $cfUid;
$honeypotId   = 'websiteUrl_' . $cfUid;
$formTitle    = isset($title) ? (string)$title : '';
$formSubTitle = isset($subTitle) ? (string)$subTitle : '';

$isAdminCtx   = (strpos(str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? ''), '/admin/') !== false);
$privacyHref  = $isAdminCtx ? '../datenschutz' : '/datenschutz';
$submitAction = $isAdminCtx ? '../contact_submit.php' : '/contact_submit.php';
$contactInMaintenance = !$isAdminCtx && empty($GLOBALS['fr_snapshot_render_mode']) && frIsScopeInMaintenance('contact') && !frHasMaintenanceBypassAccess();

// Signierter Zeitstempel für serverseitige Mindest-Ausfüllzeit (identischer HMAC-Key wie in contact_submit.php)
$cfFormTs = time();
$cfDbPass = isset($GLOBALS['password']) ? (string)$GLOBALS['password'] : '';
$cfDbName = isset($GLOBALS['dbname']) ? (string)$GLOBALS['dbname'] : '';
$cfRoot   = dirname(__DIR__, 2);
$cfSecret = hash('sha256', 'fr_contact_pow_v1|' . $cfDbPass . '|' . $cfDbName . '|' . $cfRoot);
$cfTsSig  = hash_hmac('sha256', 'form_ts|' . $cfFormTs, $cfSecret);
?>
<div class="contact-form-container" data-contact-instance="<?php echo $cfUid; ?>" style="max-width: 800px; margin: 0 auto;">
    <?php if ($formTitle !== ''): ?>
        <h2><?php echo htmlspecialchars($formTitle, ENT_QUOTES, 'UTF-8'); ?></h2>
    <?php endif; ?>
    <?php if ($formSubTitle !== ''): ?>
        <p><?php echo htmlspecialchars($formSubTitle, ENT_QUOTES, 'UTF-8'); ?></p>
    <?php endif; ?>

    <?php if ($contactInMaintenance): ?>
        <div style="padding: 28px 24px; border: 1px solid rgba(223, 202, 155, 0.35); background: rgba(255, 255, 255, 0.03); border-radius: 6px; max-width: 520px; width: 100%; margin: 12px auto;">
            <strong style="color: var(--gold); display: block; font-size: 1.05rem; margin-bottom: 8px;">Kontaktformular wird kurz gewartet</strong>
            <p style="margin-bottom: 18px; font-size: 0.94rem; opacity: 0.85;">Schreib uns in der Zwischenzeit einfach direkt per E-Mail oder buche dir direkt einen Termin:</p>
            <div class="button-group" style="justify-content: center;">
                <a href="mailto:anfrage@filmrausch-production.com" class="btn">E-Mail schreiben</a>
                <a href="https://calendar.app.google/9WKEB1dGEfzeYQnq8" target="_blank" rel="noopener noreferrer" class="btn btn-outline">Direkt Termin buchen</a>
            </div>
        </div>
    <?php else: ?>
    <form class="contact-form" action="<?php echo htmlspecialchars($submitAction, ENT_QUOTES, 'UTF-8'); ?>" method="POST" novalidate>
        <!-- Unsichtbares Honeypot-Feld gegen automatische Spam-Bots -->
        <div class="cf-hp-field" aria-hidden="true">
            <label for="<?php echo $honeypotId; ?>">Website</label>
            <input type="text" id="<?php echo $honeypotId; ?>" name="website_url" tabindex="-1" autocomplete="off" value="">
        </div>

        <input type="hidden" name="form_ts" value="<?php echo $cfFormTs; ?>">
        <input type="hidden" name="form_ts_sig" value="<?php echo htmlspecialchars($cfTsSig, ENT_QUOTES, 'UTF-8'); ?>">
        <input type="hidden" name="pow_payload" class="cf-pow-payload" value="">

        <div class="form-row">
            <select name="salutation" data-cf-field="salutation" class="short" required>
                <option value="" disabled selected>Anrede</option>
                <option value="Keine Angabe">-</option>
                <option value="Frau">Frau</option>
                <option value="Herr">Herr</option>
                <option value="Divers">Divers</option>
            </select>
            <input type="text" name="name" data-cf-field="name" class="long" placeholder="Vor- und Nachname" required>
        </div>

        <input type="text" name="company" data-cf-field="company" placeholder="Unternehmen (optional)">

        <div class="form-row stack-mobile">
            <input type="email" name="email" data-cf-field="email" class="half" placeholder="E-Mail Adresse" required>
            <input type="tel" name="phone" data-cf-field="phone" class="half" placeholder="Telefonnummer" required>
        </div>

        <select name="type" data-cf-field="type" required>
            <option value="" disabled selected>Art des Projekts...</option>
            <option value="Kultur">Kultur</option>
            <option value="Event">Event</option>
            <option value="Start-up">Start-up</option>
            <option value="Imagefilm">Imagefilm</option>
            <option value="Spielfilm">Spielfilm</option>
            <option value="Dokumentarfilm">Dokumentarfilm</option>
            <option value="Kunstfilm">Kunstfilm</option>
            <option value="Andere">Andere Idee</option>
        </select>

        <textarea name="message" data-cf-field="message" rows="4" placeholder="Erzähle uns kurz von deiner Vision..." required></textarea>

        <!-- Lokales kryptografisches Sicherheitsfeld (Proof-of-Work, 100 % DSGVO-konform) -->
        <div class="cf-captcha-box" data-cf-captcha="1">
            <button type="button" id="<?php echo $captchaId; ?>" class="cf-captcha-trigger" aria-pressed="false">
                <span class="cf-captcha-indicator" aria-hidden="true">
                    <svg class="cf-captcha-check" viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="20 6 9 17 4 12"></polyline>
                    </svg>
                    <span class="cf-captcha-spinner"></span>
                </span>
                <span class="cf-captcha-label">Ich bin kein Roboter</span>
            </button>
            <span class="cf-captcha-badge" title="Lokaler kryptografischer Spam-Schutz ohne Drittanbieter">
                <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                </svg>
                <span>Lokal geschützt</span>
            </span>
        </div>

        <div class="privacy-wrapper">
            <input type="checkbox" id="<?php echo $privacyId; ?>" name="privacy" value="1" data-cf-field="privacy" required>
            <label for="<?php echo $privacyId; ?>">Ich stimme der Datenverarbeitung gemäß der <a href="<?php echo htmlspecialchars($privacyHref, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer">Datenschutzerklärung</a> zu.</label>
        </div>

        <div class="cf-error-message" role="alert" style="display: none;"></div>

        <div class="button-group">
            <button type="submit" class="btn cf-submit-btn">Anfrage senden</button>
            <a href="https://calendar.app.google/9WKEB1dGEfzeYQnq8" target="_blank" rel="noopener noreferrer" class="btn btn-outline">Direkt Termin buchen</a>
        </div>
    </form>

    <div class="cf-success-message" style="display: none; padding: 25px; text-align: center; border: 1px solid rgba(46, 204, 113, 0.45); background: rgba(46, 204, 113, 0.08); border-radius: 6px; color: var(--white); margin-top: 20px;">
        <strong style="color: var(--gold); display: block; margin-bottom: 6px;">Vielen Dank für deine Anfrage!</strong>
        Wir melden uns schnellstmöglich persönlich bei dir zurück.
    </div>
    <?php endif; ?>
</div>
