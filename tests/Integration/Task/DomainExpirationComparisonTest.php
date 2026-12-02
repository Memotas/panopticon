<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\Task;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Task\DomainExpiration;
use Akeeba\Panopticon\Tests\Integration\Controller\AbstractControllerIntegrationTestCase;

/**
 * The domain expiration task must not select a site again once it has emailed about its current expiration date.
 *
 * On MariaDB, comparing two raw JSON_EXTRACT() string results with != is true even for identical strings, so the
 * "already emailed about this expiration date" check could fail. Both operands must be wrapped in JSON_UNQUOTE().
 *
 * The site selection query is built in a private method; it is called through reflection because the task's entry
 * point commits the transaction before enqueueing emails, which would end the per-test transaction.
 *
 * @see  https://github.com/getpanopticon/panopticon/issues/1119
 */
class DomainExpirationComparisonTest extends AbstractControllerIntegrationTestCase
{
	public function testBothExpirationOperandsAreUnquoted(): void
	{
		$this->getSiteIDs([]);

		$db    = $this->container->db;
		$sql   = (string) $db->getQuery();
		$query = $db->getQuery(true);

		$expected = 'JSON_UNQUOTE(' . $query->jsonExtract('config', '$.auto_email.whois.expiration') . ')'
		            . ' != JSON_UNQUOTE(' . $query->jsonExtract('config', '$.whois.expiration') . ')';

		$this->assertStringContainsString($expected, $sql);
	}

	public function testSitesAlreadyEmailedAboutTheirExpirationAreNotSelected(): void
	{
		$expiration = gmmktime(0, 0, 0, 1, 1, 2027);

		$neverEmailed   = $this->createSiteWithExpirations($expiration, null);
		$alreadyEmailed = $this->createSiteWithExpirations($expiration, $expiration);
		$renewed        = $this->createSiteWithExpirations($expiration, $expiration - 365 * 86400);

		$returned = array_map('intval', $this->getSiteIDs([$neverEmailed, $alreadyEmailed, $renewed]));
		sort($returned);

		$expected = [$neverEmailed, $renewed];
		sort($expected);

		$this->assertSame($expected, $returned);
	}

	private function getSiteIDs(array $ids): array
	{
		$task   = new DomainExpiration($this->container);
		$method = new \ReflectionMethod($task, 'getSiteIDs');

		return $method->invoke($task, 0, 100, false, $ids, null);
	}

	private function createSiteWithExpirations(int $expiration, ?int $emailedExpiration): int
	{
		$config = [
			// The query currently filters on ssl.expiration, so set it to pass that filter: expires tomorrow.
			'ssl'   => [
				'expiration' => gmdate('Y-m-d H:i:s', time() + 86400),
			],
			// WHOIS stores the expiration date as a UNIX timestamp.
			'whois' => [
				'expiration' => $expiration,
			],
		];

		if ($emailedExpiration !== null)
		{
			$config['auto_email'] = ['whois' => ['expiration' => $emailedExpiration]];
		}

		$site = $this->createSite(['config' => json_encode($config)]);

		return (int) $site->getId();
	}
}
