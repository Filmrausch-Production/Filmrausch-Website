// assets/js/pages.js – Einheitliche Logik für das Seiteneinstellungs-Modal (in manage_pages.php & edit_page.php)

(function () {
  const modal = document.getElementById("unifiedPageModal");
  const form = document.getElementById("unifiedPageForm");
  const titleInput = document.getElementById("upfTitle");
  const slugInput = document.getElementById("upfSlug");
  const parentSelect = document.getElementById("upfParent");
  const visibleInput = document.getElementById("upfVisible");
  const useFramesInput = document.getElementById("upfUseFrames");
  const pageIdInput = document.getElementById("upfPageId");
  const modalTitleEl = document.getElementById("unifiedPageModalTitle");
  const saveBtn = document.getElementById("upfSaveBtn");

  // Auto-Slug-Generator beim Anlegen einer neuen Seite
  if (titleInput && slugInput && pageIdInput) {
    titleInput.addEventListener("input", function () {
      if (pageIdInput.value === "") {
        const slug = this.value
          .toLowerCase()
          .replace(/[äÄ]/g, "ae")
          .replace(/[öÖ]/g, "oe")
          .replace(/[üÜ]/g, "ue")
          .replace(/[ß]/g, "ss")
          .replace(/[^a-z0-9\s-]/g, "")
          .trim()
          .replace(/\s+/g, "-")
          .replace(/-+/g, "-");
        slugInput.value = slug;
      }
    });
  }

  // Klick auf abgedunkelten Modal-Hintergrund schließt das Modal
  if (modal) {
    modal.addEventListener("click", (e) => {
      if (e.target === modal) {
        closeUnifiedPageModal();
      }
    });
  }

  function resetParentOptions() {
    if (!parentSelect) return;
    Array.from(parentSelect.options).forEach((opt) => {
      opt.disabled = false;
      opt.style.display = "block";
    });
  }

  function disableDescendants(parentId) {
    if (!parentSelect) return;
    Array.from(parentSelect.options).forEach((opt) => {
      if (opt.getAttribute("data-parent") == parentId) {
        opt.disabled = true;
        opt.style.display = "none";
        disableDescendants(opt.value);
      }
    });
  }

  window.openUnifiedPageModal = async function (id) {
    if (!modal || !form) return;
    form.reset();
    resetParentOptions();

    if (id === "new") {
      pageIdInput.value = "";
      parentSelect.value = "";
      visibleInput.checked = false;
      useFramesInput.checked = false;
      modalTitleEl.innerText = "Neue Seite anlegen";
      saveBtn.innerText = "Seite anlegen";
      modal.classList.add("active");
      setTimeout(() => titleInput && titleInput.focus(), 50);
      return;
    }

    modalTitleEl.innerText = "Lade Einstellungen…";
    saveBtn.innerText = "Einstellungen speichern";
    modal.classList.add("active");

    // Eigene Seite & Nachfahren im Eltern-Dropdown ausblenden (Schutz vor Endlosschleifen)
    const selfOpt = parentSelect.querySelector(`option[value="${id}"]`);
    if (selfOpt) {
      selfOpt.disabled = true;
      selfOpt.style.display = "none";
    }
    disableDescendants(id);

    try {
      const res = await fetch(`manage_pages.php?action=get_page&id=${id}`);
      const json = await res.json();
      if (json.success && json.data) {
        const d = json.data;
        let settings = {};
        try {
          settings = d.settings_json ? JSON.parse(d.settings_json) : {};
        } catch (e) {
          settings = {};
        }

        modalTitleEl.innerText = "Seiteneinstellungen";
        pageIdInput.value = d.id;
        titleInput.value = d.title || "";
        slugInput.value = d.slug || "";
        parentSelect.value = d.parent_id || "";
        visibleInput.checked = Number(d.is_visible) === 1;
        useFramesInput.checked = Number(settings.use_frames) === 1;
      } else {
        alert("Fehler beim Laden der Seiteneinstellungen.");
        closeUnifiedPageModal();
      }
    } catch (e) {
      console.error(e);
      closeUnifiedPageModal();
    }
  };

  window.closeUnifiedPageModal = function () {
    if (modal) modal.classList.remove("active");
  };

  // Alias-Namen für Rückwärtskompatibilität
  window.openPageModal = window.openUnifiedPageModal;
  window.closePageModal = window.closeUnifiedPageModal;
  window.openPageSettingsModal = function () {
    if (typeof PAGE_ID !== "undefined" && PAGE_ID > 0) {
      window.openUnifiedPageModal(PAGE_ID);
    }
  };
  window.closePageSettingsModal = window.closeUnifiedPageModal;

  window.saveUnifiedPageSettings = async function () {
    if (!form || !saveBtn) return;
    const oldBtnText = saveBtn.innerText;
    saveBtn.innerText = "Speichert…";
    saveBtn.disabled = true;

    const formData = new FormData(form);
    formData.append("action", "save_page");

    try {
      const res = await fetch("manage_pages.php", {
        method: "POST",
        body: formData,
      });
      const json = await res.json();

      if (json.success) {
        // Befinden wir uns im Page Builder (edit_page.php)? Dann ohne Reload live aktualisieren!
        if (typeof PAGE_ID !== "undefined" && PAGE_ID > 0) {
          const topTitle = document.getElementById("topbarPageTitleText");
          const topSlug = document.getElementById("topbarPageSlugText");
          if (topTitle && json.page?.title) topTitle.innerText = json.page.title;
          if (topSlug && json.page?.slug) topSlug.innerText = "/" + json.page.slug;

          // Verstecktes Live-Preview-Flag synchron halten
          const hiddenUseFrames = document.getElementById("settingUseFramesState");
          if (hiddenUseFrames) {
            hiddenUseFrames.value = useFramesInput.checked ? "1" : "0";
          }

          closeUnifiedPageModal();
          const settingsBtn = document.getElementById("openSettingsTopBtn");
          if (settingsBtn) {
            const prev = settingsBtn.innerText;
            settingsBtn.innerText = "✓ Gespeichert";
            setTimeout(() => (settingsBtn.innerText = prev), 1800);
          }
        } else {
          // In manage_pages.php: Tabellenansicht neu laden
          location.reload();
        }
      } else {
        alert(json.message || "Fehler beim Speichern.");
      }
    } catch (e) {
      alert("Kritischer Fehler beim Speichern der Einstellungen.");
    } finally {
      saveBtn.innerText = oldBtnText;
      saveBtn.disabled = false;
    }
  };

  window.deletePage = async function (id) {
    if (
      confirm(
        "Seite wirklich löschen? Alle Inhaltsblöcke dieser Seite werden unwiderruflich entfernt.",
      )
    ) {
      const formData = new FormData();
      formData.append("action", "delete_page");
      formData.append("id", id);

      try {
        const res = await fetch("manage_pages.php", {
          method: "POST",
          body: formData,
        });
        const json = await res.json();
        if (json.success) location.reload();
      } catch (e) {
        alert("Fehler beim Löschen.");
      }
    }
  };
})();
