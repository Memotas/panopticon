<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\Task;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Task\WordPressUpdateDirector;
use Akeeba\Panopticon\Tests\Integration\Controller\AbstractControllerIntegrationTestCase;

/**
 * The WordPress update director must only select sites whose current and latest core versions differ, and whose latest
 * version has not already been attempted.
 *
 * On MariaDB, comparing two raw JSON_EXTRACT() results with != is true even for identical strings, so sites with
 * nothing to update, or whose latest version was already attempted, were selected. Both operands must be wrapped in
 * JSON_UNQUOTE().
 *
 * The site selection query is built in a private method; it is called through reflection because the task's entry
 * point locks tables, which would end the per-test transaction.
 *
 * @see  https://github.com/getpanopticon/panopticon/issues/1119
 */
class WordPressUpdateDirectorVersionComparisonTest extends AbstractControllerIntegrationTestCase
{
	public function testBothVersionOperandsAreUnquoted(): void
	{
		$this->getSiteIDs([]);

		$db  = $this->container->db;
		$sql = (string) $db->getQuery();

		$unquoted = fn(string $path): string => 'JSON_UNQUOTE('
		                                        . $db->getQuery(true)->jsonExtract($db->quoteName('config'), $path)
		                                        . ')';

		$latest = $unquoted('$.core.latest.version');

		$this->assertStringContainsString($unquoted('$.core.current.version') . ' != ' . $latest, $sql);
		$this->assertStringContainsString($unquoted('$.core.lastAutoUpdateVersion') . ' != ' . $latest, $sql);
	}

	public function testOnlySitesWithSomethingNewToInstallAreSelected(): void
	{
		$same             = $this->createSiteWithVersions('6.8.2', '6.8.2');
		$different        = $this->createSiteWithVersions('6.8.1', '6.8.2');
		$alreadyAttempted = $this->createSiteWithVersions('6.8.1', '6.8.2', '6.8.2');
		$olderAttempt     = $this->createSiteWithVersions('6.8.0', '6.8.2', '6.8.1');

		$returned = array_map('intval', $this->getSiteIDs([$same, $different, $alreadyAttempted, $olderAttempt]));
		sort($returned);

		$expected = [$different, $olderAttempt];
		sort($expected);

		$this->assertSame($expected, $returned);
	}

	private function getSiteIDs(array $ids): array
	{
		$director = new WordPressUpdateDirector($this->container);
		$method   = new \ReflectionMethod($director, 'getSiteIDs');

		return $method->invoke($director, 0, 100, false, $ids);
	}

	private function createSiteWithVersions(string $current, string $latest, ?string $lastAttempted = null): int
	{
		$core = [
			'canUpgrade' => true,
			'current'    => ['version' => $current],
			'latest'     => ['version' => $latest],
		];

		if ($lastAttempted !== null)
		{
			$core['lastAutoUpdateVersion'] = $lastAttempted;
		}

		$site = $this->createSite(
			[
				'config' => json_encode(
					[
						'cmsType' => 'wordpress',
						'core'    => $core,
						'config'  => ['core_update' => ['install' => 'patch']],
					]
				),
			]
		);

		return (int) $site->getId();
	}
}
