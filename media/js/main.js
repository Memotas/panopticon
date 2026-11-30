/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

(() =>
{
    const heartBeatCheck = () =>
    {
        const options = akeeba.System.getOptions("panopticon.heartbeat")
        akeeba.Ajax.ajax(
            options.url,
            {
                type:    "GET",
                cache:   false,
                success: (responseText, statusText, xhr) =>
                         {
                             let response = null;

                             try
                             {
                                 response = JSON.parse(responseText);
                             }
                             catch (e)
                             {
                                 // Maybe the session expired?
                                 return;
                             }

                             const targetId = options.warningId;

                             if (!targetId)
                             {
                                 return;
                             }

                             const elTarget = document.getElementById(targetId);

                             if (!elTarget)
                             {
                                 return;
                             }

                             elTarget.classList.remove("d-none", "d-block");
                             elTarget.classList.add(response ? "d-none" : "d-block");
                         }
            }
        );
    }

    const usageStats = () =>
    {
        const options = akeeba.System.getOptions("panopticon.usagestats", {});

        if (!options?.enabled)
        {
            return;
        }

        akeeba.Ajax.ajax(
            options.url,
            {
                type:  "GET",
                cache: false,
            }
        );
    };

    /**
     * Dispose the Bootstrap Tooltip of an element, if it has one.
     *
     * A tooltip which is showing, or fading out, has a queued callback (it checks the trigger state when the
     * transition ends). Disposing the instance before that callback runs makes it throw "Cannot convert undefined or
     * null to object" in _isWithActiveTrigger. So a visible tooltip is hidden first, and disposed once it says it is
     * hidden. This also removes its tip node from the document.
     *
     * NOTE: a copy of disposeTooltip() in site-read.js. They are separate scripts, loaded on different pages, with no
     * module system between them. Keep the two in sync.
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

    let tableBodyRefreshInFlight = false;

    const tableBodyRefresh = () =>
    {
        const options = akeeba.System.getOptions("panopticon.tableRefresh", {});

        if (!options?.url || tableBodyRefreshInFlight)
        {
            return;
        }

        // Skip refresh if a Bootstrap modal is currently open
        if (document.querySelector(".modal.show"))
        {
            return;
        }

        const elTbody = document.getElementById("sitesTableBody");

        if (!elTbody)
        {
            return;
        }

        tableBodyRefreshInFlight = true;

        akeeba.Ajax.ajax(
            options.url,
            {
                type:    "GET",
                cache:   false,
                success: (responseText, statusText, xhr) =>
                         {
                             tableBodyRefreshInFlight = false;

                             const newHtml = responseText.trim();

                             if (!newHtml || newHtml === elTbody.innerHTML.trim())
                             {
                                 return;
                             }

                             // Dispose existing tooltips before replacing content
                             elTbody.querySelectorAll("[data-bs-toggle=\"tooltip\"]").forEach(disposeTooltip);

                             // Replace with server-rendered content (same-origin, CSRF-protected)
                             elTbody.innerHTML = newHtml;

                             // Re-initialize tooltips on the new content
                             elTbody.querySelectorAll("[data-bs-toggle=\"tooltip\"]")
                                 .forEach((el) => bootstrap.Tooltip.getOrCreateInstance(el));
                         },
                error:   () =>
                         {
                             tableBodyRefreshInFlight = false;
                         }
            }
        );
    };

    const onDOMContentLoaded = () =>
    {
        // Set up the CRON heartbeat check
        window.setInterval(heartBeatCheck, 30000);

        heartBeatCheck();

        // Set up the sites table auto-refresh
        window.setInterval(tableBodyRefresh, 30000);

        window.setTimeout(usageStats, 500);

        // Enable BS tooltips
        const tooltipTriggerList = document.querySelectorAll("[data-bs-toggle=\"tooltip\"]")
        const tooltipList        = [...tooltipTriggerList].map(
            tooltipTriggerEl => bootstrap.Tooltip.getOrCreateInstance(tooltipTriggerEl))

        // Enable Choices.js
        document
            .querySelectorAll(".js-choice")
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
    }

    if (document.readyState === "loading")
    {
        document.addEventListener("DOMContentLoaded", onDOMContentLoaded);
    }
    else
    {
        onDOMContentLoaded();
    }
})()