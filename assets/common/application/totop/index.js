// Every To Top link of the page (.g-totop-link); #g-totop is the markup of older templates.
const initializeToTop = () => {
    document.querySelectorAll('.g-totop-link, #g-totop').forEach((toTop) => {
        if (toTop.dataset.gTotopReady) {
            return;
        }
        toTop.dataset.gTotopReady = 'true';
        toTop.addEventListener('click', (event) => {
            event.preventDefault();
            const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            window.scrollTo({ top: 0, behavior: reduceMotion ? 'auto' : 'smooth' });
        });
    });
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializeToTop, { once: true });
} else {
    initializeToTop();
}
