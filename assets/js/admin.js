let initialFormState = ""; // Speichert den Urzustand des Formulars

// Generiert einen String aus allen aktuellen Formulardaten
function getFormState() {
  const form = document.getElementById("projectForm");
  const formData = new FormData(form);
  return new URLSearchParams(formData).toString();
}

// === NEUE MEDIA, POSTER, COVER & GALERIE LOGIK ===

// Lädt alle Bild-Daten in den Speicher, damit wir IDs zu Bildern machen können
async function fetchMediaDataSilently() {
  if (allMediaData.length > 0) return;
  try {
    const res = await fetch("api_media.php?action=get_media");
    const json = await res.json();
    if (json.success && Array.isArray(json.data)) {
      allMediaData = json.data.map((m) => ({ ...m, id: Number(m.id) }));
    }
  } catch (e) {}
}

function handleCategorySelectChange(value) {
  const customInput = document.getElementById("formCategoryCustom");
  if (!customInput) return;

  if (value === "__custom__") {
    customInput.style.display = "block";
    customInput.required = true;
    customInput.focus();
  } else {
    customInput.style.display = "none";
    customInput.required = false;
    customInput.value = "";
  }
}

function applyCategoryToForm(categoryValue) {
  const selectEl = document.getElementById("formCategorySelect");
  const customInput = document.getElementById("formCategoryCustom");
  if (!selectEl || !customInput) return;

  customInput.style.display = "none";
  customInput.required = false;
  customInput.value = "";

  if (!categoryValue) {
    selectEl.value = "";
    return;
  }

  const matchingOpt = Array.from(selectEl.options).find(
    (opt) => opt.value === categoryValue && opt.value !== "__custom__",
  );

  if (matchingOpt) {
    selectEl.value = categoryValue;
  } else {
    // Falls die Kategorie noch nicht im Dropdown war, als Custom-Eingabe vorbefüllen
    selectEl.value = "__custom__";
    customInput.style.display = "block";
    customInput.required = true;
    customInput.value = categoryValue;
  }
}

function selectProjectSingleMedia(slot) {
  const inputId =
    slot === "poster" ? "formPosterImageId" : "formCoverImageId";
  const currentVal = document.getElementById(inputId)?.value || "";
  const preselected = currentVal ? [parseInt(currentVal, 10)] : [];

  openMediaManager({
    mode: "single",
    selected: preselected,
    onSelect: (selectedId) => {
      setProjectSingleMedia(slot, selectedId);
    },
  });
}

function setProjectSingleMedia(slot, mediaId) {
  const inputId =
    slot === "poster" ? "formPosterImageId" : "formCoverImageId";
  const inputEl = document.getElementById(inputId);
  if (inputEl) {
    inputEl.value = mediaId ? String(mediaId) : "";
  }
  renderProjectSingleMedia(slot);
}

function clearProjectSingleMedia(slot) {
  setProjectSingleMedia(slot, "");
}

function renderProjectSingleMedia(slot) {
  const isPoster = slot === "poster";
  const inputId = isPoster ? "formPosterImageId" : "formCoverImageId";
  const boxId = isPoster ? "posterPreviewBox" : "coverPreviewBox";
  const clearBtnId = isPoster ? "clearPosterBtn" : "clearCoverBtn";

  const mediaId = document.getElementById(inputId)?.value || "";
  const boxEl = document.getElementById(boxId);
  const clearBtn = document.getElementById(clearBtnId);
  if (!boxEl) return;

  const media = mediaId ? allMediaData.find((m) => m.id == mediaId) : null;

  if (media) {
    boxEl.innerHTML = `<img src="../uploads/media/${media.filename}" alt="${media.alt_text || ""}" loading="lazy">`;
    if (clearBtn) clearBtn.style.display = "inline-block";
  } else {
    boxEl.innerHTML = `<span>${isPoster ? "Kein Poster" : "Kein Cover"}</span>`;
    if (clearBtn) clearBtn.style.display = "none";
  }
}

function setGalleryImages(mediaIdsArray) {
  const cleanIds = Array.isArray(mediaIdsArray)
    ? mediaIdsArray.map((id) => parseInt(id, 10)).filter((id) => !Number.isNaN(id) && id > 0)
    : [];
  document.getElementById("formGalleryJson").value = JSON.stringify(cleanIds);
  renderProjectGallery();
}

function removeProjectImage(id) {
  let galleryIds = [];
  try {
    galleryIds = JSON.parse(document.getElementById("formGalleryJson").value) || [];
  } catch (e) {}

  galleryIds = galleryIds.filter((imgId) => imgId != id);
  document.getElementById("formGalleryJson").value = JSON.stringify(galleryIds);
  renderProjectGallery();
}

// Zeichnet die visuelle Szenen-Galerie im Modal
function renderProjectGallery() {
  const grid = document.getElementById("projectGalleryGrid");
  const galleryInput = document.getElementById("formGalleryJson").value;
  if (!grid) return;

  grid.innerHTML = "";
  let galleryIds = [];
  try {
    galleryIds = JSON.parse(galleryInput) || [];
  } catch (e) {}

  if (galleryIds.length === 0) {
    grid.innerHTML =
      '<p class="td-muted text-sm" style="grid-column: 1 / -1; margin: 0;">Noch keine Szenenbilder ausgewählt.</p>';
    return;
  }

  galleryIds.forEach((id) => {
    const media = allMediaData.find((m) => m.id == id);
    if (!media) return;

    const div = document.createElement("div");
    div.className = "admin-gallery-item";
    div.innerHTML = `
      <img src="../uploads/media/${media.filename}" alt="${media.alt_text || ""}" loading="lazy">
      <div class="admin-gallery-actions" style="justify-content: flex-end;">
        <button type="button" class="btn-remove-gallery-img" onclick="removeProjectImage(${id})" title="Aus Galerie entfernen">✕</button>
      </div>
    `;
    grid.appendChild(div);
  });
}

