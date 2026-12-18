const canvas = document.getElementById("editor-canvas");
const componentsList = document.getElementById("componentsList");
let pageBlocksData = {};
let globalDbSchema = Object.freeze({});
let globalCmsPages = Object.freeze([]);
let globalPresets = [];
const unlockedPresetBlockIds = new Set();

const CONTAINER_TYPES = [
  "flex_box",
  "section",
  "grid",
  "carousel",
  "queryLoop",
  "popup",
];

// Layout-Container, die als direkte Hülle im Query Loop die Anordnung der wiederholten Elemente steuern
const LOOP_LAYOUT_WRAPPER_TYPES = ["flex_box", "grid", "carousel", "section"];

const MAGIC_LINK_FIELD_TYPES = [
  "text",
  "url",
  "number",
  "textarea",
  "wysiwyg",
  "sMediaId",
  "mMediaId",
];

const GLOBAL_MAGIC_LINK_OPTIONS = Object.freeze({
  "{{page.title}}": "Seite: Titel",
  "{{page.description}}": "Seite: Beschreibung",
  "{{page.slug}}": "Seite: URL-Slug",
});

function deepFreeze(obj) {
  if (obj && typeof obj === "object" && !Object.isFrozen(obj)) {
    Object.freeze(obj);
    Object.values(obj).forEach(deepFreeze);
  }
  return obj;
}

