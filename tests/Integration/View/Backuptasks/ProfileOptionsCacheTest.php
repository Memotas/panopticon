<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\View\Backuptasks;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Model\Site;
use Akeeba\Panopticon\Tests\AbstractIntegrationTestCase;
use Akeeba\Panopticon\View\Backuptasks\Html;

/**
 * The Akeeba Backup profiles list of one site must never be shown for another site, even in the same PHP process.
 */
class ProfileOptionsCacheTest extends AbstractIntegrationTestCase
{
	private function makeView(int $siteId, array $profiles): Html
	{
		$site = $this->createMock(Site::class);
		$site->method('__get')->willReturnCallback(fn(string $name) => $name === 'id' ? $siteId : null);
		$site->method('akeebaBackupGetProfiles')->willReturn($profiles);

		$view       = new Html($this->container);
		$view->site = $site;

		return $view;
	}

	public function testEachSiteGetsItsOwnProfiles(): void
	{
		$viewA = $this->makeView(1001, [(object) ['id' => 1, 'name' => 'Alpha']]);
		$viewB = $this->makeView(1002, [(object) ['id' => 7, 'name' => 'Bravo']]);

		$optionsA = $viewA->getProfileOptions();
		$optionsB = $viewB->getProfileOptions();

		$this->assertSame([1], array_keys($optionsA));
		$this->assertSame('#1. Alpha', $optionsA[1]->text);
		$this->assertSame([7], array_keys($optionsB));
		$this->assertSame('#7. Bravo', $optionsB[7]->text);
	}
}
