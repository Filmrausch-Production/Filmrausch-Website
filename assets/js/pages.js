const modal = document.getElementById("pageModal");
const form = document.getElementById("pageForm");
const titleInput = document.getElementById("pageTitle");
const slugInput = document.getElementById("pageSlug");

// === AUTO-SLUG GENERATOR ===
titleInput.addEventListener("input", function () {
  // Generiert den Slug nur, wenn wir eine NEUE Seite anlegen
  if (document.getElementById("pageId").value === "") {
    let slug = this.value
      .toLowerCase()
      .replace(/[äÄ]/g, "ae")
      .replace(/[öÖ]/g, "oe")
      .replace(/[üÜ]/g, "ue")
      .replace(/[ß]/g, "ss")
      .replace(/[^a-z0-9\s-]/g, "") // Sonderzeichen entfernen
      .replace(/\s+/g, "-") // Leerzeichen durch Bindestriche ersetzen
      .replace(/-+/g, "-"); // Doppelte Bindestriche verhindern
    slugInput.value = slug;
  }
});

async function openPageModal(id) {
  form.reset();
  document.getElementById("pageModalTitle").innerText =
    id === "new" ? "Neue Seite" : "Lade...";

  // UI Failsafe: Zuerst alle Optionen im Dropdown wieder einblenden
  const parentSelect = document.getElementById("pageParent");
  Array.from(parentSelect.options).forEach((opt) => {
    opt.disabled = false;
    opt.style.display = "block";
  });

  function disableDescendants(parentId) {
    Array.from(parentSelect.options).forEach((opt) => {
      if (opt.getAttribute("data-parent") == parentId) {
        opt.disabled = true;
        opt.style.display = "none";
        disableDescendants(opt.value);
      }
    });
  }

  if (id === "new") {
    document.getElementById("pageId").value = "";
    document.getElementById("pageParent").value = "";
    modal.classList.add("active");
  } else {
    modal.classList.add("active");

    // UI Failsafe: Eigene Seite ausblenden
    const selfOption = document.querySelector(
      `#pageParent option[value="${id}"]`,
    );
    if (selfOption) {
      selfOption.disabled = true;
      selfOption.style.display = "none";
    }

    // UI Failsafe: Alle Unterseiten (Descendants) ausblenden, um zirkuläre Referenzen zu verhindern
    disableDescendants(id);

    try {
      const res = await fetch(`manage_pages.php?action=get_page&id=${id}`);
      const json = await res.json();
      if (json.success) {
        document.getElementById("pageParent").value = json.data.parent_id || "";
        document.getElementById("pageModalTitle").innerText =
          "Seiteneinstellungen";
        document.getElementById("pageId").value = json.data.id;
        titleInput.value = json.data.title;
        slugInput.value = json.data.slug;
        document.getElementById("pageVisible").checked =
          json.data.is_visible == 1;
      } else {
        alert("Fehler beim Laden");
        closePageModal();
      }
    } catch (e) {
      console.error(e);
      closePageModal();
    }
  }
}

function closePageModal() {
  modal.classList.remove("active");
}

async function savePage() {
  const btn = document.getElementById("savePageBtn");
  btn.innerText = "Speichert...";
  btn.disabled = true;

  const formData = new FormData(form);
  formData.append("action", "save_page");

  try {
    const res = await fetch("manage_pages.php", {
      method: "POST",
      body: formData,
    });
    const json = await res.json();

    if (json.success) {
      location.reload();
    } else {
      alert(json.message);
      btn.innerText = "Speichern";
      btn.disabled = false;
    }
  } catch (e) {
    alert("Kritischer Fehler beim Speichern.");
    btn.innerText = "Speichern";
    btn.disabled = false;
  }
}

async function deletePage(id) {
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
      alert("Fehler beim Löschen");
    }
  }
}
