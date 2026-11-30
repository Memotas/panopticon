/**
 * Opens every main view as the administrator. The list of views comes from src/View, so a new view needs no change
 * here. A failing view is a bug to report, not something to silence: an entry in `overrides` needs a reason.
 */
import {existsSync, readdirSync} from "node:fs";
import {fileURLToPath} from "node:url";
import {test, expect, PHP_ERROR_PATTERN} from "../../../../buildfiles/playwright/lib/index.mjs";
import {fixtures, watchPage} from "../fixtures.mjs";

const viewDir = fileURLToPath(new URL("../../../src/View", import.meta.url));
// Only directories with an Html.php are views a browser can open (Json.php/Raw.php-only ones are API endpoints, and
// View/Trait holds traits).
const views = readdirSync(viewDir, {withFileTypes: true})
	.filter((e) => e.isDirectory() && existsSync(`${viewDir}/${e.name}/Html.php`))
	.map((e) => e.name.toLowerCase());

/**
 * view => {skip: reason} to skip it, or {path: "..."} / {path: (fixtures) => "..."} to open another URL. Add
 * {visible: "selector"} to require an element on the page as well.
 */
const overrides = {
	captive:  {skip: "The MFA captive page redirects away from a fully logged-in session."},
	login:    {skip: "Already logged in: the login view redirects to the dashboard."},
	setup:    {skip: "The application is already set up: the setup view redirects."},
	selfupdate: {skip: "Contacts the update server over the Internet."},
	// These views are scoped to a site by design: without a site_id the controller answers AccessDenied (HTTP 500).
	actionsummarytasks:  {path: (f) => `/index.php?view=actionsummarytasks&site_id=${f.joomla}`},
	// The fixture sites are unreachable and have no Akeeba Backup information: these two must show an alert, not fail.
	backuptasks:         {path: (f) => `/index.php?view=backuptasks&site_id=${f.joomla}`, visible: "#pnp-backuptasks-noinfo"},
	checksumtasks:       {path: (f) => `/index.php?view=checksumtasks&site_id=${f.joomla}`},
	corechecksums:       {path: (f) => `/index.php?view=corechecksums&site_id=${f.joomla}`},
	overrides:           {path: (f) => `/index.php?view=overrides&site_id=${f.joomla}`, visible: "#pnp-overrides-unreachable"},
	scannertasks:        {path: (f) => `/index.php?view=scannertasks&site_id=${f.joomla}`},
	updatesummarytasks:  {path: (f) => `/index.php?view=updatesummarytasks&site_id=${f.joomla}`},
	site:     {path: (f) => `/index.php?view=site&task=read&id=${f.joomla}`},
	extensioninstall: {skip: "Needs an extension to install, and a site to install it on."},
	mfamethods: {skip: "Needs a user id."},
	passkeysmfa: {skip: "Needs a user id."},
	totpmfa: {skip: "Needs a user id."},
	userconsent: {skip: "Shown only to users who have not given consent yet."},
};

test.describe("smoke: every view opens", () => {
	test("the views were discovered", () => {
		expect(views.length).toBeGreaterThan(20);
	});

	for (const view of views)
	{
		const override = overrides[view];

		test(`view=${view}`, async ({page}) => {
			test.skip(!!override?.skip, override?.skip);

			const watch = watchPage(page);
			let path    = override?.path ?? `/index.php?view=${view}`;

			if (typeof path === "function")
			{
				path = path(fixtures());
			}

			const response = await page.goto(path);

			const headings = (await page.locator("h1, h2").allTextContents()).map((t) => t.trim()).filter(Boolean).slice(0, 3);

			expect(response.status(), `HTTP status of ${path}: ${headings.join(" | ")}`).toBeLessThan(400);

			if (override?.visible)
			{
				await expect(page.locator(override.visible)).toBeVisible();
			}

			await watch.check();
		});
	}
});
