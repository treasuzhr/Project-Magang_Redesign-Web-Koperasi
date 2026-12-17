document.querySelectorAll('[data-hero-slider]').forEach((slider) => {
    const slides = [...slider.querySelectorAll('[data-hero-slide]')];
    const dots = [...slider.querySelectorAll('[data-hero-slide-to]')];

    if (slides.length < 2 || dots.length !== slides.length) return;

    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const configuredInterval = Number(slider.dataset.heroInterval);
    const interval = Number.isFinite(configuredInterval) && configuredInterval > 0
        ? configuredInterval
        : 6000;
    let activeIndex = slides.findIndex((slide) => slide.classList.contains('is-active'));
    let timer = null;
    let keyboardFocused = false;

    if (activeIndex < 0) activeIndex = 0;

    const stop = () => {
        window.clearTimeout(timer);
        timer = null;
    };

    const show = (index) => {
        activeIndex = (index + slides.length) % slides.length;
        slides.forEach((slide, slideIndex) => {
            const active = slideIndex === activeIndex;
            slide.classList.toggle('is-active', active);
            slide.setAttribute('aria-hidden', String(!active));
            dots[slideIndex].classList.toggle('is-active', active);
            dots[slideIndex].setAttribute('aria-pressed', String(active));
        });
    };

    const start = () => {
        stop();
        if (keyboardFocused || reducedMotion.matches || document.hidden) return;
        timer = window.setTimeout(() => {
            show(activeIndex + 1);
            start();
        }, interval);
    };

    dots.forEach((dot, index) => {
        dot.addEventListener('click', () => {
            show(index);
            start();
        });
    });

    slider.addEventListener('focusin', (event) => {
        if (!(event.target instanceof Element) || ! event.target.matches(':focus-visible')) return;
        keyboardFocused = true;
        stop();
    });

    slider.addEventListener('focusout', (event) => {
        if (event.relatedTarget instanceof Element
            && slider.contains(event.relatedTarget)
            && event.relatedTarget.matches(':focus-visible')) {
            return;
        }
        keyboardFocused = false;
        start();
    });

    document.addEventListener('visibilitychange', start);
    reducedMotion.addEventListener('change', start);
    start();
});