function escapeHtml(value) {
  if (value === null || value === undefined) return "";
  return String(value)
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;")
    .replace(/'/g, "&#39;");
}

function isMagicLinkValue(val) {
  return (
    typeof val === "string" &&
    val.startsWith("{{") &&
    val.endsWith("}}") &&
    val.length > 4
  );
}

// ==========================================
// QUERY BUILDER HILFSFUNKTIONEN (SCHRITT 4.3)
// ==========================================

function getOperatorsForUiType(uiType) {
  switch (uiType) {
    case "boolean":
      return [{ value: "=", label: "=" }];
    case "number":
    case "date":
      return [
        { value: "=", label: "=" },
        { value: "!=", label: "!=" },
        { value: "<", label: "<" },
        { value: ">", label: ">" },
      ];
    case "string":
    default:
      return [
        { value: "=", label: "=" },
        { value: "!=", label: "!=" },
        { value: "LIKE", label: "LIKE" },
      ];
  }
}

function getDefaultOrderColumn(table) {
  const columns = globalDbSchema[table]?.columns || {};
  if (columns.created_at) return "created_at";
  if (columns.id) return "id";
  return Object.keys(columns)[0] || "";
}

function createDefaultQueryConfig(
  preferredTable = null,
  includeDefaultFilter = true,
) {
  const availableTables = Object.keys(globalDbSchema);
  const table =
    preferredTable && globalDbSchema[preferredTable]
      ? preferredTable
      : availableTables[0] || "";

  const columns = globalDbSchema[table]?.columns || {};
  const filters = [];

  if (
    includeDefaultFilter &&
    columns.is_visible &&
    columns.is_visible.type === "boolean"
  ) {
    filters.push({ column: "is_visible", operator: "=", value: 1 });
  }

  return {
    table: table,
    orderBy: getDefaultOrderColumn(table),
    orderDir: "DESC",
    limit: null,
    filters: filters,
  };
}

function normalizeQueryConfig(rawConfig) {
  if (!rawConfig || typeof rawConfig !== "object" || Array.isArray(rawConfig)) {
    return createDefaultQueryConfig(null, true);
  }

  const availableTables = Object.keys(globalDbSchema);
  let table = rawConfig.table || "";
  if (availableTables.length > 0 && !globalDbSchema[table]) {
    table = availableTables[0];
  }

  const columns = globalDbSchema[table]?.columns || {};
  const colNames = Object.keys(columns);

  let orderBy = rawConfig.orderBy || "";
  if (colNames.length > 0 && !columns[orderBy]) {
    orderBy = getDefaultOrderColumn(table);
  }

  const orderDir = rawConfig.orderDir === "ASC" ? "ASC" : "DESC";

  let limit = null;
  if (
    rawConfig.limit !== null &&
    rawConfig.limit !== undefined &&
    String(rawConfig.limit).trim() !== ""
  ) {
    const parsed = parseInt(rawConfig.limit, 10);
    if (!Number.isNaN(parsed) && parsed > 0) {
      limit = parsed;
    }
  }

  const rawFilters = Array.isArray(rawConfig.filters) ? rawConfig.filters : [];
  const filters = rawFilters
    .map((f) => {
      if (!f || typeof f !== "object") return null;
      let col = f.column || "";
      if (colNames.length > 0 && !columns[col]) {
        col = colNames[0];
      }
      if (!col) return null;

      const colType = columns[col]?.type || "string";
      const allowedOps = getOperatorsForUiType(colType).map((o) => o.value);
      const operator = allowedOps.includes(f.operator)
        ? f.operator
        : allowedOps[0];

      let value = f.value;
      if (colType === "boolean") {
        value = Number(value) === 1 ? 1 : 0;
      } else if (value === null || value === undefined) {
        value = "";
      }

      return { column: col, operator: operator, value: value };
    })
    .filter(Boolean);

  return {
    table: table,
    orderBy: orderBy,
    orderDir: orderDir,
    limit: limit,
    filters: filters,
  };
}

function getBlockOverlayTitle(data, blockId = null) {
  let baseTitle = "";
  if (data.type === "queryLoop") {
    const tbl = data.content?.query_config?.table;
    const tblLabel =
      tbl && globalDbSchema[tbl] ? globalDbSchema[tbl].label : "Keine Quelle";
    const hitBadge =
      typeof data._hitCount === "number"
        ? ` · ${data._hitCount} ${data._hitCount === 1 ? "Eintrag" : "Einträge"}`
        : "";
    baseTitle = `${escapeHtml(data.compName)}: ${escapeHtml(tblLabel)}${hitBadge}`;
  } else if (data.type === "carousel") {
    const pos = data.content?.info_position || "none";
    const posLabels = {
      none: "Nur Karussell",
      right: "Split Rechts",
      left: "Split Links",
      bottom: "Info Darunter",
    };
    baseTitle = `${escapeHtml(data.compName)} (${posLabels[pos] || "Standard"})`;
  } else if (data.type === "popup") {
    const pid = String(data.content?.popup_id || "").trim() || "unbenannt";
    baseTitle = `${escapeHtml(data.compName)}: #${escapeHtml(pid)}`;
  } else {
    baseTitle = escapeHtml(data.compName);
  }

  if (data.presetId) {
    const livePreset = globalPresets.find(
      (p) => Number(p.id) === Number(data.presetId),
    );
    const pName = livePreset?.name || data.presetName || `Preset #${data.presetId}`;
    const isUnlocked = blockId && unlockedPresetBlockIds.has(blockId);
    return `★ Preset: ${escapeHtml(pName)}${isUnlocked ? " (Bearbeitung aktiv)" : ""}`;
  }

  return baseTitle;
}

function buildOverlayInnerHtml(blockId, data) {
  const collapseBtnHtml =
    data.type === "popup"
      ? `<button type="button" class="admin-btn-outline admin-btn-small" onclick="togglePopupEditorCollapse('${blockId}', this)">▾ Einklappen</button>`
      : "";

  let presetBtnsHtml = "";
  if (data.presetId) {
    const isUnlocked = unlockedPresetBlockIds.has(blockId);
    presetBtnsHtml = isUnlocked
      ? `<button type="button" class="admin-btn admin-btn-small" id="syncPresetBtn_${blockId}" onclick="updateLinkedPresetInDb('${blockId}')" title="Änderungen im globalen Preset speichern">★ Preset aktualisieren</button>`
        + `<button type="button" class="admin-btn-outline admin-btn-small" onclick="detachPreset('${blockId}')" title="Verknüpfung zum Preset lösen">Entkoppeln</button>`
      : `<button type="button" class="admin-btn-outline admin-btn-small" onclick="detachPreset('${blockId}')" title="Verknüpfung zum Preset lösen">Entkoppeln</button>`;
  } else {
    presetBtnsHtml = `<button type="button" class="admin-btn-outline admin-btn-small" onclick="openSavePresetModal('${blockId}')" title="Als Preset speichern">★</button>`;
  }

  return `
    <span>${getBlockOverlayTitle(data, blockId)}</span>
    ${collapseBtnHtml}
    ${presetBtnsHtml}
    <button type="button" class="admin-btn-outline admin-btn-small" onclick="openBlockEditor('${blockId}')">Bearbeiten</button>
    <button type="button" class="admin-btn-delete admin-btn-small" onclick="removeBlock('${blockId}')">✕</button>
  `;
}

function refreshBlockOverlay(blockId) {
  const data = pageBlocksData[blockId];
  const overlayEl = document.querySelector(`#${blockId} > .editor-block-overlay`);
  if (data && overlayEl) {
    overlayEl.innerHTML = buildOverlayInnerHtml(blockId, data);
  }
}

function findLinkedPresetAncestor(blockId) {
  let el = document.getElementById(blockId);
  while (el) {
    const d = pageBlocksData[el.id];
    if (d && d.presetId) {
      const livePreset = globalPresets.find(
        (p) => Number(p.id) === Number(d.presetId),
      );
      return {
        presetBlockId: el.id,
        presetId: Number(d.presetId),
        presetName: livePreset?.name || d.presetName || `Preset #${d.presetId}`,
      };
    }
    el = el.parentElement
      ? el.parentElement.closest(".editor-block-wrapper")
      : null;
  }
  return null;
}

function ensurePresetEditable(blockId, onAllowed) {
  const linked = findLinkedPresetAncestor(blockId);
  if (!linked || unlockedPresetBlockIds.has(linked.presetBlockId)) {
    onAllowed();
    return;
  }

  if (window.FilmrauschGuard && typeof window.FilmrauschGuard.confirmPresetEdit === "function") {
    window.FilmrauschGuard.confirmPresetEdit({
      title: `★ Verknüpftes Preset: „${linked.presetName}“`,
      message: `Dieses Element gehört zum verknüpften Preset „${linked.presetName}“. Wenn du es bearbeitest, wird das Preset beim Speichern für alle verknüpften Seiten aktualisiert – oder du entkoppelst es für lokale Änderungen.`,
      detachLabel: "Preset entkoppeln",
      editLabel: "★ Preset bearbeiten",
      onDetach: () => {
        detachPreset(linked.presetBlockId);
        onAllowed();
      },
      onEditPreset: () => {
        unlockedPresetBlockIds.add(linked.presetBlockId);
        const rootEl = document.getElementById(linked.presetBlockId);
        if (rootEl) rootEl.classList.add("is-preset-unlocked");
        refreshBlockOverlay(linked.presetBlockId);
        onAllowed();
      },
    });
  } else {
    unlockedPresetBlockIds.add(linked.presetBlockId);
    onAllowed();
  }
}

function togglePopupEditorCollapse(blockId, btnEl) {
  const wrapperEl = document.getElementById(blockId);
  if (!wrapperEl) return;
  const collapsed = wrapperEl.classList.toggle("is-collapsed-popup");
  if (btnEl) {
    btnEl.innerText = collapsed ? "▸ Ausklappen" : "▾ Einklappen";
  }
}

function normalizeCarouselContent(rawContent) {
  const c =
    rawContent && typeof rawContent === "object" && !Array.isArray(rawContent)
      ? { ...rawContent }
      : {};
  if (c.title === undefined) c.title = "";
  if (!["none", "right", "left", "bottom"].includes(c.info_position)) {
    c.info_position = "none";
  }
  if (c.autoplay === undefined) c.autoplay = 1;
  if (c.interval === undefined || c.interval === "") c.interval = 4;
  if (c.show_dots === undefined) c.show_dots = 1;
  if (c.mobile_sheet === undefined) c.mobile_sheet = 1;
  return c;
}

function renderContainerDropzonesHtml(blockId, data) {
  if (data.type === "carousel") {
    const infoPos = data.content?.info_position || "none";
    const titleVal = String(data.content?.title || "").trim();
    const showDots = Number(data.content?.show_dots ?? 1) === 1;
    const classesStr = (data.classes || []).join(" ");

    return `
      <div class="editor-carousel-shell pos-${escapeHtml(infoPos)} ${escapeHtml(classesStr)}" id="carousel_shell_${blockId}">
        <div class="editor-carousel-main-col">
          <h2 class="editor-carousel-heading" id="carousel_heading_${blockId}" style="${titleVal ? "" : "display:none;"}">${escapeHtml(titleVal)}</h2>
          <div class="editor-slot-caption">Karussell-Slides</div>
          <div class="editor-dropzone editor-carousel-slides-dz" id="dropzone_${blockId}"></div>
          <div class="editor-carousel-dots" id="carousel_dots_${blockId}" style="${showDots ? "" : "display:none;"}">
            <span class="dot active"></span><span class="dot"></span><span class="dot"></span>
          </div>
        </div>
        <div class="editor-carousel-info-col" id="carousel_info_col_${blockId}">
          <div class="editor-slot-caption">Begleit-Datenfeld (aktiv zum Slide)</div>
          <div class="editor-dropzone editor-carousel-info-dz" id="dropzone_info_${blockId}"></div>
        </div>
      </div>
    `;
  }

  return `<div class="editor-dropzone ${(data.classes || []).join(" ")}" id="dropzone_${blockId}"></div>`;
}

function syncCarouselEditorShell(blockId) {
  const data = pageBlocksData[blockId];
  if (!data || data.type !== "carousel") return;

  const shell = document.getElementById(`carousel_shell_${blockId}`);
  const heading = document.getElementById(`carousel_heading_${blockId}`);
  const dots = document.getElementById(`carousel_dots_${blockId}`);

  const infoPos = data.content?.info_position || "none";
  const titleVal = String(data.content?.title || "").trim();
  const showDots = Number(data.content?.show_dots ?? 1) === 1;

  if (shell) {
    shell.className = `editor-carousel-shell pos-${infoPos} ${(data.classes || []).join(" ")}`;
  }
  if (heading) {
    heading.innerText = titleVal;
    heading.style.display = titleVal ? "" : "none";
  }
  if (dots) {
    dots.style.display = showDots ? "" : "none";
  }
  refreshBlockOverlayTitle(blockId);
}

function refreshBlockOverlayTitle(blockId) {
  const data = pageBlocksData[blockId];
  const overlaySpan = document.querySelector(
    `#${blockId} > .editor-block-overlay > span`,
  );
  if (data && overlaySpan) {
    overlaySpan.innerHTML = getBlockOverlayTitle(data, blockId);
  }
}

// ==========================================
// CONTEXT-AWARE MAGIC LINKS (SCHRITT 4.4)
// ==========================================

function findParentQueryLoop(blockId) {
  const blockEl = document.getElementById(blockId);
  if (!blockEl) return null;

  let ancestor = blockEl.parentElement
    ? blockEl.parentElement.closest(".editor-block-wrapper")
    : null;

  while (ancestor) {
    const ancestorData = pageBlocksData[ancestor.id];
    if (ancestorData && ancestorData.type === "queryLoop") {
      return {
        loopBlockId: ancestor.id,
        loopData: ancestorData,
      };
    }
    ancestor = ancestor.parentElement
      ? ancestor.parentElement.closest(".editor-block-wrapper")
      : null;
  }

  return null;
}

function getMagicLinkContext(blockId) {
  const parentLoop = findParentQueryLoop(blockId);
  if (!parentLoop) {
    return {
      inLoop: false,
      loopBlockId: null,
      table: null,
      tableLabel: null,
      loopOptions: {},
      globalOptions: GLOBAL_MAGIC_LINK_OPTIONS,
    };
  }

  const loopData = parentLoop.loopData;
  loopData.content = loopData.content || {};
  loopData.content.query_config = normalizeQueryConfig(
    loopData.content.query_config,
  );

  const table = loopData.content.query_config.table;
  const tableSchema =
    table && globalDbSchema[table] ? globalDbSchema[table] : null;
  const loopOptions = {};

  if (tableSchema && tableSchema.columns) {
    for (const col of Object.values(tableSchema.columns)) {
      loopOptions[`{{${col.name}}}`] = `${col.label} (${col.name})`;
    }
  }

  return {
    inLoop: true,
    loopBlockId: parentLoop.loopBlockId,
    table: table,
    tableLabel: tableSchema ? tableSchema.label : table,
    loopOptions: loopOptions,
    globalOptions: GLOBAL_MAGIC_LINK_OPTIONS,
  };
}

function pickDefaultMagicLink(context, fieldKey, fieldType) {
  const loopOpts = context.loopOptions || {};
  const loopKeys = Object.keys(loopOpts);

  if (context.inLoop && loopKeys.length > 0) {
    // 1. Exakter Namens-Treffer (z. B. Feld "title" -> "{{title}}" oder "video_url" -> "{{video_url}}")
    if (loopOpts[`{{${fieldKey}}}`]) {
      return `{{${fieldKey}}}`;
    }
    // 2. Sinnvolle Typ-Präferenz innerhalb der aktuellen Tabelle (ohne hartcodierte Pflicht)
    if (fieldKey === "credits_source" && loopOpts["{{credits}}"]) {
      return "{{credits}}";
    }
    if (fieldType === "sMediaId") {
      if (loopOpts["{{poster_image_id}}"]) return "{{poster_image_id}}";
      if (loopOpts["{{cover_image_id}}"]) return "{{cover_image_id}}";
    }
    if (fieldType === "mMediaId" && loopOpts["{{gallery_json}}"]) {
      return "{{gallery_json}}";
    }
    if (
      (fieldType === "textarea" || fieldType === "wysiwyg") &&
      loopOpts["{{description}}"]
    ) {
      return "{{description}}";
    }
    if (fieldType === "url" && loopOpts["{{slug}}"]) {
      return "{{slug}}";
    }
    if (loopOpts["{{title}}"]) {
      return "{{title}}";
    }
    return loopKeys[0];
  }

  return Object.keys(context.globalOptions)[0] || "{{page.title}}";
}

// ==========================================
// SORTABLEJS DRAG & DROP
// ==========================================

const sortableOptions = {
  group: "shared",
  animation: 150,
  ghostClass: "sortable-ghost",
  fallbackOnBody: true,
  swapThreshold: 0.65,
  filter: ".query-loop-ghost-item, .query-loop-empty-notice, .query-loop-filter-preview",

  onStart: function (evt) {
    document.body.classList.add("is-dragging");
    // Merke den bisherigen Eltern-Loop vor dem Verschieben, damit dieser bei Bedarf aktualisiert wird
    if (evt && evt.item && evt.item.id) {
      const prevLoop = findParentQueryLoop(evt.item.id);
      evt.item.dataset.prevLoopId = prevLoop ? prevLoop.loopBlockId : "";
    }
  },
  onEnd: function (evt) {
    document.body.classList.remove("is-dragging");
    document
      .querySelectorAll(".sortable-dragover")
      .forEach((el) => el.classList.remove("sortable-dragover"));

    // Falls Blöcke verschoben wurden, Vorschau, Quell-/Ziel-QueryLoop und geöffnetes Panel aktualisieren
    if (evt && evt.item && evt.item.id && pageBlocksData[evt.item.id]) {
      const prevLoopId = evt.item.dataset.prevLoopId || "";
      delete evt.item.dataset.prevLoopId;

      refreshSubtreePreviews(evt.item.id);

      const newLoop = findParentQueryLoop(evt.item.id);
      if (prevLoopId && pageBlocksData[prevLoopId]) {
        updateQueryLoopClones(prevLoopId);
      }
      if (newLoop && newLoop.loopBlockId !== prevLoopId) {
        updateQueryLoopClones(newLoop.loopBlockId);
      } else if (newLoop && newLoop.loopBlockId === prevLoopId) {
        // Reihenfolge innerhalb desselben Loops geändert -> Klone neu anordnen
        updateQueryLoopClones(newLoop.loopBlockId);
      }
    }

    const activeEditId = document.getElementById("currentEditBlockId")?.value;
    if (
      activeEditId &&
      pageBlocksData[activeEditId] &&
      document.getElementById("panelViewEditor")?.style.display === "flex"
    ) {
      openBlockEditor(activeEditId);
    }
  },
  onMove: function (evt) {
    document
      .querySelectorAll(".sortable-dragover")
      .forEach((el) => el.classList.remove("sortable-dragover"));
    evt.to.classList.add("sortable-dragover");

    if (
      evt.related &&
      (evt.related.classList.contains("query-loop-ghost-item") ||
        evt.related.classList.contains("query-loop-empty-notice"))
    ) {
      return false;
    }
  },
  onAdd: function (evt) {
    const item = evt.item;
    if (item.classList.contains("component-add-btn")) {
      createNewBlock(
        item.getAttribute("data-component-id"),
        item.getAttribute("data-schema"),
        item.innerText.replace("+", "").trim(),
        item,
        evt.to,
      );
    } else if (item.classList.contains("preset-add-btn")) {
      const presetId = parseInt(item.getAttribute("data-preset-id") || "0", 10);
      insertPresetById(presetId, item, evt.to);
    }
  },
};

document
  .querySelectorAll("#componentsList .component-group-body:not(.presets-list)")
  .forEach((groupBody) => {
    new Sortable(groupBody, {
      group: { name: "shared", pull: "clone", put: false },
      sort: false,
      animation: 150,
    });
  });

const presetsListEl = document.getElementById("presetsList");
if (presetsListEl) {
  new Sortable(presetsListEl, {
    group: { name: "shared", pull: "clone", put: false },
    sort: false,
    animation: 150,
    filter: ".presets-empty-hint, .preset-delete-btn",
  });
}
new Sortable(canvas, sortableOptions);

// Einklapp-Zustand der Baustein-Kategorien dauerhaft pro Browser merken
const PB_COLLAPSE_STORAGE_KEY = "fr_pb_collapsed_groups";

function loadCollapsedComponentGroups() {
  let collapsed = [];
  try {
    collapsed = JSON.parse(localStorage.getItem(PB_COLLAPSE_STORAGE_KEY) || "[]");
  } catch (e) {
    collapsed = [];
  }
  if (!Array.isArray(collapsed)) return;
  collapsed.forEach((key) => {
    const grp = document.querySelector(`.component-group[data-group-key="${key}"]`);
    if (grp) grp.classList.add("is-collapsed");
  });
}

function toggleComponentGroup(groupKey) {
  const grp = document.querySelector(`.component-group[data-group-key="${groupKey}"]`);
  if (!grp) return;
  grp.classList.toggle("is-collapsed");

  const collapsedKeys = Array.from(
    document.querySelectorAll("#componentsList .component-group.is-collapsed"),
  )
    .map((el) => el.getAttribute("data-group-key"))
    .filter(Boolean);
  try {
    localStorage.setItem(PB_COLLAPSE_STORAGE_KEY, JSON.stringify(collapsedKeys));
  } catch (e) {}
}
loadCollapsedComponentGroups();

document.querySelectorAll(".component-add-btn").forEach((btn) => {
  btn.addEventListener("click", function () {
    createNewBlock(
      this.getAttribute("data-component-id"),
      this.getAttribute("data-schema"),
      this.innerText.replace("+", "").trim(),
    );
  });
});

// ==========================================
// BLOCK-ERSTELLUNG & BAUM-VERWALTUNG
// ==========================================

function createNewBlock(
  compId,
  schemaString,
  compName,
  replaceElement = null,
  targetContainer = canvas,
) {
  let schema = {};
  try {
    if (schemaString) schema = JSON.parse(schemaString);
  } catch (e) {}

  const blockId = "block_" + Math.random().toString(36).substr(2, 9);
  const blockType = schema.type || "text";
  const isContainer = CONTAINER_TYPES.includes(blockType);
  const initialClasses = getDefaultClasses(schema);
  let initialContent = getDefaultContent(schema);
  if (blockType === "queryLoop") {
    initialContent.query_config = createDefaultQueryConfig(null, true);
  } else if (blockType === "carousel") {
    initialContent = normalizeCarouselContent({});
  } else if (blockType === "popup") {
    initialContent = {
      popup_id: "popup_" + Math.random().toString(36).substr(2, 5),
      title: "",
    };
  } else if (blockType === "button") {
    initialContent = {
      text: "Mehr erfahren",
      action: normalizeActionConfig(null, {}),
    };
  } else if (blockType === "video") {
    initialContent = {
      video_url: "",
      cover_media_id: "",
      title: "",
      mode: "player",
      show_sound_btn: 0,
    };
  } else if (blockType === "projectCard") {
    initialContent = {
      project_id: "",
      action: normalizeActionConfig(null, {}),
    };
  }

  pageBlocksData[blockId] = {
    compId: compId,
    compName: compName,
    schema: schema,
    type: blockType,
    content: initialContent,
    classes: initialClasses,
  };

  const wrapper = document.createElement("div");
  wrapper.className = `editor-block-wrapper ${isContainer ? "is-container" : "is-atom"}${blockType === "queryLoop" ? " is-query-loop" : ""}${blockType === "carousel" ? " is-carousel" : ""}${blockType === "popup" ? " is-popup" : ""}`;
  wrapper.id = blockId;

  const dropzoneHtml = isContainer
    ? renderContainerDropzonesHtml(blockId, pageBlocksData[blockId])
    : "";

  const collapseBtnHtml =
    blockType === "popup"
      ? `<button type="button" class="admin-btn-outline admin-btn-small" onclick="togglePopupEditorCollapse('${blockId}', this)">▾ Einklappen</button>`
      : "";

  wrapper.innerHTML = `
        <div class="editor-block-overlay">
            <span>${getBlockOverlayTitle(pageBlocksData[blockId])}</span>
            ${collapseBtnHtml}
            <button type="button" class="admin-btn-outline admin-btn-small" onclick="openSavePresetModal('${blockId}')" title="Als Preset speichern">★</button>
            <button class="admin-btn-outline admin-btn-small" onclick="openBlockEditor('${blockId}')">Bearbeiten</button>
            <button class="admin-btn-delete admin-btn-small" onclick="removeBlock('${blockId}')">✕</button>
        </div>
        <div class="editor-block-preview" id="preview_${blockId}">
            <div style="padding: 20px; text-align: center; color: white;">Lade Vorschau...</div>
        </div>
        ${dropzoneHtml}
    `;

  canvas.classList.remove("is-empty");

  if (replaceElement && replaceElement.parentNode) {
    replaceElement.parentNode.replaceChild(wrapper, replaceElement);
  } else {
    targetContainer.appendChild(wrapper);
  }

  if (isContainer) {
    new Sortable(
      document.getElementById(`dropzone_${blockId}`),
      sortableOptions,
    );
    if (blockType === "carousel") {
      const infoDz = document.getElementById(`dropzone_info_${blockId}`);
      if (infoDz) {
        new Sortable(infoDz, sortableOptions);
      }
    }
  }

  updateBlockPreview(blockId);
  if (blockType === "queryLoop") {
    updateQueryLoopClones(blockId);
  } else {
    const parentLoop = findParentQueryLoop(blockId);
    if (parentLoop) {
      updateQueryLoopClones(parentLoop.loopBlockId);
    }
  }
  openBlockEditor(blockId);
}

function getDefaultContent(schema) {
  const defaults = {};
  if (schema && schema.content) {
    for (const key in schema.content) {
      const fieldConfig = schema.content[key];
      if (
        fieldConfig &&
        typeof fieldConfig === "object" &&
        fieldConfig.type === "select" &&
        fieldConfig.options
      ) {
        const optKeys = Object.keys(fieldConfig.options);
        if (optKeys.length > 0) {
          defaults[key] =
            fieldConfig.default !== undefined
              ? String(fieldConfig.default)
              : optKeys[0];
        }
      }
    }
  }
  return defaults;
}

function getDefaultClasses(schema) {
  const classes = [];
  if (schema.styles) {
    for (const key in schema.styles) {
      const styleConfig = schema.styles[key];

      if (styleConfig.type === "select" && styleConfig.options) {
        const options = Object.keys(styleConfig.options);
        if (options.length > 0 && options[0] !== "") {
          classes.push(...options[0].split(" "));
        }
      }
    }
  }
  return classes;
}

// ==========================================
// QUERY BUILDER RENDERING & EVENTS (SCHRITT 4.3)
// ==========================================

function renderQueryFilterRowsHtml(blockId, fieldKey, cfg) {
  const columns = globalDbSchema[cfg.table]?.columns || {};
  const colEntries = Object.values(columns);

  if (!cfg.filters || cfg.filters.length === 0) {
    return `<div class="qb-empty-filters">Keine Filter gesetzt (alle Einträge werden geladen).</div>`;
  }

  return cfg.filters
    .map((filter, idx) => {
      const selectedCol = columns[filter.column]
        ? filter.column
        : colEntries[0]?.name || "";
      const colType = columns[selectedCol]?.type || "string";
      const operators = getOperatorsForUiType(colType);

      const colOptionsHtml = colEntries
        .map(
          (c) =>
            `<option value="${escapeHtml(c.name)}" ${c.name === selectedCol ? "selected" : ""}>${escapeHtml(c.label)}</option>`,
        )
        .join("");

      let bottomRowHtml = "";

      if (colType === "boolean") {
        const isChecked = Number(filter.value) === 1;
        bottomRowHtml = `
          <span class="qb-fixed-op" title="Operator fest auf Gleichheit (=) gesetzt">=</span>
          <label class="admin-toggle-label qb-bool-toggle">
            <input type="checkbox" class="admin-toggle-slider" ${isChecked ? "checked" : ""} onchange="onQueryFilterBoolChange('${blockId}', '${fieldKey}', ${idx}, this.checked)">
            <span id="qb_bool_lbl_${blockId}_${fieldKey}_${idx}" class="text-sm">${isChecked ? "Ja (1)" : "Nein (0)"}</span>
          </label>
        `;
      } else {
        const opOptionsHtml = operators
          .map(
            (op) =>
              `<option value="${escapeHtml(op.value)}" ${op.value === filter.operator ? "selected" : ""}>${escapeHtml(op.label)}</option>`,
          )
          .join("");

        const inputType =
          colType === "number"
            ? "number"
            : colType === "date"
              ? "date"
              : "text";
        const stepAttr = colType === "number" ? 'step="any"' : "";
        const placeholder =
          colType === "string"
            ? 'placeholder="Wert..."'
            : colType === "number"
              ? 'placeholder="0"'
              : "";

        bottomRowHtml = `
          <select class="admin-input qb-op-select" onchange="onQueryFilterOperatorChange('${blockId}', '${fieldKey}', ${idx}, this.value)">
            ${opOptionsHtml}
          </select>
          <input type="${inputType}" ${stepAttr} ${placeholder} class="admin-input qb-val-input" value="${escapeHtml(filter.value ?? "")}" oninput="onQueryFilterValueChange('${blockId}', '${fieldKey}', ${idx}, this.value)">
        `;
      }

      return `
        <div class="qb-filter-item">
          <div class="qb-filter-top">
            <select class="admin-input" onchange="onQueryFilterColumnChange('${blockId}', '${fieldKey}', ${idx}, this.value)">
              ${colOptionsHtml}
            </select>
            <button type="button" class="qb-remove-filter-btn" onclick="removeQueryFilter('${blockId}', '${fieldKey}', ${idx})" title="Filter entfernen">✕</button>
          </div>
          <div class="qb-filter-bottom">
            ${bottomRowHtml}
          </div>
        </div>
      `;
    })
    .join("");
}

function renderQueryBuilderHtml(blockId, fieldKey) {
  const data = pageBlocksData[blockId];
  data.content[fieldKey] = normalizeQueryConfig(data.content[fieldKey]);
  const cfg = data.content[fieldKey];

  const tableEntries = Object.entries(globalDbSchema);
  if (tableEntries.length === 0) {
    return `<div class="query-builder-card"><p class="td-muted text-sm">Keine freigegebenen Tabellen im Datenbank-Schema verfügbar.</p></div>`;
  }

  const tableOptionsHtml = tableEntries
    .map(
      ([tblName, tblInfo]) =>
        `<option value="${escapeHtml(tblName)}" ${tblName === cfg.table ? "selected" : ""}>${escapeHtml(tblInfo.label)}</option>`,
    )
    .join("");

  const columns = globalDbSchema[cfg.table]?.columns || {};
  const orderColOptionsHtml = Object.values(columns)
    .map(
      (c) =>
        `<option value="${escapeHtml(c.name)}" ${c.name === cfg.orderBy ? "selected" : ""}>${escapeHtml(c.label)}</option>`,
    )
    .join("");

  const limitVal = cfg.limit !== null ? escapeHtml(cfg.limit) : "";

  return `
    <div class="query-builder-card" id="qb_card_${blockId}_${fieldKey}">
      <div class="qb-field-group">
        <span class="qb-sublabel">Tabelle / Quelle</span>
        <select class="admin-input" onchange="onQueryTableChange('${blockId}', '${fieldKey}', this.value)">
          ${tableOptionsHtml}
        </select>
      </div>

      <div class="qb-field-group">
        <span class="qb-sublabel">Sortierung</span>
        <div class="qb-sort-row">
          <select class="admin-input qb-order-col" onchange="onQueryOrderChange('${blockId}', '${fieldKey}', 'orderBy', this.value)">
            ${orderColOptionsHtml}
          </select>
          <select class="admin-input qb-order-dir" onchange="onQueryOrderChange('${blockId}', '${fieldKey}', 'orderDir', this.value)">
            <option value="DESC" ${cfg.orderDir === "DESC" ? "selected" : ""}>DESC ↓</option>
            <option value="ASC" ${cfg.orderDir === "ASC" ? "selected" : ""}>ASC ↑</option>
          </select>
        </div>
      </div>

      <div class="qb-field-group">
        <span class="qb-sublabel">Limit (Max. Einträge)</span>
        <input type="number" min="1" step="1" class="admin-input" placeholder="Unbegrenzt" value="${limitVal}" oninput="onQueryLimitChange('${blockId}', '${fieldKey}', this.value)">
      </div>

      <div class="qb-field-group">
        <span class="qb-sublabel">Filter-Bedingungen</span>
        <div class="qb-filters-list" id="qb_filters_${blockId}_${fieldKey}">
          ${renderQueryFilterRowsHtml(blockId, fieldKey, cfg)}
        </div>
        <button type="button" class="qb-add-filter-btn" onclick="addQueryFilter('${blockId}', '${fieldKey}')">+ Filter hinzufügen</button>
      </div>
    </div>
  `;
}

const loopCloneRequestSeq = {};

/**
 * Ermittelt, in welcher Dropzone die Query-Loop-Wiederholungen gerendert werden:
 * Liegt genau ein Layout-Container (z. B. Flex-Box oder Grid) direkt im Query Loop,
 * dient dessen Dropzone als Anordnungs-Container und SEINE Kinder werden pro Datensatz wiederholt!
 */
function resolveLoopRenderTarget(loopBlockId) {
  const loopDropzone = document.getElementById(`dropzone_${loopBlockId}`);
  if (!loopDropzone) return null;

  const directWrappers = Array.from(loopDropzone.children).filter(
    (el) =>
      el.classList.contains("editor-block-wrapper") &&
      !el.classList.contains("is-popup"),
  );

  if (directWrappers.length === 1) {
    const wrapperId = directWrappers[0].id;
    const wrapperData = pageBlocksData[wrapperId];
    if (wrapperData && LOOP_LAYOUT_WRAPPER_TYPES.includes(wrapperData.type)) {
      const innerDropzone = document.getElementById(`dropzone_${wrapperId}`);
      if (innerDropzone) {
        return {
          targetDropzone: innerDropzone,
          layoutWrapperId: wrapperId,
          isCarouselWrapper: wrapperData.type === "carousel",
          itemTemplates: buildTree(innerDropzone),
        };
      }
    }
  }

  return {
    targetDropzone: loopDropzone,
    layoutWrapperId: null,
    isCarouselWrapper: false,
    itemTemplates: buildTree(loopDropzone),
  };
}

function clearLoopClonesInDom(loopBlockId) {
  const loopRoot = document.getElementById(loopBlockId);
  if (!loopRoot) return;

  loopRoot
    .querySelectorAll(".query-loop-ghost-item, .query-loop-empty-notice, .query-loop-filter-preview")
    .forEach((el) => {
      // Nur Elemente entfernen, die zu DIESEM Query Loop gehören (verschachtelte Loops schützen)
      const closestLoop = el.closest(".editor-block-wrapper.is-query-loop");
      if (!closestLoop || closestLoop.id === loopBlockId) {
        el.remove();
      }
    });
}

async function updateQueryLoopClones(loopBlockId) {
  const loopData = pageBlocksData[loopBlockId];
  const target = resolveLoopRenderTarget(loopBlockId);
  if (!loopData || loopData.type !== "queryLoop" || !target) return;

  const seq = (loopCloneRequestSeq[loopBlockId] || 0) + 1;
  loopCloneRequestSeq[loopBlockId] = seq;

  const { targetDropzone, layoutWrapperId, isCarouselWrapper, itemTemplates } =
    target;

  try {
    const response = await fetch("api_preview.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        action: "preview_query_loop",
        query_config: loopData.content?.query_config || {},
        show_filter_bar: loopData.content?.show_filter_bar ? 1 : 0,
        filter_column: loopData.content?.filter_column || "category",
        filter_all_label: loopData.content?.filter_all_label || "",
        children: itemTemplates,
        is_carousel: !!isCarouselWrapper,
        page_id: typeof PAGE_ID !== "undefined" ? PAGE_ID : 0,
      }),
    });

    const result = await response.json();

    // Veraltete Antworten verwerfen, falls in der Zwischenzeit erneut gefiltert wurde
    if (loopCloneRequestSeq[loopBlockId] !== seq) return;
    if (!result || !result.success) return;

    loopData._hitCount = typeof result.count === "number" ? result.count : 0;
    refreshBlockOverlayTitle(loopBlockId);

    // Falls ein Karussell im Loop liegt, Punkte-Indikatoren passend zur Trefferzahl aktualisieren
    if (isCarouselWrapper && layoutWrapperId) {
      const dotsEl = document.getElementById(
        `carousel_dots_${layoutWrapperId}`,
      );
      if (dotsEl) {
        const dotCount = Math.max(1, result.count || 1);
        dotsEl.innerHTML = Array.from(
          { length: dotCount },
          (_, i) => `<span class="dot ${i === 0 ? "active" : ""}"></span>`,
        ).join("");
      }
    }

    // Alte generierte Wiederholungen & Hinweise im gesamten Loop bereinigen
    clearLoopClonesInDom(loopBlockId);

    // Filter-Leisten-Vorschau direkt oben im Query-Loop-Canvas einblenden, wenn aktiviert
    const loopDropzoneEl = document.getElementById(`dropzone_${loopBlockId}`);
    if (loopDropzoneEl && result.filter_bar_html) {
      const fWrap = document.createElement("div");
      fWrap.innerHTML = result.filter_bar_html;
      if (fWrap.firstElementChild) {
        loopDropzoneEl.insertBefore(fWrap.firstElementChild, loopDropzoneEl.firstChild);
      }
    }

    if (itemTemplates.length === 0) {
      return;
    }

    if (result.count === 0) {
      const notice = document.createElement("div");
      notice.className = "query-loop-empty-notice";
      notice.innerHTML =
        "Aktuelle Filter-Einstellung liefert <strong>0 Einträge</strong> in der Datenbank (Vorlage oben bleibt bearbeitbar).";
      targetDropzone.appendChild(notice);
      return;
    }

    if (result.count > 1 && result.clones_html) {
      const temp = document.createElement("div");
      temp.innerHTML = result.clones_html;
      Array.from(temp.children).forEach((cloneEl) => {
        cloneEl.addEventListener("click", (e) => {
          e.stopPropagation();
          const firstTemplateBlock = targetDropzone.querySelector(
            ":scope > .editor-block-wrapper",
          );
          if (firstTemplateBlock && firstTemplateBlock.id) {
            openBlockEditor(firstTemplateBlock.id);
          }
        });
        targetDropzone.appendChild(cloneEl);
      });
    }
  } catch (e) {
    console.error("Fehler beim Aktualisieren der Query-Loop-Wiederholungen:", e);
  }
}

