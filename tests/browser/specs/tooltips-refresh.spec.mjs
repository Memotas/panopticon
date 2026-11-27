/**
 * The sites table refreshes itself every 30 seconds and swaps its body. A tooltip which is fading out at that moment must
 * not make Bootstrap throw "Cannot convert undefined or null to object" (_isWithActiveTrigger) when its hide callback runs
 * on the disposed instance.
 */
import {test, expect} from "../../../../buildfiles/playwright/lib/index.mjs";
import {watchPage} from "../fixtures.mjs";

test.describe("the sites table refresh and tooltips", () => {
	test("a refresh landing while a tooltip fades out logs no console error", async ({page}) => {
		// The table refreshes every 30 seconds. The refresh response is held back, so the test decides when it lands.
		test.setTimeout(120000);

		const watch = watchPage(page);
		let release;
		const held  = new Promise((resolve) => (release = resolve));
		let applied = false;

		await page.route((url) => url.search.includes("task=tableBody"), async (route) => {
			const response = await route.fetch();
			const body     = await response.text();

			await held;
			applied = true;
			// A different body, or the refresh is skipped as "nothing changed".
			await route.fulfill({response, body: body + "<!-- refreshed -->"});
		});

		await page.goto("/index.php?view=main");

		const trigger = page.locator("#sitesTableBody [data-bs-toggle=tooltip]").first();
		await expect(trigger).toBeVisible();

		// A slow fade, so that the tooltip is certainly still fading out when the refreshed table arrives.
		await page.addStyleTag({content: ".tooltip.fade { transition-duration: 2s !important; }"});

		// Wait for the refresh request to go out (it is held).
		await page.waitForRequest((request) => request.url().includes("task=tableBody"), {timeout: 60000});

		await trigger.hover();
		await expect(page.locator("body > .tooltip.show")).toHaveCount(1);
		await page.waitForTimeout(2200);

		// Start fading the tooltip out, and let the refreshed table arrive while it still fades.
		await page.mouse.move(1, 1);
		release();
		await expect.poll(() => applied).toBe(true);
		await expect.poll(() => page.locator("#sitesTableBody").innerHTML()).toContain("<!-- refreshed -->");

		// Let the fade end.
		await page.waitForTimeout(2500);
		await expect(page.locator("body > .tooltip")).toHaveCount(0);
		await watch.check();
	});
});
