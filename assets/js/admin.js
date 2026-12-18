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

// === MEDIA MANAGER LOGIK (UPGRADED: VIDEO, SVG, PROJEKTBEZUG, VERWENDUNG, DRAG & DROP, PROGRESS) ===
let currentMediaConfig = { mode: "single", onSelect: null, filterType: "all", returnUrl: false };
let selectedMediaIds = [];
let allMediaData = [];
let allMediaProjects = [];
let isMediaEditMode = false;
let initialMediaMetaState = "";
let lastClickedMediaId = null;
let mediaFilterState = { type: "all", project: "all", task: "", tag: "" };

function formatMediaBytes(bytes) {
  const b = Number(bytes) || 0;
  if (b <= 0) return "";
  if (b < 1024) return b + " B";
  if (b < 1024 * 1024) return (b / 1024).toFixed(1) + " KB";
  return (b / (1024 * 1024)).toFixed(2) + " MB";
}

function getMediaMetaState() {
  return JSON.stringify({
    alt: document.getElementById("mediaAltText")?.value ?? "",
    tags: document.getElementById("mediaTags")?.value ?? "",
    comment: document.getElementById("mediaComment")?.value ?? "",
    project: document.getElementById("mediaProjectSelect")?.value ?? "",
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

function populateMediaProjectSelects() {
  const editSel = document.getElementById("mediaProjectSelect");

  if (editSel) {
    const prev = editSel.value || "";
    editSel.innerHTML =
      '<option value="">— Kein Projekt —</option><option value="__mixed__" style="display:none;">(Unterschiedliche Projekte)</option>' +
      allMediaProjects
        .map((p) => `<option value="${Number(p.id)}">${escapeAdminHtml(p.title)}</option>`)
        .join("");
    editSel.value = prev;
  }
}

function toggleMediaFilterSidebar() {
  const body = document.getElementById("mediaModalBody");
  const btn = document.getElementById("mediaFilterToggleBtn");
  if (!body) return;
  const collapsed = body.classList.toggle("is-filter-collapsed");
  if (btn) btn.innerText = collapsed ? "Filter ›" : "‹ Filter";
}

function setMediaGridTileSize(pxVal) {
  const allowed = [120, 180, 230, 280];
  const parsed = parseInt(pxVal, 10) || 180;
  const px = allowed.reduce((prev, curr) =>
    Math.abs(curr - parsed) < Math.abs(prev - parsed) ? curr : prev,
  );
  const grid = document.getElementById("mediaGalleryGrid");
  const selectEl = document.getElementById("mediaGridSizeSelect");
  if (grid) grid.style.setProperty("--media-tile-size", px + "px");
  if (selectEl) selectEl.value = String(px);
  try {
    localStorage.setItem("fr_media_tile_size", String(px));
  } catch (e) {}
}

(function restoreMediaGridTileSize() {
  try {
    const saved = localStorage.getItem("fr_media_tile_size");
    if (saved) setMediaGridTileSize(saved);
  } catch (e) {}
})();

function setMediaFilter(key, value) {
  if (key === "task" || key === "tag") {
    mediaFilterState[key] = mediaFilterState[key] === value ? "" : value;
  } else {
    mediaFilterState[key] = value;
  }
  renderMedia();
}

function resetMediaFilters() {
  mediaFilterState = { type: "all", project: "all", task: "", tag: "" };
  const searchEl = document.getElementById("mediaSearchInput");
  if (searchEl) searchEl.value = "";
  renderMedia();
}

function renderMediaFilterSidebar() {
  const typeList = document.getElementById("mediaFilterTypeList");
  const taskList = document.getElementById("mediaFilterTaskList");
  const projList = document.getElementById("mediaFilterProjectList");
  const tagList = document.getElementById("mediaFilterTagList");
  const resetBtn = document.getElementById("mediaFilterResetBtn");
  if (!typeList || !taskList || !projList || !tagList) return;

  const total = allMediaData.length;
  const imgCount = allMediaData.filter((m) => m.media_type === "image").length;
  const vidCount = allMediaData.filter((m) => m.media_type === "video").length;
  const svgCount = allMediaData.filter((m) => /\.svg$/i.test(m.filename || "")).length;

  const noProjCount = allMediaData.filter((m) => !m.project_id).length;
  const noAltCount = allMediaData.filter(
    (m) => m.media_type === "image" && !String(m.alt_text || "").trim(),
  ).length;
  const noTagsCount = allMediaData.filter((m) => !String(m.tags || "").trim()).length;

  const mkBtn = (label, count, isActive, onClickCode, extraClass = "") =>
    `<button type="button" class="media-filter-btn ${isActive ? "is-active" : ""} ${extraClass}" onclick="${onClickCode}">` +
    `<span class="media-filter-btn-label" title="${escapeAdminHtml(label)}">${escapeAdminHtml(label)}</span>` +
    `<span class="media-filter-count">${count}</span>` +
    `</button>`;

  typeList.innerHTML = [
    mkBtn("Alle Medien", total, mediaFilterState.type === "all", "setMediaFilter('type','all')"),
    mkBtn("Bilder", imgCount, mediaFilterState.type === "image", "setMediaFilter('type','image')"),
    mkBtn("Videos", vidCount, mediaFilterState.type === "video", "setMediaFilter('type','video')"),
    ...(svgCount > 0
      ? [mkBtn("SVGs / Logos", svgCount, mediaFilterState.type === "svg", "setMediaFilter('type','svg')")]
      : []),
  ].join("");

  taskList.innerHTML = [
    mkBtn("Ohne Projektbezug", noProjCount, mediaFilterState.task === "no_project", "setMediaFilter('task','no_project')", noProjCount > 0 ? "is-task-warn" : ""),
    mkBtn("Ohne Alt-Text (SEO)", noAltCount, mediaFilterState.task === "no_alt", "setMediaFilter('task','no_alt')", noAltCount > 0 ? "is-task-warn" : ""),
    mkBtn("Ohne Tags", noTagsCount, mediaFilterState.task === "no_tags", "setMediaFilter('task','no_tags')", noTagsCount > 0 ? "is-task-warn" : ""),
  ].join("");

  const projCounts = new Map();
  allMediaData.forEach((m) => {
    if (m.project_id) {
      const pid = String(m.project_id);
      projCounts.set(pid, (projCounts.get(pid) || 0) + 1);
    }
  });

  const projBtns = [
    mkBtn("Alle Projekte", total, mediaFilterState.project === "all", "setMediaFilter('project','all')"),
    mkBtn("Ohne Projekt", noProjCount, mediaFilterState.project === "none", "setMediaFilter('project','none')"),
  ];
  allMediaProjects.forEach((p) => {
    const pid = String(p.id);
    const cnt = projCounts.get(pid) || 0;
    projBtns.push(
      mkBtn(p.title, cnt, mediaFilterState.project === pid, `setMediaFilter('project','${pid}')`),
    );
  });
  projList.innerHTML = projBtns.join("");

  const tagCounts = new Map();
  allMediaData.forEach((m) => {
    String(m.tags || "")
      .split(",")
      .map((t) => t.trim())
      .filter(Boolean)
      .forEach((t) => {
        const key = t.toLowerCase();
        const prev = tagCounts.get(key) || { label: t, count: 0 };
        prev.count += 1;
        tagCounts.set(key, prev);
      });
  });

  const sortedTags = Array.from(tagCounts.entries())
    .sort((a, b) => b[1].count - a[1].count || a[1].label.localeCompare(b[1].label, "de"))
    .slice(0, 20);

  if (sortedTags.length === 0) {
    tagList.innerHTML = '<span style="font-size:0.75rem; opacity:0.45; padding: 0 4px;">Noch keine Tags vergeben</span>';
  } else {
    tagList.innerHTML = sortedTags
      .map(([key, info]) => {
        const activeCls = mediaFilterState.tag === key ? "is-active" : "";
        return `<button type="button" class="media-filter-tag-pill ${activeCls}" onclick="setMediaFilter('tag', ${escapeAdminHtml(JSON.stringify(key))})">${escapeAdminHtml(info.label)} (${info.count})</button>`;
      })
      .join("");
  }

  if (resetBtn) {
    const hasFilter =
      mediaFilterState.type !== "all" ||
      mediaFilterState.project !== "all" ||
      mediaFilterState.task !== "" ||
      mediaFilterState.tag !== "" ||
      Boolean((document.getElementById("mediaSearchInput")?.value || "").trim());
    resetBtn.style.display = hasFilter ? "inline" : "none";
  }
}

function escapeAdminHtml(str) {
  return String(str ?? "")
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;");
}

function openMediaManager(config) {
  currentMediaConfig = {
    mode: config.mode || "single",
    onSelect: config.onSelect || null,
    filterType: config.filterType || "all",
    returnUrl: Boolean(config.returnUrl),
  };
  selectedMediaIds = Array.isArray(config.selected) ? [...config.selected] : [];
  isMediaEditMode = false;
  document.getElementById("mediaModalBody").classList.remove("is-editing");

  mediaFilterState = {
    type: ["image", "video", "svg", "all"].includes(currentMediaConfig.filterType)
      ? currentMediaConfig.filterType
      : "all",
    project: "all",
    task: "",
    tag: "",
  };

  const toggleEditBtn = document.getElementById("mediaToggleEditBtn");
  const selectBtn = document.getElementById("mediaSelectBtn");
  if (toggleEditBtn) {
    toggleEditBtn.style.display = "inline-flex";
    toggleEditBtn.innerText = "Metadaten bearbeiten";
  }
  if (selectBtn) {
    selectBtn.style.display = "inline-flex";
  }

  const titleEl = document.getElementById("mediaManagerTitle");
  if (titleEl) {
    if (currentMediaConfig.filterType === "video") {
      titleEl.innerText = "Video aus Medienbibliothek wählen";
    } else if (config.mode === "multiple") {
      titleEl.innerText = "Medienbibliothek (Mehrfachauswahl)";
    } else {
      titleEl.innerText = "Medium auswählen";
    }
  }

  const bodyEl = document.getElementById("mediaModalBody");
  if (bodyEl) bodyEl.classList.add("is-filter-collapsed");
  const filterBtn = document.getElementById("mediaFilterToggleBtn");
  if (filterBtn) filterBtn.innerText = "Filter ›";

  updateMediaUI();
  document.getElementById("mediaManagerModal").classList.add("active");
  loadMedia();
}

function openStandaloneMediaLibrary() {
  currentMediaConfig = { mode: "multiple", onSelect: null, filterType: "all", returnUrl: false };
  selectedMediaIds = [];
  isMediaEditMode = true;

  mediaFilterState = { type: "all", project: "all", task: "", tag: "" };

  const bodyEl = document.getElementById("mediaModalBody");
  const filterBtn = document.getElementById("mediaFilterToggleBtn");
  const toggleEditBtn = document.getElementById("mediaToggleEditBtn");
  const selectBtn = document.getElementById("mediaSelectBtn");
  if (bodyEl) {
    bodyEl.classList.add("is-editing", "is-filter-collapsed");
  }
  if (filterBtn) filterBtn.innerText = "Filter ›";
  if (toggleEditBtn) toggleEditBtn.style.display = "none";
  if (selectBtn) selectBtn.style.display = "none";

  document.getElementById("mediaManagerTitle").innerText = "Medienbibliothek verwalten";
  updateMediaUI();
  document.getElementById("mediaManagerModal").classList.add("active");
  loadMedia();
}

function closeMediaManager(force = false) {
  if (!force && isMediaMetaDirty() && window.FilmrauschGuard) {
    window.FilmrauschGuard.confirmLeave({
      message:
        "Du hast ungespeicherte Änderungen an den Mediendetails. Möchtest du sie speichern oder verwerfen?",
      saveLabel: "Speichern & schließen",
      onDiscard: () => closeMediaManager(true),
      onSave: () => updateMediaDetails(),
      onAfterSave: () => closeMediaManager(true),
    });
    return;
  }

  initialMediaMetaState = "";
  lastClickedMediaId = null;
  const sidebarVid = document.getElementById("mediaSidebarVideoPreview");
  if (sidebarVid) { sidebarVid.pause(); sidebarVid.removeAttribute("src"); }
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
  const searchEl = document.getElementById("mediaSearchInput");
  if (searchEl) searchEl.value = "";
  const sortEl = document.getElementById("mediaSortSelect");
  if (sortEl) sortEl.value = "newest";
  mediaFilterState = { type: "all", project: "all", task: "", tag: "" };
  const selTools = document.getElementById("mediaSelectionTools");
  if (selTools) selTools.style.display = "none";
  updateMediaUI();
}

function toggleMediaEditMode(force = false) {
  if (!force && isMediaEditMode && isMediaMetaDirty() && window.FilmrauschGuard) {
    window.FilmrauschGuard.confirmLeave({
      message:
        "Du hast ungespeicherte Änderungen an den Mediendetails. Möchtest du sie vor dem Beenden des Bearbeitungsmodus speichern?",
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
  } else {
    body.classList.remove("is-editing");
    btn.innerText = "Metadaten bearbeiten";
    if (currentMediaConfig.mode === "single" && selectedMediaIds.length > 1) {
      selectedMediaIds = [selectedMediaIds[0]];
    }
  }
  updateMediaUI();
}

async function loadMedia() {
  const grid = document.getElementById("mediaGalleryGrid");
  if (!grid) return;
  grid.innerHTML = '<p style="color:white;">Lade Medien...</p>';
  try {
    const res = await fetch("api_media.php?action=get_media");
    const json = await res.json();

    if (json.success && Array.isArray(json.data)) {
      allMediaData = json.data.map((m) => ({
        ...m,
        id: Number(m.id),
        project_id: m.project_id ? Number(m.project_id) : null,
        media_type: m.media_type || (/\.(mp4|webm)$/i.test(m.filename || "") ? "video" : "image"),
      }));
      if (Array.isArray(json.projects)) {
        allMediaProjects = json.projects;
        populateMediaProjectSelects();
      }
      const limitEl = document.getElementById("mediaUploadLimitHint");
      if (limitEl && json.max_upload_label) {
        limitEl.innerText = `Erlaubt: JPG, PNG, WEBP, GIF, SVG, MP4, WebM · Max. Dateigröße: ${json.max_upload_label}`;
      }
      renderMedia();
    }
  } catch (e) {
    grid.innerHTML = '<p style="color:red;">Fehler beim Laden der Medienbibliothek.</p>';
  }
}

function uploadSingleMediaXhr(file, keepOriginal, convertWebp, projectId, onProgress) {
  return new Promise((resolve) => {
    const xhr = new XMLHttpRequest();
    xhr.open("POST", "api_media.php", true);
    if (window.FR_CSRF_TOKEN) {
      xhr.setRequestHeader("X-CSRF-Token", window.FR_CSRF_TOKEN);
    }
    xhr.upload.addEventListener("progress", (e) => {
      if (e.lengthComputable && typeof onProgress === "function") {
        onProgress(e.loaded / e.total);
      }
    });
    xhr.onload = () => {
      try {
        resolve(JSON.parse(xhr.responseText));
      } catch (err) {
        const statusInfo = xhr.status ? `HTTP ${xhr.status}` : "unbekannter Status";
        if (xhr.status === 413) {
          resolve({ success: false, message: `Datei ist zu groß für das Server-Limit (${statusInfo}).` });
        } else {
          resolve({ success: false, message: `Ungültige Server-Antwort (${statusInfo}).` });
        }
      }
    };
    xhr.onerror = () => resolve({ success: false, message: "Netzwerkfehler beim Upload." });

    const fd = new FormData();
    fd.append("action", "upload");
    fd.append("file", file);
    if (keepOriginal) fd.append("keep_original", "1");
    if (convertWebp && !keepOriginal) fd.append("convert_webp", "1");
    if (projectId) fd.append("project_id", String(projectId));
    xhr.send(fd);
  });
}

async function processMediaFileList(fileList) {
  if (!fileList || fileList.length === 0) return;
  const files = Array.from(fileList);
  const uploadZone = document.getElementById("mediaUploadBtn");
  const uploadLabel = document.getElementById("mediaUploadLabel");
  const progWrap = document.getElementById("mediaUploadProgress");
  const progBar = document.getElementById("mediaUploadProgressBar");
  const keepOriginal = Boolean(document.getElementById("mediaKeepOriginal")?.checked);
  const convertWebp = Boolean(document.getElementById("mediaConvertWebp")?.checked);
  const activeProjFilter = mediaFilterState.project || "all";
  const autoProjectId = activeProjFilter !== "all" && activeProjFilter !== "none" ? Number(activeProjFilter) : null;

  if (uploadZone) uploadZone.classList.add("is-uploading");
  if (progWrap) progWrap.style.display = "block";
  if (progBar) progBar.style.width = "0%";

  const errors = [];
  const newlyUploadedIds = [];
  for (let i = 0; i < files.length; i++) {
    const file = files[i];
    if (uploadLabel) {
      uploadLabel.innerText = `Lädt hoch (${i + 1} von ${files.length}): ${file.name}…`;
    }
    const result = await uploadSingleMediaXhr(file, keepOriginal, convertWebp, autoProjectId, (ratio) => {
      const totalPct = Math.round(((i + ratio) / files.length) * 100);
      if (progBar) progBar.style.width = totalPct + "%";
    });
    if (result && result.success && result.media_id) {
      newlyUploadedIds.push(Number(result.media_id));
    } else {
      errors.push(`${file.name}: ${result?.message || "Upload fehlgeschlagen"}`);
    }
  }

  if (uploadZone) uploadZone.classList.remove("is-uploading");
  if (progWrap) progWrap.style.display = "none";
  if (progBar) progBar.style.width = "0%";
  if (uploadLabel) {
    uploadLabel.innerText = "+ Bilder, SVGs oder Videos (MP4/WebM) hochladen – oder Dateien hierher ziehen";
  }

  if (errors.length > 0) {
    if (window.FilmrauschGuard && typeof window.FilmrauschGuard.showNotice === "function") {
      window.FilmrauschGuard.showNotice({
        title: "Hinweis beim Upload",
        message: errors.join("\n"),
        buttonLabel: "Verstanden",
      });
    } else {
      alert("Hinweis beim Upload:\n" + errors.join("\n"));
    }
  }

  await loadMedia();

  // Alle frisch hochgeladenen Medien automatisch auswählen (direkt bereit für Projekt-/Tag-Zuordnung!)
  if (newlyUploadedIds.length > 0) {
    selectedMediaIds =
      !isMediaEditMode && currentMediaConfig.mode === "single"
        ? [newlyUploadedIds[0]]
        : newlyUploadedIds;
    lastClickedMediaId = selectedMediaIds[selectedMediaIds.length - 1];
    updateMediaUI();
  }
}

async function uploadMediaFiles(input) {
  if (!input.files || input.files.length === 0) return;
  await processMediaFileList(input.files);
  input.value = "";
}

// Drag & Drop direkt auf die Upload-Zone und das Galerie-Grid binden
(function initMediaDragAndDrop() {
  const modal = document.getElementById("mediaManagerModal");
  const zone = document.getElementById("mediaUploadBtn");
  if (!modal || !zone) return;

  ["dragenter", "dragover"].forEach((evName) => {
    modal.addEventListener(evName, (e) => {
      if (!modal.classList.contains("active")) return;
      e.preventDefault();
      zone.classList.add("is-dragover");
    });
  });

  ["dragleave", "drop"].forEach((evName) => {
    modal.addEventListener(evName, (e) => {
      if (!modal.classList.contains("active")) return;
      e.preventDefault();
      zone.classList.remove("is-dragover");
    });
  });

  modal.addEventListener("drop", (e) => {
    if (!modal.classList.contains("active")) return;
    if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length > 0) {
      processMediaFileList(e.dataTransfer.files);
    }
  });
})();

function toggleMediaSelection(id, event = null, force = false) {
  const isCtrl = Boolean(event && (event.ctrlKey || event.metaKey));
  const isShift = Boolean(event && event.shiftKey);

  if (isShift && window.getSelection) {
    try { window.getSelection().removeAllRanges(); } catch (e) {}
  }

  if (!force && isMediaMetaDirty() && window.FilmrauschGuard) {
    const savedEv = { ctrlKey: isCtrl, metaKey: isCtrl, shiftKey: isShift };
    window.FilmrauschGuard.confirmLeave({
      message:
        "Du hast ungespeicherte Änderungen an den Mediendetails. Wenn du jetzt die Auswahl änderst, gehen diese verloren.",
      saveLabel: "Speichern & wechseln",
      onDiscard: () => toggleMediaSelection(id, savedEv, true),
      onSave: () => updateMediaDetails(),
      onAfterSave: () => toggleMediaSelection(id, savedEv, true),
    });
    return;
  }

  const allowMulti = isMediaEditMode || currentMediaConfig.mode === "multiple";

  if (!allowMulti) {
    // Reiner Single-Picker: normaler Klick wählt genau ein Medium aus (oder ab)
    selectedMediaIds = selectedMediaIds.includes(id) ? [] : [id];
    lastClickedMediaId = selectedMediaIds.length ? id : null;
  } else if (isShift && lastClickedMediaId !== null) {
    // Shift + Klick: Bereich vom zuletzt ausgewählten bis zum angeklickten Medium auswählen
    const visibleIds = Array.from(document.querySelectorAll(".media-gallery .media-item"))
      .map((el) => parseInt(el.id.replace("media-item-", ""), 10))
      .filter((n) => !Number.isNaN(n));
    const startIdx = visibleIds.indexOf(lastClickedMediaId);
    const endIdx = visibleIds.indexOf(id);

    if (startIdx !== -1 && endIdx !== -1) {
      const from = Math.min(startIdx, endIdx);
      const to = Math.max(startIdx, endIdx);
      const rangeIds = visibleIds.slice(from, to + 1);
      if (isCtrl) {
        selectedMediaIds = Array.from(new Set([...selectedMediaIds, ...rangeIds]));
      } else {
        selectedMediaIds = rangeIds;
      }
    } else {
      selectedMediaIds = [id];
      lastClickedMediaId = id;
    }
  } else if (isCtrl) {
    // Strg/Cmd + Klick: Einzelnes Medium zur Auswahl hinzufügen oder wieder abwählen
    const index = selectedMediaIds.indexOf(id);
    if (index === -1) {
      selectedMediaIds.push(id);
      lastClickedMediaId = id;
    } else {
      selectedMediaIds.splice(index, 1);
      lastClickedMediaId = selectedMediaIds.length ? selectedMediaIds[selectedMediaIds.length - 1] : null;
    }
  } else {
    // Standard-Klick (ohne Strg / Shift): immer genau dieses eine Medium auswählen
    selectedMediaIds = [id];
    lastClickedMediaId = id;
  }

  updateMediaUI();
}

// === TAG-AUTOCOMPLETE FÜR DIE MEDIATHEK-SIDEBAR ===
function getAllUniqueMediaTags() {
  const tagMap = new Map();
  allMediaData.forEach((m) => {
    String(m.tags || "")
      .split(",")
      .map((t) => t.trim())
      .filter(Boolean)
      .forEach((t) => {
        const key = t.toLowerCase();
        if (!tagMap.has(key)) tagMap.set(key, t);
      });
  });
  return Array.from(tagMap.values()).sort((a, b) => a.localeCompare(b, "de"));
}

(function initMediaTagsAutocomplete() {
  const input = document.getElementById("mediaTags");
  const list = document.getElementById("mediaTagSuggestions");
  if (!input || !list) return;

  let activeIndex = -1;

  function hideSuggestions() {
    list.style.display = "none";
    list.innerHTML = "";
    activeIndex = -1;
  }

  function applySuggestion(chosenTag) {
    const raw = input.value;
    const parts = raw.split(",");
    parts.pop();
    const prefix = parts.map((p) => p.trim()).filter(Boolean);
    if (!prefix.some((p) => p.toLowerCase() === chosenTag.toLowerCase())) {
      prefix.push(chosenTag);
    }
    input.value = prefix.join(", ") + ", ";
    input.focus();
    hideSuggestions();
  }

  function renderSuggestions() {
    const raw = input.value;
    if (raw.trim() === "...") {
      hideSuggestions();
      return;
    }
    const parts = raw.split(",");
    const currentQuery = (parts[parts.length - 1] || "").trim().toLowerCase();
    const alreadyUsed = new Set(
      parts
        .slice(0, -1)
        .map((p) => p.trim().toLowerCase())
        .filter(Boolean),
    );

    const allTags = getAllUniqueMediaTags();
    const matches = allTags
      .filter((t) => {
        const tl = t.toLowerCase();
        if (alreadyUsed.has(tl)) return false;
        return currentQuery === "" || tl.includes(currentQuery);
      })
      .slice(0, 8);

    if (matches.length === 0) {
      hideSuggestions();
      return;
    }

    activeIndex = -1;
    list.innerHTML = matches
      .map(
        (t) =>
          `<button type="button" class="media-tag-suggestion-item" data-tag="${escapeAdminHtml(t)}">${escapeAdminHtml(t)}</button>`,
      )
      .join("");
    list.style.display = "block";

    list.querySelectorAll(".media-tag-suggestion-item").forEach((btn) => {
      btn.addEventListener("mousedown", (e) => {
        e.preventDefault();
        applySuggestion(btn.getAttribute("data-tag") || "");
      });
    });
  }

  input.addEventListener("input", renderSuggestions);
  input.addEventListener("focus", renderSuggestions);
  input.addEventListener("blur", () => setTimeout(hideSuggestions, 120));
  input.addEventListener("keydown", (e) => {
    if (list.style.display === "none") return;
    const btns = Array.from(list.querySelectorAll(".media-tag-suggestion-item"));
    if (btns.length === 0) return;

    if (e.key === "ArrowDown") {
      e.preventDefault();
      activeIndex = (activeIndex + 1) % btns.length;
    } else if (e.key === "ArrowUp") {
      e.preventDefault();
      activeIndex = (activeIndex - 1 + btns.length) % btns.length;
    } else if ((e.key === "Enter" || e.key === "Tab") && activeIndex >= 0) {
      e.preventDefault();
      applySuggestion(btns[activeIndex].getAttribute("data-tag") || "");
      return;
    } else if (e.key === "Escape") {
      hideSuggestions();
      return;
    } else {
      return;
    }

    btns.forEach((b, i) => b.classList.toggle("is-active", i === activeIndex));
  });
})();

async function loadMediaUsageForSidebar(mediaId) {
  const usageBox = document.getElementById("mediaUsageBox");
  const usageList = document.getElementById("mediaUsageList");
  if (!usageBox || !usageList) return;

  usageBox.style.display = "block";
  usageList.innerHTML = '<span style="opacity:0.6;">Prüfe Verwendung…</span>';

  try {
    const res = await fetch(`api_media.php?action=get_usage&id=${encodeURIComponent(mediaId)}`);
    const json = await res.json();
    if (json.success && Array.isArray(json.usages) && json.usages.length > 0) {
      usageList.innerHTML = json.usages
        .map((u) => `<div><strong>${escapeAdminHtml(u.type)}:</strong> ${escapeAdminHtml(u.label)} <span style="opacity:0.65;">(${escapeAdminHtml(u.role)})</span></div>`)
        .join("");
    } else {
      usageList.innerHTML = '<span style="opacity:0.6;">Aktuell auf keiner Seite oder in keinem Projekt verknüpft.</span>';
    }
  } catch (e) {
    usageBox.style.display = "none";
  }
}

function copySelectedMediaUrl() {
  if (selectedMediaIds.length !== 1) return;
  const media = allMediaData.find((m) => m.id == selectedMediaIds[0]);
  if (!media) return;
  const relUrl = `/uploads/media/${media.filename}`;
  const btn = document.getElementById("mediaCopyUrlBtn");
  if (navigator.clipboard && navigator.clipboard.writeText) {
    navigator.clipboard.writeText(relUrl).then(() => {
      if (btn) {
        const old = btn.innerText;
        btn.innerText = "✓ Kopiert";
        setTimeout(() => (btn.innerText = old), 1500);
      }
    });
  } else {
    prompt("Medien-URL:", relUrl);
  }
}

function updateMediaUI() {
  const selectionTools = document.getElementById("mediaSelectionTools");
  if (selectionTools) {
    selectionTools.style.display =
      isMediaEditMode || currentMediaConfig.mode === "multiple" ? "flex" : "none";
  }

  const bulkDelBtn = document.getElementById("mediaDeleteSelectedBtn");
  if (bulkDelBtn) {
    if (isMediaEditMode && selectedMediaIds.length > 0) {
      bulkDelBtn.style.display = "inline-flex";
      bulkDelBtn.innerText =
        selectedMediaIds.length > 1
          ? `Auswahl löschen (${selectedMediaIds.length})`
          : "Auswahl löschen";
    } else {
      bulkDelBtn.style.display = "none";
    }
  }

  document.querySelectorAll(".media-item").forEach((el) => el.classList.remove("selected"));
  selectedMediaIds.forEach((id) => {
    const el = document.getElementById(`media-item-${id}`);
    if (el) el.classList.add("selected");
  });

  const insertBtn = document.getElementById("mediaSelectBtn");
  if (insertBtn) {
    if (selectedMediaIds.length === 0) {
      insertBtn.innerText = "Medium einfügen";
      insertBtn.disabled = true;
      insertBtn.style.opacity = "0.5";
    } else {
      insertBtn.innerText =
        selectedMediaIds.length > 1
          ? `${selectedMediaIds.length} Medien einfügen`
          : "Medium einfügen";
      insertBtn.disabled = false;
      insertBtn.style.opacity = "1";
    }
  }

  const previewBox = document.getElementById("mediaSidebarPreviewBox");
  const imgPrev = document.getElementById("mediaSidebarPreview");
  const vidPrev = document.getElementById("mediaSidebarVideoPreview");
  const multiIcon = document.getElementById("mediaSidebarMultiIcon");
  const metaBar = document.getElementById("mediaMetaBar");
  const metaInfo = document.getElementById("mediaMetaInfo");
  const usageBox = document.getElementById("mediaUsageBox");

  if (!isMediaEditMode || selectedMediaIds.length === 0) {
    initialMediaMetaState = "";
    if (previewBox) previewBox.style.display = "none";
    if (multiIcon) multiIcon.style.display = "none";
    if (metaBar) metaBar.style.display = "none";
    if (usageBox) usageBox.style.display = "none";
    return;
  }

  const isMulti = selectedMediaIds.length > 1;
  document.getElementById("mediaSidebarTitle").innerText = isMulti
    ? `${selectedMediaIds.length} Medien bearbeiten`
    : "Mediendetails";

  let sharedAlt = null;
  let sharedTags = null;
  let sharedComment = null;
  let sharedProject = null;
  let first = true;

  selectedMediaIds.forEach((id) => {
    const item = allMediaData.find((m) => m.id == id);
    if (item) {
      const pVal = item.project_id ? String(item.project_id) : "";
      if (first) {
        sharedAlt = item.alt_text || "";
        sharedTags = item.tags || "";
        sharedComment = item.comment || "";
        sharedProject = pVal;
        first = false;
      } else {
        if (sharedAlt !== (item.alt_text || "")) sharedAlt = "...";
        if (sharedTags !== (item.tags || "")) sharedTags = "...";
        if (sharedComment !== (item.comment || "")) sharedComment = "...";
        if (sharedProject !== pVal) sharedProject = "__mixed__";
      }
    }
  });

  document.getElementById("mediaAltText").value = sharedAlt ?? "";
  const mediaTagsInput = document.getElementById("mediaTags");
  if (mediaTagsInput) mediaTagsInput.value = sharedTags ?? "";
  document.getElementById("mediaComment").value = sharedComment ?? "";
  const projSel = document.getElementById("mediaProjectSelect");
  if (projSel) projSel.value = sharedProject ?? "";

  initialMediaMetaState = getMediaMetaState();

  if (isMulti) {
    if (previewBox) previewBox.style.display = "none";
    if (vidPrev) { vidPrev.pause(); vidPrev.style.display = "none"; }
    if (multiIcon) multiIcon.style.display = "flex";
    if (metaBar) metaBar.style.display = "none";
    if (usageBox) usageBox.style.display = "none";
  } else {
    const media = allMediaData.find((m) => m.id == selectedMediaIds[0]);
    if (multiIcon) multiIcon.style.display = "none";
    if (media && previewBox) {
      previewBox.style.display = "flex";
      const fileUrl = `../uploads/media/${media.filename}`;
      if (media.media_type === "video") {
        if (imgPrev) imgPrev.style.display = "none";
        if (vidPrev) {
          vidPrev.style.display = "block";
          if (vidPrev.getAttribute("src") !== fileUrl) vidPrev.src = fileUrl;
        }
      } else {
        if (vidPrev) { vidPrev.pause(); vidPrev.style.display = "none"; }
        if (imgPrev) {
          imgPrev.style.display = "block";
          imgPrev.src = fileUrl;
        }
      }

      if (metaBar && metaInfo) {
        const parts = [];
        if (media.width && media.height) parts.push(`${media.width} × ${media.height} px`);
        if (media.file_size) parts.push(formatMediaBytes(media.file_size));
        if (media.media_type === "video") parts.push("Video");
        metaInfo.innerHTML = `<div style="color:var(--white); font-weight:500;">${escapeAdminHtml(media.filename)}</div><div>${parts.join(" · ") || "Datei"}</div>`;
        metaBar.style.display = "flex";
      }

      loadMediaUsageForSidebar(media.id);
    }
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
  const projectVal = document.getElementById("mediaProjectSelect")?.value ?? "__mixed__";

  const requests = selectedMediaIds.map((id) => {
    const formData = new FormData();
    formData.append("action", "update_media");
    formData.append("id", id);
    if (altText !== "...") formData.append("alt_text", altText);
    if (tagsText !== "...") formData.append("tags", tagsText);
    if (comment !== "...") formData.append("comment", comment);
    if (projectVal !== "__mixed__") formData.append("project_id", projectVal);
    return fetch("api_media.php", { method: "POST", body: formData });
  });

  try {
    await Promise.all(requests);
    selectedMediaIds.forEach((id) => {
      const m = allMediaData.find((x) => x.id == id);
      if (m) {
        if (altText !== "...") m.alt_text = altText;
        if (tagsText !== "...") m.tags = tagsText;
        if (comment !== "...") m.comment = comment;
        if (projectVal !== "__mixed__") m.project_id = projectVal ? Number(projectVal) : null;
      }
    });
    initialMediaMetaState = getMediaMetaState();
    btn.innerText = "✓ Gespeichert!";
    setTimeout(() => (btn.innerText = "Details speichern"), 2000);
    loadMedia();
    return true;
  } catch (e) {
    alert("Fehler beim Speichern.");
    btn.innerText = "Details speichern";
    return false;
  }
}

async function deleteSingleMedia(id, event) {
  event.stopPropagation();

  let usageNote = "";
  try {
    const uRes = await fetch(`api_media.php?action=get_usage&id=${encodeURIComponent(id)}`);
    const uJson = await uRes.json();
    if (uJson.success && Array.isArray(uJson.usages) && uJson.usages.length > 0) {
      const listTxt = uJson.usages.map((u) => `• ${u.type}: ${u.label} (${u.role})`).join("\n");
      usageNote = `\n\nAchtung – dieses Medium wird aktuell noch verwendet:\n${listTxt}`;
    }
  } catch (e) {}

  window.FilmrauschGuard.confirmAction({
    title: "Medium löschen",
    message:
      "Möchtest du diese Datei wirklich dauerhaft vom Server löschen?" + usageNote,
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

async function deleteSelectedMedia() {
  if (!isMediaEditMode || selectedMediaIds.length === 0) return;
  const idsToDelete = [...selectedMediaIds];

  // Verwendungs-Check für alle markierten Medien sammeln
  const usedItems = [];
  try {
    const checks = await Promise.all(
      idsToDelete.map(async (id) => {
        const res = await fetch(`api_media.php?action=get_usage&id=${encodeURIComponent(id)}`);
        const json = await res.json();
        return { id, usages: json.success && Array.isArray(json.usages) ? json.usages : [] };
      }),
    );
    checks.forEach(({ id, usages }) => {
      if (usages.length > 0) {
        const m = allMediaData.find((x) => x.id === id);
        const name = m ? m.filename : `#${id}`;
        usedItems.push(`• ${name} (${usages.map((u) => `${u.type}: ${u.label}`).join(", ")})`);
      }
    });
  } catch (e) {}

  const count = idsToDelete.length;
  const baseMsg =
    count === 1
      ? "Möchtest du die ausgewählte Datei wirklich dauerhaft vom Server löschen?"
      : `Möchtest du wirklich ${count} ausgewählte Dateien dauerhaft vom Server löschen?`;
  const usageNote =
    usedItems.length > 0
      ? `\n\nAchtung – folgende Dateien werden aktuell noch verwendet:\n${usedItems.slice(0, 6).join("\n")}${usedItems.length > 6 ? `\n… und ${usedItems.length - 6} weitere` : ""}`
      : "";

  window.FilmrauschGuard.confirmAction({
    title: count === 1 ? "Medium löschen" : `${count} Medien löschen`,
    message: baseMsg + usageNote,
    confirmLabel: "Endgültig löschen",
    onConfirm: async () => {
      try {
        await Promise.all(
          idsToDelete.map((id) => {
            const fd = new FormData();
            fd.append("action", "delete_media");
            fd.append("id", id);
            return fetch("api_media.php", { method: "POST", body: fd });
          }),
        );
        selectedMediaIds = [];
        lastClickedMediaId = null;
        initialMediaMetaState = "";
        loadMedia();
      } catch (e) {
        alert("Fehler beim Löschen der ausgewählten Medien.");
      }
    },
  });
}

function confirmMediaSelection() {
  if (selectedMediaIds.length > 0 && currentMediaConfig.onSelect) {
    if (currentMediaConfig.returnUrl) {
      const media = allMediaData.find((m) => m.id == selectedMediaIds[0]);
      if (media) {
        currentMediaConfig.onSelect(`/uploads/media/${media.filename}`, media);
      }
      closeMediaManager();
      return;
    }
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
  const selTools = document.getElementById("mediaSelectionTools");
  if (selTools) {
    selTools.style.display =
      isMediaEditMode || currentMediaConfig.mode === "multiple" ? "flex" : "none";
  }
  const sizeSelect = document.getElementById("mediaGridSizeSelect");
  if (sizeSelect) {
    sizeSelect.style.display = currentViewMode === "list" ? "none" : "";
  }
  renderMedia();
}

function renderMedia() {
  const grid = document.getElementById("mediaGalleryGrid");
  if (!grid) return;
  renderMediaFilterSidebar();

  const searchQuery = (document.getElementById("mediaSearchInput")?.value || "").toLowerCase();
  const typeFilter = mediaFilterState.type || "all";
  const projectFilter = mediaFilterState.project || "all";
  const taskFilter = mediaFilterState.task || "";
  const tagFilter = mediaFilterState.tag || "";
  const sortValue = document.getElementById("mediaSortSelect")?.value || "newest";

  let filteredData = allMediaData.filter((m) => {
    if (typeFilter === "svg") {
      if (!/\.svg$/i.test(m.filename || "")) return false;
    } else if (typeFilter !== "all" && m.media_type !== typeFilter) {
      return false;
    }
    if (projectFilter === "none" && m.project_id) return false;
    if (projectFilter !== "all" && projectFilter !== "none" && String(m.project_id || "") !== projectFilter) {
      return false;
    }
    if (taskFilter === "no_project" && m.project_id) return false;
    if (taskFilter === "no_alt" && (m.media_type !== "image" || String(m.alt_text || "").trim() !== "")) return false;
    if (taskFilter === "no_tags" && String(m.tags || "").trim() !== "") return false;
    if (tagFilter !== "") {
      const mTags = String(m.tags || "")
        .split(",")
        .map((t) => t.trim().toLowerCase())
        .filter(Boolean);
      if (!mTags.includes(tagFilter)) return false;
    }
    const str = `${m.filename} ${m.alt_text || ""} ${m.tags || ""} ${m.comment || ""} ${m.project_title || ""}`.toLowerCase();
    return str.includes(searchQuery);
  });

  filteredData.sort((a, b) => {
    if (sortValue === "name_asc") return a.filename.localeCompare(b.filename);
    if (sortValue === "name_desc") return b.filename.localeCompare(a.filename);
    if (sortValue === "size_desc") return (Number(b.file_size) || 0) - (Number(a.file_size) || 0);
    if (sortValue === "oldest") return new Date(a.created_at) - new Date(b.created_at);
    return new Date(b.created_at) - new Date(a.created_at);
  });

  grid.classList.toggle("list-view", currentViewMode === "list");
  grid.innerHTML = "";
  if (filteredData.length === 0) {
    grid.innerHTML = '<p class="empty-state-text">Keine passenden Medien gefunden.</p>';
    updateMediaUI();
    return;
  }

  filteredData.forEach((media) => {
    const div = document.createElement("div");
    div.className = "media-item";
    if (selectedMediaIds.includes(media.id)) div.classList.add("selected");
    div.id = `media-item-${media.id}`;
    div.onclick = (event) => toggleMediaSelection(media.id, event);

    const isVideo = media.media_type === "video";
    const isSvg = /\.svg$/i.test(media.filename || "");
    const safeFile = escapeAdminHtml(media.filename);
    const safeAlt = escapeAdminHtml(media.alt_text || "");
    const deleteBtn = `<button type="button" class="media-delete-btn" onclick="deleteSingleMedia(${media.id}, event)" title="Medium löschen">✕</button>`;

    const thumbHtml = isVideo
      ? `<video src="../uploads/media/${safeFile}#t=0.5" muted playsinline preload="metadata"></video>`
      : `<img src="../uploads/media/${safeFile}" alt="${safeAlt}" loading="lazy">`;

    const badgeHtml = isVideo
      ? `<span class="media-type-badge">VIDEO</span>`
      : isSvg
        ? `<span class="media-type-badge">SVG</span>`
        : "";

    const projPillHtml = media.project_title
      ? `<span class="media-project-pill" title="Projekt: ${escapeAdminHtml(media.project_title)}">${escapeAdminHtml(media.project_title)}</span>`
      : "";

    if (currentViewMode === "list") {
      const dateStr = new Date(media.created_at).toLocaleDateString("de-DE", {
        day: "2-digit",
        month: "2-digit",
        year: "numeric",
      });
      const sizeStr = formatMediaBytes(media.file_size);
      const dimStr = media.width && media.height ? `${media.width}×${media.height}` : "";
      const metaSub = [dateStr, dimStr, sizeStr].filter(Boolean).join(" · ");
      const projTxt = media.project_title ? escapeAdminHtml(media.project_title) : '<span class="empty">-</span>';
      const altText = media.alt_text ? escapeAdminHtml(media.alt_text) : '<span class="empty">-</span>';
      const tagsText = media.tags ? escapeAdminHtml(media.tags) : '<span class="empty">-</span>';

      const listDetails = `
        <div class="media-list-details">
          <div class="list-col"><strong>${safeFile}</strong><small>${metaSub}</small></div>
          <div class="list-col"><em>Projekt:</em> ${projTxt}</div>
          <div class="list-col"><em>Alt-Text:</em> ${altText}</div>
          <div class="list-col"><em>Tags:</em> ${tagsText}</div>
        </div>
      `;

      div.innerHTML = `${thumbHtml}${listDetails}${deleteBtn}`;
      const thumbEl = div.querySelector("img, video");
      if (thumbEl) thumbEl.onclick = (ev) => openMediaLightbox(media.filename, media.media_type, ev);
    } else {
      const sizeStr = formatMediaBytes(media.file_size);
      const dimStr = media.width && media.height ? `${media.width}×${media.height}` : "";
      const subMeta = [dimStr, sizeStr].filter(Boolean).join(" · ");
      const hoverInfo = `<div class="media-hover-info"><strong>${escapeAdminHtml(media.comment || media.project_title || media.filename)}</strong><span>${safeFile}${subMeta ? " · " + subMeta : ""}</span></div>`;

      div.ondblclick = (event) => openMediaLightbox(media.filename, media.media_type, event);
      div.innerHTML = `${badgeHtml}${projPillHtml}${thumbHtml}${hoverInfo}${deleteBtn}`;
    }

    grid.appendChild(div);
  });
  updateMediaUI();
}

function selectAllMedia() {
  const items = document.querySelectorAll(".media-gallery .media-item");
  selectedMediaIds = Array.from(items).map((el) =>
    parseInt(el.id.replace("media-item-", ""), 10),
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
    parseInt(el.id.replace("media-item-", ""), 10),
  );
  const hiddenSelectedIds = selectedMediaIds.filter((id) => !visibleIds.includes(id));
  const newlySelectedVisibleIds = visibleIds.filter((id) => !selectedMediaIds.includes(id));
  selectedMediaIds = [...hiddenSelectedIds, ...newlySelectedVisibleIds];
  updateMediaUI();
}

function openMediaLightbox(filename, mediaType, event) {
  if (event) event.stopPropagation();
  const modal = document.getElementById("mediaLightboxModal");
  const img = document.getElementById("mediaLightboxImage");
  const vid = document.getElementById("mediaLightboxVideo");
  const url = `../uploads/media/${filename}`;

  if (mediaType === "video") {
    if (img) img.style.display = "none";
    if (vid) {
      vid.src = url;
      vid.style.display = "block";
      vid.play().catch(() => {});
    }
  } else {
    if (vid) { vid.pause(); vid.style.display = "none"; }
    if (img) {
      img.src = url;
      img.style.display = "block";
    }
  }
  if (modal) modal.style.display = "flex";
}

function closeMediaLightbox() {
  const modal = document.getElementById("mediaLightboxModal");
  const vid = document.getElementById("mediaLightboxVideo");
  if (vid) { vid.pause(); vid.removeAttribute("src"); }
  if (modal) modal.style.display = "none";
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
      discardBtn.style.display = options.hideDiscard ? "none" : "inline-flex";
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
    showNotice(options) {
      const opts = options || {};
      openUnsavedModal({
        title: opts.title || "Hinweis",
        message: opts.message || "",
        cancelLabel: opts.buttonLabel || "OK",
        hideDiscard: true,
        onDiscard: null,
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
        discardLabel: opts.detachLabel || "Entkoppeln",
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