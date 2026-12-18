// === Löcher generieren (Optimiert) ===
function generateHoles() {
    const containers = ['fb-top', 'fb-bottom', 'fb-left', 'fb-right'];
    const isMobile = window.innerWidth <= 768;

    containers.forEach(id => {
        const el = document.getElementById(id);
        if (!el) return; // Sicherheits-Check, falls ein Rand fehlt
        
        el.innerHTML = ''; // Vorherige Löcher leeren
        
        // Auf Mobile keine seitlichen Löcher generieren (spart Leistung!)
        if (isMobile && (id === 'fb-left' || id === 'fb-right')) {
            return; 
        }

        const count = isMobile ? 12 : 22; 
        for(let i = 0; i < count; i++) {
            const hole = document.createElement('div');
            hole.className = 'hole';
            el.appendChild(hole);
        }
    });
}
window.addEventListener('resize', generateHoles);
generateHoles();

// === Maske ausblenden & URL-Check beim Laden ===
window.addEventListener('load', () => {
    setTimeout(() => {
        const introMask = document.getElementById('intro-mask');
        if(introMask) introMask.classList.add('fade');
        
        // Universeller Deep-Link-Resolver (PopUps, Filter-Links, Sections & beliebige Blöcke)
        if (window.location.hash && window.location.hash.length > 1) {
            setTimeout(() => {
                if (typeof window.resolveFilmrauschDeepLink === 'function') {
                    window.resolveFilmrauschDeepLink();
                }
            }, 250);
        }
    }, 800);
});

// === Navbar & Video Logik ===
const scrollContainer = document.getElementById('main-scroll');
const navbar = document.getElementById('navbar');
const revealNavbarOnScroll = document.body.classList.contains('navbar-reveal-on-scroll');
const frame1 = document.querySelector('#main-scroll .cms-page-content > section[data-primary-section="1"]')
    || document.getElementById('frame-1')
    || document.querySelector('#main-scroll > .cms-page-content > section:first-of-type');
const video = document.getElementById('hero-video');

// Scroll-Listener für einblendbare Navbar (pro Seite im CMS steuerbar) & Hero-Video
if (scrollContainer && (revealNavbarOnScroll || (frame1 && video))) {
    const updateNavbarAndHeroOnScroll = () => {
        const scrollTop = scrollContainer.scrollTop;
        const navThreshold = (frame1 && frame1.offsetHeight > 240)
            ? Math.min(frame1.offsetHeight * 0.45, 360)
            : 120;
        const passedTop = scrollTop > navThreshold;

        if (revealNavbarOnScroll && navbar) {
            navbar.classList.toggle('visible', passedTop);
        }

        if (video) {
            const videoThreshold = frame1 ? (frame1.offsetHeight * 0.5) : 300;
            if (scrollTop > videoThreshold) {
                if (!video.paused) { video.pause(); }
            } else {
                if (video.paused) { video.play(); }
            }
        }
    };

    scrollContainer.addEventListener('scroll', updateNavbarAndHeroOnScroll, { passive: true });
    updateNavbarAndHeroOnScroll();
}