// === MODAL ÖFFNEN (UPDATE) ===
async function openModal(id) {
  // 1. Zuerst die Mediathek im Hintergrund laden, damit Poster, Cover & Galerie gerendert werden können
  await fetchMediaDataSilently();

  const modal = document.getElementById("projectModal");
  const form = document.getElementById("projectForm");
  const titleEl = document.getElementById("modalTitle");
  const creditContainer = document.getElementById("creditContainer");

  // Formular-Reset
  form.reset();
  creditContainer.innerHTML = "";

  document.getElementById("formPosterImageId").value = "";
  document.getElementById("formCoverImageId").value = "";
  document.getElementById("formGalleryJson").value = "[]";
  applyCategoryToForm("");
  renderProjectSingleMedia("poster");
  renderProjectSingleMedia("cover");
  renderProjectGallery();

  if (id === "new") {
    document.getElementById("formVisible").checked = false;
    document.getElementById("formFeatured").checked = false;
    document.getElementById("formSlug").value = "";
    document.getElementById("formReleaseYear").value = "";
    document.getElementById("formDuration").value = "";
    titleEl.innerText = "Neues Projekt";
    document.getElementById("projectId").value = "";
    addCredit();

    initialFormState = getFormState();
    modal.classList.add("active");
  } else {
    titleEl.innerText = "Projekt lädt...";
    modal.classList.add("active");

    try {
      const response = await fetch(`manage_projects.php?action=get_project&id=${id}`);
      const result = await response.json();

      if (result.success) {
        const data = result.data;
        titleEl.innerText = "Projekt bearbeiten";
        document.getElementById("projectId").value = data.id;
        document.getElementById("formTitle").value = data.title || "";
        document.getElementById("formSlug").value = data.slug || "";
        document.getElementById("formReleaseYear").value = data.release_year || "";
        document.getElementById("formDuration").value = data.duration || "";
        applyCategoryToForm(data.category || "");
        document.getElementById("formDesc").value = data.description || "";
        document.getElementById("formVideo").value = data.video_url || "";
        document.getElementById("formVisible").checked = data.is_visible == 1;
        document.getElementById("formFeatured").checked = data.is_featured == 1;

        // Poster, Cover & Szenen-Galerie setzen und rendern
        document.getElementById("formPosterImageId").value = data.poster_image_id || "";
        document.getElementById("formCoverImageId").value = data.cover_image_id || "";
        document.getElementById("formGalleryJson").value =
          data.gallery_json && data.gallery_json !== "" ? data.gallery_json : "[]";

        renderProjectSingleMedia("poster");
        renderProjectSingleMedia("cover");
        renderProjectGallery();

        // Credits auflösen
        let credits = [];
        try {
          credits = JSON.parse(data.credits) || [];
        } catch (e) {}
        if (credits.length === 0) {
          addCredit();
        } else {
          credits.forEach((c) => addCreditWithValue(c.role, c.name));
        }

        initialFormState = getFormState();
      } else {
        alert(result.message);
        closeModal();
      }
    } catch (error) {
      console.error("Ladefehler:", error);
      alert("Ladefehler: Bitte schaue in die Konsole.");
    }
  }
}

function closeModal(force = false) {
  const modal = document.getElementById("projectModal");
  if (!modal) return;
  if (!force && modal.classList.contains("active") && typeof getFormState === "function") {
    const isDirty = initialFormState !== "" && getFormState() !== initialFormState;
    if (isDirty && window.FilmrauschGuard) {
      window.FilmrauschGuard.confirmLeave({
        message: "Du hast ungespeicherte Änderungen an diesem Projekt. Möchtest du sie speichern oder verwerfen?",
        onDiscard: () => closeModal(true),
        onSave: async () => {
          await saveProject();
          return false; // saveProject lädt bei Erfolg selbst neu
        },
      });
      return;
    }
  }
  initialFormState = "";
  modal.classList.remove("active");
}

// === UX: EINZELFELD-AKTIVIERUNG ===
const projectForm = document.getElementById("projectForm");
if (projectForm) {
  projectForm.addEventListener("click", function (e) {
    if (
      e.target.classList.contains("admin-input") &&
      e.target.hasAttribute("readonly")
    ) {
      e.target.removeAttribute("readonly");
    }
  });
}

// === CREDITS LOGIK ===
function addCredit() {
  addCreditWithValue("", "");
}

function addCreditWithValue(role, name) {
  const container = document.getElementById("creditContainer");
  const row = document.createElement("div");
  row.className = "credit-row";

  row.innerHTML = `
        <input type="text" name="credit_role[]" placeholder="Rolle (z.B. Regie)" class="admin-input" value="${role}" required readonly>
        <input type="text" name="credit_name[]" placeholder="Name" class="admin-input" value="${name}" required readonly>
        <button type="button" class="btn-remove-credit" onclick="removeCredit(this)">✕</button>
    `;
  container.appendChild(row);

  // Nach dem Hinzufügen einer Zeile prüfen, ob sich der Status geändert hat
  if (document.getElementById("projectModal").classList.contains("active")) {
    document.getElementById("projectForm").dispatchEvent(new Event("input"));
  }
}

function removeCredit(buttonElement) {
  buttonElement.closest(".credit-row").remove();
  // Nach dem Löschen einer Zeile den Status aktualisieren
  document.getElementById("projectForm").dispatchEvent(new Event("input"));
}

