/**
 * Every tooltip trigger gets exactly one Bootstrap tooltip. A second "new bootstrap.Tooltip" on the same element silently
 * replaces the stored instance, while the first keeps its event listeners (two tips on one hover). Regression guard: these
 * pass on the current code, because main.js (dashboard only) uses getOrCreateInstance and the other views have one inline
 * initialiser each.
 */
import {test, expect} from "../../../../buildfiles/playwright/lib/index.mjs";
import {admin, fixtures, resetSites, sql, q, watchPage} from "../fixtures.mjs";

/** Hover a trigger, expect exactly one tooltip node, then leave it and expect none. */
async function expectSingleTooltip(page, trigger)
{
	await trigger.scrollIntoViewIfNeeded();
	await trigger.hover();
	await expect(page.locator("body > .tooltip.show")).toHaveCount(1);
	// Give a second (stale) instance time to show its own tip.
	await page.waitForTimeout(500);
	await expect(page.locator("body > .tooltip")).toHaveCount(1);

	await page.mouse.move(1, 1);
	await expect(page.locator("body > .tooltip")).toHaveCount(0);
}

/**
 * Count how many times a Bootstrap Tooltip is constructed for each element. A second construction on the same element
 * silently replaces the first instance in Bootstrap's data store, but the first keeps its event listeners.
 */
async function countTooltipConstructions(page)
{
	await page.addInitScript(() => {
		window.__tooltipConstructions = new Map();
		let bs;

		Object.defineProperty(window, "bootstrap", {
			configurable: true,
			get: () => bs,
			set: (value) => {
				bs = value;

				if (!value?.Tooltip)
				{
					return;
				}

				value.Tooltip = new Proxy(value.Tooltip, {
					construct(target, args, newTarget) {
						window.__tooltipConstructions.set(args[0], (window.__tooltipConstructions.get(args[0]) ?? 0) + 1);

						return Reflect.construct(target, args, newTarget === value.Tooltip ? target : newTarget);
					},
				});
			},
		});
	});
}

/** The elements which got more than one Tooltip constructed. */
const doubled = (page) => page.evaluate(() =>
	[...window.__tooltipConstructions].filter(([el, n]) => n > 1).map(([el, n]) => `${el.outerHTML.slice(0, 80)} x${n}`)
);

test.describe("tooltips are initialised once", () => {
	test("the tasks list shows one tooltip per trigger", async ({page}) => {
		const watch = watchPage(page);
		const {joomla} = fixtures();

		resetSites();
		sql(
			`INSERT INTO #__tasks (site_id, type, params, cron_expression, enabled, next_execution) VALUES ` +
			`(${joomla}, ${q("refreshsiteinfo")}, '{}', '@daily', 1, NOW())`
		);

		await countTooltipConstructions(page);
		await page.goto("/index.php?view=tasks");
		const trigger = page.locator("main [data-bs-toggle=tooltip]").first();
		await expect(trigger).toBeVisible();
		await expectSingleTooltip(page, trigger);
		expect(await doubled(page), "elements with more than one Tooltip constructed").toEqual([]);
		await watch.check();
		resetSites();
	});

	test("the user edit page shows one tooltip per trigger", async ({page}) => {
		const watch  = watchPage(page);
		const userId = Number(sql(`SELECT id FROM #__users WHERE username = ${q(admin.username)}`));

		await countTooltipConstructions(page);
		await page.goto(`/index.php?view=users&task=edit&id=${userId}`);
		const trigger = page.locator("main [data-bs-toggle=tooltip]").first();
		await expect(trigger).toBeVisible();
		await expectSingleTooltip(page, trigger);
		expect(await doubled(page), "elements with more than one Tooltip constructed").toEqual([]);
		// The MFA method hints are HTML tooltips: the option must survive whichever script creates the instance.
		expect(await trigger.evaluate((el) => bootstrap.Tooltip.getInstance(el)._config.html)).toBe(true);
		await watch.check();
	});

	test("the API token form shows one tooltip on the expand/collapse button", async ({page}) => {
		const watch = watchPage(page);

		await countTooltipConstructions(page);
		await page.goto("/index.php?view=apitokens&task=add");
		const trigger = page.locator("main [data-bs-tooltip=tooltip]").first();
		await expect(trigger).toBeVisible();
		await expectSingleTooltip(page, trigger);
		expect(await doubled(page), "elements with more than one Tooltip constructed").toEqual([]);
		await watch.check();
	});
});
