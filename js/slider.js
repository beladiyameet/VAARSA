(() => {
    const slider = document.querySelector('.store-hero');
    if (!slider) {
        return;
    }

    const slides = Array.from(slider.querySelectorAll('.store-hero__slide'));
    const dots = Array.from(slider.querySelectorAll('.store-hero__dot'));
    if (slides.length < 2) {
        return;
    }

    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    let currentSlide = slides.findIndex((slide) => slide.classList.contains('is-active'));
    let timer = null;
    if (currentSlide < 0) {
        currentSlide = 0;
    }

    const showSlide = (index) => {
        currentSlide = (index + slides.length) % slides.length;
        slides.forEach((slide, slideIndex) => {
            const active = slideIndex === currentSlide;
            slide.classList.toggle('is-active', active);
            slide.setAttribute('aria-hidden', String(!active));
            if (active) {
                const image = slide.querySelector('img');
                image?.setAttribute('loading', 'eager');
                image?.setAttribute('fetchpriority', 'high');
            }
        });
        dots.forEach((dot, dotIndex) => {
            const active = dotIndex === currentSlide;
            dot.classList.toggle('is-active', active);
            dot.setAttribute('aria-current', String(active));
        });
    };

    const stopTimer = () => {
        if (timer !== null) {
            window.clearInterval(timer);
            timer = null;
        }
    };
    const startTimer = () => {
        stopTimer();
        if (
            !reducedMotion
            && document.visibilityState === 'visible'
            && !slider.matches(':hover')
            && !slider.matches(':focus-within')
        ) {
            timer = window.setInterval(() => showSlide(currentSlide + 1), 8000);
        }
    };

    slider.querySelectorAll('[data-slide-direction]').forEach((button) => {
        button.addEventListener('click', () => {
            showSlide(currentSlide + Number(button.dataset.slideDirection));
            startTimer();
        });
    });
    dots.forEach((dot) => {
        dot.addEventListener('click', () => {
            showSlide(Number(dot.dataset.slideIndex));
            startTimer();
        });
    });
    slider.addEventListener('pointerenter', stopTimer);
    slider.addEventListener('pointerleave', startTimer);
    slider.addEventListener('focusin', stopTimer);
    slider.addEventListener('focusout', (event) => {
        if (!slider.contains(event.relatedTarget)) {
            startTimer();
        }
    });
    document.addEventListener('visibilitychange', startTimer);
    startTimer();
})();