// === AJAX SPEICHER-LOGIK ===
async function saveProject() {
  const form = document.getElementById("projectForm");
  if (!form.reportValidity()) return;

  const currentState = getFormState();
  if (currentState === initialFormState) {
    location.reload();
    return;
  }

  const formData = new FormData(form);
  formData.append("action", "save_project");

  if (document.getElementById("projectId").value !== "") {
    formData.append("update_id", document.getElementById("projectId").value);
  }

  const saveBtn = document.getElementById("saveBtn");
  saveBtn.innerText = "Speichert...";

  try {
    const response = await fetch("manage_projects.php", {
      method: "POST",
      body: formData,
    });
    const result = await response.json();

    if (result.success) {
      initialFormState = "";
      if (window.FilmrauschGuard) window.FilmrauschGuard.allowNextUnload();
      location.reload();
    } else {
      alert("Fehler: " + result.message);
      saveBtn.innerText = "Speichern";
    }
  } catch (error) {
    console.error("Error:", error);
    alert("Kritischer Fehler beim Speichern.");
    saveBtn.innerText = "Speichern";
  }
}

// === LÖSCHEN LOGIK (mit eigenem Bestätigungs-Modal) ===
function deleteProject(id) {
  window.FilmrauschGuard.confirmAction({
    title: "Projekt löschen",
    message:
      "Möchtest du dieses Projekt wirklich unwiderruflich aus dem Portfolio entfernen? (Deine Bilder in der Medienbibliothek bleiben erhalten.)",
    confirmLabel: "Endgültig löschen",
    onConfirm: async () => {
      const formData = new FormData();
      formData.append("action", "delete_project");
      formData.append("id", id);

      try {
        const response = await fetch("manage_projects.php", {
          method: "POST",
          body: formData,
        });
        const result = await response.json();

        if (result.success) {
          location.reload();
        } else {
          alert("Fehler beim Löschen: " + result.message);
        }
      } catch (error) {
        console.error("Lösch-Fehler:", error);
        alert("Kritischer Fehler beim Löschen des Projekts.");
      }
    },
  });
}

const formTitle = document.getElementById("formTitle");
const formSlug = document.getElementById("formSlug");

// === AUTO-SLUG GENERATOR (Nur für neue Projekte) ===
if (formTitle && formSlug) {
  formTitle.addEventListener("input", function () {
    if (document.getElementById("projectId").value === "") {
      let slug = this.value
        .toLowerCase()
        .replace(/[äÄ]/g, "ae")
        .replace(/[öÖ]/g, "oe")
        .replace(/[üÜ]/g, "ue")
        .replace(/[ß]/g, "ss")
        .replace(/[^a-z0-9\s-]/g, "") // Sonderzeichen entfernen
        .replace(/\s+/g, "-") // Leerzeichen durch Bindestriche
        .replace(/-+/g, "-"); // Doppelte Bindestriche verhindern
      formSlug.value = slug;
    }
  });
}

// === MEDIA MANAGER LOGIK ===
let currentMediaConfig = { mode: "single", onSelect: null };
let selectedMediaIds = [];
let allMediaData = [];
let isMediaEditMode = false;
let initialMediaMetaState = "";

function getMediaMetaState() {
  return JSON.stringify({
    alt: document.getElementById("mediaAltText")?.value ?? "",
    tags: document.getElementById("mediaTags")?.value ?? "",
    comment: document.getElementById("mediaComment")?.value ?? "",
  });
}

function isMediaMetaDirty() {
  const modal = document.getElementById("mediaManagerModal");
  return (
    Boolean(modal && modal.classList.contains("active")) &&
    isMediaEditMode &&
    selectedMediaIds.length > 0 &&
    initialMediaMetaState !== "" &&
    getMediaMetaState() !== initialMediaMetaState
  );
}

function openMediaManager(config) {
  currentMediaConfig = {
    mode: config.mode || "single",
    onSelect: config.onSelect || null,
  };
  selectedMediaIds = config.selected || [];
  isMediaEditMode = false;
  document.getElementById("mediaModalBody").classList.remove("is-editing");

  const toggleEditBtn = document.getElementById("mediaToggleEditBtn");
  const selectBtn = document.getElementById("mediaSelectBtn");
  if (toggleEditBtn) {
    toggleEditBtn.style.display = "inline-flex";
    toggleEditBtn.innerText = "Metadaten bearbeiten";
  }
  if (selectBtn) {
    selectBtn.style.display = "inline-flex";
  }

  document.getElementById("mediaManagerTitle").innerText =
    config.mode === "multiple"
      ? "Medienbibliothek (Mehrfachauswahl)"
      : "Bild auswählen";
  updateMediaUI();
  document.getElementById("mediaManagerModal").classList.add("active");
  loadMedia();
}

function openStandaloneMediaLibrary() {
  currentMediaConfig = { mode: "multiple", onSelect: null };
  selectedMediaIds = [];
  isMediaEditMode = true;

  const bodyEl = document.getElementById("mediaModalBody");
  const toggleEditBtn = document.getElementById("mediaToggleEditBtn");
  const selectBtn = document.getElementById("mediaSelectBtn");
  if (bodyEl) bodyEl.classList.add("is-editing");
  if (toggleEditBtn) toggleEditBtn.style.display = "none";
  if (selectBtn) selectBtn.style.display = "none";

  document.getElementById("mediaManagerTitle").innerText =
    "Medienbibliothek verwalten";
  updateMediaUI();
  document.getElementById("mediaManagerModal").classList.add("active");
  loadMedia();
}