function scrollToFrame(frameNumber) {
    const frame = document.getElementById(`frame-${frameNumber}`);
    if (frame) { frame.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
}

// === Hamburger Menü Logik ===
const hamburger = document.getElementById('hamburger');
const navbarLinks = document.getElementById('navbar-links');

if (hamburger && navbarLinks) {
    hamburger.addEventListener('click', () => {
        hamburger.classList.toggle('open');
        navbarLinks.classList.toggle('open');
    });
}

function closeMenu() {
    if (hamburger) hamburger.classList.remove('open');
    if (navbarLinks) {
        navbarLinks.classList.remove('open');
        navbarLinks.querySelectorAll('.nav-item.is-open').forEach((el) => el.classList.remove('is-open'));
    }
}

// Mehrstufige Navbar-Untermenüs (Klick-Toggle für Mobile & Touch)
document.querySelectorAll('.nav-sub-toggle').forEach((btn) => {
    btn.addEventListener('click', (e) => {
        e.preventDefault();
        e.stopPropagation();
        const item = btn.closest('.nav-item');
        if (!item) return;
        const willOpen = !item.classList.contains('is-open');
        // Geschwister-Dropdowns derselben Ebene schließen
        const parentMenu = item.parentElement;
        if (parentMenu) {
            Array.from(parentMenu.children).forEach((sib) => {
                if (sib !== item && sib.classList.contains('is-open')) {
                    sib.classList.remove('is-open');
                    const sibBtn = sib.querySelector(':scope > .nav-item-head > .nav-sub-toggle');
                    if (sibBtn) sibBtn.setAttribute('aria-expanded', 'false');
                }
            });
        }
        item.classList.toggle('is-open', willOpen);
        btn.setAttribute('aria-expanded', String(willOpen));
    });
});

function handleNavbarScrollClick(e, targetHash) {
    const cleanId = String(targetHash || '').replace(/^#/, '').trim();
    if (!cleanId) return;

    let targetEl = document.getElementById(cleanId);
    if (!targetEl && (cleanId === 'frame-5' || cleanId === 'kontakt')) {
        targetEl = document.querySelector('.cms-page-content section:has(.contact-form)')
            || document.querySelector('.contact-form');
    }

    if (targetEl) {
        e.preventDefault();
        closeMenu();
        targetEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
        history.pushState(null, null, '#' + cleanId);
    }
    // Falls das Ziel auf der aktuellen Seite nicht existiert, folgt der Browser dem Link (/...#anker)
}

function handleContactClick(e) {
    handleNavbarScrollClick(e, '#frame-5');
}

// === CMS Scroll-Indicator Klick-Logik ([ Roll Film ] ↓ / [ First Frame ] ↑) ===
document.querySelectorAll('.cms-scroll-indicator:not(.is-editor-preview)').forEach((btn) => {
    btn.addEventListener('click', () => {
        const dir = btn.dataset.scrollDir || 'down';
        const sections = Array.from(document.querySelectorAll('#main-scroll .cms-page-content > section'));
        if (!sections.length) return;
        if (dir === 'up') {
            const firstTarget = document.querySelector('#main-scroll .cms-page-content > section[data-primary-section="1"]')
                || sections[0];
            firstTarget.scrollIntoView({ behavior: 'smooth', block: 'start' });
            return;
        }
        const currentSec = btn.closest('section');
        const idx = sections.indexOf(currentSec);
        const nextSec = (idx >= 0 && idx + 1 < sections.length) ? sections[idx + 1] : null;
        if (nextSec) {
            const useStart = nextSec.classList.contains('is-fullscreen') || nextSec.classList.contains('is-tall-section');
            nextSec.scrollIntoView({ behavior: 'smooth', block: useStart ? 'start' : 'center' });
        }
    });
});

function scrollToContact() {
    closeMenu();
    scrollToFrame('5');
}

// === Sound Button ===
const soundBtn = document.getElementById('sound-btn');
let isMuted = true;
if (soundBtn && video) {
    soundBtn.addEventListener('click', () => {
        isMuted = !isMuted;
        video.muted = isMuted;
        if(isMuted) {
            soundBtn.innerHTML = `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"></polygon><path d="M19.07 4.93a10 10 0 0 1 0 14.14M15.54 8.46a5 5 0 0 1 0 7.07"></path></svg> [ Sound An ]`;
        } else {
            soundBtn.innerHTML = `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"></polygon><line x1="23" y1="9" x2="17" y2="15"></line><line x1="17" y1="9" x2="23" y2="15"></line></svg> [ Sound Aus ]`;
        }
    });
}

// === Projekt Daten für dynamischen Text ===
const projectData = [
    { 
        hods: "<strong>Regie & Sound:</strong> Shiva<br><strong>Kamera & Schnitt:</strong> Kaya", 
        desc: "Ein pulsierender Rückblick auf das diesjährige Kultur Festival. Rohe Emotionen, dichte Atmosphären und ein Sounddesign, das die Energie der Live-Auftritte direkt auf den Bildschirm transportiert." 
    },
    { 
        hods: "<strong>Regie & DoP:</strong> Kaya<br><strong>Schnitt:</strong> Shiva", 
        desc: "Mehr als nur ein Corporate Video. Dieser Imagefilm fängt die visionäre DNA des Unternehmens ein – mit schnellen Schnitten, klaren Kontrasten und einer visuellen Sprache, die Vertrauen ausstrahlt." 
    },
    { 
        hods: "<strong>Kamera:</strong> Kaya<br><strong>Sound Design:</strong> Shiva", 
        desc: "Eine audiovisuelle Collage, die gesprochenes Wort in fließende Bilder übersetzt. Ein experimentelles Projekt, das die Grenzen klassischer Erzählstrukturen aufbricht und Raum für individuelle Interpretationen lässt." 
    },
    { 
        hods: "<strong>Regie:</strong> Shiva<br><strong>DoP:</strong> Kaya<br><strong>Produktion:</strong> Filmrausch", 
        desc: "Ein intimer Blick hinter die Kulissen. Diese abendfüllende Dokumentation begleitet Filmemacher an ihre Grenzen und zeigt ungeschönt die Leidenschaft, den Druck und den Schmerz des filmischen Schaffensprozesses." 
    },
    { 
        hods: "<strong>Konzept & Schnitt:</strong> Kaya<br><strong>Sound & Color Grading:</strong> Shiva", 
        desc: "Echtes Handwerk, echte Menschen. Ein Recruiting-Film, der auf aufgesetzte Phrasen verzichtet und stattdessen durch authentische Nahaufnahmen und organische Farbgebung die reale Arbeitskultur zeigt." 
    }
];

// === Klickbares Carousel, Swipe & Hover Diashow ===
const cards = Array.from(document.querySelectorAll('#carousel .project-card'));
const dotsContainer = document.getElementById('dots-container');
let currentIndex = 0;
let carouselInterval;
let isHovering = false; 
let textUpdateTimeout;

const hoverImages = [];

cards.forEach((card, index) => {
    const dot = document.createElement('div');
    dot.className = 'dot';
    dot.addEventListener('click', () => {
        currentIndex = index;
        updateCarousel();
        resetInterval();
    });
    dotsContainer.appendChild(dot);
            
    card.addEventListener('click', () => {
        if (currentIndex !== index) {
            currentIndex = index;
            updateCarousel();
            resetInterval();
        } else {
            if (window.innerWidth <= 768) {
                const infoCol = document.getElementById('info-col');
                if (infoCol) infoCol.classList.add('mobile-visible');
                clearInterval(carouselInterval);
            } else {
                const projectName = card.querySelector('.project-title').innerText.split('\n')[0].trim();
                alert(`Blende schließt sich. Weiterleitung zum Projekt: ${projectName}`);
            }
        }
    });

    let hoverInterval;
    const originalBg = card.style.backgroundImage;

    card.addEventListener('mouseenter', () => {
        if(window.innerWidth > 768) {
            let imgIndex = 0;
            const speedStr = getComputedStyle(document.documentElement).getPropertyValue('--diashow-speed').trim() || '1.2s';
            const speedMs = parseFloat(speedStr) * 1000;
            hoverInterval = setInterval(() => {
                card.style.backgroundImage = `url('${hoverImages[imgIndex]}')`;
                imgIndex = (imgIndex + 1) % hoverImages.length;
            }, speedMs);
        }
    });

    card.addEventListener('mouseleave', () => {
        if(window.innerWidth > 768) {
            clearInterval(hoverInterval);
            card.style.backgroundImage = originalBg; 
        }
    });
});
const dots = Array.from(document.querySelectorAll('.dot'));

function updateCarousel() {
    cards.forEach((card, index) => {
        card.className = 'project-card'; 
        if (index === currentIndex) {
            card.classList.add('active'); 
        } else if (index === (currentIndex - 1 + cards.length) % cards.length) {
            card.classList.add('prev'); 
        } else if (index === (currentIndex + 1) % cards.length) {
            card.classList.add('next'); 
        } else {
            card.classList.add('hidden'); 
        }
    });
    dots.forEach((dot, index) => {
        dot.classList.toggle('active', index === currentIndex);
    });

    const infoContainer = document.getElementById('info-container');
    if (infoContainer) {
        infoContainer.style.opacity = 0;
        clearTimeout(textUpdateTimeout);
        textUpdateTimeout = setTimeout(() => {
            document.getElementById('info-hods').innerHTML = projectData[currentIndex].hods;
            document.getElementById('info-desc').innerText = projectData[currentIndex].desc;
            infoContainer.style.opacity = 1;
        }, 300);
    }
}

function nextSlide() {
    currentIndex = (currentIndex + 1) % cards.length;
    updateCarousel();
}

function startInterval() { 
    if(carouselInterval) clearInterval(carouselInterval);
    carouselInterval = setInterval(nextSlide, 4000); 
}

function resetInterval() { 
    clearInterval(carouselInterval); 
    if(!isHovering) startInterval();
}
        
function closeMobileInfo() {
    const infoCol = document.getElementById('info-col');
    if (infoCol) infoCol.classList.remove('mobile-visible');
    startInterval();
}

if (cards.length > 0 && dotsContainer) {
    updateCarousel();
    startInterval();
}

const carouselEl = document.getElementById('carousel');
        
if (carouselEl) {
    carouselEl.addEventListener('mouseenter', () => {
        isHovering = true;
        clearInterval(carouselInterval); 
    });
    carouselEl.addEventListener('mouseleave', () => {
        isHovering = false;
        startInterval(); 
    });
}

let touchStartX = 0;
let touchEndX = 0;

if (carouselEl) {
    carouselEl.addEventListener('touchstart', (e) => {
        touchStartX = e.changedTouches[0].screenX;
        isHovering = true; 
        clearInterval(carouselInterval);
    }, {passive: true});

    carouselEl.addEventListener('touchend', (e) => {
        touchEndX = e.changedTouches[0].screenX;
        isHovering = false;
        handleSwipe();
        startInterval();
    }, {passive: true});
}

// === Dynamische Hover-Diashow für CMS Projekt-Karten (data-gallery) ===
function initCompProjectCardSlideshow() {
    document.querySelectorAll('.comp-project-card[data-gallery]').forEach((card) => {
        if (card.dataset.slideshowBound === '1') return;
        card.dataset.slideshowBound = '1';

        const imgLayer = card.querySelector('.card-image');
        if (!imgLayer) return;

        let gallery = [];
        try {
            gallery = JSON.parse(card.getAttribute('data-gallery') || '[]');
        } catch (e) {
            gallery = [];
        }
        if (!Array.isArray(gallery) || gallery.length === 0) return;

        const defaultBg = imgLayer.getAttribute('data-default-bg') || '';
        let timerId = null;

        card.addEventListener('mouseenter', () => {
            if (window.innerWidth <= 768) return;
            let idx = 0;
            const speedStr = getComputedStyle(document.documentElement).getPropertyValue('--diashow-speed').trim() || '1.2s';
            const speedMs = (parseFloat(speedStr) || 1.2) * 1000;

            imgLayer.style.backgroundImage = `url('${gallery[idx]}')`;
            idx = (idx + 1) % gallery.length;

            if (gallery.length > 1) {
                timerId = setInterval(() => {
                    imgLayer.style.backgroundImage = `url('${gallery[idx]}')`;
                    idx = (idx + 1) % gallery.length;
                }, speedMs);
            }
        });

        card.addEventListener('mouseleave', () => {
            if (timerId) {
                clearInterval(timerId);
                timerId = null;
            }
            imgLayer.style.backgroundImage = defaultBg ? `url('${defaultBg}')` : '';
        });
    });
}
initCompProjectCardSlideshow();

// === Modulares CMS-Karussell (3D Coverflow / Flacher Slider + Sync-Info-Spalte) ===
function initCmsCarousels() {
    document.querySelectorAll('[data-cms-carousel="1"]').forEach((widget) => {
        if (widget.dataset.carouselReady === '1') return;
        widget.dataset.carouselReady = '1';

        const slides = Array.from(widget.querySelectorAll(':scope > .cms-carousel-main .cms-carousel-slide'));
        if (slides.length === 0) return;

        const dots = Array.from(widget.querySelectorAll(':scope > .cms-carousel-main .cms-carousel-dots .dot'));
        const infoBox = widget.querySelector(':scope > .cms-carousel-info');
        const infoPanels = infoBox
            ? Array.from(infoBox.querySelectorAll(':scope > .cms-carousel-info-panels > .cms-carousel-info-panel'))
            : [];
        const closeMobileBtn = infoBox ? infoBox.querySelector('.cms-mobile-info-close') : null;
        const stage = widget.querySelector(':scope > .cms-carousel-main > .cms-carousel-stage');

        const autoplay = widget.getAttribute('data-autoplay') !== '0' && slides.length > 1;
        const intervalMs = Math.max(1500, parseInt(widget.getAttribute('data-interval') || '4000', 10));
        const useMobileSheet = widget.classList.contains('has-mobile-sheet');

        let activeIdx = 0;
        let timer = null;
        let paused = false;
        let visibleIndices = slides.map((_, i) => i);

        function renderState() {
            const visCount = visibleIndices.length;
            if (visCount === 0) {
                slides.forEach((s) => {
                    s.classList.remove('active', 'prev', 'next');
                    s.classList.add('hidden');
                });
                return;
            }
            if (!visibleIndices.includes(activeIdx)) {
                activeIdx = visibleIndices[0];
            }
            const posInVis = visibleIndices.indexOf(activeIdx);
            const nextSlideIdx = visCount > 1 ? visibleIndices[(posInVis + 1) % visCount] : -1;
            const prevSlideIdx = visCount > 2 ? visibleIndices[(posInVis - 1 + visCount) % visCount] : -1;

            slides.forEach((slide, idx) => {
                slide.classList.remove('active', 'prev', 'next', 'hidden');
                if (idx === activeIdx) {
                    slide.classList.add('active');
                } else if (idx === nextSlideIdx) {
                    slide.classList.add('next');
                } else if (idx === prevSlideIdx) {
                    slide.classList.add('prev');
                } else {
                    slide.classList.add('hidden');
                }
            });

            dots.forEach((dot, idx) => {
                dot.style.display = visibleIndices.includes(idx) ? '' : 'none';
                dot.classList.toggle('active', idx === activeIdx);
            });

            if (infoPanels.length > 0) {
                const targetInfoIdx = infoPanels[activeIdx] ? activeIdx : 0;
                infoPanels.forEach((panel, idx) => {
                    panel.classList.toggle('active', idx === targetInfoIdx);
                });
            }
        }

        widget._frApplyCarouselFilter = function (targetLower) {
            visibleIndices = slides
                .map((s, idx) => {
                    const val = (s.getAttribute('data-filter-val') || '').trim().toLowerCase();
                    return targetLower === '*' || val === targetLower ? idx : -1;
                })
                .filter((i) => i !== -1);
            activeIdx = visibleIndices.length > 0 ? visibleIndices[0] : 0;
            renderState();
            startAuto();
        };

        function startAuto() {
            stopAuto();
            if (autoplay && !paused && visibleIndices.length > 1) {
                timer = setInterval(() => {
                    const pos = visibleIndices.indexOf(activeIdx);
                    activeIdx = visibleIndices[(pos + 1) % visibleIndices.length];
                    renderState();
                }, intervalMs);
            }
        }

        function stopAuto() {
            if (timer) {
                clearInterval(timer);
                timer = null;
            }
        }

        slides.forEach((slide, idx) => {
            // Capture-Phase: Klick auf seitliche Karte (prev/next) dreht zuerst das Karussell,
            // statt sofort einem inneren <a href> Link zu folgen!
            slide.addEventListener('click', (e) => {
                if (idx !== activeIdx) {
                    e.preventDefault();
                    e.stopPropagation();
                    activeIdx = idx;
                    renderState();
                    startAuto();
                    return;
                }

                if (useMobileSheet && infoBox && window.innerWidth <= 768 && !infoBox.classList.contains('mobile-visible')) {
                    e.preventDefault();
                    e.stopPropagation();
                    paused = true;
                    stopAuto();
                    infoBox.classList.add('mobile-visible');
                }
            }, true);
        });

        dots.forEach((dot, idx) => {
            dot.addEventListener('click', () => {
                activeIdx = idx;
                renderState();
                startAuto();
            });
        });

        if (closeMobileBtn && infoBox) {
            closeMobileBtn.addEventListener('click', () => {
                infoBox.classList.remove('mobile-visible');
                paused = false;
                startAuto();
            });
        }

        if (stage) {
            stage.addEventListener('mouseenter', () => {
                paused = true;
                stopAuto();
            });
            stage.addEventListener('mouseleave', () => {
                paused = false;
                startAuto();
            });

            let startX = 0;
            stage.addEventListener('touchstart', (e) => {
                startX = e.changedTouches[0].screenX;
                paused = true;
                stopAuto();
            }, { passive: true });

            stage.addEventListener('touchend', (e) => {
                const endX = e.changedTouches[0].screenX;
                const diff = endX - startX;
                if (Math.abs(diff) > 40 && slides.length > 1) {
                    activeIdx = diff < 0
                        ? (activeIdx + 1) % slides.length
                        : (activeIdx - 1 + slides.length) % slides.length;
                    renderState();
                }
                paused = false;
                startAuto();
            }, { passive: true });
        }

        renderState();
        startAuto();
    });
}
initCmsCarousels();

// === CMS PopUps & Action-Routing (Öffnen, Schließen, ESC, Backdrop & Video-Auto-Pause) ===
function closeCmsPopupElement(overlayEl) {
    if (!overlayEl) return;
    overlayEl.classList.remove('is-open');
    overlayEl.setAttribute('aria-hidden', 'true');

    // Eingebettete Filmrausch-Video-Player (MP4, YouTube, Vimeo) sauber stoppen & zurücksetzen
    overlayEl.querySelectorAll('[data-fr-video="1"]').forEach((vp) => {
        if (typeof vp._frStopVideo === 'function') {
            vp._frStopVideo();
        }
    });

    // Sonstige HTML5-Videos oder Video-Iframes beim Schließen automatisch pausieren
    overlayEl.querySelectorAll('video').forEach((vid) => {
        try {
            vid.pause();
        } catch (e) {}
    });
    overlayEl.querySelectorAll('iframe').forEach((frame) => {
        const src = frame.getAttribute('src') || '';
        if (/youtube\.com|youtube-nocookie\.com|youtu\.be|vimeo\.com/i.test(src)) {
            frame.setAttribute('src', src);
        }
    });

    // URL-Hash sauber zurücksetzen, falls das geschlossene PopUp gerade als Deep-Link in der URL stand
    const closedId = overlayEl.getAttribute('data-popup-id') || '';
    if (closedId && window.location.hash === '#' + encodeURIComponent(closedId) && window.self === window.top) {
        history.replaceState(null, '', window.location.pathname + window.location.search);
    }
}

function openCmsPopupById(targetId, syncHash = true) {
    if (!targetId) return false;
    const popupEl = document.querySelector(`.cms-popup-overlay[data-popup-id="${CSS.escape(targetId)}"]`);
    if (!popupEl) return false;
    popupEl.classList.add('is-open');
    popupEl.setAttribute('aria-hidden', 'false');
    if (syncHash && window.self === window.top) {
        history.replaceState(null, '', '#' + encodeURIComponent(targetId));
    }
    return true;
}

window.resolveFilmrauschDeepLink = function resolveFilmrauschDeepLink() {
    if (!window.location.hash || window.location.hash.length <= 1) return;
    let rawHash = window.location.hash.slice(1);
    try {
        rawHash = decodeURIComponent(rawHash);
    } catch (_) {}
    rawHash = rawHash.trim();
    if (!rawHash) return;

    // 1. Query-Loop Filter-Deep-Link (z. B. #filter=Dokumentarfilm)
    if (rawHash.toLowerCase().startsWith('filter=')) {
        const filterVal = rawHash.slice(7).trim().toLowerCase();
        if (filterVal) {
            const buttons = Array.from(document.querySelectorAll('.cms-filter-btn'));
            const matchBtn = buttons.find((b) => {
                const dv = (b.getAttribute('data-filter-value') || '').trim().toLowerCase();
                const txt = (b.textContent || '').trim().toLowerCase();
                return dv === filterVal || txt === filterVal;
            });
            if (matchBtn) {
                matchBtn.click();
                const loopWrap = matchBtn.closest('.query-loop-wrapper') || matchBtn;
                loopWrap.scrollIntoView({ behavior: 'smooth', block: 'start' });
                return;
            }
        }
    }

    // 2. PopUp Deep-Link (z. B. #projekt-12 oder #mein-popup)
    if (openCmsPopupById(rawHash, false)) {
        return;
    }

    // 3. Beliebige Section oder Block mit ID (#kontakt, #showreel, #mein-anker, ...)
    const targetEl = document.getElementById(rawHash)
        || ((rawHash === 'frame-5' || rawHash === 'kontakt')
            ? (document.querySelector('.cms-page-content section:has(.contact-form)') || document.querySelector('.contact-form'))
            : null);

    if (targetEl) {
        const parentPopup = targetEl.closest('.cms-popup-overlay');
        if (parentPopup && !parentPopup.classList.contains('is-open')) {
            parentPopup.classList.add('is-open');
            parentPopup.setAttribute('aria-hidden', 'false');
        }
        const useStart = targetEl.tagName === 'SECTION'
            && (targetEl.classList.contains('is-fullscreen') || targetEl.classList.contains('is-tall-section'));
        targetEl.scrollIntoView({ behavior: 'smooth', block: useStart ? 'start' : 'center' });
    }
};

window.addEventListener('hashchange', () => {
    window.resolveFilmrauschDeepLink();
});

function initCmsPopups() {
    document.addEventListener('click', (e) => {
        const openTrigger = e.target.closest('[data-popup-open]');
        if (openTrigger) {
            // Im 3D-Karussell: Klick auf eine seitliche (nicht aktive) Karte dreht erst das Karussell statt das PopUp zu öffnen
            if (openTrigger.closest('.cms-carousel-slide:not(.active)')) {
                return;
            }
            e.preventDefault();
            e.stopPropagation();
            const targetId = openTrigger.getAttribute('data-popup-open') || '';
            if (!targetId) return;
            openCmsPopupById(targetId, true);
            return;
        }

        const closeTrigger = e.target.closest('[data-popup-action="close"]');
        if (closeTrigger) {
            e.preventDefault();
            e.stopPropagation();
            const specificTarget = closeTrigger.getAttribute('data-popup-target') || '';
            if (specificTarget) {
                const specificPopup = document.querySelector(`.cms-popup-overlay[data-popup-id="${CSS.escape(specificTarget)}"]`);
                closeCmsPopupElement(specificPopup);
            } else {
                const parentPopup = closeTrigger.closest('.cms-popup-overlay')
                    || document.querySelector('.cms-popup-overlay.is-open');
                closeCmsPopupElement(parentPopup);
            }
            return;
        }

        // Klick direkt auf den abgedunkelten Hintergrund schließt das PopUp
        if (e.target.classList && e.target.classList.contains('cms-popup-overlay')) {
            closeCmsPopupElement(e.target);
        }
    }, true);

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            // Wenn eine Galerie-Lightbox offen ist, schließt ESC zuerst nur die Lightbox
            const openLightbox = document.querySelector('.fr-lightbox-overlay.is-open');
            if (openLightbox) return;
            document.querySelectorAll('.cms-popup-overlay.is-open').forEach(closeCmsPopupElement);
        }
    });
}
initCmsPopups();

