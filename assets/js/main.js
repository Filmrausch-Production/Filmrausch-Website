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
        
        // Prüfen, ob der User von einer Unterseite auf "Kontakt" geklickt hat
        if (window.location.hash === '#frame-5' && document.getElementById('frame-5')) {
            // Kurze Verzögerung, damit die Maske fast weg ist, bevor wir scrollen
            setTimeout(() => {
                scrollToFrame('5');
            }, 300); 
        }
    }, 800);
});

// === Navbar & Video Logik ===
const scrollContainer = document.getElementById('main-scroll');
const navbar = document.getElementById('navbar');
const frame1 = document.getElementById('frame-1') || (
    document.body.classList.contains('page-home')
        ? document.querySelector('#main-scroll > .cms-page-content > section:first-of-type')
        : null
);
const video = document.getElementById('hero-video');

// Nur ausführen, wenn wir uns auf einer Seite mit dem main-scroll und frame-1 befinden
if (scrollContainer && frame1 && navbar) {
    scrollContainer.addEventListener('scroll', () => {
        if (scrollContainer.scrollTop > (frame1.offsetHeight * 0.5)) {
            navbar.classList.add('visible');
            if (video && !video.paused) { video.pause(); }
        } else {
            navbar.classList.remove('visible');
            if (video && video.paused) { video.play(); }
        }
    });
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
    if (navbarLinks) navbarLinks.classList.remove('open');
}

function handleContactClick(e) {
    const frame5 = document.getElementById('frame-5');
    if (frame5) {
        // Wir sind schon auf der Startseite: Normales Link-Verhalten stoppen und sanft scrollen
        e.preventDefault();
        closeMenu();
        scrollToFrame('5');
        // Die URL hübsch machen, ohne die Seite neu zu laden
        history.pushState(null, null, '#frame-5');
    }
    // Wenn wir auf einer Unterseite sind, greift das e.preventDefault() nicht. 
    // Der Browser wechselt ganz normal zu index.php#frame-5
}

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

const hoverImages = [
    'https://images.unsplash.com/photo-1536440136628-849c177e76a1?auto=format&fit=crop&q=80&w=600',
    'https://images.unsplash.com/photo-1598899134739-24c46f58b8c0?auto=format&fit=crop&q=80&w=600',
    'https://images.unsplash.com/photo-1485846234645-a62644f84728?auto=format&fit=crop&q=80&w=600'
];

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

        function renderState() {
            const count = slides.length;
            slides.forEach((slide, idx) => {
                slide.classList.remove('active', 'prev', 'next', 'hidden');
                if (idx === activeIdx) {
                    slide.classList.add('active');
                } else if (idx === (activeIdx + 1) % count) {
                    slide.classList.add('next');
                } else if (idx === (activeIdx - 1 + count) % count && count > 2) {
                    slide.classList.add('prev');
                } else {
                    slide.classList.add('hidden');
                }
            });

            dots.forEach((dot, idx) => {
                dot.classList.toggle('active', idx === activeIdx);
            });

            if (infoPanels.length > 0) {
                const targetInfoIdx = infoPanels[activeIdx] ? activeIdx : 0;
                infoPanels.forEach((panel, idx) => {
                    panel.classList.toggle('active', idx === targetInfoIdx);
                });
            }
        }

        function startAuto() {
            stopAuto();
            if (autoplay && !paused) {
                timer = setInterval(() => {
                    activeIdx = (activeIdx + 1) % slides.length;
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

    // Eingebettete HTML5-Videos oder Video-Iframes beim Schließen automatisch pausieren
    overlayEl.querySelectorAll('video').forEach((vid) => {
        try {
            vid.pause();
        } catch (e) {}
    });
    overlayEl.querySelectorAll('iframe').forEach((frame) => {
        const src = frame.getAttribute('src') || '';
        if (/youtube\.com|youtu\.be|vimeo\.com/i.test(src)) {
            frame.setAttribute('src', src);
        }
    });
}

function initCmsPopups() {
    document.addEventListener('click', (e) => {
        const openTrigger = e.target.closest('[data-popup-open]');
        if (openTrigger) {
            e.preventDefault();
            e.stopPropagation();
            const targetId = openTrigger.getAttribute('data-popup-open') || '';
            if (!targetId) return;
            const popupEl = document.querySelector(`.cms-popup-overlay[data-popup-id="${CSS.escape(targetId)}"]`);
            if (popupEl) {
                popupEl.classList.add('is-open');
                popupEl.setAttribute('aria-hidden', 'false');
            }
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
            document.querySelectorAll('.cms-popup-overlay.is-open').forEach(closeCmsPopupElement);
        }
    });
}
initCmsPopups();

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
        e.preventDefault(); 
        closeMenu(); 
        const target = link.getAttribute('href');
        if (apertureOverlay) apertureOverlay.classList.add('close-iris');
        setTimeout(() => {
            if (target === '#') {
                alert('Animation: Blende schließt. Hier lädt die Unterseite.');
                if (apertureOverlay) apertureOverlay.classList.remove('close-iris'); 
            } else if (target) {
                window.location.href = target;
            }
        }, 700);
    });
});

