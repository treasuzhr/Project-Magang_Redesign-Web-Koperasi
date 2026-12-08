document.querySelectorAll('[data-hero-slider]').forEach((slider) => {
    const slides = [...slider.querySelectorAll('[data-hero-slide]')];
    const dots = [...slider.querySelectorAll('[data-hero-slide-to]')];

    if (slides.length < 2 || dots.length !== slides.length) return;

    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    let activeIndex = slides.findIndex((slide) => slide.classList.contains('is-active'));
    let timer = null;
    let paused = false;

    if (activeIndex < 0) activeIndex = 0;

    const stop = () => {
        window.clearInterval(timer);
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
        if (paused || reducedMotion.matches || document.hidden) return;
        timer = window.setInterval(() => show(activeIndex + 1), 6000);
    };

    dots.forEach((dot, index) => {
        dot.addEventListener('click', () => {
            show(index);
            start();
        });
    });

    slider.addEventListener('pointerenter', () => {
        paused = true;
        stop();
    });

    slider.addEventListener('pointerleave', () => {
        paused = false;
        start();
    });

    slider.addEventListener('focusin', () => {
        paused = true;
        stop();
    });

    slider.addEventListener('focusout', (event) => {
        if (slider.contains(event.relatedTarget)) return;
        paused = false;
        start();
    });

    document.addEventListener('visibilitychange', start);
    reducedMotion.addEventListener('change', start);
    start();
});