// === FILMRAUSCH CUSTOM CINEMA VIDEO PLAYER ENGINE (MP4, YOUTUBE & VIMEO) ===
(function () {
    let ytApiPromise = null;
    let vimeoApiPromise = null;

    function loadYouTubeApi() {
        if (window.YT && window.YT.Player) return Promise.resolve(window.YT);
        if (ytApiPromise) return ytApiPromise;
        ytApiPromise = new Promise((resolve) => {
            const prevReady = window.onYouTubeIframeAPIReady;
            window.onYouTubeIframeAPIReady = () => {
                if (typeof prevReady === 'function') prevReady();
                resolve(window.YT);
            };
            const tag = document.createElement('script');
            tag.src = 'https://www.youtube.com/iframe_api';
            document.head.appendChild(tag);
        });
        return ytApiPromise;
    }

    function loadVimeoApi() {
        if (window.Vimeo && window.Vimeo.Player) return Promise.resolve(window.Vimeo);
        if (vimeoApiPromise) return vimeoApiPromise;
        vimeoApiPromise = new Promise((resolve) => {
            const tag = document.createElement('script');
            tag.src = 'https://player.vimeo.com/api/player.js';
            tag.onload = () => resolve(window.Vimeo);
            document.head.appendChild(tag);
        });
        return vimeoApiPromise;
    }

    function formatVideoTime(sec) {
        const s = Math.max(0, Math.floor(Number(sec) || 0));
        const mins = Math.floor(s / 60);
        const rem = s % 60;
        return String(mins).padStart(2, '0') + ':' + String(rem).padStart(2, '0');
    }

    function initSingleFilmrauschPlayer(root) {
        if (root.dataset.frVideoInit === '1') return;
        root.dataset.frVideoInit = '1';

        const provider = root.dataset.provider || 'none';
        const videoId = root.dataset.videoId || '';
        const videoHash = root.dataset.videoHash || '';
        const videoSrc = root.dataset.videoSrc || '';
        const mode = root.dataset.mode || 'player';

        const mediaBox = root.querySelector('.fr-vp-media');
        const clickLayer = root.querySelector('.fr-vp-clicklayer');
        const poster = root.querySelector('.fr-vp-poster');
        const playBtn = root.querySelector('.fr-vp-play-btn');
        const muteBtn = root.querySelector('.fr-vp-mute-btn');
        const volSlider = root.querySelector('.fr-vp-volume');
        const fsBtn = root.querySelector('.fr-vp-fs-btn');
        const timeEl = root.querySelector('.fr-vp-time');
        const progWrap = root.querySelector('.fr-vp-progress-wrap');
        const progFill = root.querySelector('.fr-vp-progress-fill');
        const progThumb = root.querySelector('.fr-vp-progress-thumb');
        const bgSoundBtn = root.querySelector('.fr-vp-bg-sound-btn');

        let adapter = null;
        let isPlaying = false;
        let isMuted = mode === 'background';
        let duration = 0;
        let currentTime = 0;
        let tickTimer = null;
        let hideControlsTimer = null;

        function setProgressUi(cur, dur) {
            currentTime = Number(cur) || 0;
            duration = Number(dur) || duration || 0;
            const pct = duration > 0 ? Math.min(100, Math.max(0, (currentTime / duration) * 100)) : 0;
            if (progFill) progFill.style.width = pct + '%';
            if (progThumb) progThumb.style.left = pct + '%';
            if (timeEl) timeEl.innerText = formatVideoTime(currentTime) + ' / ' + formatVideoTime(duration);
        }

        function setPlayingUi(playing) {
            isPlaying = playing;
            root.classList.toggle('is-playing', playing);
            if (playing) {
                scheduleHideControls();
            } else {
                clearTimeout(hideControlsTimer);
                root.classList.remove('controls-hidden');
            }
        }

        function setMutedUi(muted) {
            isMuted = muted;
            root.classList.toggle('is-muted', muted);
            if (bgSoundBtn) {
                const spanEl = bgSoundBtn.querySelector('span');
                if (spanEl) {
                    spanEl.innerText = muted ? '[ Sound An ]' : '[ Sound Aus ]';
                } else {
                    bgSoundBtn.innerText = muted ? '[ Sound An ]' : '[ Sound Aus ]';
                }
            }
        }

        function scheduleHideControls() {
            clearTimeout(hideControlsTimer);
            root.classList.remove('controls-hidden');
            if (isPlaying && mode === 'player') {
                hideControlsTimer = setTimeout(() => {
                    if (isPlaying) root.classList.add('controls-hidden');
                }, 2500);
            }
        }

        async function mountPlayer(autoplay) {
            if (adapter) {
                if (autoplay) adapter.play();
                return;
            }
            root.classList.add('is-started');

            if (provider === 'mp4') {
                const vid = document.createElement('video');
                vid.src = videoSrc;
                vid.playsInline = true;
                vid.preload = 'auto';
                if (mode === 'background') {
                    vid.muted = true;
                    vid.loop = true;
                    vid.autoplay = true;
                }
                mediaBox.innerHTML = '';
                mediaBox.appendChild(vid);

                vid.addEventListener('loadedmetadata', () => setProgressUi(vid.currentTime, vid.duration));
                vid.addEventListener('timeupdate', () => setProgressUi(vid.currentTime, vid.duration));
                vid.addEventListener('play', () => setPlayingUi(true));
                vid.addEventListener('pause', () => setPlayingUi(false));
                vid.addEventListener('ended', () => setPlayingUi(false));

                adapter = {
                    play: () => vid.play().catch(() => {}),
                    pause: () => vid.pause(),
                    seek: (sec) => { vid.currentTime = sec; },
                    setVolume: (v) => { vid.volume = v; vid.muted = v === 0; setMutedUi(vid.muted); },
                    setMuted: (m) => { vid.muted = m; setMutedUi(m); },
                    destroy: () => { vid.pause(); vid.removeAttribute('src'); vid.load(); mediaBox.innerHTML = ''; },
                };
                if (autoplay) adapter.play();
                return;
            }

            if (provider === 'youtube' && videoId) {
                const YT = await loadYouTubeApi();
                const mountEl = document.createElement('div');
                mediaBox.innerHTML = '';
                mediaBox.appendChild(mountEl);

                const ytPlayer = new YT.Player(mountEl, {
                    host: 'https://www.youtube-nocookie.com',
                    videoId: videoId,
                    playerVars: {
                        autoplay: autoplay ? 1 : 0,
                        mute: mode === 'background' ? 1 : 0,
                        loop: mode === 'background' ? 1 : 0,
                        playlist: mode === 'background' ? videoId : undefined,
                        controls: 0,
                        modestbranding: 1,
                        rel: 0,
                        iv_load_policy: 3,
                        fs: 0,
                        disablekb: 1,
                        playsinline: 1,
                    },
                    events: {
                        onReady: (e) => {
                            if (autoplay) e.target.playVideo();
                            setProgressUi(0, e.target.getDuration() || 0);
                            tickTimer = setInterval(() => {
                                try {
                                    setProgressUi(e.target.getCurrentTime(), e.target.getDuration());
                                } catch (err) {}
                            }, 250);
                        },
                        onStateChange: (e) => {
                            if (e.data === YT.PlayerState.PLAYING) {
                                root.classList.remove('is-paused-shield');
                                setPlayingUi(true);
                            } else if (e.data === YT.PlayerState.PAUSED || e.data === YT.PlayerState.ENDED) {
                                setPlayingUi(false);
                                if (mode === 'player') {
                                    root.classList.add('is-paused-shield');
                                }
                            }
                        },
                    },
                });

                adapter = {
                    play: () => { try { ytPlayer.playVideo(); } catch (e) {} },
                    pause: () => { try { ytPlayer.pauseVideo(); } catch (e) {} },
                    seek: (sec) => { try { ytPlayer.seekTo(sec, true); } catch (e) {} },
                    setVolume: (v) => {
                        try {
                            ytPlayer.setVolume(Math.round(v * 100));
                            if (v === 0) { ytPlayer.mute(); setMutedUi(true); }
                            else { ytPlayer.unMute(); setMutedUi(false); }
                        } catch (e) {}
                    },
                    setMuted: (m) => {
                        try {
                            if (m) ytPlayer.mute(); else ytPlayer.unMute();
                            setMutedUi(m);
                        } catch (e) {}
                    },
                    destroy: () => {
                        clearInterval(tickTimer);
                        try { ytPlayer.destroy(); } catch (e) {}
                        mediaBox.innerHTML = '';
                    },
                };
                return;
            }

            if (provider === 'vimeo' && videoId) {
                const Vimeo = await loadVimeoApi();
                const iframe = document.createElement('iframe');
                const hashParam = videoHash ? '&h=' + encodeURIComponent(videoHash) : '';
                const bgParams = mode === 'background' ? '&background=1&muted=1&loop=1' : '&controls=0';
                iframe.src = `https://player.vimeo.com/video/${encodeURIComponent(videoId)}?autoplay=${autoplay ? 1 : 0}&title=0&byline=0&portrait=0&dnt=1${bgParams}${hashParam}`;
                iframe.allow = 'autoplay; fullscreen; picture-in-picture';
                iframe.allowFullscreen = true;
                mediaBox.innerHTML = '';
                mediaBox.appendChild(iframe);

                const vmPlayer = new Vimeo.Player(iframe);
                vmPlayer.getDuration().then((d) => setProgressUi(0, d)).catch(() => {});
                vmPlayer.on('timeupdate', (data) => setProgressUi(data.seconds, data.duration));
                vmPlayer.on('play', () => setPlayingUi(true));
                vmPlayer.on('pause', () => setPlayingUi(false));
                vmPlayer.on('ended', () => setPlayingUi(false));

                adapter = {
                    play: () => vmPlayer.play().catch(() => {}),
                    pause: () => vmPlayer.pause().catch(() => {}),
                    seek: (sec) => vmPlayer.setCurrentTime(sec).catch(() => {}),
                    setVolume: (v) => { vmPlayer.setVolume(v).catch(() => {}); setMutedUi(v === 0); },
                    setMuted: (m) => { vmPlayer.setMuted(m).catch(() => {}); setMutedUi(m); },
                    destroy: () => {
                        vmPlayer.destroy().catch(() => {});
                        mediaBox.innerHTML = '';
                    },
                };
            }
        }

        const openInCinema = root.dataset.cinemaPopup === '1' && mode === 'player';

        function stopAndReset() {
            clearInterval(tickTimer);
            clearTimeout(hideControlsTimer);
            if (adapter) {
                adapter.destroy();
                adapter = null;
            }
            root.classList.remove('is-started', 'is-playing', 'controls-hidden', 'is-paused-shield');
            setProgressUi(0, 0);
        }
        root._frStopVideo = stopAndReset;
        root._frStartVideo = () => mountPlayer(true);

        if (poster) {
            poster.addEventListener('click', (e) => {
                if (openInCinema) {
                    e.preventDefault();
                    e.stopPropagation();
                    openCinemaViewerForPlayer(root);
                    return;
                }
                mountPlayer(true);
            });
        }
        if (clickLayer) {
            clickLayer.addEventListener('click', () => {
                if (openInCinema) { openCinemaViewerForPlayer(root); return; }
                if (!adapter) { mountPlayer(true); return; }
                if (isPlaying) adapter.pause(); else adapter.play();
                scheduleHideControls();
            });
        }
        if (playBtn) {
            playBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                if (openInCinema) { openCinemaViewerForPlayer(root); return; }
                if (!adapter) { mountPlayer(true); return; }
                if (isPlaying) adapter.pause(); else adapter.play();
            });
        }
        if (muteBtn) {
            muteBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                if (!adapter) return;
                adapter.setMuted(!isMuted);
            });
        }
        if (volSlider) {
            volSlider.addEventListener('input', (e) => {
                e.stopPropagation();
                if (!adapter) return;
                adapter.setVolume(parseFloat(e.target.value));
            });
        }
        if (progWrap) {
            progWrap.addEventListener('click', (e) => {
                e.stopPropagation();
                if (!adapter || duration <= 0) return;
                const rect = progWrap.getBoundingClientRect();
                const ratio = Math.min(1, Math.max(0, (e.clientX - rect.left) / rect.width));
                const targetSec = ratio * duration;
                adapter.seek(targetSec);
                setProgressUi(targetSec, duration);
            });
        }
        if (fsBtn) {
            const syncFsState = () => {
                const isFs = (document.fullscreenElement === root) || (document.webkitFullscreenElement === root);
                root.classList.toggle('is-fullscreen', isFs);
                fsBtn.setAttribute('aria-label', isFs ? 'Vollbild verlassen' : 'Vollbild');
            };
            document.addEventListener('fullscreenchange', syncFsState);
            document.addEventListener('webkitfullscreenchange', syncFsState);

            fsBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                if (document.fullscreenElement === root) {
                    document.exitFullscreen().catch(() => {});
                } else if (root.requestFullscreen) {
                    root.requestFullscreen().catch(() => {});
                }
            });
        }
        if (bgSoundBtn) {
            bgSoundBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                if (!adapter) return;
                adapter.setMuted(!isMuted);
            });
        }

        root.addEventListener('mousemove', scheduleHideControls);
        root.addEventListener('keydown', (e) => {
            if (!adapter || mode !== 'player') return;
            if (e.key === ' ' || e.key.toLowerCase() === 'k') {
                e.preventDefault();
                if (isPlaying) adapter.pause(); else adapter.play();
            } else if (e.key.toLowerCase() === 'm') {
                adapter.setMuted(!isMuted);
            } else if (e.key.toLowerCase() === 'f') {
                if (document.fullscreenElement === root) document.exitFullscreen().catch(() => {});
                else if (root.requestFullscreen) root.requestFullscreen().catch(() => {});
            } else if (e.key === 'ArrowRight' && duration > 0) {
                adapter.seek(Math.min(duration, currentTime + 5));
            } else if (e.key === 'ArrowLeft' && duration > 0) {
                adapter.seek(Math.max(0, currentTime - 5));
            }
        });

        // Hintergrund-Loop startet automatisch stumm
        if (mode === 'background') {
            mountPlayer(true);
        }
    }

    // === CINEMA-POPUP VIEWER OVERLAY ===
    let cinemaOverlay = null;
    let cinemaStage = null;
    let cinemaActivePlayer = null;
    let cinemaCloseTimer = null;

    function ensureCinemaOverlay() {
        if (cinemaOverlay) return cinemaOverlay;
        cinemaOverlay = document.createElement('div');
        cinemaOverlay.className = 'fr-cinema-overlay';
        cinemaOverlay.id = 'fr-cinema-overlay';
        cinemaOverlay.setAttribute('role', 'dialog');
        cinemaOverlay.setAttribute('aria-modal', 'true');
        cinemaOverlay.setAttribute('aria-label', 'Cinema Video-Viewer');
        cinemaOverlay.innerHTML = `
            <button type="button" class="fr-cinema-close" aria-label="Cinema-Viewer schließen">✕</button>
            <div class="fr-cinema-stage"></div>
        `;
        document.body.appendChild(cinemaOverlay);
        cinemaStage = cinemaOverlay.querySelector('.fr-cinema-stage');

        const closeBtn = cinemaOverlay.querySelector('.fr-cinema-close');
        if (closeBtn) closeBtn.addEventListener('click', closeCinemaViewer);
        cinemaOverlay.addEventListener('click', (e) => {
            if (e.target === cinemaOverlay) closeCinemaViewer();
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && cinemaOverlay && cinemaOverlay.classList.contains('is-open')) {
                if (document.fullscreenElement) return;
                closeCinemaViewer();
            }
        });
        return cinemaOverlay;
    }

    function openCinemaViewerForPlayer(sourcePlayer) {
        ensureCinemaOverlay();
        clearTimeout(cinemaCloseTimer);

        if (cinemaActivePlayer && typeof cinemaActivePlayer._frStopVideo === 'function') {
            cinemaActivePlayer._frStopVideo();
            cinemaActivePlayer = null;
        }
        cinemaStage.innerHTML = '';

        const clone = sourcePlayer.cloneNode(true);
        clone.removeAttribute('data-fr-video-init');
        clone.dataset.cinemaPopup = '0';
        clone.classList.remove('is-cinema-trigger', 'container-1000', 'container-1200', 'is-started', 'is-playing', 'controls-hidden', 'is-loading', 'is-paused-shield');
        const mediaEl = clone.querySelector('.fr-vp-media');
        if (mediaEl) mediaEl.innerHTML = '';

        const videoTitle = (sourcePlayer.dataset.videoTitle || '').trim();
        cinemaStage.appendChild(clone);
        if (videoTitle !== '') {
            const titleEl = document.createElement('div');
            titleEl.className = 'fr-cinema-title';
            titleEl.innerText = videoTitle;
            cinemaStage.appendChild(titleEl);
        }

        initSingleFilmrauschPlayer(clone);
        cinemaActivePlayer = clone;

        document.body.classList.add('fr-cinema-open');
        requestAnimationFrame(() => {
            cinemaOverlay.classList.add('is-open');
            if (typeof clone._frStartVideo === 'function') {
                clone._frStartVideo();
            }
            clone.focus();
        });
    }

    function closeCinemaViewer() {
        if (!cinemaOverlay || !cinemaOverlay.classList.contains('is-open')) return;
        cinemaOverlay.classList.remove('is-open');
        document.body.classList.remove('fr-cinema-open');

        const playerToStop = cinemaActivePlayer;
        cinemaActivePlayer = null;
        if (playerToStop && typeof playerToStop._frStopVideo === 'function') {
            playerToStop._frStopVideo();
        }
        clearTimeout(cinemaCloseTimer);
        cinemaCloseTimer = setTimeout(() => {
            if (cinemaStage && !cinemaOverlay.classList.contains('is-open')) {
                cinemaStage.innerHTML = '';
            }
        }, 360);
    }

    document.querySelectorAll('[data-fr-video="1"]').forEach(initSingleFilmrauschPlayer);
})();