function closeMediaManager(force = false) {
  if (!force && isMediaMetaDirty() && window.FilmrauschGuard) {
    window.FilmrauschGuard.confirmLeave({
      message:
        "Du hast ungespeicherte Änderungen an den Bilddetails in der Medienbibliothek. Möchtest du sie speichern oder verwerfen?",
      saveLabel: "Speichern & schließen",
      onDiscard: () => closeMediaManager(true),
      onSave: () => updateMediaDetails(),
      onAfterSave: () => closeMediaManager(true),
    });
    return;
  }

  initialMediaMetaState = "";
  document.getElementById("mediaManagerModal").classList.remove("active");
  selectedMediaIds = [];
  isMediaEditMode = false;
  document.getElementById("mediaModalBody").classList.remove("is-editing");
  const toggleEditBtn = document.getElementById("mediaToggleEditBtn");
  const selectBtn = document.getElementById("mediaSelectBtn");
  if (toggleEditBtn) {
    toggleEditBtn.innerText = "Metadaten bearbeiten";
    toggleEditBtn.style.display = "inline-flex";
  }
  if (selectBtn) {
    selectBtn.style.display = "inline-flex";
  }
  document.getElementById("mediaSearchInput").value = "";
  document.getElementById("mediaSortSelect").value = "newest";
  document.getElementById("mediaSelectionTools").style.display = "none";
  updateMediaUI();
}

function toggleMediaEditMode(force = false) {
  if (!force && isMediaEditMode && isMediaMetaDirty() && window.FilmrauschGuard) {
    window.FilmrauschGuard.confirmLeave({
      message:
        "Du hast ungespeicherte Änderungen an den Bilddetails. Möchtest du sie vor dem Beenden des Bearbeitungsmodus speichern?",
      saveLabel: "Speichern & fortfahren",
      onDiscard: () => toggleMediaEditMode(true),
      onSave: () => updateMediaDetails(),
      onAfterSave: () => toggleMediaEditMode(true),
    });
    return;
  }

  initialMediaMetaState = "";
  isMediaEditMode = !isMediaEditMode;
  const body = document.getElementById("mediaModalBody");
  const btn = document.getElementById("mediaToggleEditBtn");

  if (isMediaEditMode) {
    body.classList.add("is-editing");
    btn.innerText = "Bearbeiten beenden";
    // Im Edit-Modus schalten wir immer auf Multi-Select um, damit man mehrere Bilder updaten kann
  } else {
    body.classList.remove("is-editing");
    btn.innerText = "Metadaten bearbeiten";
    // Zurücksetzen der Auswahl, falls wir in einem Single-Mode waren
    if (currentMediaConfig.mode === "single" && selectedMediaIds.length > 1) {
      selectedMediaIds = [selectedMediaIds[0]];
    }
  }
  updateMediaUI();
}

async function loadMedia() {
  const grid = document.getElementById("mediaGalleryGrid");
  grid.innerHTML = '<p style="color:white;">Lade Bilder...</p>';
  try {
    const res = await fetch("api_media.php?action=get_media");
    const json = await res.json();

    if (json.success && Array.isArray(json.data)) {
      // 1. Daten mit numerischer ID in der globalen Variable speichern
      allMediaData = json.data.map((m) => ({ ...m, id: Number(m.id) }));

      // 2. Den Renderer aufrufen (dieser baut das HTML und ruft am Ende updateMediaUI() auf)
      renderMedia();
    }
  } catch (e) {
    grid.innerHTML = '<p style="color:red;">Fehler beim Laden.</p>';
  }
}

async function uploadMediaFiles(input) {
  if (!input.files || input.files.length === 0) return;
  const files = Array.from(input.files);
  const uploadBtn = document.getElementById("mediaUploadBtn");

  uploadBtn.classList.add("is-uploading");
  let uploadedCount = 0;

  for (let file of files) {
    uploadedCount++;
    uploadBtn.innerText = `Lädt hoch... (${uploadedCount} von ${files.length})`;

    const formData = new FormData();
    formData.append("action", "upload");
    formData.append("file", file);

    try {
      await fetch("api_media.php", { method: "POST", body: formData });
    } catch (e) {
      console.error("Upload-Fehler bei", file.name);
    }
  }

  uploadBtn.classList.remove("is-uploading");
  uploadBtn.innerText = "+ Bilder hochladen (auch mehrere gleichzeitig)";
  input.value = "";
  loadMedia();
}

function toggleMediaSelection(id, force = false) {
  if (!force && isMediaMetaDirty() && window.FilmrauschGuard) {
    window.FilmrauschGuard.confirmLeave({
      message:
        "Du hast ungespeicherte Änderungen an den Bilddetails. Wenn du jetzt die Auswahl änderst, gehen diese verloren.",
      saveLabel: "Speichern & wechseln",
      onDiscard: () => toggleMediaSelection(id, true),
      onSave: () => updateMediaDetails(),
      onAfterSave: () => toggleMediaSelection(id, true),
    });
    return;
  }

  // Wenn wir nicht bearbeiten und im Single-Mode sind, wird getauscht. Sonst addiert.
  if (!isMediaEditMode && currentMediaConfig.mode === "single") {
    if (selectedMediaIds.includes(id)) {
      selectedMediaIds = [];
    } else {
      selectedMediaIds = [id];
    }
  } else {
    const index = selectedMediaIds.indexOf(id);
    if (index === -1) {
      selectedMediaIds.push(id);
    } else {
      selectedMediaIds.splice(index, 1);
    }
  }
  updateMediaUI();
}

