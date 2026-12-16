<?php
// includes/components/contact_form.php
static $contactFormSeq = 0;
$contactFormSeq++;
$cfUid        = 'cf_' . $contactFormSeq;
$iframeName   = 'hidden_iframe_' . $cfUid;
$privacyId    = 'privacyCheck_' . $cfUid;
$formTitle    = isset($title) ? (string)$title : '';
$formSubTitle = isset($subTitle) ? (string)$subTitle : '';
$privacyHref  = (strpos(str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? ''), '/admin/') !== false)
    ? '../datenschutz'
    : '/datenschutz';
?>
<div class="contact-form-container" data-contact-instance="<?php echo $cfUid; ?>" style="max-width: 800px; margin: 0 auto;">
    <?php if ($formTitle !== ''): ?>
        <h2><?php echo htmlspecialchars($formTitle, ENT_QUOTES, 'UTF-8'); ?></h2>
    <?php endif; ?>
    <?php if ($formSubTitle !== ''): ?>
        <p><?php echo htmlspecialchars($formSubTitle, ENT_QUOTES, 'UTF-8'); ?></p>
    <?php endif; ?>

    <iframe name="<?php echo $iframeName; ?>" class="cf-hidden-iframe" style="display:none;"></iframe>

    <form class="contact-form" action="https://docs.google.com/forms/d/e/1FAIpQLSedYJ_e9UqTNoj9rCAKrqa1C7Sy2_MDOCjOsuwSAx5wfAoC7g/formResponse" method="POST" target="<?php echo $iframeName; ?>">
        <div class="form-row">
            <select name="entry.205965098" data-cf-field="salutation" class="short" required>
                <option value="" disabled selected>Anrede</option>
                <option value="Keine Angabe">-</option>
                <option value="Frau">Frau</option>
                <option value="Herr">Herr</option>
                <option value="Divers">Divers</option>
            </select>
            <input type="text" name="entry.1803228710" data-cf-field="name" class="long" placeholder="Vor- und Nachname" required>
        </div>

        <input type="text" name="entry.263733472" data-cf-field="company" placeholder="Unternehmen (optional)">

        <div class="form-row stack-mobile">
            <input type="email" name="entry.124849558" data-cf-field="email" class="half" placeholder="E-Mail Adresse" required>
            <input type="tel" name="entry.1891578847" data-cf-field="phone" class="half" placeholder="Telefonnummer" required>
        </div>

        <select name="entry.1003662696" data-cf-field="type" required>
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

        <textarea name="entry.1984743621" data-cf-field="message" rows="4" placeholder="Erzähle uns kurz von deiner Vision..." required></textarea>

        <div class="privacy-wrapper">
            <input type="checkbox" id="<?php echo $privacyId; ?>" data-cf-field="privacy" required>
            <label for="<?php echo $privacyId; ?>">Ich stimme der Datenverarbeitung gemäß der <a href="<?php echo htmlspecialchars($privacyHref, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer">Datenschutzerklärung</a> zu.</label>
        </div>

        <div class="button-group">
            <button type="submit" class="btn">Anfrage senden</button>
            <a href="https://calendar.app.google/9WKEB1dGEfzeYQnq8" target="_blank" rel="noopener noreferrer" class="btn btn-outline">Direkt Termin buchen</a>
        </div>
    </form>

    <div class="cf-success-message" style="display: none; padding: 25px; text-align: center; border: 1px solid rgba(46, 204, 113, 0.45); background: rgba(46, 204, 113, 0.08); border-radius: 6px; color: var(--white); margin-top: 20px;">
        <strong style="color: var(--gold); display: block; margin-bottom: 6px;">Vielen Dank für deine Anfrage!</strong>
        Wir melden uns schnellstmöglich persönlich bei dir zurück.
    </div>
</div>
