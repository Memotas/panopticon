<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\Model;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Model\Coreupdates;
use Akeeba\Panopticon\Tests\Integration\Controller\AbstractControllerIntegrationTestCase;

/**
 * The Core Updates page must only list sites whose current and latest core versions differ.
 *
 * On MariaDB, comparing two raw JSON_EXTRACT() results with != is true even for identical strings, so sites with
 * e.g. 6.2.2 -> 6.2.2 were listed. Both operands must be wrapped in JSON_UNQUOTE().
 *
 * @see  https://github.com/getpanopticon/panopticon/issues/1119
 */
class CoreupdatesVersionComparisonTest extends AbstractControllerIntegrationTestCase
{
	public function testBothVersionOperandsAreUnquoted(): void
	{
		$model = new Coreupdates($this->container);
		$model->setIgnoreRequest(true);

		$db  = $this->container->db;
		$sql = (string) $model->buildQuery(true);

		$current = 'JSON_UNQUOTE(' . $db->getQuery(true)->jsonExtract($db->quoteName('config'), '$.core.current.version') . ')';
		$latest  = 'JSON_UNQUOTE(' . $db->getQuery(true)->jsonExtract($db->quoteName('config'), '$.core.latest.version') . ')';

		$this->assertStringContainsString($current . ' != ' . $latest, $sql);
	}

	public function testOnlySitesWithDifferentVersionsAreReturned(): void
	{
		$super = $this->createUser(['parameters' => ['acl.panopticon.super' => 1]]);
		$this->loginAs((int) $super->getId());

		$same      = $this->createSiteWithVersions('6.2.2', '6.2.2');
		$different = $this->createSiteWithVersions('6.2.1', '6.2.2');
		$sameWp    = $this->createSiteWithVersions('6.8.1', '6.8.1');
		$newer     = $this->createSiteWithVersions('5.4.3', '6.2.2');

		$model = new Coreupdates($this->container);
		$model->setIgnoreRequest(true);

		$ownIds   = [$same, $different, $sameWp, $newer];
		$returned = array_values(
			array_filter(
				array_map(fn(Coreupdates $item) => (int) $item->getId(), $model->getItemsArray(0, 0)),
				fn(int $id) => in_array($id, $ownIds, true)
			)
		);
		sort($returned);

		$expected = [$different, $newer];
		sort($expected);

		$this->assertSame($expected, $returned);
	}

	private function createSiteWithVersions(string $current, string $latest): int
	{
		$site = $this->createSite(
			[
				'config' => json_encode(
					[
						'cmsType' => 'joomla',
						'core'    => [
							'current' => ['version' => $current],
							'latest'  => ['version' => $latest],
						],
					]
				),
			]
		);

		return (int) $site->getId();
	}
}
