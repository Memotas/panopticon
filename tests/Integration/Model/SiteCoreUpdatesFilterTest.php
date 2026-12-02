<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\Model;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Model\Site;
use Akeeba\Panopticon\Tests\Integration\Controller\AbstractControllerIntegrationTestCase;

/**
 * The sites list "core updates" filter must compare the current and latest core versions correctly.
 *
 * On MariaDB, comparing two raw JSON_EXTRACT() results with = or != is wrong even for identical strings, so the
 * "no core updates" filter missed sites already on the latest version. Both operands must be wrapped in
 * JSON_UNQUOTE().
 *
 * @see  https://github.com/getpanopticon/panopticon/issues/1119
 */
class SiteCoreUpdatesFilterTest extends AbstractControllerIntegrationTestCase
{
	public function testHasCoreUpdatesFilterUnquotesBothVersionOperands(): void
	{
		$sql = $this->buildSqlWithCoreUpdatesState('1');

		$this->assertStringContainsString(
			$this->unquotedExtract('$.latest.version') . ' != ' . $this->unquotedExtract('$.current.version'),
			$sql
		);
	}

	public function testNoCoreUpdatesFilterUnquotesBothVersionOperands(): void
	{
		$sql = $this->buildSqlWithCoreUpdatesState('0');

		$this->assertStringContainsString(
			$this->unquotedExtract('$.core.latest.version') . ' = ' . $this->unquotedExtract('$.core.current.version'),
			$sql
		);
	}

	public function testNoCoreUpdatesFilterReturnsOnlyUpToDateSites(): void
	{
		$super = $this->createUser(['parameters' => ['acl.panopticon.super' => 1]]);
		$this->loginAs((int) $super->getId());

		// canUpgrade false: matched by the canUpgrade condition alone
		$cannotUpgrade = $this->createSiteWithVersions('6.2.2', '6.2.2', false);
		// canUpgrade true, same versions: matched only by the version comparison (broken on MariaDB)
		$sameVersions = $this->createSiteWithVersions('6.2.2', '6.2.2', true);
		// canUpgrade true, different versions: has an update, must not be returned
		$different = $this->createSiteWithVersions('6.2.1', '6.2.2', true);

		$model = new Site($this->container);
		$model->setIgnoreRequest(true);
		$model->setState('coreUpdates', '0');

		$ownIds   = [$cannotUpgrade, $sameVersions, $different];
		$returned = array_values(
			array_filter(
				array_map(fn(Site $item) => (int) $item->getId(), $model->getItemsArray(0, 0)),
				fn(int $id) => in_array($id, $ownIds, true)
			)
		);
		sort($returned);

		$expected = [$cannotUpgrade, $sameVersions];
		sort($expected);

		$this->assertSame($expected, $returned);
	}

	private function buildSqlWithCoreUpdatesState(string $state): string
	{
		$model = new Site($this->container);
		$model->setIgnoreRequest(true);
		$model->setState('coreUpdates', $state);

		return (string) $model->buildQuery(true);
	}

	private function unquotedExtract(string $path): string
	{
		$db = $this->container->db;

		return 'JSON_UNQUOTE(' . $db->getQuery(true)->jsonExtract($db->quoteName('config'), $path) . ')';
	}

	private function createSiteWithVersions(string $current, string $latest, bool $canUpgrade): int
	{
		$site = $this->createSite(
			[
				'config' => json_encode(
					[
						'cmsType' => 'joomla',
						'core'    => [
							'canUpgrade' => $canUpgrade,
							'current'    => ['version' => $current],
							'latest'     => ['version' => $latest],
						],
					]
				),
			]
		);

		return (int) $site->getId();
	}
}
