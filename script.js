/* =============================================
   PAMind — JavaScript
   ============================================= */

/* ── Page Loader: Ball Roll ─────────────────── */
(function () {
    const loader = document.getElementById('page-loader');
    if (!loader) return;

    let domReady = false;
    let windowReady = false;
    const MIN_SHOW = 1800; // minimum ms loader stays visible
    const startTime = Date.now();

    function tryHide() {
        if (!domReady || !windowReady) return;
        const elapsed = Date.now() - startTime;
        const remaining = Math.max(0, MIN_SHOW - elapsed);
        setTimeout(() => {
            loader.classList.add('hidden');
        }, remaining);
    }

    document.addEventListener('DOMContentLoaded', () => { domReady = true; tryHide(); });
    window.addEventListener('load', () => { windowReady = true; tryHide(); });
})();

document.addEventListener('DOMContentLoaded', () => {


    /* ── 1. Navbar Scroll Effect ─────────────── */
    const navbar = document.getElementById('navbar');
    const onScroll = () => {
        if (window.scrollY > 40) {
            navbar?.classList.add('scrolled');
        } else {
            navbar?.classList.remove('scrolled');
        }
    };
    window.addEventListener('scroll', onScroll, { passive: true });


    /* ── 3. Mobile Nav ───────────────────────── */
    const hamburger = document.getElementById('hamburger');
    const mobileNav = document.getElementById('mobile-nav');
    const overlay = document.getElementById('overlay');
    const mobileClose = document.getElementById('mobile-close');

    const openMobile = () => {
        mobileNav?.classList.add('open');
        overlay?.classList.add('active');
        document.body.style.overflow = 'hidden';
    };

    const closeMobile = () => {
        mobileNav?.classList.remove('open');
        overlay?.classList.remove('active');
        document.body.style.overflow = '';
    };

    hamburger?.addEventListener('click', openMobile);
    mobileClose?.addEventListener('click', closeMobile);
    overlay?.addEventListener('click', closeMobile);

    // Close mobile nav on link click
    mobileNav?.querySelectorAll('a').forEach(link => {
        link.addEventListener('click', closeMobile);
    });


    /* ── 4. Scroll-triggered Animations ─────── */
    const animEls = document.querySelectorAll('.animate-on-scroll');

    if ('IntersectionObserver' in window) {
        const observer = new IntersectionObserver((entries) => {
            entries.forEach((entry, i) => {
                if (entry.isIntersecting) {
                    // Cascade each element slightly
                    setTimeout(() => {
                        entry.target.classList.add('visible');
                    }, i * 80);
                    observer.unobserve(entry.target);
                }
            });
        }, { threshold: 0.12 });

        animEls.forEach(el => observer.observe(el));
    } else {
        // Fallback: show all
        animEls.forEach(el => el.classList.add('visible'));
    }


    /* ── 5. Animated Counter ─────────────────── */
    const counterEls = document.querySelectorAll('[data-target]');

    const animateCounter = (el) => {
        const target = parseInt(el.getAttribute('data-target'), 10);
        const duration = 1800;
        const start = performance.now();

        const tick = (now) => {
            const elapsed = now - start;
            const progress = Math.min(elapsed / duration, 1);
            // Ease out cubic
            const eased = 1 - Math.pow(1 - progress, 3);
            el.textContent = Math.floor(eased * target).toLocaleString();
            if (progress < 1) requestAnimationFrame(tick);
            else el.textContent = target.toLocaleString();
        };

        requestAnimationFrame(tick);
    };

    const statsSection = document.querySelector('.hero-stats');
    if (statsSection && 'IntersectionObserver' in window) {
        const statsObserver = new IntersectionObserver((entries) => {
            if (entries[0].isIntersecting) {
                counterEls.forEach(animateCounter);
                statsObserver.disconnect();
            }
        }, { threshold: 0.5 });
        statsObserver.observe(statsSection);
    } else {
        counterEls.forEach(el => {
            el.textContent = parseInt(el.getAttribute('data-target'), 10).toLocaleString();
        });
    }


    /* ── 6. Feature Card Glow on Mouse Move ──── */
    document.querySelectorAll('.feature-card').forEach(card => {
        card.addEventListener('mousemove', (e) => {
            const rect = card.getBoundingClientRect();
            const x = e.clientX - rect.left;
            const y = e.clientY - rect.top;

            card.style.setProperty('--mouse-x', `${x}px`);
            card.style.setProperty('--mouse-y', `${y}px`);
        });
    });


    /* ── 7. Smooth Active Nav Link ───────────── */
    const sections = document.querySelectorAll('section[id]');
    const navLinks = document.querySelectorAll('.nav-link');

    const activeObserver = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                navLinks.forEach(link => link.classList.remove('active'));
                const active = document.querySelector(`.nav-link[href="#${entry.target.id}"]`);
                active?.classList.add('active');
            }
        });
    }, { threshold: 0.4 });

    sections.forEach(s => activeObserver.observe(s));

});