function refreshSubtreePreviews(rootBlockId) {
  const rootEl = document.getElementById(rootBlockId);
  if (!rootEl) return;

  if (!rootEl.classList.contains("is-container")) {
    updateBlockPreview(rootBlockId);
    return;
  }

  rootEl
    .querySelectorAll(".editor-block-wrapper:not(.is-container)")
    .forEach((childEl) => {
      if (childEl.id && pageBlocksData[childEl.id]) {
        updateBlockPreview(childEl.id);
      }
    });
}

function scheduleBlockPreviewUpdate(blockId) {
  clearTimeout(previewTimeout);
  previewTimeout = setTimeout(() => {
    const data = pageBlocksData[blockId];
    if (!data) return;

    updateBlockPreview(blockId);

    // 1. Wenn der QueryLoop selbst geändert wurde: Vorlagen-Kinder (Treffer #1) + Wiederholungen (#2..#N) aktualisieren
    if (data.type === "queryLoop") {
      refreshSubtreePreviews(blockId);
      updateQueryLoopClones(blockId);
      return;
    }

    // 2. Wenn ein Baustein INNERHALB eines QueryLoops geändert wurde (z. B. Stil, Text oder Magic Link):
    // alle generierten Wiederholungen (#2..#N) synchron mitaktualisieren!
    const parentLoop = findParentQueryLoop(blockId);
    if (parentLoop) {
      updateQueryLoopClones(parentLoop.loopBlockId);
    }
  }, 300);
}

