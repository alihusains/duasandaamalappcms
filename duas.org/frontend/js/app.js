/* ========================================
   Duas.org Frontend JavaScript
   ======================================== */

document.addEventListener('DOMContentLoaded', function() {
    initMobileMenu();
    initSearchEnhancements();
    initMotion();
});

/* Lenis instance, created in initMotion() only when motion is allowed */
let lenis = null;
let smoothScrollPaused = false;

/* Pause or resume smooth scroll. Used by the mobile menu and available to
   any modal via window.duasSmoothScroll.pause() / .resume(). */
function setSmoothScrollPaused(paused) {
    smoothScrollPaused = paused;
    if (!lenis) return;
    if (paused) {
        lenis.stop();
    } else {
        lenis.start();
    }
}

window.duasSmoothScroll = {
    pause: function() { setSmoothScrollPaused(true); },
    resume: function() { setSmoothScrollPaused(false); },
    isPaused: function() { return smoothScrollPaused; }
};

/* ========================================
   Premium Motion: Lenis + GSAP ScrollTrigger
   ======================================== */

function initMotion() {
    if (typeof gsap === 'undefined' || typeof ScrollTrigger === 'undefined') return;

    gsap.registerPlugin(ScrollTrigger);

    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    if (!reduceMotion && typeof Lenis !== 'undefined') {
        lenis = new Lenis({
            lerp: 0.08,
            smoothWheel: true,
            wheelMultiplier: 0.9
        });

        // Keep ScrollTrigger in sync with the smooth scroller.
        lenis.on('scroll', ScrollTrigger.update);

        // Drive Lenis from GSAP's ticker so both share a single RAF.
        gsap.ticker.add(function(time) {
            lenis.raf(time * 1000);
        });
        gsap.ticker.lagSmoothing(0);
    }

    // One gentle reveal per section (each direct child of <main>).
    // gsap.from() applies the hidden start state through JS only, so all
    // content stays visible when scripts are blocked or motion is reduced.
    if (!reduceMotion) {
        gsap.utils.toArray('main.main-content > *').forEach(function(section) {
            gsap.from(section, {
                y: 28,
                autoAlpha: 0,
                duration: 0.9,
                ease: 'power3.out',
                scrollTrigger: {
                    trigger: section,
                    start: 'top 85%',
                    once: true
                }
            });
        });
    }

    // Recalculate trigger positions once fonts and layout settle.
    window.addEventListener('load', function() {
        ScrollTrigger.refresh();
    });
    if (document.fonts && document.fonts.ready) {
        document.fonts.ready.then(function() {
            ScrollTrigger.refresh();
        });
    }
}

function initMobileMenu() {
    const btn = document.getElementById('mobileMenuBtn');
    const menu = document.getElementById('mobileMenu');
    const overlay = document.getElementById('mobileMenuOverlay');

    if (!btn || !menu) return;

    btn.addEventListener('click', toggleMobileMenu);

    function toggleMobileMenu() {
        const isOpen = menu.classList.contains('open');
        if (isOpen) {
            menu.classList.remove('open');
            if (overlay) overlay.classList.remove('open');
            document.body.style.overflow = '';
            setSmoothScrollPaused(false);
        } else {
            menu.classList.add('open');
            if (overlay) overlay.classList.add('open');
            document.body.style.overflow = 'hidden';
            setSmoothScrollPaused(true);
        }
    }

    // Inline handlers in the header (close button, menu links) call this global.
    window.toggleMobileMenu = toggleMobileMenu;

    if (overlay) {
        overlay.addEventListener('click', toggleMobileMenu);
    }
}

function initSearchEnhancements() {
    const searchInput = document.querySelector('input[type="search"]');
    if (!searchInput) return;

    // Submit on Enter
    searchInput.addEventListener('keypress', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            const form = this.closest('form') || document.createElement('form');
            if (!this.closest('form')) {
                window.location.href = 'search.php?q=' + encodeURIComponent(this.value.trim());
            }
        }
    });

    // Clear empty searches
    const searchBtn = document.querySelector('.search-container button');
    if (searchBtn) {
        searchBtn.addEventListener('click', function(e) {
            const input = document.querySelector('input[type="search"]');
            if (input && !input.value.trim()) {
                e.preventDefault();
                input.focus();
            }
        });
    }
}

// Utility: escape HTML
function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}
