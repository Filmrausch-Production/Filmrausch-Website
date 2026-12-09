<?php
// components/contact_form.php
$formTitle    = isset($title) ? (string)$title : '';
$formSubTitle = isset($subTitle) ? (string)$subTitle : '';
?>
<div class="contact-form-container" style="max-width: 800px; margin: 0 auto;">
    <?php if ($formTitle !== ''): ?>
        <h2><?php echo htmlspecialchars($formTitle, ENT_QUOTES, 'UTF-8'); ?></h2>
    <?php endif; ?>
    <?php if ($formSubTitle !== ''): ?>
        <p><?php echo htmlspecialchars($formSubTitle, ENT_QUOTES, 'UTF-8'); ?></p>
    <?php endif; ?>

    <iframe name="hidden_iframe" id="hidden_iframe" style="display:none;"></iframe>

    <form id="contactForm" class="contact-form" action="https://docs.google.com/forms/d/e/1FAIpQLSedYJ_e9UqTNoj9rCAKrqa1C7Sy2_MDOCjOsuwSAx5wfAoC7g/formResponse" method="POST" target="hidden_iframe">
        <div class="form-row">
            <select name="entry.205965098" id="formSalutation" class="short" required>
                <option value="" disabled selected>Anrede</option>
                <option value="Keine Angabe">-</option>
                <option value="Frau">Frau</option>
                <option value="Herr">Herr</option>
                <option value="Divers">Divers</option>
            </select>
            <input type="text" name="entry.1803228710" id="formName" class="long" placeholder="Vor- und Nachname" required>
        </div>

        <input type="text" name="entry.263733472" id="formCompany" placeholder="Unternehmen (optional)">

        <div class="form-row stack-mobile">
            <input type="email" name="entry.124849558" id="formEmail" class="half" placeholder="E-Mail Adresse" required>
            <input type="tel" name="entry.1891578847" id="formPhone" class="half" placeholder="Telefonnummer" required>
        </div>

        <select name="entry.1003662696" id="formType" required>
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

        <textarea name="entry.1984743621" id="formMessage" rows="4" placeholder="Erzähle uns kurz von deiner Vision..." required></textarea>

        <div class="privacy-wrapper">
            <input type="checkbox" id="privacyCheck" required>
            <label for="privacyCheck">Ich stimme der Datenverarbeitung gemäß der <a href="#" class="trigger-aperture">Datenschutzerklärung</a> zu.</label>
        </div>

        <div class="button-group" id="formButtons">
            <button type="submit" class="btn">Anfrage senden</button>
            <a href="https://calendar.app.google/9WKEB1dGEfzeYQnq8" target="_blank" rel="noopener noreferrer" class="btn btn-outline">Direkt Termin buchen</a>
        </div>
    </form>

    <div id="successMessage" style="display: none; padding: 25px; text-align: center; border: 1px solid rgba(46, 204, 113, 0.45); background: rgba(46, 204, 113, 0.08); border-radius: 6px; color: var(--white); margin-top: 20px;">
        <strong style="color: var(--gold); display: block; margin-bottom: 6px;">Vielen Dank für deine Anfrage!</strong>
        Wir melden uns schnellstmöglich persönlich bei dir zurück.
    </div>
</div>