// === Eigene Fehlermeldungen & Formular Logik ===
const contactForm = document.getElementById('contactForm');

// Nur ausführen, wenn das Formular auf der aktuellen Seite existiert
if (contactForm) {
    const requiredElements = contactForm.querySelectorAll('[required]');

    const customErrorMessages = {
        'formSalutation': 'Bitte wähle eine Anrede aus.',
        'formName': 'Bitte verrate uns deinen Namen.',
        'formEmail': {
            valueMissing: 'Bitte gib deine E-Mail-Adresse ein.',
            typeMismatch: 'Das sieht nicht wie eine gültige E-Mail aus (z.B. hallo@firma.de).'
        },
        'formPhone': 'Bitte hinterlasse eine Telefonnummer.',
        'formType': 'Welche Art von Projekt planst du?',
        'formMessage': 'Bitte beschreibe uns kurz deine Vision.',
        'privacyCheck': 'Bitte stimme der Datenschutzerklärung zu.'
    };

    requiredElements.forEach(elem => {
        elem.addEventListener('invalid', function(e) {
            let msg = 'Dieses Feld ist erforderlich.';
            const messages = customErrorMessages[this.id];
                    
            if (this.validity.valueMissing && messages) {
                msg = typeof messages === 'object' ? messages.valueMissing : messages;
            } else if (this.validity.typeMismatch && messages) {
                msg = typeof messages === 'object' ? messages.typeMismatch : 'Ungültiges Format.';
            }
                    
            this.setCustomValidity(msg);
            this.classList.add('field-error');
        });

        elem.addEventListener('input', function() {
            this.setCustomValidity('');
            this.classList.remove('field-error');
        });
        elem.addEventListener('change', function() {
            this.setCustomValidity('');
            this.classList.remove('field-error');
        });
    });
}

// === Kontaktformular Logik (Google Forms Iframe Hack) ===
document.addEventListener('DOMContentLoaded', () => {
    // Erneute Suche, falls DOMContentLoaded später triggert
    const formEl = document.getElementById('contactForm');
    const hiddenIframe = document.getElementById('hidden_iframe');
    const successMessage = document.getElementById('successMessage');

    if (formEl && hiddenIframe && successMessage) {
        let formSubmitted = false;

        formEl.addEventListener('submit', () => {
            formSubmitted = true;
        });

        hiddenIframe.addEventListener('load', () => {
            if (formSubmitted) {
                // Das Formular ausblenden und die Erfolgsmeldung anzeigen
                formEl.style.display = 'none';
                successMessage.style.display = 'block';
                formSubmitted = false;
            }
        });
    }
});

// === Overlap-Schutz für den Scroll-Indicator ===
function checkIndicatorOverlap() {
    const frames = document.querySelectorAll('.frame');
    frames.forEach(frame => {
        const indicator = frame.querySelector('.scroll-indicator');
        if (!indicator) return;
                
        indicator.classList.remove('indicator-hidden');
        const indRect = indicator.getBoundingClientRect();
        let isOverlapping = false;
                
        Array.from(frame.children).forEach(child => {
            if (child === indicator || child.tagName === 'IFRAME' || child.classList.contains('video-container') || child.classList.contains('logo-mask')) return;
                    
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

// === Snapping Toggle Logik ===
let isSnapActive = true; // Standardmäßig ist Snapping an

function toggleSnap() {
    const scrollContainer = document.getElementById('main-scroll');
    const toggleBtn = document.getElementById('snapToggle');
    
    // Sicherheits-Check
    if(!scrollContainer || !toggleBtn) return;

    // Zustand umkehren
    isSnapActive = !isSnapActive;
    
    if(isSnapActive) {
        scrollContainer.style.scrollSnapType = 'y mandatory';
        toggleBtn.innerText = '[ Snap: An ]';
    } else {
        scrollContainer.style.scrollSnapType = 'none';
        toggleBtn.innerText = '[ Snap: Aus ]';
    }
}