function updateMediaUI() {
  // Toolbar ein/ausblenden: Sichtbar im Edit-Modus ODER wenn Bilder für eine Galerie ausgewählt werden (Multi-Mode)
  const selectionTools = document.getElementById("mediaSelectionTools");
  if (selectionTools) {
    if (isMediaEditMode || currentMediaConfig.mode === "multiple") {
      selectionTools.style.display = "flex";
    } else {
      selectionTools.style.display = "none";
    }
  }
  // 1. Grid-Markierungen aktualisieren
  document
    .querySelectorAll(".media-item")
    .forEach((el) => el.classList.remove("selected"));
  selectedMediaIds.forEach((id) => {
    const el = document.getElementById(`media-item-${id}`);
    if (el) el.classList.add("selected");
  });

  // 2. Action Bar unten aktualisieren
  const insertBtn = document.getElementById("mediaSelectBtn");
  if (selectedMediaIds.length === 0) {
    insertBtn.innerText = "Bild(er) einfügen";
    insertBtn.disabled = true;
    insertBtn.style.opacity = "0.5";
  } else {
    insertBtn.innerText =
      selectedMediaIds.length > 1
        ? `${selectedMediaIds.length} Bilder einfügen`
        : "Bild einfügen";
    insertBtn.disabled = false;
    insertBtn.style.opacity = "1";
  }

  // 3. Sidebar (Nur im Edit-Modus relevant)
  if (!isMediaEditMode || selectedMediaIds.length === 0) {
    initialMediaMetaState = "";
    return;
  }

  const isMulti = selectedMediaIds.length > 1;
  document.getElementById("mediaSidebarTitle").innerText = isMulti
    ? `${selectedMediaIds.length} Bilder bearbeiten`
    : "Bilddetails";

  // Smart Metadata Merging (inkl. Tags!)
  let sharedAlt = null;
  let sharedTags = null;
  let sharedComment = null;
  let first = true;

  selectedMediaIds.forEach((id) => {
    const item = allMediaData.find((m) => m.id == id);
    if (item) {
      if (first) {
        sharedAlt = item.alt_text || "";
        sharedTags = item.tags || "";
        sharedComment = item.comment || "";
        first = false;
      } else {
        if (sharedAlt !== (item.alt_text || "")) sharedAlt = "...";
        if (sharedTags !== (item.tags || "")) sharedTags = "...";
        if (sharedComment !== (item.comment || "")) sharedComment = "...";
      }
    }
  });

  document.getElementById("mediaAltText").value = sharedAlt ?? "";
  const mediaTagsInput = document.getElementById("mediaTags");
  if (mediaTagsInput) mediaTagsInput.value = sharedTags ?? "";
  document.getElementById("mediaComment").value = sharedComment ?? "";
  initialMediaMetaState = getMediaMetaState();

  if (isMulti) {
    document.getElementById("mediaSidebarPreview").style.display = "none";
    document.getElementById("mediaSidebarMultiIcon").style.display = "flex";
  } else {
    const media = allMediaData.find((m) => m.id == selectedMediaIds[0]);
    if (media) {
      document.getElementById("mediaSidebarPreview").style.display = "block";
      document.getElementById("mediaSidebarPreview").src =
        `../uploads/media/${media.filename}`;
    }
    document.getElementById("mediaSidebarMultiIcon").style.display = "none";
  }
}

async function updateMediaDetails() {
  if (selectedMediaIds.length === 0) return;
  const btn = document.getElementById("mediaSaveBtn");
  btn.innerText = "Speichert…";

  const altText = document.getElementById("mediaAltText").value;
  const mediaTagsInput = document.getElementById("mediaTags");
  const tagsText = mediaTagsInput ? mediaTagsInput.value : "...";
  const comment = document.getElementById("mediaComment").value;

  const requests = selectedMediaIds.map((id) => {
    const formData = new FormData();
    formData.append("action", "update_media");
    formData.append("id", id);
    // Wenn das Feld auf "..." steht, wurde es nicht verändert, also nicht überschreiben
    if (altText !== "...") formData.append("alt_text", altText);
    if (tagsText !== "...") formData.append("tags", tagsText);
    if (comment !== "...") formData.append("comment", comment);
    return fetch("api_media.php", { method: "POST", body: formData });
  });

  try {
    await Promise.all(requests);
    // Lokale Daten updaten
    selectedMediaIds.forEach((id) => {
      const m = allMediaData.find((x) => x.id == id);
      if (m) {
        if (altText !== "...") m.alt_text = altText;
        if (tagsText !== "...") m.tags = tagsText;
        if (comment !== "...") m.comment = comment;
      }
    });
    initialMediaMetaState = getMediaMetaState();
    btn.innerText = "✓ Gespeichert!";
    setTimeout(() => (btn.innerText = "Details speichern"), 2000);

    // Grid neu laden, damit die Hover-Infos aktualisiert werden
    loadMedia();
    return true;
  } catch (e) {
    alert("Fehler beim Speichern.");
    btn.innerText = "Details speichern";
    return false;
  }
}

function deleteSingleMedia(id, event) {
  event.stopPropagation(); // Verhindert, dass das Bild markiert wird, wenn man das X klickt
  window.FilmrauschGuard.confirmAction({
    title: "Bild löschen",
    message:
      "Möchtest du dieses Bild wirklich dauerhaft löschen? Es wird von allen Seiten und Projekten entfernt.",
    confirmLabel: "Endgültig löschen",
    onConfirm: async () => {
      const formData = new FormData();
      formData.append("action", "delete_media");
      formData.append("id", id);

      try {
        const res = await fetch("api_media.php", {
          method: "POST",
          body: formData,
        });
        const json = await res.json();
        if (json.success) {
          selectedMediaIds = selectedMediaIds.filter((selId) => selId !== id);
          loadMedia();
        } else {
          alert(json.message);
        }
      } catch (e) {
        alert("Fehler beim Löschen.");
      }
    },
  });
}