function refreshQueryFilterListDom(blockId, fieldKey) {
  const cfg = pageBlocksData[blockId]?.content?.[fieldKey];
  const container = document.getElementById(
    `qb_filters_${blockId}_${fieldKey}`,
  );
  if (cfg && container) {
    container.innerHTML = renderQueryFilterRowsHtml(blockId, fieldKey, cfg);
  }
}

function onQueryTableChange(blockId, fieldKey, newTable) {
  const data = pageBlocksData[blockId];
  if (!data || !globalDbSchema[newTable]) return;

  data.content[fieldKey] = createDefaultQueryConfig(newTable, true);
  refreshBlockOverlayTitle(blockId);
  openBlockEditor(blockId);
  scheduleBlockPreviewUpdate(blockId);
}

function onQueryOrderChange(blockId, fieldKey, prop, value) {
  const cfg = pageBlocksData[blockId]?.content?.[fieldKey];
  if (!cfg) return;

  if (prop === "orderBy") {
    const columns = globalDbSchema[cfg.table]?.columns || {};
    if (columns[value]) cfg.orderBy = value;
  } else if (prop === "orderDir") {
    cfg.orderDir = value === "ASC" ? "ASC" : "DESC";
  }

  scheduleBlockPreviewUpdate(blockId);
}

function onQueryLimitChange(blockId, fieldKey, rawValue) {
  const cfg = pageBlocksData[blockId]?.content?.[fieldKey];
  if (!cfg) return;

  const trimmed = String(rawValue).trim();
  if (trimmed === "") {
    cfg.limit = null;
  } else {
    const parsed = parseInt(trimmed, 10);
    cfg.limit = !Number.isNaN(parsed) && parsed > 0 ? parsed : null;
  }

  scheduleBlockPreviewUpdate(blockId);
}

function addQueryFilter(blockId, fieldKey) {
  const cfg = pageBlocksData[blockId]?.content?.[fieldKey];
  if (!cfg) return;

  const columns = globalDbSchema[cfg.table]?.columns || {};
  const firstCol = Object.values(columns)[0];
  if (!firstCol) return;

  const defaultVal = firstCol.type === "boolean" ? 1 : "";
  cfg.filters.push({
    column: firstCol.name,
    operator: "=",
    value: defaultVal,
  });

  refreshQueryFilterListDom(blockId, fieldKey);
  scheduleBlockPreviewUpdate(blockId);
}

function removeQueryFilter(blockId, fieldKey, filterIndex) {
  const cfg = pageBlocksData[blockId]?.content?.[fieldKey];
  if (!cfg || !Array.isArray(cfg.filters)) return;

  cfg.filters.splice(filterIndex, 1);
  refreshQueryFilterListDom(blockId, fieldKey);
  scheduleBlockPreviewUpdate(blockId);
}

function onQueryFilterColumnChange(blockId, fieldKey, filterIndex, newColumn) {
  const cfg = pageBlocksData[blockId]?.content?.[fieldKey];
  const filter = cfg?.filters?.[filterIndex];
  const colInfo = globalDbSchema[cfg?.table]?.columns?.[newColumn];
  if (!filter || !colInfo) return;

  const prevColInfo = globalDbSchema[cfg.table]?.columns?.[filter.column];
  const allowedOps = getOperatorsForUiType(colInfo.type).map((o) => o.value);

  filter.column = newColumn;
  if (!allowedOps.includes(filter.operator)) {
    filter.operator = allowedOps[0];
  }

  // Bei Wechsel des Datentyps den Eingabewert passend zurücksetzen
  if (!prevColInfo || prevColInfo.type !== colInfo.type) {
    filter.value = colInfo.type === "boolean" ? 1 : "";
  }

  refreshQueryFilterListDom(blockId, fieldKey);
  scheduleBlockPreviewUpdate(blockId);
}

function onQueryFilterOperatorChange(blockId, fieldKey, filterIndex, newOp) {
  const cfg = pageBlocksData[blockId]?.content?.[fieldKey];
  const filter = cfg?.filters?.[filterIndex];
  if (!filter) return;

  const colType =
    globalDbSchema[cfg.table]?.columns?.[filter.column]?.type || "string";
  const allowedOps = getOperatorsForUiType(colType).map((o) => o.value);
  if (allowedOps.includes(newOp)) {
    filter.operator = newOp;
    scheduleBlockPreviewUpdate(blockId);
  }
}

function onQueryFilterBoolChange(blockId, fieldKey, filterIndex, isChecked) {
  const cfg = pageBlocksData[blockId]?.content?.[fieldKey];
  const filter = cfg?.filters?.[filterIndex];
  if (!filter) return;

  filter.operator = "=";
  filter.value = isChecked ? 1 : 0;

  const lbl = document.getElementById(
    `qb_bool_lbl_${blockId}_${fieldKey}_${filterIndex}`,
  );
  if (lbl) {
    lbl.innerText = isChecked ? "Ja (1)" : "Nein (0)";
  }

  scheduleBlockPreviewUpdate(blockId);
}

function onQueryFilterValueChange(blockId, fieldKey, filterIndex, newValue) {
  const cfg = pageBlocksData[blockId]?.content?.[fieldKey];
  const filter = cfg?.filters?.[filterIndex];
  if (!filter) return;

  filter.value = newValue;
  scheduleBlockPreviewUpdate(blockId);
}

// ==========================================
// ACTION ROUTER & POPUPS (SCHRITT 4.6)
// ==========================================

function getAvailablePopupsOnPage() {
  const list = [];
  for (const [bId, bData] of Object.entries(pageBlocksData)) {
    if (bData && bData.type === "popup") {
      const rawId = String(bData.content?.popup_id || "").trim() || bId;
      // Erlaubt auch Magic-Link-Platzhalter wie "projekt-{{id}}" in PopUp-IDs!
      const cleanId = rawId.replace(/[^a-zA-Z0-9_{}.-]/g, "");
      const title = String(bData.content?.title || "").trim();
      list.push({
        id: cleanId || bId,
        label: title ? `#${cleanId || bId} — ${title}` : `#${cleanId || bId}`,
      });
    }
  }
  return list;
}

function normalizeActionConfig(rawAction, fullBlockContent = {}) {
  const defaultPageUrl =
    (Array.isArray(globalCmsPages) && globalCmsPages[0]?.url) || "/index.php";

  if (!rawAction || typeof rawAction !== "object" || Array.isArray(rawAction)) {
    const legacyUrl = String(fullBlockContent?.url || "").trim();
    const legacyNewTab = fullBlockContent?.new_tab ? 1 : 0;

    if (legacyUrl && legacyUrl !== "#") {
      const isExtOrMagic =
        /^https?:\/\//i.test(legacyUrl) ||
        legacyUrl.includes("{{") ||
        legacyUrl.startsWith("mailto:") ||
        legacyUrl.startsWith("tel:");

      if (isExtOrMagic) {
        return {
          mode: "external",
          pageUrl: defaultPageUrl,
          anchor: "",
          url: legacyUrl,
          newTab: legacyNewTab,
          useAperture: 0,
          popupId: "",
        };
      }

      const [pathPart, hashPart] = legacyUrl.split("#");
      const normalizedPath = pathPart
        ? pathPart.startsWith("/")
          ? pathPart
          : "/" + pathPart
        : defaultPageUrl;
      const matchesKnownPage =
        Array.isArray(globalCmsPages) &&
        globalCmsPages.some((p) => p.url === normalizedPath);

      if (matchesKnownPage) {
        return {
          mode: "internal",
          pageUrl: normalizedPath,
          anchor: hashPart ? "#" + hashPart : "",
          url: "",
          newTab: legacyNewTab,
          useAperture: legacyNewTab ? 0 : 1,
          popupId: "",
        };
      }

      return {
        mode: "external",
        pageUrl: defaultPageUrl,
        anchor: "",
        url: legacyUrl,
        newTab: legacyNewTab,
        useAperture: 0,
        popupId: "",
      };
    }

    return {
      mode: "internal",
      pageUrl: defaultPageUrl,
      anchor: "",
      url: "",
      newTab: 0,
      useAperture: 1,
      popupId: "",
    };
  }

  const allowedModes = ["internal", "external", "popup_open", "popup_close", "none"];
  const mode = allowedModes.includes(rawAction.mode)
    ? rawAction.mode
    : "internal";

  return {
    mode: mode,
    pageUrl: String(rawAction.pageUrl || defaultPageUrl),
    anchor: String(rawAction.anchor || ""),
    url: String(rawAction.url || ""),
    newTab: Number(rawAction.newTab) === 1 ? 1 : 0,
    useAperture:
      rawAction.useAperture === undefined
        ? 1
        : Number(rawAction.useAperture) === 1
          ? 1
          : 0,
    popupId: String(rawAction.popupId || ""),
  };
}

function renderActionRouterHtml(blockId, fieldKey, magicContext) {
  const data = pageBlocksData[blockId];
  if (!data.content || typeof data.content !== "object" || Array.isArray(data.content)) {
    data.content = {};
  }
  data.content[fieldKey] = normalizeActionConfig(
    data.content[fieldKey],
    data.content,
  );
  const cfg = data.content[fieldKey];
  const popups = getAvailablePopupsOnPage();

  // Falls popup_open gewählt ist und noch keine popupId gesetzt wurde, automatisch das 1. PopUp vorwählen
  if (cfg.mode === "popup_open" && !cfg.popupId && popups.length > 0) {
    cfg.popupId = popups[0].id;
  }

  let subFieldsHtml = "";

  if (cfg.mode === "internal") {
    const groups = {};
    (globalCmsPages || []).forEach((p) => {
      const grp = p.group || "Seiten";
      if (!groups[grp]) groups[grp] = [];
      groups[grp].push(p);
    });

    let pageOptionsHtml = "";
    for (const [grpName, grpItems] of Object.entries(groups)) {
      pageOptionsHtml += `<optgroup label="${escapeHtml(grpName)}">`;
      for (const p of grpItems) {
        const sel = p.url === cfg.pageUrl ? "selected" : "";
        pageOptionsHtml += `<option value="${escapeHtml(p.url)}" ${sel}>${escapeHtml(p.label)}</option>`;
      }
      pageOptionsHtml += `</optgroup>`;
    }

    subFieldsHtml = `
      <div class="qb-field-group">
        <span class="qb-sublabel">Ziel-Seite</span>
        <select class="admin-input" onchange="onActionRouterFieldChange('${blockId}', '${fieldKey}', 'pageUrl', this.value)">
          ${pageOptionsHtml}
        </select>
      </div>

      <div class="qb-field-group">
        <span class="qb-sublabel">Optionaler Anker / Bereich</span>
        <input type="text" class="admin-input" placeholder="z. B. #frame-5 oder #kontakt" value="${escapeHtml(cfg.anchor)}" oninput="onActionRouterFieldChange('${blockId}', '${fieldKey}', 'anchor', this.value)">
      </div>

      <label class="admin-toggle-label">
        <input type="checkbox" class="admin-toggle-checkbox" ${cfg.newTab ? "checked" : ""} onchange="onActionRouterBoolChange('${blockId}', '${fieldKey}', 'newTab', this.checked)">
        In neuem Tab öffnen
      </label>

      <label class="admin-toggle-label">
        <input type="checkbox" class="admin-toggle-checkbox" ${cfg.useAperture && !cfg.newTab ? "checked" : ""} ${cfg.newTab ? "disabled" : ""} onchange="onActionRouterBoolChange('${blockId}', '${fieldKey}', 'useAperture', this.checked)">
        Cineastischer Blenden-Übergang
      </label>
    `;
  } else if (cfg.mode === "external") {
    const isMagic = isMagicLinkValue(cfg.url);
    const activeCls = isMagic ? "is-active" : "";
    const btnColor = isMagic ? "var(--gold)" : "rgba(255,255,255,0.35)";

    let urlControlHtml = "";
    if (isMagic && magicContext) {
      const loopEntries = Object.entries(magicContext.loopOptions || {});
      const globalEntries = Object.entries(magicContext.globalOptions || {});
      urlControlHtml += `<select class="admin-input" onchange="onActionRouterFieldChange('${blockId}', '${fieldKey}', 'url', this.value)">`;
      if (magicContext.inLoop && loopEntries.length > 0) {
        urlControlHtml += `<optgroup label="${escapeHtml(magicContext.tableLabel)}">`;
        for (const [mlVal, mlLbl] of loopEntries) {
          urlControlHtml += `<option value="${escapeHtml(mlVal)}" ${cfg.url === mlVal ? "selected" : ""}>${escapeHtml(mlLbl)}</option>`;
        }
        urlControlHtml += `</optgroup>`;
      }
      if (globalEntries.length > 0) {
        urlControlHtml += `<optgroup label="Aktuelle Seite">`;
        for (const [mlVal, mlLbl] of globalEntries) {
          urlControlHtml += `<option value="${escapeHtml(mlVal)}" ${cfg.url === mlVal ? "selected" : ""}>${escapeHtml(mlLbl)}</option>`;
        }
        urlControlHtml += `</optgroup>`;
      }
      urlControlHtml += `</select>`;
    } else {
      urlControlHtml = `<input type="text" class="admin-input" placeholder="https://... oder /projekt/{{slug}}" value="${escapeHtml(cfg.url)}" oninput="onActionRouterFieldChange('${blockId}', '${fieldKey}', 'url', this.value)">`;
    }

    subFieldsHtml = `
      <div class="qb-field-group">
        <div style="display: flex; justify-content: space-between; align-items: center;">
          <span class="qb-sublabel">Ziel-URL</span>
          <button type="button" class="magic-link-btn ${activeCls}" style="color: ${btnColor};" onclick="toggleActionUrlMagicLink('${blockId}', '${fieldKey}')" title="Dynamische URL aus Datenbank binden" aria-label="Dynamische URL binden"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"></path><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"></path></svg></button>
        </div>
        ${urlControlHtml}
      </div>

      <label class="admin-toggle-label">
        <input type="checkbox" class="admin-toggle-checkbox" ${cfg.newTab ? "checked" : ""} onchange="onActionRouterBoolChange('${blockId}', '${fieldKey}', 'newTab', this.checked)">
        In neuem Tab öffnen
      </label>
    `;
  } else if (cfg.mode === "popup_open") {
    if (popups.length === 0) {
      subFieldsHtml = `
        <small class="magic-link-hint" style="border-left-color: var(--gold); color: rgba(223,202,155,0.9);">
          Auf dieser Seite liegt noch kein PopUp. Ziehe zuerst den Container <strong>PopUp / Modal</strong> auf die Leinwand.
        </small>
      `;
    } else {
      const popupOpts = popups
        .map(
          (p) =>
            `<option value="${escapeHtml(p.id)}" ${p.id === cfg.popupId ? "selected" : ""}>${escapeHtml(p.label)}</option>`,
        )
        .join("");

      subFieldsHtml = `
        <div class="qb-field-group">
          <span class="qb-sublabel">Welches PopUp öffnen?</span>
          <select class="admin-input" onchange="onActionRouterFieldChange('${blockId}', '${fieldKey}', 'popupId', this.value)">
            ${popupOpts}
          </select>
        </div>
      `;
    }
  } else if (cfg.mode === "popup_close") {
    const popupOpts = popups
      .map(
        (p) =>
          `<option value="${escapeHtml(p.id)}" ${p.id === cfg.popupId ? "selected" : ""}>Gezielt schließen: ${escapeHtml(p.label)}</option>`,
      )
      .join("");

    subFieldsHtml = `
      <div class="qb-field-group">
        <span class="qb-sublabel">Welches PopUp schließen?</span>
        <select class="admin-input" onchange="onActionRouterFieldChange('${blockId}', '${fieldKey}', 'popupId', this.value)">
          <option value="" ${!cfg.popupId ? "selected" : ""}>Aktuell geöffnetes PopUp schließen (Standard)</option>
          ${popupOpts}
        </select>
      </div>
    `;
  }

  return `
    <div class="query-builder-card action-router-card">
      <div class="qb-field-group">
        <span class="qb-sublabel">Aktion bei Klick</span>
        <select class="admin-input" onchange="onActionRouterModeChange('${blockId}', '${fieldKey}', this.value)">
          <option value="internal" ${cfg.mode === "internal" ? "selected" : ""}>Interne Seite öffnen</option>
          <option value="external" ${cfg.mode === "external" ? "selected" : ""}>Externe / Freie URL</option>
          <option value="popup_open" ${cfg.mode === "popup_open" ? "selected" : ""}>PopUp öffnen</option>
          <option value="popup_close" ${cfg.mode === "popup_close" ? "selected" : ""}>✕ PopUp schließen</option>
          <option value="none" ${cfg.mode === "none" ? "selected" : ""}>⊘ Keine Aktion</option>
        </select>
      </div>
      ${subFieldsHtml}
    </div>
  `;
}