// === FILMRAUSCH SZENENBILDER-GALERIE LIGHTBOX ===
(function () {
    const items = document.querySelectorAll('.fr-gallery-item[data-lightbox-src]');
    if (items.length === 0) return;

    const overlay = document.createElement('div');
    overlay.className = 'fr-lightbox-overlay';
    overlay.setAttribute('role', 'dialog');
    overlay.setAttribute('aria-modal', 'true');
    overlay.innerHTML = `
        <button type="button" class="fr-lightbox-close" aria-label="Schließen">✕</button>
        <button type="button" class="fr-lightbox-nav is-prev" aria-label="Vorheriges Bild">‹</button>
        <img class="fr-lightbox-img" src="" alt="">
        <div class="fr-lightbox-meta">
            <span class="fr-lightbox-counter"></span>
            <span class="fr-lightbox-caption"></span>
        </div>
        <button type="button" class="fr-lightbox-nav is-next" aria-label="Nächstes Bild">›</button>
    `;
    document.body.appendChild(overlay);

    const imgEl = overlay.querySelector('.fr-lightbox-img');
    const counterEl = overlay.querySelector('.fr-lightbox-counter');
    const captionEl = overlay.querySelector('.fr-lightbox-caption');
    const prevBtn = overlay.querySelector('.fr-lightbox-nav.is-prev');
    const nextBtn = overlay.querySelector('.fr-lightbox-nav.is-next');
    const closeBtn = overlay.querySelector('.fr-lightbox-close');

    let activeGroup = [];
    let activeIndex = 0;

    function renderLightbox() {
        const entry = activeGroup[activeIndex];
        if (!entry) return;
        imgEl.src = entry.src;
        imgEl.alt = entry.alt || '';
        counterEl.innerText = `${activeIndex + 1} / ${activeGroup.length}`;
        captionEl.innerText = entry.alt || '';
        prevBtn.style.display = activeGroup.length > 1 ? 'inline-flex' : 'none';
        nextBtn.style.display = activeGroup.length > 1 ? 'inline-flex' : 'none';
    }

    function closeLightbox() {
        overlay.classList.remove('is-open');
    }

    document.addEventListener('click', (e) => {
        const trigger = e.target.closest('.fr-gallery-item[data-lightbox-src]');
        if (!trigger) return;
        const groupId = trigger.getAttribute('data-lightbox-group') || '';
        const groupNodes = groupId
            ? Array.from(document.querySelectorAll(`.fr-gallery-item[data-lightbox-group="${CSS.escape(groupId)}"]`))
            : [trigger];
        activeGroup = groupNodes.map((n) => ({
            src: n.getAttribute('data-lightbox-src') || '',
            alt: n.getAttribute('data-lightbox-alt') || '',
        }));
        activeIndex = Math.max(0, groupNodes.indexOf(trigger));
        renderLightbox();
        overlay.classList.add('is-open');
    });

    closeBtn.addEventListener('click', closeLightbox);
    overlay.addEventListener('click', (e) => {
        if (e.target === overlay) closeLightbox();
    });
    prevBtn.addEventListener('click', () => {
        if (activeGroup.length < 2) return;
        activeIndex = (activeIndex - 1 + activeGroup.length) % activeGroup.length;
        renderLightbox();
    });
    nextBtn.addEventListener('click', () => {
        if (activeGroup.length < 2) return;
        activeIndex = (activeIndex + 1) % activeGroup.length;
        renderLightbox();
    });

    document.addEventListener('keydown', (e) => {
        if (!overlay.classList.contains('is-open')) return;
        if (e.key === 'Escape') {
            e.stopPropagation();
            closeLightbox();
        } else if (e.key === 'ArrowLeft' && activeGroup.length > 1) {
            activeIndex = (activeIndex - 1 + activeGroup.length) % activeGroup.length;
            renderLightbox();
        } else if (e.key === 'ArrowRight' && activeGroup.length > 1) {
            activeIndex = (activeIndex + 1) % activeGroup.length;
            renderLightbox();
        }
    }, true);
})();