function confirmMediaSelection() {
  if (selectedMediaIds.length > 0 && currentMediaConfig.onSelect) {
    const payload =
      currentMediaConfig.mode === "single"
        ? selectedMediaIds[0]
        : selectedMediaIds;
    currentMediaConfig.onSelect(payload);
    closeMediaManager();
  }
}

let currentViewMode = "grid";

function toggleMediaViewMode() {
  currentViewMode = currentViewMode === "grid" ? "list" : "grid";
  document.getElementById("mediaSelectionTools").style.display = isMediaEditMode
    ? "flex"
    : "none";
  renderMedia();
}

function renderMedia() {
  const grid = document.getElementById("mediaGalleryGrid");
  const searchQuery = document
    .getElementById("mediaSearchInput")
    .value.toLowerCase();
  const sortValue = document.getElementById("mediaSortSelect").value;

  // 1. Filtern (Suche nach Dateiname, Alt-Text, Tags oder Kommentar)
  let filteredData = allMediaData.filter((m) => {
    const str =
      `${m.filename} ${m.alt_text || ""} ${m.tags || ""} ${m.comment || ""}`.toLowerCase();
    return str.includes(searchQuery);
  });

  // 2. Sortieren
  filteredData.sort((a, b) => {
    if (sortValue === "name_asc") return a.filename.localeCompare(b.filename);
    if (sortValue === "name_desc") return b.filename.localeCompare(a.filename);
    if (sortValue === "oldest")
      return new Date(a.created_at) - new Date(b.created_at);
    // Default: newest
    return new Date(b.created_at) - new Date(a.created_at);
  });

  // 3. Ansicht umschalten
  if (currentViewMode === "list") {
    grid.classList.add("list-view");
  } else {
    grid.classList.remove("list-view");
  }

  // 4. HTML bauen
  grid.innerHTML = "";
  if (filteredData.length === 0) {
    grid.innerHTML = '<p class="empty-state-text">Keine Bilder gefunden.</p>';
    return;
  }

  filteredData.forEach((media) => {
    const div = document.createElement("div");
    div.className = "media-item";
    if (selectedMediaIds.includes(media.id)) div.classList.add("selected");
    div.id = `media-item-${media.id}`;

    div.onclick = () => {
      toggleMediaSelection(media.id);
    };
    /*
        let clickTimer = null;

        // Die smarte Klick-Erkennung über event.detail
        div.onclick = (event) => {
            clearTimeout(clickTimer);
            
            if (event.detail === 1) {
                // Erster Klick: Wir warten kurz (250ms), ob ein zweiter folgt.
                // 250ms ist der Sweet-Spot, damit es sich nicht träge anfühlt.
                clickTimer = setTimeout(() => {
                    toggleMediaSelection(media.id);
                }, 300);
            } else if (event.detail === 2) {
                // Zweiter Klick: Der Browser erkennt das automatisch als echten Doppelklick!
                if (currentViewMode !== 'list') {
                    openMediaLightbox(media.filename, event);
                }
            }
        };
/**/

    const deleteBtn = `<button class="media-delete-btn" onclick="deleteSingleMedia(${media.id}, event)">✕</button>`;

    if (currentViewMode === "list") {
      div.onclick = () => toggleMediaSelection(media.id);
      // === LAYOUT FÜR LISTENANSICHT (Detailliert) ===
      const dateStr = new Date(media.created_at).toLocaleDateString("de-DE", {
        day: "2-digit",
        month: "2-digit",
        year: "numeric",
        hour: "2-digit",
        minute: "2-digit",
      });
      const altText = media.alt_text
        ? media.alt_text
        : '<span class="empty">-</span>';
      const commentText = media.comment
        ? media.comment
        : '<span class="empty">-</span>';
      const tagsText = media.tags ? media.tags : '<span class="empty">-</span>';

      const listDetails = `
                <div class="media-list-details">
                    <div class="list-col"><strong>${media.filename}</strong><small>${dateStr}</small></div>
                    <div class="list-col"><em>Notiz:</em> ${commentText}</div>
                    <div class="list-col"><em>Alt-Text:</em> ${altText}</div>
                    <div class="list-col"><em>Tags:</em> ${tagsText}</div>
                </div>
            `;

      div.innerHTML = `<img src="../uploads/media/${media.filename}" alt="${media.alt_text}" loading="lazy" onclick="openMediaLightbox('${media.filename}', event)">${listDetails}${deleteBtn}`;
    } else {
      // === LAYOUT FÜR GRIDANSICHT (Kompakt) ===
      const tagsHtml = media.tags
        ? `<span style="opacity: 0.5; font-size: 0.8em; margin-left:10px;">[${media.tags}]</span>`
        : "";
      const hoverInfo = `<div class="media-hover-info"><strong>${media.comment || "Keine Notiz"}</strong> <span>${media.filename} ${tagsHtml}</span></div>`;

      div.ondblclick = (event) => openMediaLightbox(media.filename, event);

      div.innerHTML = `<img src="../uploads/media/${media.filename}" alt="${media.alt_text}" loading="lazy" ondblclick="openMediaLightbox('${media.filename}', event)">${hoverInfo}${deleteBtn}`;
    }

    grid.appendChild(div);
  });
  updateMediaUI();
}

function selectAllMedia() {
  // Wählt alle aktuell SICHTBAREN (gefilterten) Bilder aus
  const items = document.querySelectorAll(".media-gallery .media-item");
  selectedMediaIds = Array.from(items).map((el) =>
    parseInt(el.id.replace("media-item-", "")),
  );
  updateMediaUI();
}

function deselectAllMedia() {
  selectedMediaIds = [];
  updateMediaUI();
}