function onActionRouterModeChange(blockId, fieldKey, newMode) {
  const data = pageBlocksData[blockId];
  if (!data) return;
  if (!data.content || typeof data.content !== "object" || Array.isArray(data.content)) {
    data.content = {};
  }
  const cfg = normalizeActionConfig(data.content[fieldKey], data.content);
  cfg.mode = newMode;

  if (newMode === "external" && cfg.newTab === 0 && !cfg.url) {
    cfg.newTab = 1;
  }
  if (newMode === "popup_open" && !cfg.popupId) {
    const popups = getAvailablePopupsOnPage();
    if (popups.length > 0) cfg.popupId = popups[0].id;
  }
  if (newMode === "popup_close") {
    cfg.popupId = "";
  }

  data.content[fieldKey] = cfg;
  openBlockEditor(blockId);
  scheduleBlockPreviewUpdate(blockId);
}

function onActionRouterFieldChange(blockId, fieldKey, prop, val) {
  const cfg = pageBlocksData[blockId]?.content?.[fieldKey];
  if (!cfg) return;
  cfg[prop] = val;
  scheduleBlockPreviewUpdate(blockId);
}

function onActionRouterBoolChange(blockId, fieldKey, prop, isChecked) {
  const cfg = pageBlocksData[blockId]?.content?.[fieldKey];
  if (!cfg) return;
  cfg[prop] = isChecked ? 1 : 0;
  if (prop === "newTab") {
    openBlockEditor(blockId);
  }
  scheduleBlockPreviewUpdate(blockId);
}

function toggleActionUrlMagicLink(blockId, fieldKey) {
  const data = pageBlocksData[blockId];
  const cfg = data?.content?.[fieldKey];
  if (!cfg) return;

  if (isMagicLinkValue(cfg.url)) {
    cfg.url = "";
  } else {
    const ctx = getMagicLinkContext(blockId);
    const loopOpts = ctx.loopOptions || {};
    cfg.url =
      loopOpts["{{video_url}}"]
        ? "{{video_url}}"
        : loopOpts["{{slug}}"]
          ? "{{slug}}"
          : pickDefaultMagicLink(ctx, "url", "url");
  }

  openBlockEditor(blockId);
  scheduleBlockPreviewUpdate(blockId);
}

// ==========================================
// EIGENSCHAFTS-PANEL & FORMULAR-GENERATOR
// ==========================================

let previewTimeout = null;
function autoSaveBlockData(blockId) {
  clearTimeout(previewTimeout);
  const data = pageBlocksData[blockId];
  if (!data) return;

  if (!data.content || typeof data.content !== "object" || Array.isArray(data.content)) {
    data.content = {};
  }
  if (data.schema.content) {
    for (const [key, typeDef] of Object.entries(data.schema.content)) {
      const type = typeof typeDef === "object" ? typeDef.type : typeDef;
      if (type === "queryBuilder" || type === "actionRouter") continue;

      const inputEl = document.getElementById(`input_content_${key}`);
      if (inputEl) {
        data.content[key] =
          type === "checkbox" ? (inputEl.checked ? 1 : 0) : inputEl.value;
      }
    }
  }
  if (data.type === "headline" && data.content.level && "tag" in data.content) {
    delete data.content.tag;
  }

  // Universelle Deep-Link-ID speichern (für alle Bausteine außer Section/PopUp, die anchor_id/popup_id nutzen)
  const dlInput = document.getElementById("input_content_deeplink_id");
  if (dlInput) {
    const cleanDl = dlInput.value.trim();
    if (cleanDl !== "") {
      data.content.deeplink_id = cleanDl;
    } else {
      delete data.content.deeplink_id;
    }
  }
  updateInspectorDeeplinkPreview(blockId);

  data.classes = [];
  if (data.schema.styles) {
    for (const [key, styleConfig] of Object.entries(data.schema.styles)) {
      const inputEl = document.getElementById(`input_style_${key}`);
      if (inputEl) {
        if (styleConfig.type === "checkbox") {
          if (inputEl.checked) data.classes.push(inputEl.value);
        } else if (inputEl.value !== "") {
          data.classes.push(...inputEl.value.split(" "));
        }
      }
    }
  }

  if (data.type === "carousel") {
    syncCarouselEditorShell(blockId);
  } else {
    if (data.type === "popup") {
      refreshBlockOverlayTitle(blockId);
    }
    const dropzone = document.getElementById(`dropzone_${blockId}`);
    if (dropzone) {
      const preservedBgClasses =
        data.type === "section"
          ? Array.from(dropzone.classList).filter((c) =>
              [
                "has-bg-media",
                "has-bg-image",
                "has-bg-video",
                "overlay-soft",
                "overlay-medium",
                "overlay-dark",
              ].includes(c),
            )
          : [];
      dropzone.className =
        "editor-dropzone " +
        [...data.classes, ...preservedBgClasses].join(" ").trim();
    }
  }

  scheduleBlockPreviewUpdate(blockId);
}

function saveBlockData() {
  const activeBlockId = document.getElementById("currentEditBlockId")?.value;
  if (activeBlockId && pageBlocksData[activeBlockId]) {
    autoSaveBlockData(activeBlockId);
    clearTimeout(previewTimeout);
    updateBlockPreview(activeBlockId);
  }
}

function renderMagicLinkSelectHtml(blockId, key, currentVal, magicContext) {
  const loopEntries = Object.entries(magicContext.loopOptions || {});
  const globalEntries = Object.entries(magicContext.globalOptions || {});
  const hasMatchInLoop = loopEntries.some(([k]) => k === currentVal);
  const hasMatchInGlobal = globalEntries.some(([k]) => k === currentVal);

  let html = `<select id="input_content_${key}" class="admin-input" onchange="autoSaveBlockData('${blockId}')">`;

  if (currentVal && !hasMatchInLoop && !hasMatchInGlobal) {
    html += `<option value="${escapeHtml(currentVal)}" selected>Nicht im Kontext (${escapeHtml(currentVal)})</option>`;
  }

  if (magicContext.inLoop && loopEntries.length > 0) {
    html += `<optgroup label="${escapeHtml(magicContext.tableLabel)} (Query Loop)">`;
    for (const [mlVal, mlLabel] of loopEntries) {
      const isSelected = currentVal === mlVal ? "selected" : "";
      html += `<option value="${escapeHtml(mlVal)}" ${isSelected}>${escapeHtml(mlLabel)}</option>`;
    }
    html += `</optgroup>`;
  }

  if (globalEntries.length > 0) {
    html += `<optgroup label="Aktuelle Seite (Global)">`;
    for (const [mlVal, mlLabel] of globalEntries) {
      const isSelected = currentVal === mlVal ? "selected" : "";
      html += `<option value="${escapeHtml(mlVal)}" ${isSelected}>${escapeHtml(mlLabel)}</option>`;
    }
    html += `</optgroup>`;
  }

  html += `</select>`;

  if (magicContext.inLoop && loopEntries.length > 0) {
    html += `<small class="magic-link-hint is-connected">Dynamisch verknüpft mit <strong>${escapeHtml(magicContext.tableLabel)}</strong>.</small>`;
  } else {
    html += `<small class="magic-link-hint">Außerhalb eines Query Loops sind globale Seiten-Platzhalter verfügbar. Ziehe den Block in einen <strong>Query Loop</strong>, um Datenbank-Spalten zu binden.</small>`;
  }

  return html;
}

