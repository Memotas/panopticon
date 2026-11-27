/**
 * The extension filters and the collapsible state of the site page survive the re-render of a section.
 */
import {test, expect} from "../../../../buildfiles/playwright/lib/index.mjs";
import {fixtures, resetSites, sitePath, watchPage} from "../fixtures.mjs";

// The "reload extension information" button of the extensions card header (the alert of a failed refresh has another).
const REFRESH = "#siteSection-extensions a.btn-outline-secondary[data-pnp-ajax=action][href*='task=refreshExtensionsInformation']";

const visibleRows = (page) => page.locator("tr.extension-row:not(.d-none)");

test.describe("site page state across re-renders", () => {
	test.beforeEach(() => resetSites());

	test("extension filter buttons and the collapsed card survive a re-render", async ({page}) => {
		// The tooltip errors this sequence can provoke (a console error, and a TypeError inside Bootstrap's tooltip when a
		// hide callback of a disposed instance fires) are asserted by the test.fail() spec below.
		const watch = watchPage(page, [
			/Bootstrap doesn't allow more than one instance per element/,
			/Cannot convert undefined or null to object/,
		]);
		const {joomla} = fixtures();

		await page.goto(sitePath(joomla));
		await expect(page.locator("tr.extension-row")).toHaveCount(3);
		await page.evaluate(() => window.localStorage.clear());
		await page.reload();
		await expect(page.locator("tr.extension-row")).toHaveCount(3);

		// Filter: only extensions without an update site (E2E Gamma).
		const filter = page.locator(".extensionFilter[data-ext-filter=filter-updatesite]");
		await filter.click();
		await expect(filter).toHaveAttribute("aria-pressed", "true");
		await expect(visibleRows(page)).toHaveCount(1);
		await expect(visibleRows(page)).toContainText("E2E Gamma");
		await watch.check();

		// Collapse a card.
		await page.locator("[data-bs-toggle=collapse][href='#cardExtensionsBody']").click();
		await expect(page.locator("#cardExtensionsBody")).not.toHaveClass(/show/);
		await watch.check();

		// Re-render the section (the action fails server side, but the sections are still applied).
		await page.evaluate(() => document.querySelector("#siteSection-extensions").firstElementChild.setAttribute("data-e2e-old", "1"));
		await page.locator(REFRESH).click();
		await expect(page.locator("#pnpToastContainer .toast")).toBeVisible();
		await expect(page.locator("#siteSection-extensions [data-e2e-old]")).toHaveCount(0);

		await expect(page.locator(".extensionFilter[data-ext-filter=filter-updatesite]")).toHaveAttribute("aria-pressed", "true");
		await expect(visibleRows(page)).toHaveCount(1);
		await expect(visibleRows(page)).toContainText("E2E Gamma");
		await expect(page.locator("#cardExtensionsBody")).not.toHaveClass(/show/);
		await watch.check();

		// And a full reload restores them from localStorage as well.
		await page.reload();
		await expect(page.locator(".extensionFilter[data-ext-filter=filter-updatesite]")).toHaveAttribute("aria-pressed", "true");
		await expect(page.locator("#cardExtensionsBody")).not.toHaveClass(/show/);
		await watch.check();
	});

	// BUG (found by this spec): the search text lives in an <input> inside the re-rendered section and is not stored
	// anywhere, unlike the filter buttons (localStorage). After a re-render the field is empty again, while the rows
	// stay filtered by the old text until the next click. #1106 says this state must survive. Remove test.fail() when
	// it is fixed.
	test("the extensions search text survives a re-render", async ({page}) => {
		test.fail(true, "Search text is lost when the extensions section is re-rendered");

		const {joomla} = fixtures();

		await page.goto(sitePath(joomla));
		await page.locator("#extensions-filter-search").fill("gamma");
		await page.locator("#extensions-filter-search-button").click();
		await expect(visibleRows(page)).toHaveCount(1);

		await page.locator(REFRESH).click();
		await expect(page.locator("#pnpToastContainer .toast")).toBeVisible();

		await expect(page.locator("#extensions-filter-search")).toHaveValue("gamma");
		await expect(visibleRows(page)).toHaveCount(1);
	});

	test("re-rendering the extensions section logs no console error", async ({page}) => {
		const watch = watchPage(page);
		const {joomla} = fixtures();

		await page.goto(sitePath(joomla));
		await page.locator(REFRESH).click();
		await expect(page.locator("#pnpToastContainer .toast")).toBeVisible();
		await watch.check();
	});

	// BUG (found by this spec): after a section re-render, toggling a filter button logs "Bootstrap doesn't allow more
	// than one instance per element. Bound instance: bs.tooltip": the tooltips of the replaced section are initialised
	// twice. Remove test.fail() when it is fixed.
	test("using the filters after a re-render logs no console error", async ({page}) => {
		test.fail(true, "Tooltips are initialised twice after a section re-render (Bootstrap console error)");

		const watch = watchPage(page);
		const {joomla} = fixtures();

		await page.goto(sitePath(joomla));
		await page.locator(REFRESH).click();
		await expect(page.locator("#pnpToastContainer .toast")).toBeVisible();
		await page.locator(".extensionFilter[data-ext-filter=filter-updatesite]").click();
		await page.locator(".extensionFilter[data-ext-filter=filter-updatesite]").click();
		await watch.check();
	});

	test("clearing the filter after a re-render shows every extension again", async ({page}) => {
		// The tooltip console errors this sequence provokes are asserted by the two specs above.
		const watch = watchPage(page, [/Bootstrap doesn't allow more than one instance per element/]);
		const {joomla} = fixtures();

		await page.goto(sitePath(joomla));
		await page.evaluate(() => window.localStorage.clear());
		await page.reload();

		await page.locator(REFRESH).click();
		await expect(page.locator("#pnpToastContainer .toast")).toBeVisible();

		const filter = page.locator(".extensionFilter[data-ext-filter=filter-updatesite]");
		await filter.click();
		await expect(visibleRows(page)).toHaveCount(1);
		await filter.click();
		await expect(visibleRows(page)).toHaveCount(3);
		await watch.check();
	});
});