// === SCREENING-ROOM KATEGORIE-FILTER (QUERY LOOP) ===
(function () {
    const filterBars = document.querySelectorAll('[data-cms-filter-bar="1"]');
    if (filterBars.length === 0) return;

    const urlParams = new URLSearchParams(window.location.search);
    const initialFilterParam = (urlParams.get('filter') || '').trim().toLowerCase();

    filterBars.forEach((bar) => {
        const loopWrapper = bar.closest('.query-loop-wrapper');
        if (!loopWrapper) return;

        const pills = Array.from(bar.querySelectorAll('.cms-filter-pill[data-filter-target]'));
        const items = Array.from(loopWrapper.querySelectorAll('[data-filter-val]')).filter(
            (el) => el.closest('.query-loop-wrapper') === loopWrapper
        );

        function applyFilter(targetVal) {
            const targetLower = String(targetVal || '*').toLowerCase();

            pills.forEach((pill) => {
                const pVal = (pill.getAttribute('data-filter-target') || '*').toLowerCase();
                const isActive = pVal === targetLower;
                pill.classList.toggle('active', isActive);
                pill.setAttribute('aria-pressed', String(isActive));
            });

            // Falls ein 3D-/Flach-Karussell im Query Loop liegt, gezielt dessen Slide-Pool filtern
            const innerCarousel = loopWrapper.querySelector('[data-cms-carousel="1"]');
            if (innerCarousel && typeof innerCarousel._frApplyCarouselFilter === 'function') {
                innerCarousel._frApplyCarouselFilter(targetLower);
                return;
            }

            items.forEach((item) => {
                const itemVal = (item.getAttribute('data-filter-val') || '').trim().toLowerCase();
                const matches = targetLower === '*' || itemVal === targetLower;
                item.classList.remove('is-filter-reveal');
                if (matches) {
                    item.classList.remove('is-filter-hidden');
                    // Reflow für sanfte Einblend-Animation bei Wechsel
                    void item.offsetWidth;
                    item.classList.add('is-filter-reveal');
                } else {
                    item.classList.add('is-filter-hidden');
                }
            });
        }

        pills.forEach((pill) => {
            pill.addEventListener('click', () => {
                applyFilter(pill.getAttribute('data-filter-target') || '*');
            });
        });

        // Optionaler URL-Deep-Link (?filter=Imagefilm)
        if (initialFilterParam !== '') {
            const matchingPill = pills.find(
                (p) => (p.getAttribute('data-filter-target') || '').trim().toLowerCase() === initialFilterParam
            );
            if (matchingPill) {
                applyFilter(matchingPill.getAttribute('data-filter-target'));
            }
        }
    });
})();

