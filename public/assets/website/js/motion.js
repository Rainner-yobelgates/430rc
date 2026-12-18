(() => {
    // On phones the open filter panel pushes every product below the fold, so start it closed.
    if (window.matchMedia('(max-width: 767px)').matches) {
        document.getElementById('collapseExample')?.classList.remove('show');
    }

    const nav = document.querySelector('.navbar');
    const onScroll = () => nav && nav.classList.toggle('is-scrolled', window.scrollY > 8);
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });

    // Without observer support or with reduced motion, leave every element visible.
    if (!('IntersectionObserver' in window) || matchMedia('(prefers-reduced-motion: reduce)').matches) return;

    document.documentElement.classList.add('js');
    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (!entry.isIntersecting) return;
            entry.target.classList.add('is-visible');
            observer.unobserve(entry.target);
        });
    }, { threshold: 0.12 });

    document.querySelectorAll('section > .container .row > h1, section > .container .row > h2, .card:has(> .card-img-top), .accordion-item, .gallery a')
        .forEach((el, i) => {
            el.classList.add('reveal');
            el.style.setProperty('--d', (i % 4) * 70 + 'ms'); // light stagger within a row
            observer.observe(el);
        });
})();