function openBlockEditor(blockId, bypassPresetCheck = false) {
  const wrapperEl = document.getElementById(blockId);
  const data = pageBlocksData[blockId];
  if (!wrapperEl || !data) return;

  if (!bypassPresetCheck) {
    const linked = findLinkedPresetAncestor(blockId);
    if (linked && !unlockedPresetBlockIds.has(linked.presetBlockId)) {
      ensurePresetEditable(blockId, () => openBlockEditor(blockId, true));
      return;
    }
  }

  document
    .querySelectorAll(".editor-block-wrapper")
    .forEach((el) => el.classList.remove("is-editing"));
  wrapperEl.classList.add("is-editing");

  document.getElementById("currentEditBlockId").value = blockId;
  document.getElementById("blockEditorTitle").innerText = data.compName;

  // Kontext für Magic Links einmalig per DOM-Traversal für diesen Block ermitteln
  const magicContext =
    data.type !== "queryLoop" ? getMagicLinkContext(blockId) : null;

  let formFields = "";

  if (data.schema.content && Object.keys(data.schema.content).length > 0) {
    formFields += `<div class="category-header" style="margin-top: 0;">Inhalt</div>`;

    for (const [key, typeDef] of Object.entries(data.schema.content)) {
      const val = data.content[key] !== undefined ? data.content[key] : "";
      const type = typeof typeDef === "object" ? typeDef.type : typeDef;

      let label = "";
      let checkBoxLabel = "";

      if (typeof typeDef === "object" && typeDef.label) {
        label = typeDef.label;
      } else {
        switch (key) {
          case "new_tab":
            checkBoxLabel = "In neuem Tab öffnen";
            break;
          default:
            label = key.replace(/_/g, " ").toUpperCase();
            break;
        }
      }

      // Query Loop / queryBuilder ist kategorisch von Magic Links ausgeschlossen
      const supportsMagicLink =
        data.type !== "queryLoop" && MAGIC_LINK_FIELD_TYPES.includes(type);
      const isMagicLink = supportsMagicLink && isMagicLinkValue(val);

      formFields += `<div class="admin-form-group">`;

      if (supportsMagicLink) {
        const activeClass = isMagicLink ? "is-active" : "";
        const btnColor = isMagicLink ? "var(--gold)" : "rgba(255,255,255,0.35)";
        const btnTitle = isMagicLink
          ? "Dynamische Verknüpfung lösen (statischen Wert eingeben)"
          : magicContext && magicContext.inLoop
            ? `Feld aus "${magicContext.tableLabel}" dynamisch binden`
            : "Dynamischen Platzhalter binden";

        formFields += `
          <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 5px;">
            <label class="admin-label" style="margin: 0;">${escapeHtml(label)}</label>
            <button type="button" class="magic-link-btn ${activeClass}" style="color: ${btnColor};" onclick="toggleMagicLink('${blockId}', '${key}')" title="${escapeHtml(btnTitle)}" aria-label="${escapeHtml(btnTitle)}"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"></path><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"></path></svg></button>
          </div>
        `;
      } else if (type !== "checkbox") {
        formFields += `<label class="admin-label">${escapeHtml(label)}</label>`;
      }

      if (isMagicLink && supportsMagicLink) {
        formFields += renderMagicLinkSelectHtml(
          blockId,
          key,
          val,
          magicContext,
        );
      } else {
        switch (type) {
          case "queryBuilder":
            formFields += renderQueryBuilderHtml(blockId, key);
            break;
          case "actionRouter":
            formFields += renderActionRouterHtml(blockId, key, magicContext);
            break;
          case "text":
          case "url":
          case "number": {
            const inputType = type === "url" ? "text" : type;
            const isVideoUrlField =
              type === "url" && (key === "video_url" || key === "bg_video_url");
            const isAutoLoopProjectField =
              ((data.type === "projectCard" && key === "project_id") ||
                (data.type === "projectCredits" &&
                  (key === "credits_source" || key === "project_id"))) &&
              magicContext &&
              magicContext.inLoop;
            const autoLoopPlaceholder = isAutoLoopProjectField
              ? 'placeholder="Automatisch aus Query Loop"'
              : isVideoUrlField
                ? 'placeholder="YouTube-, Vimeo-URL oder lokales Video wählen"'
                : "";

            if (isVideoUrlField) {
              formFields += `
                <div style="display: flex; gap: 6px; align-items: center;">
                  <input type="${inputType}" id="input_content_${key}" class="admin-input" style="margin: 0; flex: 1;" ${autoLoopPlaceholder} value="${escapeHtml(val)}" oninput="autoSaveBlockData('${blockId}')">
                  <button type="button" class="admin-btn-outline admin-btn-small" style="white-space: nowrap;" onclick="openMediaManager({ mode: 'single', filterType: 'video', returnUrl: true, onSelect: (url) => {
                    document.getElementById('input_content_${key}').value = url;
                    autoSaveBlockData('${blockId}');
                  }})" title="Lokales Video aus Medienbibliothek wählen">Mediathek</button>
                  <button type="button" class="admin-btn-delete admin-btn-small" onclick="document.getElementById('input_content_${key}').value = ''; autoSaveBlockData('${blockId}');" title="Video entfernen">✕</button>
                </div>
              `;
            } else {
              formFields += `<input type="${inputType}" id="input_content_${key}" class="admin-input" ${autoLoopPlaceholder} value="${escapeHtml(val)}" oninput="autoSaveBlockData('${blockId}')">`;
            }

            if (
              ((data.type === "projectCard" && key === "project_id") ||
                (data.type === "projectCredits" && key === "credits_source")) &&
              magicContext &&
              magicContext.inLoop &&
              !val
            ) {
              formFields += `<small class="magic-link-hint is-connected">Lädt automatisch die Daten des jeweiligen Projekts aus dem übergeordneten Query Loop.</small>`;
            }
            break;
          }
          case "textarea":
            formFields += `<textarea id="input_content_${key}" class="admin-input" rows="4" oninput="autoSaveBlockData('${blockId}')">${escapeHtml(val)}</textarea>`;
            break;
          case "sMediaId":
          case "mMediaId": {
            const mode = type === "sMediaId" ? "single" : "multiple";
            formFields += `
              <div style="display: flex; gap: 6px; align-items: center;">
                <input type="text" id="input_content_${key}" class="admin-input" style="margin: 0; flex: 1;" value="${escapeHtml(val)}" readonly placeholder="Kein Medium gewählt" onchange="autoSaveBlockData('${blockId}')">
                <button type="button" class="admin-btn-outline admin-btn-small" onclick="openMediaManager({ mode: '${mode}', filterType: 'image', onSelect: (res) => {
                  document.getElementById('input_content_${key}').value = Array.isArray(res) ? res.join(', ') : res;
                  autoSaveBlockData('${blockId}');
                }})">Wählen</button>
                <button type="button" class="admin-btn-delete admin-btn-small" onclick="document.getElementById('input_content_${key}').value = ''; autoSaveBlockData('${blockId}');" title="Medium entfernen">✕</button>
              </div>
            `;
            break;
          }
          case "checkbox": {
            const checked = val ? "checked" : "";
            formFields += `
              <label class="admin-toggle-label">
                <input type="checkbox" id="input_content_${key}" value="1" class="admin-toggle-checkbox" ${checked} onchange="autoSaveBlockData('${blockId}')">
                ${escapeHtml(checkBoxLabel ? checkBoxLabel : label)}
              </label>
            `;
            break;
          }
          case "select": {
            let effectiveVal = val;
            if (
              (effectiveVal === undefined || effectiveVal === null || effectiveVal === "") &&
              data.type === "headline" &&
              key === "level" &&
              data.content &&
              typeof data.content.tag === "string"
            ) {
              const tagMatch = data.content.tag.trim().match(/^h([1-6])$/i);
              if (tagMatch) {
                effectiveVal = tagMatch[1];
              }
            }
            formFields += `<select id="input_content_${key}" class="admin-input" onchange="autoSaveBlockData('${blockId}')">`;
            for (const [optVal, optLabel] of Object.entries(
              typeDef.options || {},
            )) {
              const isSelected = String(effectiveVal) === String(optVal) ? "selected" : "";
              formFields += `<option value="${escapeHtml(optVal)}" ${isSelected}>${escapeHtml(optLabel)}</option>`;
            }
            formFields += `</select>`;
            break;
          }
          case "wysiwyg":
            formFields += `
              <div style="margin-bottom: 20px;">
                <div id="editor_${key}" class="ci-quill-editor">${val}</div>
              </div>
            `;
            break;
          default:
            break;
        }
      }
      formFields += `</div>`;
    }
  }

  if (data.schema.styles && Object.keys(data.schema.styles).length > 0) {
    formFields += `<div class="category-header">Design & Layout</div>`;

    for (const [key, styleConfig] of Object.entries(data.schema.styles)) {
      formFields += `<div class="admin-form-group">`;

      if (styleConfig.type === "select") {
        formFields += `<label class="admin-label">${escapeHtml(styleConfig.label)}</label>`;
        formFields += `<select id="input_style_${key}" class="admin-input" onchange="autoSaveBlockData('${blockId}')">`;

        // Spezifischste passende Option zuerst prüfen (z. B. "btn btn-outline" vor "btn");
        // falls keine nicht-leere Option passt, wird zuverlässig "" (z. B. "Gestreckt" / "Standard") gewählt!
        const optionKeys = Object.keys(styleConfig.options || {});
        const matchedClassVal = optionKeys
          .filter((cv) => cv !== "")
          .sort(
            (a, b) =>
              b.split(" ").filter(Boolean).length -
              a.split(" ").filter(Boolean).length,
          )
          .find((cv) =>
            cv
              .split(" ")
              .filter(Boolean)
              .every((c) => (data.classes || []).includes(c)),
          );

        for (const [classValue, optionName] of Object.entries(
          styleConfig.options,
        )) {
          const isSelected =
            matchedClassVal !== undefined
              ? classValue === matchedClassVal
              : classValue === "";
          formFields += `<option value="${escapeHtml(classValue)}" ${isSelected ? "selected" : ""}>${escapeHtml(optionName)}</option>`;
        }
        formFields += `</select>`;
      } else if (styleConfig.type === "checkbox") {
        const isChecked = (data.classes || []).includes(styleConfig.classValue);
        formFields += `
          <label class="admin-toggle-label">
            <input type="checkbox" id="input_style_${key}" value="${escapeHtml(styleConfig.classValue)}" class="admin-toggle-checkbox" ${isChecked ? "checked" : ""} onchange="autoSaveBlockData('${blockId}')">
            ${escapeHtml(styleConfig.label)}
          </label>
        `;
      }
      formFields += `</div>`;
    }
  }

  // === UNIVERSELLE DEEP-LINK / ANKER-ID SEKTION (FÜR JEDEN BAUSTEIN) ===
  const dlManagedByField =
    data.type === "section"
      ? "anchor_id"
      : data.type === "popup"
        ? "popup_id"
        : null;
  const currentDlVal = dlManagedByField
    ? (data.content?.[dlManagedByField] ?? "")
    : (data.content?.deeplink_id ?? "");
  const pageSlugRaw = (document.getElementById("topbarPageSlugText")?.innerText || "/").trim();
  const basePagePath = pageSlugRaw === "/home" || pageSlugRaw === "/" ? "/" : pageSlugRaw;
  const previewUrlText = currentDlVal
    ? `${window.location.origin}${basePagePath}#${currentDlVal}`
    : `${window.location.origin}${basePagePath}#deine-id`;

  formFields += `<div class="category-header">Deep-Link (Direkt-URL)</div>`;
  formFields += `<div class="admin-form-group">`;
  if (!dlManagedByField) {
    formFields += `
      <label class="admin-label" for="input_content_deeplink_id">Deep-Link / Anker-ID (optional)</label>
      <input type="text" id="input_content_deeplink_id" class="admin-input" value="${escapeHtml(currentDlVal)}" placeholder="z. B. showreel oder projekt-{{id}}" oninput="autoSaveBlockData('${blockId}')">
      <small class="form-help-text">Erlaubt direktes Anspringen dieses Blocks per URL-Hash (unterstützt auch Magic Links wie <code>{{id}}</code>).</small>
    `;
  } else {
    formFields += `
      <small class="form-help-text" style="display:block;margin-bottom:6px;">
        Nutzt die ${data.type === "popup" ? "PopUp-ID (öffnet das PopUp direkt beim Aufruf!)" : "Anker-ID der Sektion (scrollt direkt hierher)"}.
      </small>
    `;
  }
  formFields += `
    <div style="display:flex;gap:6px;align-items:center;margin-top:8px;">
      <input type="text" id="inspectorDeeplinkPreview" class="admin-input" readonly value="${escapeHtml(previewUrlText)}" style="font-size:0.78rem;opacity:${currentDlVal ? "0.95" : "0.55"};">
      <button type="button" class="admin-btn-outline admin-btn-small" onclick="copyInspectorDeeplink()" style="white-space:nowrap;">Kopieren</button>
    </div>
  </div>`;

  document.getElementById("blockEditorFormArea").innerHTML =
    formFields || '<p class="td-muted">Keine Einstellungen verfügbar.</p>';

  if (!data.content || typeof data.content !== "object" || Array.isArray(data.content)) {
    data.content = {};
  }
  if (data.schema.content) {
    for (const [key, typeDef] of Object.entries(data.schema.content)) {
      const type = typeof typeDef === "object" ? typeDef.type : typeDef;
      if (type === "wysiwyg" && document.getElementById(`editor_${key}`)) {
        const quill = new Quill(`#editor_${key}`, {
          theme: "snow",
          modules: {
            toolbar: [
              ["bold", "italic", "underline", "strike"],
              [{ list: "ordered" }, { list: "bullet" }],
              ["clean"],
            ],
          },
        });

        quill.on("text-change", () => {
          data.content[key] = quill.root.innerHTML;
          scheduleBlockPreviewUpdate(blockId);
        });
      }
    }
  }

  document.getElementById("panelViewComponents").style.display = "none";
  document.getElementById("panelViewEditor").style.display = "flex";
}

function closeBlockEditor() {
  document
    .querySelectorAll(".editor-block-wrapper")
    .forEach((el) => el.classList.remove("is-editing"));

  document.getElementById("panelViewEditor").style.display = "none";
  document.getElementById("panelViewComponents").style.display = "flex";
}

async function syncSectionBackgroundPreview(blockId) {
  const data = pageBlocksData[blockId];
  const dropzone = document.getElementById(`dropzone_${blockId}`);
  if (!data || data.type !== "section" || !dropzone) return;

  const content = data.content || {};
  const bgMediaId = content.bg_media_id || "";
  const bgVideoUrl = String(content.bg_video_url || "").trim();
  const bgOverlay = String(content.bg_overlay || "").trim();

  // Alte Vorschau-Klassen und Video-/Badge-Helfer sauber zurücksetzen
  dropzone.classList.remove(
    "has-bg-media",
    "has-bg-image",
    "has-bg-video",
    "overlay-soft",
    "overlay-medium",
    "overlay-dark",
  );
  dropzone.style.removeProperty("--section-bg-img");
  dropzone
    .querySelectorAll(":scope > .editor-section-bg-video, :scope > .editor-section-bg-badge")
    .forEach((el) => el.remove());

  if (!bgMediaId && !bgVideoUrl) return;

  try {
    const res = await fetch("api_preview.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        action: "resolve_section_bg",
        bg_media_id: bgMediaId,
        bg_video_url: bgVideoUrl,
      }),
    });
    const info = await res.json();
    if (!info || !info.success) return;

    const hasImg = Boolean(info.bg_image_url);
    const hasVid = Boolean(info.video_provider && info.video_provider !== "none");
    if (!hasImg && !hasVid) return;

    dropzone.classList.add("has-bg-media");
    if (hasImg) {
      dropzone.classList.add("has-bg-image");
      dropzone.style.setProperty("--section-bg-img", `url('${info.bg_image_url}')`);
    }
    if (hasVid) {
      dropzone.classList.add("has-bg-video");
      if (info.video_provider === "mp4" && info.video_src) {
        const vid = document.createElement("video");
        vid.className = "editor-section-bg-video";
        vid.src = info.video_src;
        vid.autoplay = true;
        vid.muted = true;
        vid.loop = true;
        vid.playsInline = true;
        dropzone.insertBefore(vid, dropzone.firstChild);
      }
      const badge = document.createElement("div");
      badge.className = "editor-section-bg-badge";
      const soundHint = content.bg_video_sound ? " · Sound-Button" : "";
      badge.innerText = `Hintergrund-Video: ${String(info.video_provider).toUpperCase()}${soundHint}`;
      dropzone.appendChild(badge);
    }
    if (["overlay-soft", "overlay-medium", "overlay-dark"].includes(bgOverlay)) {
      dropzone.classList.add(bgOverlay);
    }
  } catch (err) {
    console.error("Section BG Preview Error:", err);
  }
}