function handleSwipe() {
    const threshold = 40; 
    if (touchEndX < touchStartX - threshold) {
        nextSlide();
        resetInterval();
    }
    if (touchEndX > touchStartX + threshold) {
        currentIndex = (currentIndex - 1 + cards.length) % cards.length;
        updateCarousel();
        resetInterval();
    }
}

// === Blenden-Animation ===
const apertureLinks = document.querySelectorAll('.trigger-aperture');
const apertureOverlay = document.getElementById('aperture');

apertureLinks.forEach(link => {
    link.addEventListener('click', (e) => {
        const target = link.getAttribute('href');
        if (!target || target === '#' || target.startsWith('#')) {
            return;
        }
        e.preventDefault();
        closeMenu();
        if (apertureOverlay) apertureOverlay.classList.add('close-iris');
        setTimeout(() => {
            window.location.href = target;
        }, 700);
    });
});

// === Eigene Fehlermeldungen & Kontaktformular-Logik (Server-Relay + lokaler Proof-of-Work-Spam-Schutz) ===
(function initAllContactForms() {
    // Reiner JS-SHA-256-Fallback für HTTP-Staging-Umgebungen ohne window.crypto.subtle
    function sha256PureJs(ascii) {
        const rightRotate = (value, amount) => (value >>> amount) | (value << (32 - amount));
        const mathPow = Math.pow;
        const maxWord = mathPow(2, 32);
        let result = '';
        const words = [];
        const asciiBitLength = ascii.length * 8;
        const hash = [];
        const k = [];
        let primeCounter = 0;
        const isComposite = {};
        for (let candidate = 2; primeCounter < 64; candidate++) {
            if (!isComposite[candidate]) {
                for (let i = 0; i < 313; i += candidate) isComposite[i] = candidate;
                hash[primeCounter] = (mathPow(candidate, 0.5) * maxWord) | 0;
                k[primeCounter++] = (mathPow(candidate, 1 / 3) * maxWord) | 0;
            }
        }
        ascii += '\x80';
        while ((ascii.length % 64) - 56) ascii += '\x00';
        for (let i = 0; i < ascii.length; i++) {
            const j = ascii.charCodeAt(i);
            words[i >> 2] |= j << (((3 - i) % 4) * 8);
        }
        words[words.length] = (asciiBitLength / maxWord) | 0;
        words[words.length] = asciiBitLength;
        for (let j = 0; j < words.length;) {
            const w = words.slice(j, (j += 16));
            const oldHash = hash.slice(0);
            for (let i = 0; i < 64; i++) {
                const w15 = w[i - 15], w2 = w[i - 2];
                const a = hash[0], e = hash[4];
                const temp1 = hash[7]
                    + (rightRotate(e, 6) ^ rightRotate(e, 11) ^ rightRotate(e, 25))
                    + ((e & hash[5]) ^ (~e & hash[6]))
                    + k[i]
                    + (w[i] = i < 16 ? w[i] : (
                        w[i - 16]
                        + (rightRotate(w15, 7) ^ rightRotate(w15, 18) ^ (w15 >>> 3))
                        + w[i - 7]
                        + (rightRotate(w2, 17) ^ rightRotate(w2, 19) ^ (w2 >>> 10))
                    ) | 0);
                const temp2 = (rightRotate(a, 2) ^ rightRotate(a, 13) ^ rightRotate(a, 22))
                    + ((a & hash[1]) ^ (a & hash[2]) ^ (hash[1] & hash[2]));
                hash.unshift((temp1 + temp2) | 0);
                hash[4] = (hash[4] + temp1) | 0;
                hash.pop();
            }
            for (let i = 0; i < 8; i++) hash[i] = (hash[i] + oldHash[i]) | 0;
        }
        for (let i = 0; i < 8; i++) {
            for (let j = 3; j + 1; j--) {
                const b = (hash[i] >> (j * 8)) & 255;
                result += (b < 16 ? '0' : '') + b.toString(16);
            }
        }
        return result;
    }

    async function sha256Hex(text) {
        if (window.crypto && window.crypto.subtle && typeof TextEncoder !== 'undefined') {
            const buf = await window.crypto.subtle.digest('SHA-256', new TextEncoder().encode(text));
            return Array.from(new Uint8Array(buf)).map((b) => b.toString(16).padStart(2, '0')).join('');
        }
        return sha256PureJs(text);
    }

    async function solvePowChallenge(ch) {
        const salt = String(ch.salt || '');
        const target = String(ch.challenge || '');
        const maxNum = Number(ch.max_number) || 75000;
        const chunkSize = (window.crypto && window.crypto.subtle) ? 800 : 1200;

        for (let n = 0; n <= maxNum; n++) {
            const digest = await sha256Hex(`${salt}:${n}`);
            if (digest === target) {
                return n;
            }
            if (n > 0 && n % chunkSize === 0) {
                await new Promise((r) => setTimeout(r, 0));
            }
        }
        return -1;
    }

    const customErrorMessages = {
        salutation: 'Bitte wähle eine Anrede aus.',
        name: 'Bitte verrate uns deinen Namen.',
        email: {
            valueMissing: 'Bitte gib deine E-Mail-Adresse ein.',
            typeMismatch: 'Das sieht nicht wie eine gültige E-Mail aus (z.B. hallo@firma.de).'
        },
        phone: 'Bitte hinterlasse eine Telefonnummer.',
        type: 'Welche Art von Projekt planst du?',
        message: 'Bitte beschreibe uns kurz deine Vision.',
        privacy: 'Bitte stimme der Datenschutzerklärung zu.'
    };

    document.querySelectorAll('.contact-form-container').forEach((container) => {
        if (container.dataset.cfBound === '1') return;
        container.dataset.cfBound = '1';

        const formEl = container.querySelector('form.contact-form');
        const successMessage = container.querySelector('.cf-success-message') || document.getElementById('successMessage');
        const errorBox = container.querySelector('.cf-error-message');
        const captchaBox = container.querySelector('.cf-captcha-box');
        const captchaTrigger = container.querySelector('.cf-captcha-trigger');
        const captchaLabel = container.querySelector('.cf-captcha-label');
        const powInput = container.querySelector('.cf-pow-payload');
        const submitBtn = container.querySelector('.cf-submit-btn') || formEl?.querySelector('button[type="submit"]');
        if (!formEl) return;

        const endpointUrl = formEl.getAttribute('action') || '/contact_submit.php';
        let captchaState = 'idle'; // idle | solving | verified
        let isSubmitting = false;

        const showFormError = (msg) => {
            if (!errorBox) return;
            errorBox.textContent = msg;
            errorBox.style.display = 'block';
        };
        const clearFormError = () => {
            if (!errorBox) return;
            errorBox.textContent = '';
            errorBox.style.display = 'none';
        };
        const resetCaptcha = () => {
            captchaState = 'idle';
            if (powInput) powInput.value = '';
            if (captchaBox) captchaBox.classList.remove('is-solving', 'is-verified', 'is-error');
            if (captchaTrigger) captchaTrigger.setAttribute('aria-pressed', 'false');
            if (captchaLabel) captchaLabel.textContent = 'Ich bin kein Roboter';
        };

        if (captchaTrigger && captchaBox && powInput) {
            captchaTrigger.addEventListener('click', async () => {
                if (captchaState === 'solving' || captchaState === 'verified') return;
                clearFormError();
                captchaState = 'solving';
                captchaBox.classList.remove('is-error', 'is-verified');
                captchaBox.classList.add('is-solving');
                if (captchaLabel) captchaLabel.textContent = 'Sicherheitsprüfung läuft…';

                try {
                    const sep = endpointUrl.includes('?') ? '&' : '?';
                    const resp = await fetch(`${endpointUrl}${sep}action=challenge`, {
                        method: 'GET',
                        headers: { Accept: 'application/json' },
                        cache: 'no-store'
                    });
                    const ch = await resp.json();
                    if (!resp.ok || !ch || !ch.success) {
                        throw new Error('Challenge konnte nicht geladen werden.');
                    }
                    const solution = await solvePowChallenge(ch);
                    if (solution < 0) {
                        throw new Error('Sicherheitsprüfung konnte nicht abgeschlossen werden.');
                    }

                    powInput.value = JSON.stringify({
                        salt: ch.salt,
                        challenge: ch.challenge,
                        ts: ch.ts,
                        exp: ch.exp,
                        sig: ch.sig,
                        solution
                    });
                    captchaState = 'verified';
                    captchaBox.classList.remove('is-solving', 'is-error');
                    captchaBox.classList.add('is-verified');
                    captchaTrigger.setAttribute('aria-pressed', 'true');
                    if (captchaLabel) captchaLabel.textContent = 'Verifiziert';
                } catch (err) {
                    resetCaptcha();
                    captchaBox.classList.add('is-error');
                    showFormError('Die Sicherheitsprüfung konnte nicht geladen werden. Bitte versuche es erneut.');
                }
            });
        }

        formEl.querySelectorAll('[required]').forEach((elem) => {
            elem.addEventListener('invalid', function () {
                let msg = 'Dieses Feld ist erforderlich.';
                const key = this.getAttribute('data-cf-field') || '';
                const messages = customErrorMessages[key];

                if (this.validity.valueMissing && messages) {
                    msg = typeof messages === 'object' ? messages.valueMissing : messages;
                } else if (this.validity.typeMismatch && messages) {
                    msg = typeof messages === 'object' ? messages.typeMismatch : 'Ungültiges Format.';
                }

                this.setCustomValidity(msg);
                this.classList.add('field-error');
            });

            const clearErr = function () {
                this.setCustomValidity('');
                this.classList.remove('field-error');
                clearFormError();
            };
            elem.addEventListener('input', clearErr);
            elem.addEventListener('change', clearErr);
        });

        formEl.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (isSubmitting) return;
            clearFormError();

            // Alle vorherigen Custom-Validity-Nachrichten vor erneuter Prüfung zurücksetzen
            formEl.querySelectorAll('[required]').forEach((el) => el.setCustomValidity(''));
            if (!formEl.reportValidity()) {
                return;
            }

            if (powInput && !powInput.value) {
                if (captchaBox) captchaBox.classList.add('is-error');
                showFormError('Bitte bestätige zuerst das Sicherheitsfeld („Ich bin kein Roboter“).');
                return;
            }

            isSubmitting = true;
            const origBtnText = submitBtn ? submitBtn.textContent : '';
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.textContent = 'Wird gesendet…';
            }

            try {
                const resp = await fetch(endpointUrl, {
                    method: 'POST',
                    body: new FormData(formEl),
                    headers: { Accept: 'application/json' }
                });
                let result = null;
                try {
                    result = await resp.json();
                } catch (_) {
                    result = null;
                }

                if (resp.ok && result && result.success) {
                    formEl.style.display = 'none';
                    if (successMessage) successMessage.style.display = 'block';
                    if (typeof window.__frUpdateSmartSnap === 'function') {
                        window.__frUpdateSmartSnap();
                    }
                    return;
                }

                const errMsg = (result && result.message)
                    ? result.message
                    : 'Die Anfrage konnte momentan nicht gesendet werden. Bitte versuche es erneut.';
                showFormError(errMsg);
                resetCaptcha();
            } catch (err) {
                showFormError('Netzwerkfehler beim Senden. Bitte prüfe deine Verbindung und versuche es erneut.');
                resetCaptcha();
            } finally {
                isSubmitting = false;
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.textContent = origBtnText || 'Anfrage senden';
                }
            }
        });
    });
})();

