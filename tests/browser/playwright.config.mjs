/**
 * Playwright configuration of the browser tests. run.sh sets the environment; see fixtures.mjs for the variables.
 *
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */
import {resolve} from "node:path";
import {defineAkeebaConfig, devices} from "../../../buildfiles/playwright/lib/index.mjs";

const resultsDir = resolve(process.env.BROWSERTEST_RESULTS_DIR || "results");
const authFile   = resolve(".auth", "admin.json");

export default defineAkeebaConfig({
	baseURL:   process.env.BROWSERTEST_BASE_URL,
	testDir:   "specs",
	outputDir: resolve(resultsDir, "artifacts"),
	timeout:   60 * 1000,
	reporter:  [
		["list"],
		["html", {open: "never", outputFolder: resolve(resultsDir, "report")}],
		["json", {outputFile: resolve(resultsDir, "report.json")}],
	],
	projects:  [
		// Seeds the site records and users, logs in once and saves the session for the other project.
		{
			name:      "setup",
			testMatch: /setup\.spec\.mjs$/,
			use:       {...devices["Desktop Chrome"]},
		},
		{
			name:         "app",
			testIgnore:   /setup\.spec\.mjs$/,
			dependencies: ["setup"],
			use:          {...devices["Desktop Chrome"], storageState: authFile},
		},
	],
});
