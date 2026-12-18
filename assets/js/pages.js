// assets/js/pages.js – Einheitliche Logik für das Seiteneinstellungs-Modal (Allgemein + SEO/OpenGraph) in manage_pages.php & edit_page.php

(function () {
  const modal = document.getElementById("unifiedPageModal");
  const form = document.getElementById("unifiedPageForm");
  const titleInput = document.getElementById("upfTitle");
  const slugInput = document.getElementById("upfSlug");
  const descInput = document.getElementById("upfDescription");
  const parentSelect = document.getElementById("upfParent");
  const visibleInput = document.getElementById("upfVisible");
  const useFramesInput = document.getElementById("upfUseFrames");
  const hideNavbarInput = document.getElementById("upfHideNavbarOnTop");
  const showInNavbarInput = document.getElementById("upfShowInNavbar");
  const pageIdInput = document.getElementById("upfPageId");
  const modalTitleEl = document.getElementById("unifiedPageModalTitle");
  const saveBtn = document.getElementById("upfSaveBtn");

  // SEO- & OpenGraph-Felder (Phase 5)
  const seoTitleInput = document.getElementById("upfSeoTitle");
  const seoDescInput = document.getElementById("upfSeoDesc");
  const seoOgIdInput = document.getElementById("upfSeoOgImageId");
  const seoOgPreview = document.getElementById("upfSeoOgPreview");
  const seoOgClearBtn = document.getElementById("upfSeoOgClearBtn");
  const seoNoindexInput = document.getElementById("upfSeoNoindex");
  let initialPageModalState = "";

  function serializePageModalForm() {
    if (!form) return "";
    return new URLSearchParams(new FormData(form)).toString();
  }

  function isPageModalDirty() {
    return (
      Boolean(modal && modal.classList.contains("active")) &&
      initialPageModalState !== "" &&
      serializePageModalForm() !== initialPageModalState
    );
  }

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
        window.updateSeoSerpPreview();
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

  window.switchUnifiedPageTab = function (tabName) {
    const tabGeneral = document.getElementById("upfTabGeneral");
    const tabSeo = document.getElementById("upfTabSeo");
    const btnGeneral = document.getElementById("upfTabBtnGeneral");
    const btnSeo = document.getElementById("upfTabBtnSeo");
    if (!tabGeneral || !tabSeo) return;

    const isSeo = tabName === "seo";
    tabGeneral.style.display = isSeo ? "none" : "block";
    tabSeo.style.display = isSeo ? "block" : "none";
    if (btnGeneral) {
      btnGeneral.classList.toggle("active", !isSeo);
      btnGeneral.setAttribute("aria-selected", String(!isSeo));
    }
    if (btnSeo) {
      btnSeo.classList.toggle("active", isSeo);
      btnSeo.setAttribute("aria-selected", String(isSeo));
    }
    if (isSeo) {
      window.updateSeoSerpPreview();
    }
  };

  window.updateSeoSerpPreview = function () {
    const serpUrl = document.getElementById("upfSerpUrl");
    const serpTitle = document.getElementById("upfSerpTitle");
    const serpDesc = document.getElementById("upfSerpDesc");
    const titleCounter = document.getElementById("upfSeoTitleCount");
    const descCounter = document.getElementById("upfSeoDescCount");

    const rawTitle = (titleInput?.value || "").trim();
    const rawSlug = (slugInput?.value || "").trim();
    const rawPageDesc = (descInput?.value || "").trim();
    const rawMetaTitle = (seoTitleInput?.value || "").trim();
    const rawMetaDesc = (seoDescInput?.value || "").trim();

    const effectiveTitle =
      rawMetaTitle ||
      (rawTitle
        ? `${rawTitle} | Filmrausch Production`
        : "Filmrausch Production | Cinematic Storytelling");
    const effectiveDesc =
      rawMetaDesc ||
      rawPageDesc ||
      "Filmrausch Production aus Rostock – Experimental, Cinematic Storytelling für Kultur, Event, Imagefilm und Dokumentarfilm.";

    if (serpUrl) {
      serpUrl.innerText = "filmrausch-production.com/" + rawSlug;
    }
    if (serpTitle) {
      serpTitle.innerText = effectiveTitle;
    }
    if (serpDesc) {
      serpDesc.innerText = effectiveDesc;
    }

    if (titleCounter) {
      const len = Array.from(rawMetaTitle).length;
      titleCounter.innerText = `${len} / 60`;
      titleCounter.className =
        "seo-char-count" +
        (len > 60 ? " is-warn" : len >= 25 ? " is-good" : "");
    }
    if (descCounter) {
      const len = Array.from(rawMetaDesc).length;
      descCounter.innerText = `${len} / 160`;
      descCounter.className =
        "seo-char-count" +
        (len > 160 ? " is-warn" : len >= 100 ? " is-good" : "");
    }
  };

  function renderPageOgPreview(mediaId, filename) {
    if (!seoOgPreview) return;
    if (mediaId && filename) {
      seoOgPreview.innerHTML = `<img src="../uploads/media/${filename}" alt="OpenGraph Vorschau" loading="lazy">`;
      if (seoOgClearBtn) seoOgClearBtn.style.display = "inline-flex";
    } else if (mediaId) {
      seoOgPreview.innerHTML = `<span>Bild #${mediaId}</span>`;
      if (seoOgClearBtn) seoOgClearBtn.style.display = "inline-flex";
    } else {
      seoOgPreview.innerHTML = `<span>Kein Bild</span>`;
      if (seoOgClearBtn) seoOgClearBtn.style.display = "none";
    }
  }

  window.selectPageOgImage = function () {
    if (typeof openMediaManager !== "function") {
      alert("Medienbibliothek konnte nicht geladen werden.");
      return;
    }
    const currentId = seoOgIdInput?.value ? parseInt(seoOgIdInput.value, 10) : 0;
    openMediaManager({
      mode: "single",
      selected: currentId > 0 ? [currentId] : [],
      onSelect: (selectedId) => {
        const cleanId = parseInt(selectedId, 10);
        if (seoOgIdInput) {
          seoOgIdInput.value = !Number.isNaN(cleanId) && cleanId > 0 ? String(cleanId) : "";
        }
        let filename = "";
        if (typeof allMediaData !== "undefined" && Array.isArray(allMediaData)) {
          const item = allMediaData.find((m) => Number(m.id) === cleanId);
          if (item && item.filename) filename = item.filename;
        }
        renderPageOgPreview(cleanId, filename);
      },
    });
  };

  window.clearPageOgImage = function () {
    if (seoOgIdInput) seoOgIdInput.value = "";
    renderPageOgPreview(0, "");
  };

  window.openUnifiedPageModal = async function (id) {
    if (!modal || !form) return;
    form.reset();
    resetParentOptions();
    window.switchUnifiedPageTab("general");
    if (seoOgIdInput) seoOgIdInput.value = "";
    renderPageOgPreview(0, "");

    if (id === "new") {
      pageIdInput.value = "";
      if (descInput) descInput.value = "";
      parentSelect.value = "";
      visibleInput.checked = false;
      useFramesInput.checked = false;
      if (hideNavbarInput) hideNavbarInput.checked = false;
      if (showInNavbarInput) showInNavbarInput.checked = false;
      if (seoNoindexInput) seoNoindexInput.checked = false;
      modalTitleEl.innerText = "Neue Seite anlegen";
      saveBtn.innerText = "Seite anlegen";
      window.updateSeoSerpPreview();
      modal.classList.add("active");
      initialPageModalState = serializePageModalForm();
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
        const seo = settings.seo && typeof settings.seo === "object" ? settings.seo : {};

        modalTitleEl.innerText = "Seiteneinstellungen";
        pageIdInput.value = d.id;
        titleInput.value = d.title || "";
        slugInput.value = d.slug || "";
        if (descInput) descInput.value = settings.description || "";
        parentSelect.value = d.parent_id || "";
        visibleInput.checked = Number(d.is_visible) === 1;
        useFramesInput.checked = Number(settings.use_frames) === 1;
        if (hideNavbarInput) {
          hideNavbarInput.checked = Number(settings.hide_navbar_on_top) === 1;
        }
        if (showInNavbarInput) {
          showInNavbarInput.checked = Number(d.show_in_navbar) === 1;
        }

        if (seoTitleInput) seoTitleInput.value = seo.meta_title || "";
        if (seoDescInput) seoDescInput.value = seo.meta_description || "";
        if (seoNoindexInput) seoNoindexInput.checked = Number(seo.noindex) === 1;

        const ogId = seo.og_image_id ? parseInt(seo.og_image_id, 10) : 0;
        if (seoOgIdInput) seoOgIdInput.value = ogId > 0 ? String(ogId) : "";
        renderPageOgPreview(ogId, d.seo_og_image_filename || "");

        window.updateSeoSerpPreview();
        initialPageModalState = serializePageModalForm();
      } else {
        alert("Fehler beim Laden der Seiteneinstellungen.");
        closeUnifiedPageModal(true);
      }
    } catch (e) {
      console.error(e);
      closeUnifiedPageModal(true);
    }
  };

  window.closeUnifiedPageModal = function (force = false) {
    if (!modal) return;
    if (!force && isPageModalDirty() && window.FilmrauschGuard) {
      window.FilmrauschGuard.confirmLeave({
        message:
          "Du hast ungespeicherte Änderungen in den Seiteneinstellungen. Möchtest du sie speichern oder verwerfen?",
        saveLabel: "Speichern & schließen",
        onDiscard: () => window.closeUnifiedPageModal(true),
        onSave: () => window.saveUnifiedPageSettings(),
        onAfterSave: () => window.closeUnifiedPageModal(true),
      });
      return;
    }
    initialPageModalState = "";
    modal.classList.remove("active");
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

    // Falls ein Pflichtfeld im versteckten Tab "Allgemein" ungültig ist, dorthin wechseln
    if (!titleInput?.value.trim() || !slugInput?.value.trim()) {
      window.switchUnifiedPageTab("general");
      form.reportValidity();
      return false;
    }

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
        initialPageModalState = "";
        // Befinden wir uns im Page Builder (edit_page.php)? Dann ohne Reload live aktualisieren!
        if (typeof PAGE_ID !== "undefined" && PAGE_ID > 0) {
          const topTitle = document.getElementById("topbarPageTitleText");
          const topSlug = document.getElementById("topbarPageSlugText");
          if (topTitle && json.page?.title) topTitle.innerText = json.page.title;
          if (topSlug && json.page?.slug) topSlug.innerText = "/" + json.page.slug;

          // Versteckte Live-Preview-Flags synchron halten
          const hiddenUseFrames = document.getElementById("settingUseFramesState");
          if (hiddenUseFrames) {
            hiddenUseFrames.value = useFramesInput.checked ? "1" : "0";
          }
          const hiddenHideNav = document.getElementById("settingHideNavbarState");
          if (hiddenHideNav && hideNavbarInput) {
            hiddenHideNav.value = hideNavbarInput.checked ? "1" : "0";
          }

          closeUnifiedPageModal(true);
          const settingsBtn = document.getElementById("openSettingsTopBtn");
          if (settingsBtn) {
            const prev = settingsBtn.innerText;
            settingsBtn.innerText = "✓ Gespeichert";
            setTimeout(() => (settingsBtn.innerText = prev), 1800);
          }
          return true;
        } else {
          // In manage_pages.php: Tabellenansicht neu laden
          if (window.FilmrauschGuard) window.FilmrauschGuard.allowNextUnload();
          location.reload();
          return false;
        }
      } else {
        alert(json.message || "Fehler beim Speichern.");
        return false;
      }
    } catch (e) {
      alert("Kritischer Fehler beim Speichern der Einstellungen.");
      return false;
    } finally {
      saveBtn.innerText = oldBtnText;
      saveBtn.disabled = false;
    }
  };

  window.addEventListener("DOMContentLoaded", () => {
    if (window.FilmrauschGuard && modal) {
      window.FilmrauschGuard.register("unifiedPageModal", {
        isDirty: () => isPageModalDirty(),
        onSave: () => window.saveUnifiedPageSettings(),
      });
    }
  });

  window.togglePageQuickAction = async function (pageId, field, badgeEl) {
    if (!badgeEl || badgeEl.dataset.busy === "1") return;
    badgeEl.dataset.busy = "1";
    badgeEl.style.opacity = "0.55";

    const formData = new FormData();
    formData.append("action", "toggle_page_setting");
    formData.append("id", pageId);
    formData.append("field", field);

    try {
      const res = await fetch("manage_pages.php", {
        method: "POST",
        body: formData,
      });
      const json = await res.json();
      if (!json.success) {
        alert(json.message || "Fehler beim Aktualisieren.");
        return;
      }

      const isActive = Number(json.value) === 1;
      if (field === "is_visible") {
        const stateKey = json.state || (isActive ? "online" : "draft");
        badgeEl.classList.toggle("admin-badge-online", stateKey === "online");
        badgeEl.classList.toggle("admin-badge-gold", stateKey === "maintenance");
        badgeEl.classList.toggle("admin-badge-draft", stateKey === "draft");
        badgeEl.innerText =
          stateKey === "maintenance"
            ? "Wartung"
            : stateKey === "online"
              ? "Online"
              : "Entwurf";

        const liveBtn = document.querySelector(`[data-live-btn="${pageId}"]`);
        if (liveBtn) {
          liveBtn.style.display = isActive ? "" : "none";
        }
      } else if (field === "use_frames") {
        badgeEl.classList.toggle("admin-badge-gold", isActive);
        badgeEl.classList.toggle("admin-badge-draft", !isActive);
        badgeEl.innerText = isActive ? "Frame-Scroll" : "Standard";
      }
    } catch (e) {
      alert("Verbindungsfehler beim Aktualisieren.");
    } finally {
      badgeEl.dataset.busy = "0";
      badgeEl.style.opacity = "";
    }
  };

  window.duplicatePage = async function (id) {
    const fd = new FormData();
    fd.append("action", "duplicate_page");
    fd.append("id", String(id));
    try {
      const res = await fetch("manage_pages.php", { method: "POST", body: fd });
      const json = await res.json();
      if (json && json.success) {
        window.location.reload();
      } else if (window.FilmrauschGuard?.showNotice) {
        window.FilmrauschGuard.showNotice({
          title: "Fehler",
          message: json?.message || "Seite konnte nicht dupliziert werden.",
          buttonLabel: "OK",
        });
      }
    } catch (e) {
      console.error(e);
    }
  };

  window.deletePage = function (id) {
    const doDelete = async () => {
      const formData = new FormData();
      formData.append("action", "delete_page");
      formData.append("id", id);

      try {
        const res = await fetch("manage_pages.php", {
          method: "POST",
          body: formData,
        });
        const json = await res.json();
        if (json.success) {
          if (window.FilmrauschGuard) window.FilmrauschGuard.allowNextUnload();
          location.reload();
        }
      } catch (e) {
        alert("Fehler beim Löschen.");
      }
    };

    if (window.FilmrauschGuard) {
      window.FilmrauschGuard.confirmAction({
        title: "Seite löschen",
        message:
          "Möchtest du diese Seite wirklich löschen? Alle Inhaltsblöcke dieser Seite werden unwiderruflich entfernt.",
        confirmLabel: "Endgültig löschen",
        onConfirm: doDelete,
      });
    } else {
      doDelete();
    }
  };
})();
