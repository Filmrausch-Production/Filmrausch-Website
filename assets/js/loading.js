// === Logo Lade-Animation (Simple Fade & Pulse) ===

window.addEventListener("load", () => {
  // Warten, bis die Maske fadet (800ms)
  setTimeout(() => {
    const logo = document.querySelector(".hero-logo");
    if (logo) {
      logo.classList.add("logo-visible");
    }
  }, 100);
});
