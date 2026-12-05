const canvas = document.getElementById("editor-canvas");
const componentsList = document.getElementById("componentsList");
let pageBlocksData = {};

const MAGIC_LINK_OPTIONS = {
  "{{project.title}}": "Projekt: Titel",
  "{{project.description}}": "Projekt: Beschreibung",
  "{{project.credits}}": "Projekt: Credits",
  "{{project.video_url}}": "Projekt: Video-URL",
  "{{project.cover_image_id}}": "Projekt: Cover-Bild ID",
  "{{project.gallery_json}}": "Projekt: Galerie-Daten (JSON)",
  "{{project.slug}}": "Projekt: URL-Slug (Link)",
  "{{project.created_at}}": "Projekt: Erstellungsdatum",
};

const sortableOptions = {
  group: "shared",
  animation: 150,
  ghostClass: "sortable-ghost",
  fallbackOnBody: true,
  swapThreshold: 0.65,

  onStart: function () {
    document.body.classList.add("is-dragging");
  },
  onEnd: function () {
    document.body.classList.remove("is-dragging");
    document
      .querySelectorAll(".sortable-dragover")
      .forEach((el) => el.classList.remove("sortable-dragover"));
  },
  onMove: function (evt) {
    document
      .querySelectorAll(".sortable-dragover")
      .forEach((el) => el.classList.remove("sortable-dragover"));
    evt.to.classList.add("sortable-dragover");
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
    }
  },
};

new Sortable(componentsList, {
  group: { name: "shared", pull: "clone", put: false },
  sort: false,
  animation: 150,
  filter: ".category-header",
});
new Sortable(canvas, sortableOptions);

