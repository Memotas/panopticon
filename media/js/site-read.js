/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

(() =>
{
    // =========================================================================
    // Extension Filters
    // =========================================================================

    /**
     * Apply the extensions filters
     */
    const applyExtensionFilters = () =>
    {
        const filterButtons = document.querySelectorAll(".extensionFilter");
        const filterRows    = document.querySelectorAll("tr.extension-row");

        if (!filterButtons || filterButtons.length < 1 || !filterRows || filterRows.length < 1)
        {
            return;
        }

        let allowedFilters = [];

        filterButtons.forEach((el) =>
        {
            if (!el.dataset.extFilter || !el.dataset.bsToggle || el.dataset.bsToggle !== "button" || el.ariaPressed !== "true")
            {
                return;
            }

            if (allowedFilters.includes(el.dataset.extFilter))
            {
                return;
            }

            allowedFilters.push(el.dataset.extFilter);
        });

        const options = akeeba.System.getOptions("panopticon.siteRemember", {});

        if (options.extensionsFilters)
        {
            window.localStorage.setItem(options.extensionsFilters, JSON.stringify(allowedFilters));
        }

        const filterString = document.getElementById("extensions-filter-search")?.value?.toLowerCase();

        filterRows.forEach((row) =>
        {
            let shouldShow = true;

            if (allowedFilters.length >= 1)
            {
                allowedFilters.forEach((filterClass) =>
                {
                    shouldShow = shouldShow && row.classList.contains(filterClass);
                });
            }

            let matchesString = false;

            if (typeof filterString === "string" && filterString.length > 0)
            {
                const elName   = row.querySelectorAll(".extensions-filterable-name");
                const elKey    = row.querySelectorAll(".extensions-filterable-key");
                const elAuthor = row.querySelectorAll(".extensions-filterable-author");

                if (elName.length)
                {
                    matchesString = matchesString || elName[0]?.innerText?.toLowerCase()?.includes(filterString);
                }

                if (elKey.length)
                {
                    matchesString = matchesString || elKey[0]?.innerText?.toLowerCase()?.includes(filterString);
                }

                if (elAuthor.length)
                {
                    matchesString = matchesString || elAuthor[0]?.innerText?.toLowerCase()?.includes(filterString);
                }
            }
            else
            {
                matchesString = true;
            }

            if (shouldShow && matchesString)
            {
                row.classList.remove("d-none");
            }
            else
            {
                row.classList.add("d-none");
            }
        });
    }

    /**
     * Restore the extensions filters state from the browser's local storage
     */
    const restoreExtensionFilters = () =>
    {
        const filterButtons = document.querySelectorAll(".extensionFilter");

        if (!filterButtons || filterButtons.length < 1)
        {
            return;
        }

        let activeFilters = [];

        try
        {
            const options = akeeba.System.getOptions("panopticon.siteRemember", {});
            const json    = window.localStorage.getItem(options.extensionsFilters);

            activeFilters = JSON.parse(json);
        }
        catch (e)
        {
            return;
        }

        if (!activeFilters)
        {
            return;
        }

        filterButtons.forEach((el) =>
        {
            if (!el.dataset.extFilter || !el.dataset.bsToggle || el.dataset.bsToggle !== "button")
            {
                return;
            }

            if (activeFilters.includes(el.dataset.extFilter))
            {
                akeeba.System.triggerEvent(el, "click");
            }
        });

    };

    /**
     * Attach click handlers to extension filter buttons and search button.
     */
    const attachExtensionFilterHandlers = () =>
    {
        const attach = (el) =>
        {
            if (!el || el.dataset.pnpFilterBound)
            {
                return;
            }

            el.dataset.pnpFilterBound = "1";
            el.addEventListener("click", applyExtensionFilters);
        };

        [].slice.call(document.querySelectorAll(".extensionFilter")).forEach(attach);
        attach(document.getElementById("extensions-filter-search-button"));
    };

    // =========================================================================
    // Collapsible State
    // =========================================================================

    /**
     * Attach hide/show event listeners to collapsible elements for state
     * persistence. Reads the collapsed array from localStorage on each event
     * so it works correctly after section replacement.
     *
     * @param {Element|Document} root  The root element to search within.
     */
    const rememberCollapsibles = (root) =>
    {
        const options = akeeba.System.getOptions("panopticon.siteRemember", {});

        if (!options.collapsible)
        {
            return;
        }

        const localStorageKey = options.collapsible;

        [].slice.call(root.querySelectorAll(".collapse")).forEach((elCollapsible) =>
        {
            const id = elCollapsible.id;

            elCollapsible.addEventListener("hide.bs.collapse", () =>
            {
                let collapsed = [];

                try
                {
                    collapsed = JSON.parse(window.localStorage.getItem(localStorageKey) ?? "[]");
                }
                catch (e)
                {
                    collapsed = [];
                }

                if (typeof collapsed !== "object")
                {
                    collapsed = [];
                }

                if (!collapsed.includes(id))
                {
                    collapsed.push(id);
                    window.localStorage.setItem(localStorageKey, JSON.stringify(collapsed));
                }
            });

            elCollapsible.addEventListener("show.bs.collapse", () =>
            {
                let collapsed = [];

                try
                {
                    collapsed = JSON.parse(window.localStorage.getItem(localStorageKey) ?? "[]");
                }
                catch (e)
                {
                    collapsed = [];
                }

                if (typeof collapsed !== "object")
                {
                    collapsed = [];
                }

                const idx = collapsed.indexOf(id);

                if (idx >= 0)
                {
                    collapsed.splice(idx, 1);
                    window.localStorage.setItem(localStorageKey, JSON.stringify(collapsed));
                }
            })
        });
    };

    /**
     * Restore collapsed state from localStorage, scoped to a root element.
     *
     * @param {Element|Document} root  The root element to search within.
     */
    const restoreCollapsibles = (root) =>
    {
        const options = akeeba.System.getOptions("panopticon.siteRemember", {});

        if (!options.collapsible)
        {
            return;
        }

        const localStorageKey = options.collapsible;
        const json            = window.localStorage.getItem(localStorageKey) ?? "";
        let collapsed         = [];

        try
        {
            collapsed = JSON.parse(json);
        }
        catch (e)
        {
            collapsed = [];
        }

        if (typeof collapsed !== "object")
        {
            collapsed = [];
        }

        [].slice.call(collapsed).forEach((id) =>
        {
            const elCollapsible = root.querySelector
                ? root.querySelector("#" + CSS.escape(id))
                : document.getElementById(id);

            if (!elCollapsible)
            {
                return;
            }

            elCollapsible.classList.remove("show");
        });
    };

    // =========================================================================
    // Backup Button
    // =========================================================================

    /**
     * Attach the "Take Backup" button click handler.
     */
    const attachBackupButtonHandler = () =>
    {
        document.getElementById("akeebaBackupTakeButton")?.addEventListener("click", (event) =>
        {
            const profileId = document.getElementById("akeebaBackupTakeProfile")?.value;
            const enqueue   = akeeba.System.getOptions("akeebabackup")?.enqueue;

            if (!profileId || !enqueue)
            {
                return;
            }

            const url = enqueue + "&profile_id=" + encodeURIComponent(profileId);

            event.preventDefault();

            runAction(event.currentTarget, url, "action");
        });
    };

    // =========================================================================
    // UI Component Helpers (scoped to a root element)
    // =========================================================================

    const TOOLTIP_SELECTOR = "[data-toggle-tooltip=\"tooltip\"],[data-bs-toggle=\"tooltip\"],[data-bs-tooltip=\"tooltip\"]";

    /**
     * Dispose the Bootstrap Tooltip of an element, if it has one.
     *
     * NOTE: a copy of disposeTooltip() in main.js. Keep the two in sync.
     *
     * A tooltip which is showing, or fading out, has a queued callback (it checks the trigger state when the
     * transition ends). Disposing the instance before that callback runs makes it throw "Cannot convert undefined or
     * null to object" in _isWithActiveTrigger. So a visible tooltip is hidden first, and disposed once it says it is
     * hidden. This also removes its tip node from the document.
     *
     * @param {Element} el
     */
    const disposeTooltip = (el) =>
    {
        const tooltip = bootstrap.Tooltip.getInstance(el);

        if (!tooltip)
        {
            return;
        }

        // aria-describedby is set when the tip is created, and removed when it has finished hiding.
        if (!el.hasAttribute("aria-describedby"))
        {
            tooltip.dispose();

            return;
        }

        el.addEventListener("hidden.bs.tooltip", () => tooltip.dispose(), {once: true});
        tooltip.hide();
    };

    /**
     * Dispose all Bootstrap Tooltip instances within a root element.
     */
    const disposeTooltipsIn = (root) =>
    {
        root.querySelectorAll(TOOLTIP_SELECTOR).forEach(disposeTooltip);
    };

    /**
     * Initialize Bootstrap Tooltips within a root element.
     */
    const initTooltipsIn = (root) =>
    {
        root.querySelectorAll(TOOLTIP_SELECTOR)
            .forEach((el) => bootstrap.Tooltip.getOrCreateInstance(el));
    };

    /**
     * Dispose all Bootstrap Collapse instances within a root element.
     */
    const disposeCollapsiblesIn = (root) =>
    {
        root.querySelectorAll(".collapse")
            .forEach((el) =>
            {
                const instance = bootstrap.Collapse.getInstance(el);

                if (instance)
                {
                    instance.dispose();
                }
            });
    };

    /**
     * Initialize Choices.js on select elements within a root element.
     */
    const initChoicesIn = (root) =>
    {
        if (typeof Choices === "undefined")
        {
            return;
        }

        root.querySelectorAll(".js-choice")
            .forEach((element) =>
            {
                new Choices(
                    element,
                    {
                        allowHTML:        false,
                        placeholder:      true,
                        placeholderValue: "",
                        removeItemButton: true
                    }
                );
            });
    };

    // =========================================================================
    // Auto-Refresh
    // =========================================================================

    let siteRefreshInFlight = false;
    let siteRefreshTimer    = null;
    let sectionHashes       = {};
    let pendingActions      = 0;
    let actionEpoch         = 0;

    /**
     * Reinitialize JS-powered UI components within a replaced section.
     *
     * @param {string}  sectionKey  The section key (e.g., "extensions", "backup").
     * @param {Element} wrapper     The section wrapper div.
     */
    const reinitializeSection = (sectionKey, wrapper, {searchText = null} = {}) =>
    {
        // Restore collapsible state (must happen before any Bootstrap Collapse init)
        restoreCollapsibles(wrapper);

        // Tooltips
        initTooltipsIn(wrapper);

        // Collapsible memory listeners
        rememberCollapsibles(wrapper);

        // Section-specific reinitialization
        if (sectionKey === "extensions")
        {
            attachExtensionFilterHandlers();
            restoreExtensionFilters();

            // The search text is not persisted: it only has to survive a re-render, not a page reload.
            const searchInput = document.getElementById("extensions-filter-search");

            if (searchInput && searchText !== null)
            {
                searchInput.value = searchText;
            }

            applyExtensionFilters();
        }

        if (sectionKey === "backup")
        {
            initChoicesIn(wrapper);
            attachBackupButtonHandler();
        }
    };

    /**
     * Apply a set of server-rendered sections to the page.
     *
     * Content comes from the same-origin CSRF-protected Panopticon server. This is the same trust model as the
     * sites overview table auto-refresh in main.js.
     *
     * @param {Object|Array} sections  Map of section key => {html, hash}. An empty array is accepted.
     * @param {Object}       options   force: replace the section even if its hash has not changed.
     */
    const applySections = (sections, {force = false} = {}) =>
    {
        if (!sections || typeof sections !== "object")
        {
            return;
        }

        for (const [key, section] of Object.entries(sections))
        {
            if (!section?.html || !section?.hash)
            {
                continue;
            }

            // Skip if content hasn't changed
            if (!force && sectionHashes[key] === section.hash)
            {
                continue;
            }

            const wrapper = document.getElementById("siteSection-" + key);

            if (!wrapper)
            {
                continue;
            }

            // The search text lives in the section which is about to be replaced. Keep it for the new input.
            const searchText = key === "extensions"
                ? (document.getElementById("extensions-filter-search")?.value ?? "")
                : null;

            // Dispose existing UI component instances
            disposeTooltipsIn(wrapper);
            disposeCollapsiblesIn(wrapper);

            // Replace with same-origin server-rendered content (CSRF-protected)
            wrapper.innerHTML = section.html;

            // Reinitialize UI components (synchronous — no visual flash)
            reinitializeSection(key, wrapper, {searchText});

            // Store new hash
            sectionHashes[key] = section.hash;
        }
    };

    /**
     * Fetch refreshed section HTML and update changed sections (the 60-second poll).
     *
     * The poll is skipped while a user action is pending, and its response is discarded if a user action started or
     * finished while it was in flight, so a stale poll can never overwrite the result of an action. An error here
     * stops the poll timer; a failed user action never does.
     */
    const siteRefresh = () =>
    {
        const options = akeeba.System.getOptions("panopticon.siteRefresh", {});

        if (!options?.url || siteRefreshInFlight || pendingActions > 0)
        {
            return;
        }

        // Skip refresh if a Bootstrap modal is currently open
        if (document.querySelector(".modal.show"))
        {
            return;
        }

        siteRefreshInFlight = true;

        const epochAtStart = actionEpoch;

        akeeba.Ajax.ajax(
            options.url,
            {
                type:    "GET",
                cache:   false,
                success: (responseText, statusText, xhr) =>
                         {
                             siteRefreshInFlight = false;

                             if (epochAtStart !== actionEpoch)
                             {
                                 return;
                             }

                             let data = null;

                             try
                             {
                                 data = JSON.parse(responseText);
                             }
                             catch (e)
                             {
                                 return;
                             }

                             applySections(data);
                         },
                error:   () =>
                         {
                             siteRefreshInFlight = false;

                             // Stop polling on error (session expired, network issue, etc.)
                             if (siteRefreshTimer)
                             {
                                 window.clearInterval(siteRefreshTimer);
                                 siteRefreshTimer = null;
                             }
                         }
            }
        );
    };

    // =========================================================================
    // Actions through fetch()
    // =========================================================================

    /*
     * MARKUP CONTRACT
     *
     * A single delegated "click" listener on the document handles every element with a data-pnp-ajax attribute.
     * Sections are replaced through innerHTML, so never attach listeners to such elements directly.
     *
     * <a href="..." data-pnp-ajax="action">
     *     Fetches the href with format=json&ajax=1 added (GET, same origin only), shows the returned message as a
     *     toast, and applies the returned `sections` (always replacing them, whatever their hash).
     *
     * <a href="..." data-pnp-ajax="refresh" [data-pnp-force="akeebaBackupForce|adminToolsForce"]>
     *     Does NOT fetch the href. Calls the panopticon.siteRefresh.url endpoint instead, adding
     *     &<data-pnp-force>=1 when data-pnp-force is set, and applies ALL returned sections, ignoring the stored
     *     hashes. No toast on success; an error toast on failure. The href remains the non-JS fallback.
     *
     * The Take Backup button (#akeebaBackupTakeButton) runs the "action" flow on the akeebabackup.enqueue URL.
     *
     * Common behaviour:
     * - Modified clicks (middle button, Ctrl, Meta, Shift, Alt) are left to the browser.
     * - A busy element (data-pnp-busy) ignores further clicks; it gets aria-disabled, .disabled and a spinner.
     * - A network failure of an "action" shows an error toast and does NOT navigate: the server may have finished
     *   the action already, and following the GET href would repeat it. A network failure of a "refresh" navigates
     *   to the original href, which is a harmless read. Any other failure (non-2xx, non-JSON, empty body, a JSON
     *   body with `error`/`code` and no `type`) shows an error toast and does not navigate.
     * - A URL on a different origin is never fetched; the browser navigates normally.
     * - Valid values of data-pnp-force are only akeebaBackupForce and adminToolsForce.
     */

    const FORCE_PARAMS = ["akeebaBackupForce", "adminToolsForce"];

    const Text = (key) => akeeba.System.Text._(key);

    /**
     * Get (lazily creating it) the toast container.
     *
     * @returns {HTMLElement}
     */
    const getToastContainer = () =>
    {
        let container = document.getElementById("pnpToastContainer");

        if (container)
        {
            return container;
        }

        container    = document.createElement("div");
        container.id = "pnpToastContainer";
        container.className = "toast-container position-fixed bottom-0 end-0 p-3";
        container.setAttribute("aria-live", "polite");
        container.setAttribute("aria-atomic", "true");
        document.body.appendChild(container);

        return container;
    };

    /**
     * Show a Bootstrap toast. The message is inserted as text, never as HTML.
     *
     * @param {string} type     One of success, info, warning, error.
     * @param {string} message  Plain text message.
     */
    const showToast = (type, message) =>
    {
        const colours = {error: "danger", warning: "warning", info: "info", success: "success"};
        const colour  = colours[type] ?? "info";
        const isAlert = type === "error";
        const sticky  = type === "error" || type === "warning";

        const toast = document.createElement("div");
        toast.className = "toast align-items-center border-0 text-bg-" + colour;
        toast.setAttribute("role", isAlert ? "alert" : "status");
        toast.setAttribute("aria-live", isAlert ? "assertive" : "polite");
        toast.setAttribute("aria-atomic", "true");

        const flex = document.createElement("div");
        flex.className = "d-flex";

        const body = document.createElement("div");
        body.className   = "toast-body";
        body.textContent = message;

        const close = document.createElement("button");
        close.type      = "button";
        close.className = "btn-close me-2 m-auto" + (colour === "warning" ? "" : " btn-close-white");
        close.setAttribute("data-bs-dismiss", "toast");
        close.setAttribute("aria-label", Text("PANOPTICON_APP_LBL_MESSAGE_CLOSE"));

        flex.appendChild(body);
        flex.appendChild(close);
        toast.appendChild(flex);
        getToastContainer().appendChild(toast);

        toast.addEventListener("hidden.bs.toast", () => toast.remove());

        bootstrap.Toast.getOrCreateInstance(toast, {autohide: !sticky, delay: 5000}).show();
    };

    /**
     * Put an element into the busy state. Returns a function which undoes it (only if the element is still in the
     * document, since the section it lives in is usually re-rendered).
     *
     * @param {HTMLElement} el
     *
     * @returns {Function}
     */
    const setBusy = (el) =>
    {
        el.dataset.pnpBusy = "1";
        el.setAttribute("aria-disabled", "true");
        el.classList.add("disabled");

        // A showing tooltip on a button which is about to be replaced would linger. Hide it; do not dispose it. If the section is replaced, applySections() disposes it safely. If not, it keeps
        // working when the busy state ends.
        bootstrap.Tooltip.getInstance(el)?.hide();

        const icon = el.querySelector(".fa, .fas, .far, .fab, [class*=\"fa-\"]");
        let spinner = null;

        if (icon)
        {
            spinner = document.createElement("span");
            spinner.className = "spinner-border spinner-border-sm";
            spinner.setAttribute("aria-hidden", "true");
            icon.replaceWith(spinner);
        }

        return () =>
        {
            if (!el.isConnected)
            {
                return;
            }

            delete el.dataset.pnpBusy;
            el.removeAttribute("aria-disabled");
            el.classList.remove("disabled");

            if (spinner && icon && spinner.isConnected)
            {
                spinner.replaceWith(icon);
            }
        };
    };

    /**
     * Run an action, or a forced refresh, through fetch() and show the result.
     *
     * @param {HTMLElement} el    The element which triggered it (gets the busy state).
     * @param {string}      href  The original URL (the fallback without JavaScript, or when a refresh fails to connect).
     * @param {string}      mode  "action" or "refresh".
     * @param {string|null} force "akeebaBackupForce" or "adminToolsForce" (refresh mode only).
     */
    const runAction = async (el, href, mode, force = null) =>
    {
        if (el.dataset.pnpBusy)
        {
            return;
        }

        let url;

        try
        {
            if (mode === "refresh")
            {
                url = new URL(akeeba.System.getOptions("panopticon.siteRefresh", {})?.url ?? "", window.location.href);

                if (FORCE_PARAMS.includes(force))
                {
                    url.searchParams.set(force, "1");
                }
            }
            else
            {
                url = new URL(href, window.location.href);
                url.searchParams.set("format", "json");
                url.searchParams.set("ajax", "1");
            }
        }
        catch (e)
        {
            window.location.href = href;

            return;
        }

        if (url.origin !== window.location.origin)
        {
            window.location.href = href;

            return;
        }

        const unsetBusy = setBusy(el);

        pendingActions++;
        actionEpoch++;

        try
        {
            let response;

            try
            {
                response = await fetch(url.toString(), {
                    method:      "GET",
                    credentials: "same-origin",
                    cache:       "no-store",
                    headers:     {"Accept": "application/json"}
                });
            }
            catch (e)
            {
                // Network failure. The server may have completed the action before the connection dropped, so an
                // action must not be repeated by following its href. A refresh is a harmless read.
                if (mode === "refresh")
                {
                    window.location.href = href;
                }
                else
                {
                    showToast("error", Text("PANOPTICON_SITE_LBL_AJAX_FAILED"));
                }

                return;
            }

            let data = null;

            try
            {
                data = JSON.parse(await response.text());
            }
            catch (e)
            {
                data = null;
            }

            const isObject = data !== null && typeof data === "object";

            // Dispatcher ACL failures: HTTP 200 with {code, error} and neither type nor sections.
            const isErrorBody = isObject && (data.error !== undefined || data.code !== undefined)
                && data.type === undefined && data.sections === undefined;

            if (!response.ok || !isObject || isErrorBody
                || (mode === "action" && typeof data.type !== "string"))
            {
                const message = isObject && typeof data.error === "string" && data.error !== ""
                    ? data.error
                    : Text("PANOPTICON_SITE_LBL_AJAX_FAILED");

                showToast("error", message);

                return;
            }

            if (mode === "refresh")
            {
                applySections(data, {force: true});

                return;
            }

            applySections(data.sections, {force: true});

            const type    = data.type;
            let message   = typeof data.message === "string" ? data.message : "";

            if (message === "")
            {
                if (type === "error" || type === "warning")
                {
                    message = Text("PANOPTICON_SITE_LBL_AJAX_FAILED");
                }
                else
                {
                    message = Text("PANOPTICON_SITE_LBL_AJAX_DONE");
                }
            }

            showToast(type, message);
        }
        finally
        {
            pendingActions--;
            actionEpoch++;
            unsetBusy();
        }
    };

    /**
     * Delegated click handler for [data-pnp-ajax] elements.
     *
     * @param {MouseEvent} event
     */
    const onAjaxClick = (event) =>
    {
        const el = event.target instanceof Element ? event.target.closest("[data-pnp-ajax]") : null;

        if (!el)
        {
            return;
        }

        if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey)
        {
            return;
        }

        const href = el.getAttribute("href");
        const mode = el.dataset.pnpAjax;

        if (!href || (mode !== "action" && mode !== "refresh"))
        {
            return;
        }

        // Same-origin check up front, so cross-origin links navigate normally.
        try
        {
            if (new URL(href, window.location.href).origin !== window.location.origin)
            {
                return;
            }
        }
        catch (e)
        {
            return;
        }

        event.preventDefault();

        runAction(el, href, mode, el.dataset.pnpForce ?? null);
    };

    // =========================================================================
    // DOM Ready
    // =========================================================================

    /**
     * Runs when the DOM is ready (page has loaded)
     */
    const onDOMContentLoaded = () =>
    {
        // Actions through fetch()
        document.addEventListener("click", onAjaxClick);

        // Akeeba Backup buttons
        attachBackupButtonHandler();

        // Extension filter tooltips
        initTooltipsIn(document);

        // Extension filters
        restoreExtensionFilters();
        attachExtensionFilterHandlers();
        applyExtensionFilters();

        // Remember collapsible status
        restoreCollapsibles(document);
        rememberCollapsibles(document);

        // Enable Choices.js
        initChoicesIn(document);

        // Auto-refresh every 60 seconds
        siteRefreshTimer = window.setInterval(siteRefresh, 60000);
    };

    // Workaround for this file loading before the DOM has been loaded on fast servers.
    if (document.readyState === "loading")
    {
        document.addEventListener("DOMContentLoaded", onDOMContentLoaded);
    }
    else
    {
        onDOMContentLoaded();
    }
})();
