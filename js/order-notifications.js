(() => {
    const box = document.querySelector("[data-order-alerts]");
    const notificationControl = document.querySelector("[data-notification-control]");
    if (!box && !notificationControl) return;

    const source = box || notificationControl;
    const endpoint = source.dataset.endpoint;
    const token = source.dataset.csrfToken;
    const role = box ? box.dataset.role : "customer";
    const list = box ? box.querySelector("[data-alerts-list]") : null;
    const countBadge = box ? box.querySelector("[data-alerts-count]") : null;
    const errorMessage = box ? box.querySelector("[data-alerts-error]") : null;
    const notificationToggle = notificationControl
        ? notificationControl.querySelector("[data-notification-toggle]")
        : null;
    const notificationBadge = notificationControl
        ? notificationControl.querySelector("[data-notification-badge]")
        : null;
    const notificationPanel = notificationControl
        ? notificationControl.querySelector("[data-notification-panel]")
        : null;
    const notificationList = notificationControl
        ? notificationControl.querySelector("[data-notification-list]")
        : null;
    const notificationError = notificationControl
        ? notificationControl.querySelector("[data-notification-error]")
        : null;
    const readAllButtons = document.querySelectorAll(
        "[data-alerts-read-all], [data-notification-read-all]"
    );
    const clearAllButtons = document.querySelectorAll(
        "[data-alerts-clear-all], [data-notification-clear-all]"
    );
    let lastNewestId = 0;
    let requestPending = false;

    const setError = (message = "") => {
        [errorMessage, notificationError].forEach((element) => {
            if (!element) return;
            element.hidden = message === "";
            element.textContent = message;
        });
    };

    const createItem = (item, compact) => {
        const row = document.createElement("div");
        row.className = compact ? "store-notification__row" : "order-alerts__row";
        const link = document.createElement("a");
        link.className = `${compact ? "store-notification__item" : "order-alerts__item"}${item.read_at ? "" : " is-unread"}`;
        link.href = item.target_url;
        link.dataset.notificationId = String(item.id);

        const marker = document.createElement("span");
        marker.className = "order-alerts__marker";
        marker.setAttribute("aria-hidden", "true");

        const copy = document.createElement("span");
        copy.className = "order-alerts__copy";
        const title = document.createElement("strong");
        title.textContent = item.title;
        const message = document.createElement("span");
        message.textContent = item.message;
        const time = document.createElement("time");
        time.dateTime = item.created_at;
        const parsedDate = new Date(item.created_at.replace(" ", "T"));
        time.textContent = Number.isNaN(parsedDate.getTime())
            ? item.created_at
            : new Intl.DateTimeFormat(undefined, { dateStyle: "medium", timeStyle: "short" }).format(parsedDate);

        copy.append(title, message, time);
        link.append(marker, copy);
        row.append(link);

        const remove = document.createElement("button");
        remove.className = compact ? "store-notification__remove" : "order-alerts__remove";
        remove.type = "button";
        remove.dataset.notificationDeleteId = String(item.id);
        remove.textContent = "Remove";
        remove.setAttribute("aria-label", `Remove notification: ${item.title}`);
        row.append(remove);
        return row;
    };

    const renderList = (target, items, compact) => {
        if (!target) return;
        target.replaceChildren();
        target.setAttribute("aria-busy", "false");

        if (items.length === 0) {
            const empty = document.createElement("p");
            empty.className = compact ? "store-notification__empty" : "order-alerts__empty";
            empty.textContent = role === "admin"
                ? "No recent store activity. New order and product updates will appear here."
                : "No order updates yet. New activity will appear here.";
            target.append(empty);
            return;
        }

        items.forEach((item) => target.append(createItem(item, compact)));
    };

    const render = (payload) => {
        const items = Array.isArray(payload.notifications) ? payload.notifications : [];
        const unreadCount = Math.max(0, Number(payload.unread_count) || 0);
        const badgeText = unreadCount > 99 ? "99+" : String(unreadCount);
        if (countBadge) {
            countBadge.hidden = unreadCount === 0;
            countBadge.textContent = unreadCount > 99 ? "99+" : `${unreadCount} unread`;
        }
        if (notificationBadge) {
            notificationBadge.hidden = unreadCount === 0;
            notificationBadge.textContent = badgeText;
        }
        if (notificationToggle) {
            const label = unreadCount === 0
                ? "Notifications"
                : `${unreadCount} unread notifications`;
            notificationToggle.setAttribute("aria-label", label);
            notificationToggle.title = label;
        }
        readAllButtons.forEach((button) => {
            button.disabled = unreadCount === 0;
        });
        clearAllButtons.forEach((button) => {
            button.disabled = items.length === 0;
        });
        renderList(list, items, false);
        renderList(notificationList, items, true);
    };

    const refresh = async () => {
        if (requestPending || document.hidden) return;
        requestPending = true;
        try {
            const response = await fetch(endpoint, {
                credentials: "same-origin",
                cache: "no-store",
                headers: { Accept: "application/json" }
            });
            if (!response.ok) throw new Error(`Updates unavailable (HTTP ${response.status}).`);
            const payload = await response.json();
            if (!payload.success) throw new Error(payload.message || "Updates could not be loaded.");
            const items = Array.isArray(payload.notifications) ? payload.notifications : [];
            const ids = items.map((item) => Number(item.id)).filter(Number.isFinite);
            const newestId = ids.length ? Math.max(...ids) : 0;
            if (lastNewestId > 0 && newestId > lastNewestId) {
                [box, notificationControl].forEach((element) => {
                    if (!element) return;
                    element.classList.add("has-new-update");
                    window.setTimeout(() => element.classList.remove("has-new-update"), 900);
                });
            }
            lastNewestId = Math.max(lastNewestId, newestId);
            setError();
            render({ notifications: items, unread_count: payload.unread_count });
        } catch (error) {
            setError(error.message);
            if (notificationList) notificationList.setAttribute("aria-busy", "false");
        } finally {
            requestPending = false;
        }
    };

    const postAction = async (formData) => {
        formData.set("csrf_token", token);
        const response = await fetch(endpoint, {
            method: "POST",
            body: formData,
            credentials: "same-origin",
            cache: "no-store",
            headers: { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" }
        });
        const payload = await response.json();
        if (!response.ok || !payload.success) {
            throw new Error(payload.message || `Update failed (HTTP ${response.status}).`);
        }
    };

    const markAllRead = async () => {
        readAllButtons.forEach((readAllButton) => {
            readAllButton.disabled = true;
        });
        const body = new FormData();
        body.set("action", "read_all");
        try {
            await postAction(body);
            await refresh();
        } catch (error) {
            setError(error.message);
            readAllButtons.forEach((readAllButton) => {
                readAllButton.disabled = false;
            });
        }
    };

    const clearAll = async () => {
        if (!window.confirm("Clear all notifications? This only removes them from your notification list.")) return;
        clearAllButtons.forEach((button) => {
            button.disabled = true;
        });
        const body = new FormData();
        body.set("action", "clear_all");
        try {
            await postAction(body);
            await refresh();
        } catch (error) {
            setError(error.message);
            clearAllButtons.forEach((button) => {
                button.disabled = false;
            });
        }
    };

    readAllButtons.forEach((button) => {
        button.addEventListener("click", markAllRead);
    });
    clearAllButtons.forEach((button) => {
        button.addEventListener("click", clearAll);
    });

    const handleNotificationClick = async (event) => {
        const target = event.target instanceof Element ? event.target : null;
        const remove = target ? target.closest("button[data-notification-delete-id]") : null;
        if (remove) {
            event.preventDefault();
            event.stopPropagation();
            remove.disabled = true;
            const body = new FormData();
            body.set("action", "delete");
            body.set("id", remove.dataset.notificationDeleteId);
            try {
                await postAction(body);
                await refresh();
            } catch (error) {
                setError(error.message);
                remove.disabled = false;
            }
            return;
        }
        const link = target ? target.closest("a[data-notification-id]") : null;
        if (!link) return;
        event.preventDefault();
        const body = new FormData();
        body.set("action", "read");
        body.set("id", link.dataset.notificationId);
        try {
            await postAction(body);
        } catch (error) {
            setError(error.message);
        }
        window.location.assign(link.href);
    };

    if (list) list.addEventListener("click", handleNotificationClick);
    if (notificationList) notificationList.addEventListener("click", handleNotificationClick);

    if (notificationToggle && notificationPanel) {
        const closePanel = (restoreFocus) => {
            notificationPanel.hidden = true;
            notificationToggle.setAttribute("aria-expanded", "false");
            if (restoreFocus) notificationToggle.focus();
        };

        notificationToggle.addEventListener("click", () => {
            const shouldOpen = notificationPanel.hidden;
            notificationPanel.hidden = !shouldOpen;
            notificationToggle.setAttribute("aria-expanded", String(shouldOpen));
            if (shouldOpen) refresh();
        });

        const closeButton = notificationPanel.querySelector("[data-notification-close]");
        if (closeButton) {
            closeButton.addEventListener("click", () => closePanel(true));
        }

        document.addEventListener("click", (event) => {
            if (!notificationControl.contains(event.target) && !notificationPanel.hidden) {
                closePanel(false);
            }
        });

        document.addEventListener("keydown", (event) => {
            if (event.key === "Escape" && !notificationPanel.hidden) {
                closePanel(true);
            }
        });
    }

    refresh();
    window.setInterval(refresh, 25000);
    document.addEventListener("visibilitychange", refresh);
})();