async function updateBlockPreview(blockId) {
  const data = pageBlocksData[blockId];
  const previewContainer = document.getElementById(`preview_${blockId}`);
  if (!data || !previewContainer) return;

  if (data.type === "section") {
    syncSectionBackgroundPreview(blockId);
    return;
  }

  const parentLoop =
    data.type !== "queryLoop" ? findParentQueryLoop(blockId) : null;
  const loopQueryConfig = parentLoop
    ? parentLoop.loopData?.content?.query_config || null
    : null;

  try {
    const response = await fetch("api_preview.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        type: data.type,
        classes: data.classes || [],
        content: data.content || {},
        page_id: typeof PAGE_ID !== "undefined" ? PAGE_ID : 0,
        loop_query_config: loopQueryConfig,
      }),
    });

    const html = await response.text();
    previewContainer.innerHTML = html;
  } catch (error) {
    previewContainer.innerHTML =
      '<p style="color:red; padding: 10px;">Fehler beim Laden der Vorschau.</p>';
    console.error("Preview Error:", error);
  }
}

function removeBlock(blockId) {
  const data = pageBlocksData[blockId];
  const blockLabel = data?.compName ? `„${data.compName}“` : "diesen Block";

  const doRemove = () => {
    const parentLoop = findParentQueryLoop(blockId);
    const wrapperEl = document.getElementById(blockId);
    if (wrapperEl) {
      // Auch verschachtelte Kind-Block-Daten sauber aus dem Speicher räumen
      wrapperEl
        .querySelectorAll(".editor-block-wrapper")
        .forEach((childEl) => delete pageBlocksData[childEl.id]);
      wrapperEl.remove();
    }
    delete pageBlocksData[blockId];

    if (parentLoop && pageBlocksData[parentLoop.loopBlockId]) {
      updateQueryLoopClones(parentLoop.loopBlockId);
    }

    const currentEditId = document.getElementById("currentEditBlockId").value;
    if (!currentEditId || !pageBlocksData[currentEditId]) {
      closeBlockEditor();
    }

    if (canvas.children.length === 0) {
      canvas.classList.add("is-empty");
    }
  };

  const isInnerOfLockedPreset = (() => {
    const linked = findLinkedPresetAncestor(blockId);
    return (
      linked &&
      linked.presetBlockId !== blockId &&
      !unlockedPresetBlockIds.has(linked.presetBlockId)
    );
  })();

  if (isInnerOfLockedPreset) {
    ensurePresetEditable(blockId, () => removeBlock(blockId));
    return;
  }

  if (window.FilmrauschGuard) {
    window.FilmrauschGuard.confirmAction({
      title: "Block entfernen",
      message: `Möchtest du ${blockLabel} (inklusive eventuell enthaltener Unter-Blöcke) wirklich von der Seite entfernen?`,
      confirmLabel: "Entfernen",
      onConfirm: doRemove,
    });
  } else {
    doRemove();
  }
}

function buildTree(dropzoneElement) {
  const blocks = [];
  const children = Array.from(dropzoneElement.children).filter((el) =>
    el.classList.contains("editor-block-wrapper"),
  );

  children.forEach((el) => {
    const blockId = el.id;
    const data = pageBlocksData[blockId];

    const safeContent =
      data.content && typeof data.content === "object" && !Array.isArray(data.content)
        ? data.content
        : {};
    const node = {
      compId: data.compId,
      compName: data.compName,
      type: data.type,
      content: safeContent,
      classes: data.classes || [],
      children: [],
    };
    if (data.presetId) {
      node.presetId = Number(data.presetId);
      if (data.presetName) node.presetName = String(data.presetName);
    }

    if (el.classList.contains("is-container")) {
      const innerDropzone = document.getElementById(`dropzone_${blockId}`);
      if (innerDropzone) {
        node.children = buildTree(innerDropzone);
      }
      if (data.type === "carousel") {
        const infoDropzone = document.getElementById(`dropzone_info_${blockId}`);
        if (infoDropzone) {
          node.infoChildren = buildTree(infoDropzone);
        }
      }
    }
    blocks.push(node);
  });
  return blocks;
}

let lastSavedTreeSnapshot = "[]";
let isPageBuilderInitialized = false;

function getCurrentTreeSnapshot() {
  try {
    return JSON.stringify(buildTree(canvas));
  } catch (e) {
    return lastSavedTreeSnapshot;
  }
}

function isPageBuilderDirty() {
  return isPageBuilderInitialized && getCurrentTreeSnapshot() !== lastSavedTreeSnapshot;
}

async function savePageBlocks() {
  const btn = document.getElementById("savePageContentBtn");
  if (btn) btn.innerText = "Speichert…";

  // 1. Alle in dieser Sitzung entsperrten & verknüpften Presets automatisch global in der DB aktualisieren
  for (const presetBlockId of Array.from(unlockedPresetBlockIds)) {
    if (pageBlocksData[presetBlockId]?.presetId && document.getElementById(presetBlockId)) {
      await updateLinkedPresetInDb(presetBlockId, true);
    }
  }

  const jsonTree = buildTree(canvas);
  const snapshotBeforeSave = JSON.stringify(jsonTree);

  try {
    const response = await fetch("api_blocks.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        page_id: PAGE_ID,
        tree: jsonTree,
      }),
    });

    const result = await response.json();
    if (result.success) {
      lastSavedTreeSnapshot = snapshotBeforeSave;
      if (btn) {
        btn.innerText = "✓ Gespeichert!";
        setTimeout(() => (btn.innerText = "Seite speichern"), 2000);
      }
      return true;
    } else {
      alert("Fehler beim Speichern: " + result.message);
      if (btn) btn.innerText = "Seite speichern";
      return false;
    }
  } catch (e) {
    alert("Kritischer Fehler beim Speichern.");
    if (btn) btn.innerText = "Seite speichern";
    return false;
  }
}

function renderTree(nodes, targetContainer, replaceElement = null) {
  const insertedElements = [];
  nodes.forEach((rawNode, nodeIdx) => {
    // Verknüpfte Presets (Synced Instances) immer frisch mit dem neuesten DB-Stand aus globalPresets abgleichen
    let node = rawNode;
    let linkedPresetId = rawNode.presetId ? Number(rawNode.presetId) : null;
    let linkedPresetName = rawNode.presetName || "";

    if (linkedPresetId) {
      const livePreset = globalPresets.find((p) => Number(p.id) === linkedPresetId);
      if (livePreset && livePreset.node) {
        node = JSON.parse(JSON.stringify(livePreset.node));
        linkedPresetName = livePreset.name;
      }
    }

    const blockId = "block_" + Math.random().toString(36).substr(2, 9);

    let schema = {};
    let resolvedCompId = node.compId;
    let sidebarBtn = document.querySelector(
      `.component-add-btn[data-component-id="${node.compId}"]`,
    );
    if (!sidebarBtn && node.compName) {
      sidebarBtn = Array.from(
        document.querySelectorAll(".component-add-btn"),
      ).find((btn) => btn.innerText.replace("+", "").trim() === node.compName);
      if (sidebarBtn) {
        resolvedCompId =
          sidebarBtn.getAttribute("data-component-id") || node.compId;
      }
    }
    if (sidebarBtn) {
      try {
        schema = JSON.parse(sidebarBtn.getAttribute("data-schema"));
      } catch (e) {
        schema = node.schema || {};
      }
    }

    const blockType = node.type || schema.type || "text";
    let blockContent =
      node.content && typeof node.content === "object" && !Array.isArray(node.content)
        ? { ...node.content }
        : {};
    if (blockType === "queryLoop") {
      blockContent.query_config = normalizeQueryConfig(
        blockContent.query_config,
      );
    } else if (blockType === "carousel") {
      blockContent = normalizeCarouselContent(blockContent);
    }

    const hasStyleSchema =
      schema && schema.styles && Object.keys(schema.styles).length > 0;
    const initialNodeClasses = hasStyleSchema ? node.classes || [] : [];

    pageBlocksData[blockId] = {
      compId: resolvedCompId,
      compName: node.compName,
      schema: schema || {},
      type: blockType,
      content: blockContent,
      classes: initialNodeClasses,
      presetId: linkedPresetId || null,
      presetName: linkedPresetName || "",
    };

    const isContainer = CONTAINER_TYPES.includes(blockType);

    const wrapper = document.createElement("div");
    wrapper.className = `editor-block-wrapper ${isContainer ? "is-container" : "is-atom"}${blockType === "queryLoop" ? " is-query-loop" : ""}${blockType === "carousel" ? " is-carousel" : ""}${blockType === "popup" ? " is-popup" : ""}${linkedPresetId ? " is-linked-preset" : ""}`;
    wrapper.id = blockId;

    const dropzoneHtml = isContainer
      ? renderContainerDropzonesHtml(blockId, pageBlocksData[blockId])
      : "";

    wrapper.innerHTML = `
            <div class="editor-block-overlay">
                ${buildOverlayInnerHtml(blockId, pageBlocksData[blockId])}
            </div>
            <div class="editor-block-preview" id="preview_${blockId}">
                <div style="padding: 20px; text-align: center; color: white;">Lade Vorschau...</div>
            </div>
            ${dropzoneHtml}
        `;

    if (nodeIdx === 0 && replaceElement && replaceElement.parentNode) {
      replaceElement.parentNode.replaceChild(wrapper, replaceElement);
    } else {
      targetContainer.appendChild(wrapper);
    }
    insertedElements.push(wrapper);

    if (isContainer) {
      const innerDropzone = wrapper.querySelector(`#dropzone_${blockId}`);
      if (innerDropzone) {
        new Sortable(innerDropzone, sortableOptions);

        if (node.children && node.children.length > 0) {
          renderTree(node.children, innerDropzone);
        }
      }

      if (blockType === "carousel") {
        const infoDropzone = wrapper.querySelector(`#dropzone_info_${blockId}`);
        if (infoDropzone) {
          new Sortable(infoDropzone, sortableOptions);
          if (Array.isArray(node.infoChildren) && node.infoChildren.length > 0) {
            renderTree(node.infoChildren, infoDropzone);
          }
        }
      }

      if (blockType === "queryLoop") {
        updateQueryLoopClones(blockId);
      }
    }

    updateBlockPreview(blockId);
  });
  return insertedElements;
}

async function loadDbSchema() {
  try {
    const response = await fetch("api_schema.php");
    const result = await response.json();
    if (result.success && result.schema) {
      globalDbSchema = deepFreeze(result.schema);
      if (Array.isArray(result.pages)) {
        globalCmsPages = deepFreeze(result.pages);
      }
    } else {
      console.error(
        "Fehler beim Laden des DB-Schemas:",
        result.message || "Unbekannter Fehler",
      );
    }
  } catch (e) {
    console.error("Netzwerkfehler beim Laden des DB-Schemas:", e);
  }
}

async function fetchPageBlocksData() {
  try {
    const response = await fetch(`api_blocks.php?page_id=${PAGE_ID}`);
    return await response.json();
  } catch (e) {
    console.error("Fehler beim Laden der Blöcke:", e);
    return null;
  }
}

async function initPageBuilder() {
  // Alle Requests parallel starten (spart Latenz), aber garantiert zuerst globalDbSchema setzen,
  // bevor renderTree() ausgeführt wird (verhindert jegliche Race-Condition).
  const [, blocksResult] = await Promise.all([
    loadDbSchema(),
    fetchPageBlocksData(),
    loadPresets(),
  ]);

  if (
    blocksResult &&
    blocksResult.success &&
    Array.isArray(blocksResult.data) &&
    blocksResult.data.length > 0
  ) {
    renderTree(blocksResult.data, canvas);
    canvas.classList.remove("is-empty");
  }

  // Ursprungszustand nach dem Laden als Referenz für den Ungespeicherte-Änderungen-Schutz merken
  lastSavedTreeSnapshot = getCurrentTreeSnapshot();
  isPageBuilderInitialized = true;

  if (window.FilmrauschGuard) {
    window.FilmrauschGuard.register("pageBuilder", {
      isDirty: () => isPageBuilderDirty(),
      onSave: () => savePageBlocks(),
    });
  }

  // Falls die Seite direkt über den Vorschau-Button aus manage_pages.php geöffnet wurde (?preview=1)
  if (typeof START_IN_LIVE_PREVIEW !== "undefined" && START_IN_LIVE_PREVIEW === 1) {
    const toggleEl = document.getElementById("livePreviewToggle");
    if (toggleEl) {
      toggleEl.checked = true;
      toggleLivePreviewMode(true);
    }
  }
}

initPageBuilder();

function toggleMagicLink(blockId, key) {
  const data = pageBlocksData[blockId];
  if (!data || data.type === "queryLoop") return;

  const typeDef = data.schema?.content?.[key];
  const fieldType = typeof typeDef === "object" ? typeDef.type : typeDef;
  if (!MAGIC_LINK_FIELD_TYPES.includes(fieldType)) return;

  const currentVal = data.content[key] || "";

  if (isMagicLinkValue(currentVal)) {
    data.content[key] = "";
  } else {
    const context = getMagicLinkContext(blockId);
    data.content[key] = pickDefaultMagicLink(context, key, fieldType);
  }

  openBlockEditor(blockId);
  scheduleBlockPreviewUpdate(blockId);
}

// ==========================================
// ECHTE INTERAKTIVE LIVE-PREVIEW IM BACKEND
// ==========================================