document.querySelectorAll(".component-add-btn").forEach((btn) => {
  btn.addEventListener("click", function () {
    createNewBlock(
      this.getAttribute("data-component-id"),
      this.getAttribute("data-schema"),
      this.innerText.replace("+", "").trim(),
    );
  });
});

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

  const isContainer = [
    "flex_box",
    "section",
    "grid",
    "carousel",
    "queryLoop",
  ].includes(schema.type || "text");

  const initialClasses = getDefaultClasses(schema);

  pageBlocksData[blockId] = {
    compId: compId,
    compName: compName,
    schema: schema,
    type: schema.type || "text",
    content: {},
    classes: initialClasses,
  };

  const wrapper = document.createElement("div");
  wrapper.className = `editor-block-wrapper ${isContainer ? "is-container" : "is-atom"}`;
  wrapper.id = blockId;

  const dropzoneHtml = isContainer
    ? `<div class="editor-dropzone ${initialClasses.join(" ")}" id="dropzone_${blockId}"></div>`
    : "";

  wrapper.innerHTML = `
        <div class="editor-block-overlay">
            <span>${compName}</span>
            <button class="admin-btn-outline admin-btn-small" onclick="openBlockEditor('${blockId}')">✎ Bearbeiten</button>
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
  }

  updateBlockPreview(blockId);
  openBlockEditor(blockId);
}

function getDefaultClasses(schema) {
  let classes = [];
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

let previewTimeout = null;
function autoSaveBlockData(blockId) {
  clearTimeout(previewTimeout);
  const data = pageBlocksData[blockId];

  if (data.schema.content) {
    for (const [key, typeDef] of Object.entries(data.schema.content)) {
      const inputEl = document.getElementById(`input_content_${key}`);
      const type = typeof typeDef === "object" ? typeDef.type : typeDef;

      if (inputEl) {
        data.content[key] =
          type === "checkbox" ? (inputEl.checked ? 1 : 0) : inputEl.value;
      }
    }
  }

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
  const dropzone = document.getElementById(`dropzone_${blockId}`);
  if (dropzone) {
    dropzone.className = "editor-dropzone " + data.classes.join(" ");
  }

  previewTimeout = setTimeout(() => {
    updateBlockPreview(blockId);
  }, 300);
}

function openBlockEditor(blockId) {
  document
    .querySelectorAll(".editor-block-wrapper")
    .forEach((el) => el.classList.remove("is-editing"));
  document.getElementById(blockId).classList.add("is-editing");

  const data = pageBlocksData[blockId];
  document.getElementById("currentEditBlockId").value = blockId;
  document.getElementById("blockEditorTitle").innerText = data.compName;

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

      // ... (Dein Code für let label = "" und checkBoxLabel bleibt unberührt) ...

      // NEU: Magic Link Check
      const isMagicLink =
        typeof val === "string" && val.startsWith("{{") && val.endsWith("}}");
      const supportsMagicLink = [
        "text",
        "url",
        "number",
        "textarea",
        "sMediaId",
        "mMediaId",
      ].includes(type);

      formFields += `<div class="admin-form-group">`;

      // Label & 🔗-Icon rendern (Icon nur bei unterstützten Feldern)
      if (supportsMagicLink) {
        const iconColor = isMagicLink ? "var(--gold)" : "rgba(255,255,255,0.3)";
        formFields += `
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 5px;">
                <label class="admin-label" style="margin: 0;">${label}</label>
                <button type="button" style="background: none; border: none; cursor: pointer; font-size: 1rem; padding: 0; transition: 0.2s; color: ${iconColor};" onclick="toggleMagicLink('${blockId}', '${key}')" title="Dynamischen Wert binden">🔗</button>
            </div>
          `;
      } else {
        formFields += `<label class="admin-label">${label}</label>`;
      }

      // Input ODER Magic Link Dropdown rendern
      if (isMagicLink && supportsMagicLink) {
        formFields += `<select id="input_content_${key}" class="admin-input" onchange="autoSaveBlockData('${blockId}')">`;
        for (const [mlVal, mlLabel] of Object.entries(MAGIC_LINK_OPTIONS)) {
          const isSelected = val === mlVal ? "selected" : "";
          formFields += `<option value="${mlVal}" ${isSelected}>${mlLabel}</option>`;
        }
        formFields += `</select>`;
      } else {
        switch (type) {
          case "text":
          case "url":
          case "number":
            const inputType = type === "url" ? "text" : type;
            formFields += `<input type="${inputType}" id="input_content_${key}" class="admin-input" value="${val}" oninput="autoSaveBlockData('${blockId}')">`;
            break;
          case "textarea":
            formFields += `<textarea id="input_content_${key}" class="admin-input" rows="4" oninput="autoSaveBlockData('${blockId}')">${val}</textarea>`;
            break;
          case "sMediaId":
          case "mMediaId":
            const mode = type === "sMediaId" ? "single" : "multiple";
            formFields += `
          <div style="display: flex; gap: 10px;">
            <input type="text" id="input_content_${key}" class="admin-input" value="${val}" readonly placeholder="Media ID" onchange="autoSaveBlockData('${blockId}')">
            <button type="button" class="admin-btn-outline" onclick="openMediaManager({ mode: '${mode}', onSelect: (res) => {
              document.getElementById('input_content_${key}').value = Array.isArray(res) ? res.join(', ') : res;
              autoSaveBlockData('${blockId}');
            }})">Wählen</button>
          </div>
        `;
            break;
          case "checkbox":
            const checked = val ? "checked" : "";
            formFields += `
          <label class="admin-toggle-label">
            <input type="checkbox" id="input_content_${key}" value="1" class="admin-toggle-checkbox" ${checked} onchange="autoSaveBlockData('${blockId}')">
            ${checkBoxLabel ? checkBoxLabel : label}
          </label>
        `;
            break;
          case "select":
            formFields += `<select id="input_content_${key}" class="admin-input" onchange="autoSaveBlockData('${blockId}')">`;
            for (const [optVal, optLabel] of Object.entries(typeDef.options)) {
              const isSelected = val == optVal ? "selected" : "";
              formFields += `<option value="${optVal}" ${isSelected}>${optLabel}</option>`;
            }
            formFields += `</select>`;
            break;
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
        formFields += `<label class="admin-label">${styleConfig.label}</label>`;
        formFields += `<select id="input_style_${key}" class="admin-input" onchange="autoSaveBlockData('${blockId}')">`;
        for (const [classValue, optionName] of Object.entries(
          styleConfig.options,
        )) {
          const classesToCheck = classValue.split(" ");
          const isSelected =
            classValue !== "" &&
            classesToCheck.every((c) => (data.classes || []).includes(c));
          formFields += `<option value="${classValue}" ${isSelected ? "selected" : ""}>${optionName}</option>`;
        }
        formFields += `</select>`;
      } else if (styleConfig.type === "checkbox") {
        const isChecked = (data.classes || []).includes(styleConfig.classValue);
        formFields += `
                    <label class="admin-toggle-label">
                        <input type="checkbox" id="input_style_${key}" value="${styleConfig.classValue}" class="admin-toggle-checkbox" ${isChecked ? "checked" : ""} onchange="autoSaveBlockData('${blockId}')">
                        ${styleConfig.label}
                    </label>
                `;
      }
      formFields += `</div>`;
    }
  }

  document.getElementById("blockEditorFormArea").innerHTML =
    formFields || '<p class="td-muted">Keine Einstellungen verfügbar.</p>';

  if (data.schema.content) {
    for (const [key, type] of Object.entries(data.schema.content)) {
      if (type === "wysiwyg") {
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

          clearTimeout(previewTimeout);
          previewTimeout = setTimeout(() => {
            updateBlockPreview(blockId);
          }, 300);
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

async function updateBlockPreview(blockId) {
  const data = pageBlocksData[blockId];
  const previewContainer = document.getElementById(`preview_${blockId}`);

  try {
    const response = await fetch("api_preview.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },

      body: JSON.stringify({
        type: data.type,
        classes: data.classes || [],
        content: data.content || {},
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
  if (confirm("Diesen Block wirklich entfernen?")) {
    document.getElementById(blockId).remove();
    delete pageBlocksData[blockId];

    if (document.getElementById("currentEditBlockId").value === blockId) {
      closeBlockEditor();
    }

    if (canvas.children.length === 0) {
      canvas.classList.add("is-empty");
    }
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

    const node = {
      compId: data.compId,
      compName: data.compName,
      type: data.type,
      content: data.content,
      classes: data.classes || [],
      children: [],
    };

    if (el.classList.contains("is-container")) {
      const innerDropzone = el.querySelector(".editor-dropzone");
      if (innerDropzone) {
        node.children = buildTree(innerDropzone);
      }
    }
    blocks.push(node);
  });
  return blocks;
}

async function savePageBlocks() {
  const btn = document.getElementById("savePageContentBtn");
  btn.innerText = "Speichert...";

  const jsonTree = buildTree(canvas);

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
      btn.innerText = "✓ Gespeichert!";
      setTimeout(() => (btn.innerText = "Seite speichern"), 2000);
    } else {
      alert("Fehler beim Speichern: " + result.message);
      btn.innerText = "Seite speichern";
    }
  } catch (e) {
    alert("Kritischer Fehler beim Speichern.");
    btn.innerText = "Seite speichern";
  }
}

function renderTree(nodes, targetContainer) {
  nodes.forEach((node) => {
    const blockId = "block_" + Math.random().toString(36).substr(2, 9);

    let schema = {};
    const sidebarBtn = document.querySelector(
      `.component-add-btn[data-component-id="${node.compId}"]`,
    );
    if (sidebarBtn) {
      try {
        schema = JSON.parse(sidebarBtn.getAttribute("data-schema"));
      } catch (e) {
        schema = node.schema;
      }
    }

    pageBlocksData[blockId] = {
      compId: node.compId,
      compName: node.compName,
      schema: schema || {},
      type: node.type || "text",
      content: node.content || {},
      classes: node.classes || [],
    };

    const isContainer = [
      "flex_box",
      "section",
      "grid",
      "carousel",
      "queryLoop",
    ].includes(node.type);

    const wrapper = document.createElement("div");
    wrapper.className = `editor-block-wrapper ${isContainer ? "is-container" : "is-atom"}`;
    wrapper.id = blockId;

    const dropzoneHtml = isContainer
      ? '<div class="editor-dropzone ' +
        (node.classes || []).join(" ") +
        '" id="dropzone_' +
        blockId +
        '"></div>'
      : "";

    wrapper.innerHTML = `
            <div class="editor-block-overlay">
                <span>${node.compName}</span>
                <button class="admin-btn-outline admin-btn-small" onclick="openBlockEditor('${blockId}')">✎ Bearbeiten</button>
                <button class="admin-btn-delete admin-btn-small" onclick="removeBlock('${blockId}')">✕</button>
            </div>
            <div class="editor-block-preview" id="preview_${blockId}">
                <div style="padding: 20px; text-align: center; color: white;">Lade Vorschau...</div>
            </div>
            ${dropzoneHtml}
        `;

    targetContainer.appendChild(wrapper);

    if (isContainer) {
      const innerDropzone = document.getElementById(`dropzone_${blockId}`);
      new Sortable(innerDropzone, sortableOptions);

      if (node.children && node.children.length > 0) {
        renderTree(node.children, innerDropzone);
      }
    }

    updateBlockPreview(blockId);
  });
}

async function loadPageBlocks() {
  try {
    const response = await fetch(`api_blocks.php?page_id=${PAGE_ID}`);
    const result = await response.json();

    if (result.success && result.data && result.data.length > 0) {
      renderTree(result.data, canvas);
      canvas.classList.remove("is-empty");
    }
  } catch (e) {
    console.error("Fehler beim Laden der Blöcke:", e);
  }
}

loadPageBlocks();

function openPageSettingsModal() {
  document.getElementById("pageSettingsModal").classList.add("active");
}

function closePageSettingsModal() {
  document.getElementById("pageSettingsModal").classList.remove("active");
}

async function savePageSettings() {
  const useFrames = document.getElementById("settingUseFrames").checked ? 1 : 0;

  const settings = {
    use_frames: useFrames,
  };

  try {
    const formData = new FormData();
    formData.append("action", "save_settings");
    formData.append("page_id", PAGE_ID);
    formData.append("settings_json", JSON.stringify(settings));

    const response = await fetch("manage_pages.php", {
      method: "POST",
      body: formData,
    });
    const result = await response.json();

    if (result.success) {
      closePageSettingsModal();

      const btn = document.querySelector(
        'button[onclick="openPageSettingsModal()"]',
      );
      const oldText = btn.innerText;
      btn.innerText = "✓ Gespeichert";
      setTimeout(() => (btn.innerText = oldText), 2000);
    } else {
      alert("Fehler: " + result.message);
    }
  } catch (e) {
    alert("Kritischer Fehler beim Speichern der Einstellungen.");
  }
}

function toggleMagicLink(blockId, key) {
  const data = pageBlocksData[blockId];
  const currentVal = data.content[key] || "";

  if (
    typeof currentVal === "string" &&
    currentVal.startsWith("{{") &&
    currentVal.endsWith("}}")
  ) {
    data.content[key] = "";
  } else {
    data.content[key] = "{{project.title}}";
  }

  // UI sofort neu zeichnen
  openBlockEditor(blockId);

  // Live-Vorschau aktualisieren
  clearTimeout(previewTimeout);
  previewTimeout = setTimeout(() => {
    updateBlockPreview(blockId);
  }, 300);
}
