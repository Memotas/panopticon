<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\Task;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Task\SSLTLSExpiration;
use Akeeba\Panopticon\Tests\Integration\Controller\AbstractControllerIntegrationTestCase;

/**
 * The SSL/TLS expiration task must not select a site again once it has emailed about its current certificate.
 *
 * On MariaDB, comparing two raw JSON_EXTRACT() results with != is true even for identical strings, so the "already
 * emailed about this certificate" check never matched. Both operands must be wrapped in JSON_UNQUOTE().
 *
 * The site selection query is built in a private method; it is called through reflection because the task's entry
 * point commits the transaction before enqueueing emails, which would end the per-test transaction.
 *
 * @see  https://github.com/getpanopticon/panopticon/issues/1119
 */
class SSLTLSExpirationSerialComparisonTest extends AbstractControllerIntegrationTestCase
{
	public function testBothSerialOperandsAreUnquoted(): void
	{
		$this->getSiteIDs([]);

		$db    = $this->container->db;
		$sql   = (string) $db->getQuery();
		$query = $db->getQuery(true);

		$expected = 'JSON_UNQUOTE(' . $query->jsonExtract('config', '$.auto_email.ssl.serial') . ')'
		            . ' != JSON_UNQUOTE(' . $query->jsonExtract('config', '$.ssl.serialHex') . ')';

		$this->assertStringContainsString($expected, $sql);
	}

	public function testSitesAlreadyEmailedAboutTheirCertificateAreNotSelected(): void
	{
		$neverEmailed   = $this->createSiteWithSerials('0A1B2C', null);
		$alreadyEmailed = $this->createSiteWithSerials('0A1B2C', '0A1B2C');
		$newCertificate = $this->createSiteWithSerials('0A1B2C', 'FFEEDD');

		$returned = array_map('intval', $this->getSiteIDs([$neverEmailed, $alreadyEmailed, $newCertificate]));
		sort($returned);

		$expected = [$neverEmailed, $newCertificate];
		sort($expected);

		$this->assertSame($expected, $returned);
	}

	private function getSiteIDs(array $ids): array
	{
		$task   = new SSLTLSExpiration($this->container);
		$method = new \ReflectionMethod($task, 'getSiteIDs');

		return $method->invoke($task, 0, 100, false, $ids, null);
	}

	private function createSiteWithSerials(string $serialHex, ?string $emailedSerial): int
	{
		$config = [
			'ssl' => [
				// Expires tomorrow: well inside the default 7-day warning period.
				'validTo'   => gmdate('Y-m-d H:i:s', time() + 86400),
				'serialHex' => $serialHex,
			],
		];

		if ($emailedSerial !== null)
		{
			$config['auto_email'] = ['ssl' => ['serial' => $emailedSerial]];
		}

		$site = $this->createSite(['config' => json_encode($config)]);

		return (int) $site->getId();
	}
}
