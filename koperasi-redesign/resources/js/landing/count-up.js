const strip = document.querySelector('.home-facts');
const memberCount = strip?.querySelector('[data-member-count]');

if (strip && memberCount) {
    const reduced = matchMedia('(prefers-reduced-motion: reduce)');
    const target = Number.parseInt(memberCount.textContent, 10);
    let frame = 0;
    let started = false;
    let observer;
    const finish = () => {
        cancelAnimationFrame(frame);
        memberCount.textContent = String(target);
        strip.classList.add('stats-visible');
        observer?.disconnect();
    };
    const reveal = () => {
        if (started) return;
        started = true;
        strip.classList.add('stats-visible');
        observer?.disconnect();
        if (reduced.matches) { finish(); return; }
        const start = performance.now();
        memberCount.textContent = '0';
        const tick = now => {
            const progress = Math.min(1, (now - start) / 1200);
            memberCount.textContent = String(Math.round(target * (1 - (1 - progress) ** 3)));
            if (progress < 1) frame = requestAnimationFrame(tick);
            else finish();
        };
        frame = requestAnimationFrame(tick);
    };
    if (reduced.matches || !('IntersectionObserver' in window)) {
        finish();
    } else {
        strip.classList.add('stats-ready');
        observer = new IntersectionObserver(entries => {
            if (entries.some(entry => entry.isIntersecting)) reveal();
        }, { threshold: .25 });
        observer.observe(strip);
        setTimeout(finish, 5000);
    }
    reduced.addEventListener('change', () => { if (reduced.matches) { started = true; finish(); } });
}

document.querySelectorAll('[data-count-up]').forEach((element) => {
    const target = Number(element.dataset.countUp);
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
    const formatter = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });
    let frame = 0;
    let observer;
    let started = false;

    const finish = () => {
        cancelAnimationFrame(frame);
        element.textContent = formatter.format(target);
        observer?.disconnect();
    };
    const reveal = () => {
        if (started) return;
        started = true;
        observer?.disconnect();
        if (reduced.matches) { finish(); return; }
        const start = performance.now();
        element.textContent = '0';
        const tick = (now) => {
            const progress = Math.min(1, (now - start) / 1200);
            element.textContent = formatter.format(Math.round(target * (1 - (1 - progress) ** 3)));
            if (progress < 1) frame = requestAnimationFrame(tick);
            else finish();
        };
        frame = requestAnimationFrame(tick);
    };

    if (!Number.isSafeInteger(target) || target < 0) {
        return;
    }

    if (reduced.matches || !('IntersectionObserver' in window)) {
        finish();
    } else {
        observer = new IntersectionObserver((entries) => {
            if (entries.some((entry) => entry.isIntersecting)) reveal();
        }, { threshold: .2 });
        observer.observe(element);
        setTimeout(finish, 5000);
    }

    reduced.addEventListener('change', () => {
        if (reduced.matches) {
            started = true;
            finish();
        }
    });
});