function submitCurrentEditorToPreviewFrame(targetName = "livePreviewFrame") {
  const form = document.getElementById("livePreviewPostForm");
  const treeInput = document.getElementById("previewInputTreeJson");
  const framesInput = document.getElementById("previewInputUseFrames");
  const hideNavInput = document.getElementById("previewInputHideNavbar");
  const useFramesState = document.getElementById("settingUseFramesState");
  const hideNavState = document.getElementById("settingHideNavbarState");
  if (!form || !treeInput || !framesInput) return;

  const currentTree = buildTree(canvas);
  treeInput.value = JSON.stringify(currentTree);
  framesInput.value = useFramesState && useFramesState.value === "1" ? "1" : "0";
  if (hideNavInput) {
    hideNavInput.value = hideNavState && hideNavState.value === "1" ? "1" : "0";
  }

  form.target = targetName;
  form.submit();
  form.target = "livePreviewFrame";
}

function updateInspectorDeeplinkPreview(blockId) {
  const previewEl = document.getElementById("inspectorDeeplinkPreview");
  const data = pageBlocksData[blockId];
  if (!previewEl || !data) return;
  const dlVal =
    data.type === "section"
      ? String(data.content?.anchor_id || "").trim()
      : data.type === "popup"
        ? String(data.content?.popup_id || "").trim()
        : String(data.content?.deeplink_id || "").trim();
  const pageSlugRaw = (document.getElementById("topbarPageSlugText")?.innerText || "/").trim();
  const basePagePath = pageSlugRaw === "/home" || pageSlugRaw === "/" ? "/" : pageSlugRaw;
  previewEl.value = dlVal
    ? `${window.location.origin}${basePagePath}#${dlVal}`
    : `${window.location.origin}${basePagePath}#deine-id`;
  previewEl.style.opacity = dlVal ? "0.95" : "0.55";
}

function copyInspectorDeeplink() {
  const previewEl = document.getElementById("inspectorDeeplinkPreview");
  if (!previewEl || !previewEl.value) return;
  navigator.clipboard?.writeText(previewEl.value);
  previewEl.select();
}

function toggleLivePreviewMode(isActive) {
  const editorMain = document.getElementById("editorMainWorkspace");
  const previewStage = document.getElementById("livePreviewStage");
  const previewToolbar = document.getElementById("livePreviewToolbar");
  const actionBtns = document.getElementById("editorActionButtons");
  const modeLabel = document.getElementById("topbarModeLabel");
  const pageSelect = document.getElementById("livePreviewPageSelect");
  const iframe = document.getElementById("livePreviewFrame");

  if (isActive) {
    document.body.classList.add("is-live-preview-mode");
    if (editorMain) editorMain.style.display = "none";
    if (previewStage) previewStage.style.display = "flex";
    if (previewToolbar) previewToolbar.style.display = "flex";
    if (actionBtns) actionBtns.style.display = "none";
    if (modeLabel) modeLabel.innerText = "Live-Vorschau:";
    if (pageSelect) pageSelect.value = "__current__";

    submitCurrentEditorToPreviewFrame("livePreviewFrame");
  } else {
    document.body.classList.remove("is-live-preview-mode");
    if (previewStage) previewStage.style.display = "none";
    if (previewToolbar) previewToolbar.style.display = "none";
    if (editorMain) editorMain.style.display = "flex";
    if (actionBtns) actionBtns.style.display = "flex";
    if (modeLabel) modeLabel.innerText = "Bearbeite:";

    // Laufende Videos/Timer im Vorschau-Iframe sauber stoppen
    if (iframe) iframe.src = "about:blank";
  }
}

function switchLivePreviewTarget(targetValue) {
  const iframe = document.getElementById("livePreviewFrame");
  if (!iframe) return;

  if (targetValue === "__current__") {
    submitCurrentEditorToPreviewFrame("livePreviewFrame");
  } else if (targetValue) {
    iframe.src = targetValue;
  }
}

function setPreviewViewport(mode) {
  const holder = document.getElementById("livePreviewFrameHolder");
  const btnDesktop = document.getElementById("vpBtnDesktop");
  const btnMobile = document.getElementById("vpBtnMobile");
  if (!holder) return;

  if (mode === "mobile") {
    holder.classList.remove("is-desktop");
    holder.classList.add("is-mobile");
    if (btnMobile) btnMobile.classList.add("active");
    if (btnDesktop) btnDesktop.classList.remove("active");
  } else {
    holder.classList.remove("is-mobile");
    holder.classList.add("is-desktop");
    if (btnDesktop) btnDesktop.classList.add("active");
    if (btnMobile) btnMobile.classList.remove("active");
  }
}

function openPreviewInNewTab() {
  const pageSelect = document.getElementById("livePreviewPageSelect");
  const selectedVal = pageSelect ? pageSelect.value : "__current__";

  if (selectedVal === "__current__") {
    submitCurrentEditorToPreviewFrame("_blank");
  } else if (selectedVal) {
    window.open(selectedVal, "_blank");
  }
}

// ==========================================
// CUSTOM TOOLS: DEINE PRESETS (VORLAGEN)
// ==========================================

function buildSingleBlockNode(blockId) {
  const el = document.getElementById(blockId);
  const data = pageBlocksData[blockId];
  if (!el || !data) return null;

  const safeContent =
    data.content &&
    typeof data.content === "object" &&
    !Array.isArray(data.content)
      ? JSON.parse(JSON.stringify(data.content))
      : {};

  const node = {
    compId: data.compId,
    compName: data.compName,
    type: data.type,
    content: safeContent,
    classes: Array.isArray(data.classes) ? [...data.classes] : [],
    children: [],
  };

  if (el.classList.contains("is-container")) {
    const innerDropzone = document.getElementById(`dropzone_${blockId}`);
    if (innerDropzone) {
      node.children = buildTree(innerDropzone);
    }
    if (data.type === "carousel") {
      const infoDropzone = document.getElementById(`dropzone_info_${blockId}`);
      if (infoDropzone) {
        node.infoChildren = buildTree(infoDropzone);
      }
    }
  }
  return node;
}

async function loadPresets() {
  try {
    const res = await fetch("api_presets.php");
    const json = await res.json();
    if (json.success && Array.isArray(json.data)) {
      globalPresets = json.data;
    } else {
      globalPresets = [];
    }
  } catch (e) {
    globalPresets = [];
  }
  renderPresetsSidebar();
}

function renderPresetsSidebar() {
  const container = document.getElementById("presetsList");
  const countBadge = document.getElementById("presetsCountBadge");
  if (countBadge) countBadge.innerText = String(globalPresets.length);
  if (!container) return;

  if (!globalPresets.length) {
    container.innerHTML =
      '<p class="presets-empty-hint">Noch keine Presets gespeichert. Klicke bei einem Block auf ★, um ihn als Vorlage zu sichern.</p>';
    return;
  }

  container.innerHTML = globalPresets
    .map(
      (p) => `
      <div class="preset-add-btn" data-preset-id="${p.id}" onclick="insertPresetById(${p.id})" title="Klicken oder auf die Leinwand ziehen">
        <span class="preset-btn-label">
          <span class="preset-btn-star">★</span>
          <span>${escapeHtml(p.name)}</span>
        </span>
        <button type="button" class="preset-delete-btn" onclick="deletePreset(${p.id}, event)" title="Preset löschen">✕</button>
      </div>
    `,
    )
    .join("");
}

function insertPresetById(presetId, replaceElement = null, targetContainer = canvas) {
  const preset = globalPresets.find((p) => Number(p.id) === Number(presetId));
  if (!preset || !preset.node) {
    if (replaceElement && replaceElement.parentNode) replaceElement.remove();
    return;
  }

  // Tiefe Kopie anlegen und mit dem Preset verknüpfen (bleibt verknüpft bis manuell entkoppelt!)
  const clonedNode = JSON.parse(JSON.stringify(preset.node));
  clonedNode.presetId = Number(preset.id);
  clonedNode.presetName = String(preset.name);

  canvas.classList.remove("is-empty");

  const insertedList = renderTree([clonedNode], targetContainer, replaceElement);
  const insertedEl = insertedList[0] || null;

  if (!insertedEl) {
    if (replaceElement && replaceElement.parentNode) replaceElement.remove();
    return;
  }

  if (insertedEl.id) {
    refreshSubtreePreviews(insertedEl.id);
    const parentLoop = findParentQueryLoop(insertedEl.id);
    if (parentLoop) {
      updateQueryLoopClones(parentLoop.loopBlockId);
    }
  }
}

function detachPreset(presetBlockId) {
  const data = pageBlocksData[presetBlockId];
  const rootEl = document.getElementById(presetBlockId);
  if (!data) return;

  data.presetId = null;
  data.presetName = "";
  unlockedPresetBlockIds.delete(presetBlockId);
  if (rootEl) {
    rootEl.classList.remove("is-linked-preset", "is-preset-unlocked");
  }
  refreshBlockOverlay(presetBlockId);
}

async function updateLinkedPresetInDb(presetBlockId, silent = false) {
  const data = pageBlocksData[presetBlockId];
  if (!data || !data.presetId) return false;

  const node = buildSingleBlockNode(presetBlockId);
  if (!node) return false;
  delete node.presetId;
  delete node.presetName;

  const syncBtn = document.getElementById(`syncPresetBtn_${presetBlockId}`);
  const oldText = syncBtn ? syncBtn.innerText : "";
  if (syncBtn && !silent) {
    syncBtn.innerText = "Aktualisiert…";
    syncBtn.disabled = true;
  }

  try {
    const res = await fetch("api_presets.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        action: "update",
        id: Number(data.presetId),
        node: node,
      }),
    });
    const json = await res.json();
    if (json.success && json.preset) {
      const idx = globalPresets.findIndex(
        (p) => Number(p.id) === Number(data.presetId),
      );
      if (idx !== -1) {
        globalPresets[idx] = json.preset;
      }
      if (syncBtn && !silent) {
        syncBtn.innerText = "✓ Preset aktualisiert";
        setTimeout(() => {
          if (syncBtn) syncBtn.innerText = oldText || "★ Preset aktualisieren";
        }, 1800);
      }
      return true;
    }
    if (!silent) alert(json.message || "Fehler beim Aktualisieren des Presets.");
    return false;
  } catch (e) {
    if (!silent) alert("Netzwerkfehler beim Aktualisieren des Presets.");
    return false;
  } finally {
    if (syncBtn && !silent) syncBtn.disabled = false;
  }
}

function openSavePresetModal(blockId) {
  const modal = document.getElementById("savePresetModal");
  const idInput = document.getElementById("spBlockId");
  const nameInput = document.getElementById("spName");
  const data = pageBlocksData[blockId];
  if (!modal || !idInput || !nameInput || !data) return;

  idInput.value = blockId;
  nameInput.value = data.compName ? `${data.compName}-Vorlage` : "";
  modal.classList.add("active");
  setTimeout(() => {
    nameInput.focus();
    nameInput.select();
  }, 50);
}

function closeSavePresetModal() {
  const modal = document.getElementById("savePresetModal");
  if (modal) modal.classList.remove("active");
}

(function bindSavePresetBackdrop() {
  const modal = document.getElementById("savePresetModal");
  if (modal) {
    modal.addEventListener("click", (e) => {
      if (e.target === modal) closeSavePresetModal();
    });
  }
})();

async function confirmSavePreset() {
  const blockId = document.getElementById("spBlockId")?.value || "";
  const nameInput = document.getElementById("spName");
  const saveBtn = document.getElementById("spSaveBtn");
  const name = (nameInput?.value || "").trim();
  if (!blockId || !name) return;

  const node = buildSingleBlockNode(blockId);
  if (!node) return;

  const oldText = saveBtn ? saveBtn.innerText : "";
  if (saveBtn) {
    saveBtn.innerText = "Speichert…";
    saveBtn.disabled = true;
  }

  try {
    const res = await fetch("api_presets.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ action: "save", name: name, node: node }),
    });
    const json = await res.json();
    if (json.success && json.preset) {
      globalPresets.push(json.preset);
      globalPresets.sort((a, b) => a.name.localeCompare(b.name, "de"));
      renderPresetsSidebar();

      // Quell-Block direkt mit dem neu gespeicherten Preset verknüpfen
      if (pageBlocksData[blockId]) {
        pageBlocksData[blockId].presetId = Number(json.preset.id);
        pageBlocksData[blockId].presetName = String(json.preset.name);
        const srcEl = document.getElementById(blockId);
        if (srcEl) srcEl.classList.add("is-linked-preset");
        refreshBlockOverlay(blockId);
      }

      closeSavePresetModal();
    } else {
      alert(json.message || "Fehler beim Speichern des Presets.");
    }
  } catch (e) {
    alert("Netzwerkfehler beim Speichern des Presets.");
  } finally {
    if (saveBtn) {
      saveBtn.innerText = oldText || "★ Preset speichern";
      saveBtn.disabled = false;
    }
  }
}

function deletePreset(presetId, event) {
  if (event) event.stopPropagation();
  const preset = globalPresets.find((p) => Number(p.id) === Number(presetId));
  const label = preset ? `„${preset.name}“` : "dieses Preset";

  const doDelete = async () => {
    try {
      const res = await fetch("api_presets.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ action: "delete", id: presetId }),
      });
      const json = await res.json();
      if (json.success) {
        globalPresets = globalPresets.filter(
          (p) => Number(p.id) !== Number(presetId),
        );
        renderPresetsSidebar();
      } else {
        alert(json.message || "Fehler beim Löschen.");
      }
    } catch (e) {
      alert("Netzwerkfehler beim Löschen.");
    }
  };

  if (window.FilmrauschGuard) {
    window.FilmrauschGuard.confirmAction({
      title: "Preset löschen",
      message: `Möchtest du die gespeicherte Vorlage ${label} wirklich dauerhaft entfernen?`,
      confirmLabel: "Endgültig löschen",
      onConfirm: doDelete,
    });
  } else {
    doDelete();
  }
}