// === Overlap-Schutz für den Scroll-Indicator auf statischen .frame-Seiten ===
function checkIndicatorOverlap() {
    const frames = document.querySelectorAll('.frame');
    frames.forEach(frame => {
        const indicator = frame.querySelector(':scope > .scroll-indicator:not(.cms-scroll-indicator)');
        if (!indicator) return;

        indicator.classList.remove('indicator-hidden');
        const indRect = indicator.getBoundingClientRect();
        if (indRect.width === 0 && indRect.height === 0) return;
        let isOverlapping = false;

        Array.from(frame.children).forEach(child => {
            if (
                child === indicator ||
                child.tagName === 'IFRAME' ||
                child.classList.contains('video-container') ||
                child.classList.contains('section-bg-video-layer') ||
                child.classList.contains('logo-mask')
            ) {
                return;
            }

            const childRect = child.getBoundingClientRect();

            if (!(indRect.right < childRect.left ||
                    indRect.left > childRect.right ||
                    indRect.bottom < childRect.top ||
                    indRect.top > childRect.bottom)) {
                isOverlapping = true;
            }
        });

        if (isOverlapping) {
            indicator.classList.add('indicator-hidden');
        }
    });
}

window.addEventListener('resize', checkIndicatorOverlap);
window.addEventListener('load', () => {
    setTimeout(checkIndicatorOverlap, 150); 
});
checkIndicatorOverlap();

