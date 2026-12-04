document.addEventListener('DOMContentLoaded', () => {
    const root = document.getElementById('products');
    const grid = document.getElementById('product-grid');
    const search = document.getElementById('product-search');
    const sort = document.getElementById('product-sort');
    const savedToggle = document.getElementById('saved-toggle');
    const savedCount = document.getElementById('saved-count');
    const emptyState = document.getElementById('empty-results');
    const resultsStatus = document.getElementById('results-status');
    const activeFiltersBar = document.getElementById('active-filters-bar');
    const priceMin = document.getElementById('price-min');
    const priceMax = document.getElementById('price-max');
    const priceApplyBtn = document.getElementById('price-apply-btn');
    const pagination = document.getElementById('product-pagination');
    const totalCountBadge = document.getElementById('total-count-badge');
    const toast = document.getElementById('store-toast');
    const autocompleteEl = document.getElementById('search-autocomplete');

    let toastTimer;
    let searchDebounceTimer;
    let showSavedOnly = false;
    let selectedAutocompleteIndex = -1;
    let autocompleteItems = [];

    const isLoggedIn = root ? root.dataset.userLoggedIn === 'true' : false;
    const csrfToken = root ? root.dataset.csrfToken || '' : '';
    const storageKey = 'vaarsa-saved-products';
    const legacyStorageKey = 'prakrishi-saved-products';

    // Set of product IDs (numbers) saved in wishlist
    const savedProductIds = new Set();

    // -------------------------------------------------------------
    // Wishlist Helpers
    // -------------------------------------------------------------

    function showToast(message, isError = false) {
        if (!toast) return;
        toast.textContent = message;
        toast.classList.toggle('is-error', isError);
        toast.classList.add('is-visible');
        window.clearTimeout(toastTimer);
        toastTimer = window.setTimeout(() => toast.classList.remove('is-visible', 'is-error'), 2600);
    }

    function getLocalSavedIds() {
        try {
            const stored = localStorage.getItem(storageKey);
            const legacyStored = stored === null ? localStorage.getItem(legacyStorageKey) : null;
            const parsed = JSON.parse(stored ?? legacyStored ?? '[]');
            if (!Array.isArray(parsed)) return [];
            return parsed.map(val => {
                if (typeof val === 'number') return val;
                if (typeof val === 'string') {
                    // Extract ID if formatted as "table:id"
                    const parts = val.split(':');
                    return Number(parts[parts.length - 1]);
                }
                return NaN;
            }).filter(id => Number.isInteger(id) && id > 0);
        } catch {
            return [];
        }
    }

    function saveLocalIds(ids) {
        try {
            localStorage.setItem(storageKey, JSON.stringify(Array.from(ids)));
            return true;
        } catch {
            return false;
        }
    }

    // Initialize saved set from DOM attributes on initial page load
    document.querySelectorAll('.store-save-button').forEach(btn => {
        const pid = Number(btn.dataset.productId);
        if (pid > 0 && btn.getAttribute('aria-pressed') === 'true') {
            savedProductIds.add(pid);
        }
    });

    if (savedCount && savedProductIds.size > 0) {
        savedCount.textContent = String(savedProductIds.size);
    }

    // If customer is logged in, check for guest items in localStorage and sync to database
    if (isLoggedIn) {
        const localGuestIds = getLocalSavedIds();
        if (localGuestIds.length > 0) {
            fetch('wishlist_action.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'sync',
                    product_ids: localGuestIds,
                    csrf_token: csrfToken,
                }),
            })
            .then(res => res.json())
            .then(data => {
                if (data.success && Array.isArray(data.product_ids)) {
                    data.product_ids.forEach(id => savedProductIds.add(Number(id)));
                    localStorage.removeItem(storageKey);
                    localStorage.removeItem(legacyStorageKey);
                    if (savedCount) savedCount.textContent = String(savedProductIds.size);
                    renderSavedStatesInDom();
                }
            })
            .catch(() => {});
        }
    } else {
        // Guest mode: load IDs from localStorage
        const localIds = getLocalSavedIds();
        localIds.forEach(id => savedProductIds.add(id));
        if (savedCount) savedCount.textContent = String(savedProductIds.size);
        renderSavedStatesInDom();
    }

    function renderSavedStatesInDom() {
        document.querySelectorAll('.store-save-button').forEach(btn => {
            const pid = Number(btn.dataset.productId);
            const isSaved = savedProductIds.has(pid);
            btn.setAttribute('aria-pressed', String(isSaved));
            btn.innerHTML = `<i class="fa-${isSaved ? 'solid' : 'regular'} fa-heart" aria-hidden="true"></i>`;
        });
        if (savedCount) {
            savedCount.textContent = String(savedProductIds.size);
        }
    }

    async function toggleWishlist(productId, button) {
        const isCurrentlySaved = savedProductIds.has(productId);

        if (isLoggedIn) {
            // Server-persisted toggle
            try {
                const response = await fetch('wishlist_action.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: 'toggle',
                        product_id: productId,
                        csrf_token: csrfToken,
                    }),
                });
                const data = await response.json();
                if (data.success) {
                    if (data.is_saved) {
                        savedProductIds.add(productId);
                        showToast('Added to your saved products.');
                    } else {
                        savedProductIds.delete(productId);
                        showToast('Removed from your saved products.');
                    }
                    if (savedCount) savedCount.textContent = String(data.count);
                    renderSavedStatesInDom();
                    if (showSavedOnly) applySavedOnlyFilter();
                } else {
                    showToast(data.error || 'Unable to update saved items.', true);
                }
            } catch {
                showToast('Unable to connect to server. Please try again.', true);
            }
        } else {
            // Guest localStorage toggle
            if (isCurrentlySaved) {
                savedProductIds.delete(productId);
                showToast('Removed from your saved products.');
            } else {
                savedProductIds.add(productId);
                showToast('Saved to device! Sign in anytime to sync your favorites across devices.');
            }
            saveLocalIds(Array.from(savedProductIds));
            renderSavedStatesInDom();
            if (showSavedOnly) applySavedOnlyFilter();
        }
    }

    // -------------------------------------------------------------
    // Smart Catalog Search, Filter, Sort & Pagination
    // -------------------------------------------------------------

    function getActiveSection() {
        const activePill = document.querySelector('.store-filter-pill.is-active');
        return activePill ? activePill.dataset.section || 'all' : 'all';
    }

    function getFilterCriteria(page = 1) {
        return {
            search: search ? search.value.trim() : '',
            section: getActiveSection(),
            min_price: priceMin && priceMin.value !== '' ? priceMin.value.trim() : '',
            max_price: priceMax && priceMax.value !== '' ? priceMax.value.trim() : '',
            sort: sort ? sort.value : 'featured',
            page: page,
        };
    }

    function buildQueryString(criteria, formatJson = false) {
        const params = new URLSearchParams();
        if (formatJson) params.set('format', 'json');
        if (criteria.search) params.set('search', criteria.search);
        if (criteria.section && criteria.section !== 'all') params.set('section', criteria.section);
        if (criteria.min_price !== '') params.set('min_price', criteria.min_price);
        if (criteria.max_price !== '') params.set('max_price', criteria.max_price);
        if (criteria.sort && criteria.sort !== 'featured') params.set('sort', criteria.sort);
        if (criteria.page && criteria.page > 1) params.set('page', String(criteria.page));
        return params.toString();
    }

    async function fetchCatalog(page = 1, updateHistory = true) {
        const criteria = getFilterCriteria(page);
        const queryStr = buildQueryString(criteria, true);
        const cleanQueryStr = buildQueryString(criteria, false);

        if (updateHistory) {
            const newUrl = window.location.pathname + (cleanQueryStr ? '?' + cleanQueryStr : '') + '#products';
            history.pushState(criteria, '', newUrl);
        }

        try {
            const response = await fetch('Home.php?' + queryStr, {
                headers: { 'Accept': 'application/json' },
            });
            const data = await response.json();
            if (data.success) {
                renderProductGrid(data.items);
                renderActiveFilters(data.applied_filters);
                renderPagination(data);
                updateResultStatus(data.items.length, data.total_items);
            }
        } catch (err) {
            console.error('Catalog fetch failed:', err);
        }
    }

    function renderProductGrid(items) {
        if (!grid) return;
        grid.innerHTML = '';

        if (!items || items.length === 0) {
            if (emptyState) emptyState.hidden = false;
            return;
        }

        if (emptyState) emptyState.hidden = true;

        items.forEach(product => {
            const isSaved = savedProductIds.has(product.id);
            const isPurchasable = product.is_available;
            const priceHtml = isPurchasable && product.price !== null
                ? `<strong>₹${Number(product.price).toFixed(2)}</strong>`
                : `<strong>Currently unavailable</strong>`;
            const realPriceHtml = isPurchasable && product.real_price > product.price
                ? `<del>₹${Number(product.real_price).toFixed(2)}</del>`
                : '';
            const tagText = product.home_section === 'product_2' ? 'Sweeteners &amp; Ghee' : 'Pantry favourite';

            const card = document.createElement('article');
            card.className = 'store-product-card';
            card.dataset.name = product.name;
            card.dataset.price = product.price !== null ? String(product.price) : '';
            card.dataset.id = String(product.legacy_id || product.id);
            card.dataset.productId = String(product.id);
            card.dataset.table = product.legacy_table || 'products';
            card.dataset.section = product.home_section;

            card.innerHTML = `
                <div class="store-product-card__image-wrap">
                    <img class="store-product-card__image" src="${escapeHtml(product.image)}" alt="${escapeHtml(product.name)}" loading="lazy">
                    <button class="store-save-button" type="button"
                        aria-label="${isSaved ? 'Remove ' + escapeHtml(product.name) + ' from saved' : 'Save ' + escapeHtml(product.name)}"
                        aria-pressed="${isSaved ? 'true' : 'false'}"
                        data-product-id="${product.id}">
                        <i class="fa-${isSaved ? 'solid' : 'regular'} fa-heart" aria-hidden="true"></i>
                    </button>
                </div>
                <div class="store-product-card__body">
                    <span class="store-product-card__tag"><i class="fa-solid fa-leaf" aria-hidden="true"></i> ${tagText}</span>
                    <h3>${escapeHtml(product.name)}</h3>
                    <div class="store-product-card__price">
                        ${priceHtml}
                        ${realPriceHtml}
                    </div>
                    ${isPurchasable ? `
                        <button class="store-button store-button--product add-to-cart"
                            type="button"
                            data-id="${product.id}"
                            data-table="products"
                            data-csrf-token="${escapeHtml(product.csrf_token || csrfToken)}"
                            data-product-img="${escapeHtml(product.image)}"
                            data-product-name="${escapeHtml(product.name)}"
                            data-product-price="${product.price}"
                            data-product-real-price="${product.real_price}">
                            <i class="fa-solid fa-bag-shopping" aria-hidden="true"></i> Add to cart
                        </button>
                    ` : `
                        <button class="store-button store-button--product" type="button" disabled aria-disabled="true">Unavailable</button>
                    `}
                </div>
            `;
            grid.appendChild(card);
        });

        if (showSavedOnly) {
            applySavedOnlyFilter();
        }
    }

    function renderActiveFilters(filters) {
        if (!activeFiltersBar) return;
        let badgesHtml = '';
        let hasActive = false;

        if (filters.search) {
            hasActive = true;
            badgesHtml += `<span class="store-active-badge">Search: &ldquo;${escapeHtml(filters.search)}&rdquo; <button type="button" class="store-active-badge__remove" data-clear="search" aria-label="Clear search filter">&times;</button></span>`;
        }
        if (filters.section === 'product') {
            hasActive = true;
            badgesHtml += `<span class="store-active-badge">Collection: Pantry Essentials <button type="button" class="store-active-badge__remove" data-clear="section" aria-label="Clear collection filter">&times;</button></span>`;
        } else if (filters.section === 'product_2') {
            hasActive = true;
            badgesHtml += `<span class="store-active-badge">Collection: Sweeteners &amp; Ghee <button type="button" class="store-active-badge__remove" data-clear="section" aria-label="Clear collection filter">&times;</button></span>`;
        }
        if (filters.min_price !== null || filters.max_price !== null) {
            hasActive = true;
            const minStr = filters.min_price !== null ? `₹${filters.min_price}` : '₹0';
            const maxStr = filters.max_price !== null ? `₹${filters.max_price}` : '₹5000';
            badgesHtml += `<span class="store-active-badge">Price: ${minStr} – ${maxStr} <button type="button" class="store-active-badge__remove" data-clear="price" aria-label="Clear price filter">&times;</button></span>`;
        }

        if (hasActive) {
            badgesHtml += `<button type="button" class="store-clear-all-btn" id="clear-all-filters">Clear all</button>`;
            activeFiltersBar.innerHTML = badgesHtml;
            activeFiltersBar.hidden = false;
        } else {
            activeFiltersBar.innerHTML = '';
            activeFiltersBar.hidden = true;
        }
    }

    function renderPagination(data) {
        if (!pagination) return;
        if (data.total_pages <= 1) {
            pagination.innerHTML = '';
            pagination.hidden = true;
            return;
        }

        let buttonsHtml = `
            <div class="store-pagination">
                <button type="button" class="store-pagination__btn store-pagination__prev" data-page="${data.current_page - 1}" ${!data.has_prev ? 'disabled aria-disabled="true"' : ''}>
                    <i class="fa-solid fa-chevron-left" aria-hidden="true"></i> &nbsp; Prev
                </button>
        `;

        for (let p = 1; p <= data.total_pages; p++) {
            buttonsHtml += `
                <button type="button" class="store-pagination__btn${p === data.current_page ? ' is-active' : ''}" data-page="${p}" aria-current="${p === data.current_page ? 'page' : 'false'}">
                    ${p}
                </button>
            `;
        }

        buttonsHtml += `
                <button type="button" class="store-pagination__btn store-pagination__next" data-page="${data.current_page + 1}" ${!data.has_next ? 'disabled aria-disabled="true"' : ''}>
                    Next &nbsp; <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                </button>
            </div>
            <div class="store-pagination-info" id="pagination-info">
                Page ${data.current_page} of ${data.total_pages} (${data.total_items} total items)
            </div>
        `;

        pagination.innerHTML = buttonsHtml;
        pagination.hidden = false;
    }

    function updateResultStatus(shownCount, totalCount) {
        if (resultsStatus) {
            resultsStatus.textContent = `Showing ${shownCount} of ${totalCount} products`;
        }
        if (totalCountBadge) {
            totalCountBadge.textContent = `${totalCount} products`;
        }
    }

    function applySavedOnlyFilter() {
        const cards = Array.from(document.querySelectorAll('.store-product-card'));
        let visible = 0;
        cards.forEach(card => {
            const pid = Number(card.dataset.productId);
            const isSaved = savedProductIds.has(pid);
            const show = !showSavedOnly || isSaved;
            card.hidden = !show;
            if (show) visible++;
        });
        if (emptyState) {
            emptyState.hidden = visible !== 0;
        }
        if (resultsStatus) {
            resultsStatus.textContent = showSavedOnly
                ? `${visible} saved ${visible === 1 ? 'product' : 'products'} shown`
                : `${visible} ${visible === 1 ? 'product' : 'products'} shown`;
        }
    }

    function escapeHtml(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    // -------------------------------------------------------------
    // Event Delegations and Listeners
    // -------------------------------------------------------------

    // Wishlist button click (delegated on document)
    document.addEventListener('click', e => {
        const btn = e.target.closest('.store-save-button');
        if (!btn) return;
        e.preventDefault();
        const pid = Number(btn.dataset.productId);
        if (pid > 0) {
            toggleWishlist(pid, btn);
        }
    });

    // Collection filter pills
    document.querySelectorAll('.store-filter-pill').forEach(pill => {
        pill.addEventListener('click', () => {
            document.querySelectorAll('.store-filter-pill').forEach(p => p.classList.remove('is-active'));
            pill.classList.add('is-active');
            fetchCatalog(1);
        });
    });

    // Price range apply button
    if (priceApplyBtn) {
        priceApplyBtn.addEventListener('click', () => fetchCatalog(1));
    }
    if (priceMin) {
        priceMin.addEventListener('keydown', e => { if (e.key === 'Enter') fetchCatalog(1); });
    }
    if (priceMax) {
        priceMax.addEventListener('keydown', e => { if (e.key === 'Enter') fetchCatalog(1); });
    }

    // -------------------------------------------------------------
    // Live Search Autocomplete
    // -------------------------------------------------------------

    function hideAutocomplete() {
        if (!autocompleteEl) return;
        autocompleteEl.hidden = true;
        autocompleteEl.innerHTML = '';
        selectedAutocompleteIndex = -1;
        autocompleteItems = [];
    }

    function highlightMatch(text, query) {
        if (!query) return text;
        const escaped = query.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        const regex = new RegExp(`(${escaped})`, 'gi');
        return text.replace(regex, '<mark>$1</mark>');
    }

    function updateAutocompleteSelection(items) {
        items.forEach((it, idx) => {
            const isSel = idx === selectedAutocompleteIndex;
            it.classList.toggle('is-selected', isSel);
            if (isSel) {
                it.scrollIntoView({ block: 'nearest' });
            }
        });
    }

    async function fetchAutocomplete(query) {
        if (!autocompleteEl || !query || query.length < 2) {
            hideAutocomplete();
            return;
        }

        try {
            const res = await fetch(`Home.php?format=json&search=${encodeURIComponent(query)}&page=1`, {
                headers: { 'Accept': 'application/json' }
            });
            const data = await res.json();
            if (!data.success || !data.items || data.items.length === 0) {
                autocompleteEl.innerHTML = `<div class="store-search-autocomplete__empty">No organic items found for &ldquo;${query}&rdquo;</div>`;
                autocompleteEl.hidden = false;
                autocompleteItems = [];
                selectedAutocompleteIndex = -1;
                return;
            }

            const items = data.items.slice(0, 5);
            autocompleteItems = items;
            selectedAutocompleteIndex = -1;

            let html = items.map((p, idx) => {
                const rawImg = p.image || p.image_url || '';
                const img = (typeof rawImg === 'string' && rawImg.trim() !== '') ? rawImg.trim() : 'img/vaarsa-logo.png';
                const stockBadge = p.is_available 
                    ? '<span class="store-search-autocomplete__stock">In Stock</span>'
                    : '<span class="store-search-autocomplete__stock is-out">Sold Out</span>';
                const price = p.price !== null ? `₹${Number(p.price).toFixed(2)}` : '';
                return `
                    <div class="store-search-autocomplete__item" data-index="${idx}" data-product-id="${p.id}" role="option" tabindex="-1">
                        <img src="${escapeHtml(img)}" alt="${escapeHtml(p.name)}" class="store-search-autocomplete__thumb" loading="lazy" onerror="this.onerror=null;this.src='img/vaarsa-logo.png';">
                        <div class="store-search-autocomplete__info">
                            <span class="store-search-autocomplete__name">${highlightMatch(p.name, query)}</span>
                            <div class="store-search-autocomplete__meta">
                                <span class="store-search-autocomplete__price">${price}</span>
                                ${stockBadge}
                            </div>
                        </div>
                    </div>
                `;
            }).join('');

            if (data.total_items > 5) {
                html += `
                    <div class="store-search-autocomplete__footer" data-action="view-all">
                        <span>View all ${data.total_items} results for &ldquo;${query}&rdquo;</span>
                        <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                    </div>
                `;
            }

            autocompleteEl.innerHTML = html;
            autocompleteEl.hidden = false;
        } catch {
            hideAutocomplete();
        }
    }

    // Search input (live debounced search & autocomplete)
    if (search) {
        search.addEventListener('input', () => {
            const query = search.value.trim();
            window.clearTimeout(searchDebounceTimer);
            searchDebounceTimer = window.setTimeout(() => {
                fetchCatalog(1);
                fetchAutocomplete(query);
            }, 200);
        });

        search.addEventListener('keydown', (e) => {
            if (!autocompleteEl || autocompleteEl.hidden) return;
            const items = autocompleteEl.querySelectorAll('.store-search-autocomplete__item');
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                selectedAutocompleteIndex = (selectedAutocompleteIndex + 1) % items.length;
                updateAutocompleteSelection(items);
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                selectedAutocompleteIndex = (selectedAutocompleteIndex - 1 + items.length) % items.length;
                updateAutocompleteSelection(items);
            } else if (e.key === 'Enter') {
                if (selectedAutocompleteIndex >= 0 && items[selectedAutocompleteIndex]) {
                    e.preventDefault();
                    items[selectedAutocompleteIndex].click();
                } else {
                    hideAutocomplete();
                }
            } else if (e.key === 'Escape') {
                hideAutocomplete();
            }
        });
    }

    if (autocompleteEl) {
        autocompleteEl.addEventListener('click', (e) => {
            const item = e.target.closest('.store-search-autocomplete__item');
            if (item) {
                const pid = Number(item.dataset.productId);
                hideAutocomplete();
                const productCard = document.querySelector(`.store-product-card[data-product-id="${pid}"]`);
                if (productCard) {
                    productCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    productCard.style.outline = '3px solid #bc862f';
                    setTimeout(() => productCard.style.outline = '', 2000);
                } else {
                    if (search) search.value = autocompleteItems[Number(item.dataset.index)]?.name || '';
                    fetchCatalog(1);
                }
                return;
            }

            const footer = e.target.closest('.store-search-autocomplete__footer');
            if (footer) {
                hideAutocomplete();
                fetchCatalog(1);
            }
        });
    }

    // Close autocomplete on outside click
    document.addEventListener('click', (e) => {
        if (!e.target.closest('.store-search-wrap')) {
            hideAutocomplete();
        }
    });

    // Sort select change
    if (sort) {
        sort.addEventListener('change', () => fetchCatalog(1));
    }

    // Saved toggle
    if (savedToggle) {
        savedToggle.addEventListener('click', () => {
            showSavedOnly = !showSavedOnly;
            savedToggle.setAttribute('aria-pressed', String(showSavedOnly));
            applySavedOnlyFilter();
        });
    }

    // Active filters remove & clear all (delegated)
    document.addEventListener('click', e => {
        const clearBtn = e.target.closest('.store-active-badge__remove');
        if (clearBtn) {
            const clearType = clearBtn.dataset.clear;
            if (clearType === 'search' && search) search.value = '';
            if (clearType === 'section') {
                document.querySelectorAll('.store-filter-pill').forEach(p => {
                    p.classList.toggle('is-active', p.dataset.section === 'all');
                });
            }
            if (clearType === 'price') {
                if (priceMin) priceMin.value = '';
                if (priceMax) priceMax.value = '';
            }
            fetchCatalog(1);
            return;
        }

        if (e.target.closest('#clear-all-filters') || e.target.closest('#empty-reset-btn')) {
            if (search) search.value = '';
            document.querySelectorAll('.store-filter-pill').forEach(p => {
                p.classList.toggle('is-active', p.dataset.section === 'all');
            });
            if (priceMin) priceMin.value = '';
            if (priceMax) priceMax.value = '';
            fetchCatalog(1);
        }
    });

    // Pagination buttons (delegated)
    if (pagination) {
        pagination.addEventListener('click', e => {
            const btn = e.target.closest('.store-pagination__btn');
            if (!btn || btn.disabled) return;
            const targetPage = Number(btn.dataset.page);
            if (targetPage > 0) {
                fetchCatalog(targetPage);
                if (root) {
                    root.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            }
        });
    }

    // Welcome Strip Dismissal Handler
    const welcomeStrip = document.getElementById('store-welcome-strip');
    const closeWelcomeBtn = document.getElementById('btn-close-welcome-strip');
    if (welcomeStrip) {
        try {
            if (sessionStorage.getItem('vaarsa_welcome_dismissed') === 'true') {
                welcomeStrip.style.display = 'none';
            }
        } catch (_) {}

        if (closeWelcomeBtn) {
            closeWelcomeBtn.addEventListener('click', () => {
                welcomeStrip.style.transition = 'opacity 0.25s ease, transform 0.25s ease, max-height 0.3s ease, margin 0.3s ease, padding 0.3s ease';
                welcomeStrip.style.opacity = '0';
                welcomeStrip.style.transform = 'translateY(-8px)';
                welcomeStrip.style.maxHeight = '0';
                welcomeStrip.style.paddingTop = '0';
                welcomeStrip.style.paddingBottom = '0';
                welcomeStrip.style.marginBottom = '0';
                welcomeStrip.style.overflow = 'hidden';
                try {
                    sessionStorage.setItem('vaarsa_welcome_dismissed', 'true');
                } catch (_) {}
                setTimeout(() => {
                    welcomeStrip.style.display = 'none';
                }, 300);
            });
        }
    }

    // Handle browser back/forward buttons
    window.addEventListener('popstate', (e) => {
        const state = e.state;
        if (state) {
            if (search) search.value = state.search || '';
            document.querySelectorAll('.store-filter-pill').forEach(p => {
                p.classList.toggle('is-active', p.dataset.section === (state.section || 'all'));
            });
            if (priceMin) priceMin.value = state.min_price || '';
            if (priceMax) priceMax.value = state.max_price || '';
            if (sort) sort.value = state.sort || 'featured';
            fetchCatalog(state.page || 1, false);
        }
    });
});
