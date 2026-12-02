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
 * The SSL/TLS expiration task must select exactly the sites whose certificate expires within the warning window.
 *
 * On MariaDB, CAST(JSON_EXTRACT(config, '$.ssl.validTo') AS DATETIME) is NULL because JSON_EXTRACT() keeps the JSON
 * quotes around the string, so the date-window condition was never true and no expiry warning was ever sent.
 *
 * The site selection query is built in a private method; it is called through reflection because the task's entry
 * point commits the transaction before enqueueing emails, which would end the per-test transaction.
 *
 * @see  https://github.com/getpanopticon/panopticon/issues/1119
 */
class SSLTLSExpirationWarningWindowTest extends AbstractControllerIntegrationTestCase
{
	public function testWarnDaysSelectsOnlySitesInsideTheWindow(): void
	{
		$inside  = $this->createSiteExpiringIn(5);
		$outside = $this->createSiteExpiringIn(20);

		$this->assertSame([$inside], $this->getSiteIDs([$inside, $outside], 10));
	}

	public function testDefaultWarningPeriodIsSevenDays(): void
	{
		$inside  = $this->createSiteExpiringIn(5);
		$outside = $this->createSiteExpiringIn(10);

		$this->assertSame([$inside], $this->getSiteIDs([$inside, $outside], null));
	}

	public function testPerSiteWarningAsJsonNumber(): void
	{
		$inside  = $this->createSiteExpiringIn(20, 30);
		$outside = $this->createSiteExpiringIn(5, 3);

		$this->assertSame([$inside], $this->getSiteIDs([$inside, $outside], null));
	}

	public function testPerSiteWarningAsJsonString(): void
	{
		$inside  = $this->createSiteExpiringIn(20, '30');
		$outside = $this->createSiteExpiringIn(5, '3');

		$this->assertSame([$inside], $this->getSiteIDs([$inside, $outside], null));
	}

	private function getSiteIDs(array $ids, ?int $warnDays): array
	{
		$task   = new SSLTLSExpiration($this->container);
		$method = new \ReflectionMethod($task, 'getSiteIDs');

		$returned = array_map('intval', $method->invoke($task, 0, 100, false, $ids, $warnDays));
		sort($returned);

		return $returned;
	}

	private function createSiteExpiringIn(int $days, int|string|null $warning = null): int
	{
		$config = [
			'ssl' => [
				'validTo'   => gmdate('Y-m-d H:i:s', time() + $days * 86400),
				'serialHex' => '0A1B2C',
			],
		];

		if ($warning !== null)
		{
			$config['config'] = ['ssl' => ['warning' => $warning]];
		}

		$site = $this->createSite(['config' => json_encode($config)]);

		return (int) $site->getId();
	}
}