function invertMediaSelection() {
  const items = document.querySelectorAll(".media-gallery .media-item");
  const visibleIds = Array.from(items).map((el) =>
    parseInt(el.id.replace("media-item-", "")),
  );

  const hiddenSelectedIds = selectedMediaIds.filter(
    (id) => !visibleIds.includes(id),
  );

  const newlySelectedVisibleIds = visibleIds.filter(
    (id) => !selectedMediaIds.includes(id),
  );

  selectedMediaIds = [...hiddenSelectedIds, ...newlySelectedVisibleIds];
  updateMediaUI();
}

function openMediaLightbox(filename, event) {
  event.stopPropagation();
  document.getElementById("mediaLightboxImage").src =
    `../uploads/media/${filename}`;
  document.getElementById("mediaLightboxModal").style.display = "flex";
}

// === QUICK-TOGGLE FÜR STATUS & FEATURED ===
async function toggleProjectStatus(id, field, element) {
    const formData = new FormData();
    formData.append('action', 'toggle_status');
    formData.append('id', id);
    formData.append('field', field);

    // Optional: Visuelles Feedback während des Ladens (z.B. Transparenz verringern)
    element.style.opacity = '0.5';

    try {
        const response = await fetch('manage_projects.php', { method: 'POST', body: formData });
        const result = await response.json();

        if (result.success) {
            if (field === 'is_visible') {
                // Online / Entwurf Badge umschalten
                if (element.classList.contains('admin-badge-online')) {
                    element.classList.replace('admin-badge-online', 'admin-badge-draft');
                    element.innerText = 'Entwurf';
                } else {
                    element.classList.replace('admin-badge-draft', 'admin-badge-online');
                    element.innerText = 'Online';
                }
            } else if (field === 'is_featured') {
                // Stern umschalten
                element.classList.toggle('active');
            }
        } else {
            alert('Fehler beim Ändern des Status: ' + result.message);
        }
    } catch (error) {
        console.error("Status Toggle Error:", error);
        alert('Kritischer Fehler beim Umschalten.');
    } finally {
        element.style.opacity = '1';
    }
}

