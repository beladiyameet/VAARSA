const navToggle = document.querySelector('#navToggle');
const nav = document.querySelector('#main-navigation');
const navIcon = document.querySelectorAll('.navIcon');
const hamburger = document.querySelector('#hamburger');

function setNavigationOpen(isOpen) {
    const isMobile = window.matchMedia('(max-width: 760px)').matches;
    const shouldOpen = isMobile && isOpen;
    nav.classList.toggle('open', shouldOpen);
    navIcon.forEach(icon => {
        const shouldHide = (icon === hamburger) === shouldOpen;
        icon.hidden = shouldHide;
        icon.classList.toggle('hidden', shouldHide);
    });
    navToggle.setAttribute('aria-expanded', String(shouldOpen));
    navToggle.setAttribute('aria-label', shouldOpen ? 'Close main navigation' : 'Open main navigation');
    nav.setAttribute('aria-hidden', String(isMobile && !shouldOpen));
}

if (navToggle && nav && hamburger) {
    navToggle.setAttribute('aria-expanded', 'false');
    navToggle.setAttribute('aria-controls', nav.id);
    setNavigationOpen(false);

    navToggle.addEventListener('click', () => {
        setNavigationOpen(navToggle.getAttribute('aria-expanded') !== 'true');
    });

    window.addEventListener('resize', () => {
        setNavigationOpen(false);
    });
}