// === Snapping Toggle & Intelligentes Section-Snapping ===
let isSnapActive = true; // Standardmäßig ist Snapping an

function toggleSnap() {
    const sc = document.getElementById('main-scroll');
    const toggleBtn = document.getElementById('snapToggle');
    
    // Sicherheits-Check
    if (!sc || !toggleBtn) return;

    // Zustand umkehren
    isSnapActive = !isSnapActive;
    
    if (isSnapActive) {
        sc.style.scrollSnapType = 'y mandatory';
        toggleBtn.innerText = '[ Snap: An ]';
        if (typeof window.__frUpdateSmartSnap === 'function') {
            window.__frUpdateSmartSnap();
        }
    } else {
        sc.classList.remove('is-free-scrolling-section');
        sc.style.scrollSnapType = 'none';
        toggleBtn.innerText = '[ Snap: Aus ]';
    }
}

(function initSmartSectionSnapping() {
    if (!document.body.classList.contains('page-home')) return;
    const sc = document.getElementById('main-scroll');
    if (!sc) return;

    const getSections = () => Array.from(
        sc.querySelectorAll('.cms-page-content > section, .cms-page-content > .query-loop-wrapper > section')
    );

    const getRelativeTop = (el) => {
        const scRect = sc.getBoundingClientRect();
        const elRect = el.getBoundingClientRect();
        return elRect.top - scRect.top + sc.scrollTop;
    };

    const refreshTallSections = () => {
        const viewH = sc.clientHeight;
        if (viewH <= 0) return;

        getSections().forEach((sec) => {
            const isTall = sec.offsetHeight > viewH + 8;
            sec.classList.toggle('is-tall-section', isTall);

            let endAnchor = sec.querySelector(':scope > .cms-tall-snap-end');
            if (isTall && !endAnchor) {
                endAnchor = document.createElement('span');
                endAnchor.className = 'cms-tall-snap-end';
                endAnchor.setAttribute('aria-hidden', 'true');
                sec.appendChild(endAnchor);
            } else if (!isTall && endAnchor) {
                endAnchor.remove();
            }
        });
    };

    const updateFreeScrollState = () => {
        if (!isSnapActive) {
            sc.classList.remove('is-free-scrolling-section');
            return;
        }
        const viewH = sc.clientHeight;
        const scrollTop = sc.scrollTop;
        const scrollBottom = scrollTop + viewH;
        const EDGE = 2;

        let strictlyInsideTall = false;
        const tallSections = sc.querySelectorAll('.cms-page-content > section.is-tall-section, .cms-page-content > .query-loop-wrapper > section.is-tall-section');
        for (let i = 0; i < tallSections.length; i++) {
            const sec = tallSections[i];
            const secTop = getRelativeTop(sec);
            const secBottom = secTop + sec.offsetHeight;
            if (scrollTop >= secTop + EDGE && scrollBottom <= secBottom - EDGE) {
                strictlyInsideTall = true;
                break;
            }
        }
        sc.classList.toggle('is-free-scrolling-section', strictlyInsideTall);
    };

    window.__frUpdateSmartSnap = () => {
        refreshTallSections();
        updateFreeScrollState();
    };

    sc.addEventListener('scroll', updateFreeScrollState, { passive: true });
    window.addEventListener('resize', () => {
        refreshTallSections();
        updateFreeScrollState();
    });
    window.addEventListener('load', () => {
        refreshTallSections();
        updateFreeScrollState();
    });

    if (typeof ResizeObserver === 'function') {
        const ro = new ResizeObserver(() => {
            refreshTallSections();
            updateFreeScrollState();
        });
        const contentRoot = sc.querySelector('.cms-page-content');
        if (contentRoot) ro.observe(contentRoot);
    }

    refreshTallSections();
    updateFreeScrollState();
})();