(() => {
    const mobileQuery = window.matchMedia('(max-width: 1024px)');

    function setNavigationOpen(isOpen, restoreFocus) {
        const menuToggle = document.querySelector('.store-menu-toggle');
        const navigation = document.getElementById('store-navigation');
        const backdrop = document.getElementById('store-nav-backdrop');
        if (!menuToggle || !navigation) {
            return;
        }

        const shouldOpen = mobileQuery.matches && isOpen;
        navigation.classList.toggle('is-open', shouldOpen);
        navigation.setAttribute('aria-hidden', String(mobileQuery.matches && !shouldOpen));
        menuToggle.setAttribute('aria-expanded', String(shouldOpen));
        menuToggle.setAttribute('aria-label', shouldOpen ? 'Close navigation' : 'Open navigation');
        const menuIcon = menuToggle.querySelector('i');
        if (menuIcon) {
            menuIcon.classList.toggle('fa-xmark', shouldOpen);
            menuIcon.classList.toggle('fa-bars', !shouldOpen);
        }

        if (backdrop) {
            backdrop.classList.toggle('is-active', shouldOpen);
        }

        if (shouldOpen) {
            document.body.style.overflow = mobileQuery.matches ? 'hidden' : '';
        } else {
            document.body.style.overflow = '';
            if (restoreFocus) {
                menuToggle.focus();
            }
        }
    }

    function initializeNavigation() {
        setNavigationOpen(false);

        const menuToggle = document.querySelector('.store-menu-toggle');
        const navigation = document.getElementById('store-navigation');
        const backdrop = document.getElementById('store-nav-backdrop');
        if (!menuToggle || !navigation) {
            return;
        }

        menuToggle.addEventListener('click', () => {
            setNavigationOpen(menuToggle.getAttribute('aria-expanded') !== 'true');
        });

        if (backdrop) {
            backdrop.addEventListener('click', () => {
                setNavigationOpen(false);
            });
        }

        navigation.addEventListener('click', event => {
            if (event.target instanceof Element && event.target.closest('a')) {
                setNavigationOpen(false);
            }
        });

        document.addEventListener('click', event => {
            if (event.target instanceof Element && !event.target.closest('.store-header')
                && !event.target.closest('.store-nav-backdrop')
                && menuToggle.getAttribute('aria-expanded') === 'true') {
                setNavigationOpen(false);
            }
        });

        document.addEventListener('keydown', event => {
            if (event.key === 'Escape' && menuToggle.getAttribute('aria-expanded') === 'true') {
                setNavigationOpen(false, true);
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initializeNavigation, { once: true });
    } else {
        initializeNavigation();
    }

    const resetNavigation = () => setNavigationOpen(false);
    if (typeof mobileQuery.addEventListener === 'function') {
        mobileQuery.addEventListener('change', resetNavigation);
    } else {
        mobileQuery.addListener(resetNavigation);
    }

    window.showVaarsaToast = function (message, options = {}) {
        const toast = document.getElementById('vaarsa-toast');
        if (!toast) return;

        const msgEl = document.getElementById('vaarsa-toast-msg');
        const linkEl = document.getElementById('vaarsa-toast-link');
        const iconEl = document.getElementById('vaarsa-toast-icon');
        const closeBtn = document.getElementById('vaarsa-toast-close');

        if (msgEl) msgEl.textContent = message;

        const type = options.type || 'success';
        toast.classList.remove('is-error', 'is-info');
        if (type === 'error') toast.classList.add('is-error');
        if (type === 'info') toast.classList.add('is-info');

        if (iconEl) {
            const iconClass = options.icon || (type === 'error' ? 'fa-triangle-exclamation' : (type === 'info' ? 'fa-circle-info' : 'fa-circle-check'));
            iconEl.innerHTML = `<i class="fa-solid ${iconClass}"></i>`;
        }

        if (linkEl) {
            if (options.actionText && options.actionUrl) {
                linkEl.textContent = options.actionText;
                linkEl.href = options.actionUrl;
                linkEl.style.display = 'inline-block';
            } else {
                linkEl.style.display = 'none';
            }
        }

        toast.classList.add('is-visible');

        if (window._vaarsaToastTimer) clearTimeout(window._vaarsaToastTimer);
        window._vaarsaToastTimer = setTimeout(() => {
            toast.classList.remove('is-visible');
        }, options.duration || 3800);

        if (closeBtn && !closeBtn._bound) {
            closeBtn._bound = true;
            closeBtn.addEventListener('click', () => {
                toast.classList.remove('is-visible');
                if (window._vaarsaToastTimer) clearTimeout(window._vaarsaToastTimer);
            });
        }
    };
})();