// =========================================================================
// GLOBALER SCHUTZ VOR DATENVERLUST BEI UNGESPEICHERTEN ÄNDERUNGEN
// =========================================================================
(function () {
  const dirtySources = new Map();
  let pendingAction = null;
  let bypassBeforeUnload = false;

  function isAnySourceDirty() {
    for (const src of dirtySources.values()) {
      try {
        if (typeof src.isDirty === "function" && src.isDirty()) {
          return true;
        }
      } catch (e) {}
    }
    return false;
  }

  function findFirstDirtySaveHandler() {
    for (const src of dirtySources.values()) {
      try {
        if (typeof src.isDirty === "function" && src.isDirty() && typeof src.onSave === "function") {
          return src.onSave;
        }
      } catch (e) {}
    }
    return null;
  }

  function openUnsavedModal(options) {
    const modal = document.getElementById("unsavedChangesModal");
    const titleEl = document.getElementById("unsavedModalTitle");
    const msgEl = document.getElementById("unsavedModalMessage");
    const stayBtn = document.getElementById("unsavedStayBtn");
    const discardBtn = document.getElementById("unsavedDiscardBtn");
    const saveBtn = document.getElementById("unsavedSaveBtn");
    if (!modal) {
      if (confirm(options.message || "Du hast ungespeicherte Änderungen. Trotzdem fortfahren?")) {
        if (typeof options.onDiscard === "function") options.onDiscard();
      }
      return;
    }

    pendingAction = {
      onDiscard: options.onDiscard || null,
      onSave: options.onSave || null,
      onAfterSave:
        "onAfterSave" in options
          ? options.onAfterSave
          : options.onDiscard || null,
    };

    if (titleEl) {
      titleEl.innerText = options.title || "Ungespeicherte Änderungen";
    }
    if (msgEl) {
      msgEl.innerText =
        options.message ||
        "Du hast ungespeicherte Änderungen vorgenommen. Wenn du jetzt fortfährst, gehen diese Änderungen verloren.";
    }
    if (stayBtn) {
      stayBtn.innerText = options.cancelLabel || "Hier bleiben";
    }
    if (discardBtn) {
      discardBtn.innerText = options.discardLabel || "Verwerfen";
    }
    if (saveBtn) {
      saveBtn.style.display = typeof pendingAction.onSave === "function" ? "inline-flex" : "none";
      saveBtn.disabled = false;
      saveBtn.innerText = options.saveLabel || "Speichern & fortfahren";
    }

    modal.classList.add("active");
  }

  function closeUnsavedModal() {
    const modal = document.getElementById("unsavedChangesModal");
    if (modal) modal.classList.remove("active");
    pendingAction = null;
  }

  const unsavedModalEl = document.getElementById("unsavedChangesModal");
  if (unsavedModalEl) {
    unsavedModalEl.addEventListener("click", (e) => {
      if (e.target === unsavedModalEl) closeUnsavedModal();
    });
  }

  window.FilmrauschGuard = {
    register(name, config) {
      if (!name || !config) return;
      dirtySources.set(name, config);
    },
    unregister(name) {
      dirtySources.delete(name);
    },
    isDirty() {
      return isAnySourceDirty();
    },
    allowNextUnload() {
      bypassBeforeUnload = true;
      setTimeout(() => {
        bypassBeforeUnload = false;
      }, 2000);
    },
    confirmLeave(options) {
      openUnsavedModal(options || {});
    },
    confirmAction(options) {
      const opts = options || {};
      openUnsavedModal({
        title: opts.title || "Löschen bestätigen",
        message: opts.message || "Möchtest du diesen Eintrag wirklich löschen?",
        cancelLabel: opts.cancelLabel || "Abbrechen",
        discardLabel: opts.confirmLabel || "Löschen",
        onDiscard: opts.onConfirm || null,
        onSave: null,
      });
    },
    confirmPresetEdit(options) {
      const opts = options || {};
      openUnsavedModal({
        title: opts.title || "Verknüpftes Preset bearbeiten",
        message:
          opts.message ||
          "Dieses Element ist mit einem Preset verknüpft. Änderungen wirken sich beim Speichern auf das Preset und alle verknüpften Seiten aus.",
        cancelLabel: opts.cancelLabel || "Abbrechen",
        discardLabel: opts.detachLabel || "🔓 Entkoppeln",
        saveLabel: opts.editLabel || "★ Preset bearbeiten",
        onDiscard: opts.onDetach || null,
        onSave: async () => {
          if (typeof opts.onEditPreset === "function") {
            opts.onEditPreset();
          }
          return true;
        },
        onAfterSave: null,
      });
    },
    cancel() {
      closeUnsavedModal();
    },
    discard() {
      const action = pendingAction;
      closeUnsavedModal();
      if (action && typeof action.onDiscard === "function") {
        bypassBeforeUnload = true;
        action.onDiscard();
        setTimeout(() => {
          bypassBeforeUnload = false;
        }, 500);
      }
    },
    async saveAndProceed() {
      const action = pendingAction;
      const saveBtn = document.getElementById("unsavedSaveBtn");
      if (!action || typeof action.onSave !== "function") {
        closeUnsavedModal();
        return;
      }

      if (saveBtn) {
        saveBtn.disabled = true;
        saveBtn.innerText = "Speichert…";
      }

      try {
        const ok = await action.onSave();
        if (ok === true) {
          closeUnsavedModal();
          if (typeof action.onAfterSave === "function") {
            bypassBeforeUnload = true;
            action.onAfterSave();
            setTimeout(() => {
              bypassBeforeUnload = false;
            }, 500);
          }
        } else {
          // Falls Speichern abgebrochen/fehlgeschlagen ist oder selbst neu lädt
          closeUnsavedModal();
        }
      } catch (e) {
        console.error("Save-and-proceed error:", e);
        closeUnsavedModal();
      }
    },
  };

  // 1. Projekt-Modal automatisch registrieren (falls auf manage_projects.php vorhanden)
  const projModalEl = document.getElementById("projectModal");
  if (projModalEl) {
    projModalEl.addEventListener("click", (e) => {
      if (e.target === projModalEl) closeModal();
    });
    window.FilmrauschGuard.register("projectModal", {
      isDirty: () =>
        projModalEl.classList.contains("active") &&
        initialFormState !== "" &&
        typeof getFormState === "function" &&
        getFormState() !== initialFormState,
      onSave: async () => {
        await saveProject();
        return false;
      },
    });
  }

  // 2. Globale Texte Formular (manage_content.php) automatisch überwachen
  const contentForm = document.querySelector('form[action="manage_content.php"]');
  if (contentForm) {
    const serializeContentForm = () =>
      new URLSearchParams(new FormData(contentForm)).toString();
    let initialContentState = serializeContentForm();
    let isSubmittingContent = false;

    contentForm.addEventListener("submit", () => {
      isSubmittingContent = true;
      window.FilmrauschGuard.allowNextUnload();
    });

    window.FilmrauschGuard.register("manageContentForm", {
      isDirty: () => !isSubmittingContent && serializeContentForm() !== initialContentState,
      onSave: async () => {
        isSubmittingContent = true;
        window.FilmrauschGuard.allowNextUnload();
        contentForm.submit();
        return false;
      },
    });
  }

  // 2b. Medienbibliothek-Modal (Metadaten-Sidebar) automatisch überwachen
  const mediaModalEl = document.getElementById("mediaManagerModal");
  if (mediaModalEl) {
    mediaModalEl.addEventListener("click", (e) => {
      if (e.target === mediaModalEl) closeMediaManager();
    });
    window.FilmrauschGuard.register("mediaManagerModal", {
      isDirty: () => isMediaMetaDirty(),
      onSave: () => updateMediaDetails(),
    });
  }

  // 3. Alle internen Navigations-Links (<a href="...">) im Backend abfangen
  document.addEventListener(
    "click",
    (e) => {
      const link = e.target.closest("a[href]");
      if (!link) return;

      // Externe / Neuer-Tab / Anker- / JS-Links ignorieren
      if (
        link.target === "_blank" ||
        e.metaKey ||
        e.ctrlKey ||
        e.shiftKey ||
        e.altKey
      ) {
        return;
      }
      const href = (link.getAttribute("href") || "").trim();
      if (!href || href.startsWith("#") || href.startsWith("javascript:")) {
        return;
      }

      if (window.FilmrauschGuard.isDirty()) {
        e.preventDefault();
        e.stopPropagation();
        const saveHandler = findFirstDirtySaveHandler();
        openUnsavedModal({
          message:
            "Du hast ungespeicherte Änderungen. Wenn du diese Seite jetzt verlässt, gehen deine Änderungen verloren.",
          onDiscard: () => {
            window.location.href = link.href;
          },
          onSave: saveHandler,
          onAfterSave: () => {
            window.location.href = link.href;
          },
        });
      }
    },
    true,
  );

  // 4. Browser-Sicherheitsnetz bei Tab-Schließen / Neuladen (F5) / Zurück-Button
  window.addEventListener("beforeunload", (e) => {
    if (bypassBeforeUnload) return;
    if (window.FilmrauschGuard.isDirty()) {
      e.preventDefault();
      e.returnValue = "";
    }
  });
})();