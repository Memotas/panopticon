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
 * The domain expiration task must select exactly the sites whose domain name expires within the warning window.
 *
 * The date-window condition used to read config.ssl.expiration, a key nothing ever writes, so no site was ever selected
 * and no domain expiry warning was ever sent, on any database engine. The domain expiration is stored by the site
 * information refresh as whois.expiration, a UNIX timestamp (or an empty string / 0 when unknown).
 *
 * The site selection query is built in a private method; it is called through reflection because the task's entry
 * point commits the transaction before enqueueing emails, which would end the per-test transaction.
 *
 * @see  https://github.com/getpanopticon/panopticon/issues/1119
 */
class DomainExpirationWarningWindowTest extends AbstractControllerIntegrationTestCase
{
	public function testWarnDaysSelectsOnlySitesInsideTheWindow(): void
	{
		$inside  = $this->createSiteExpiringIn(5);
		$outside = $this->createSiteExpiringIn(20);

		$this->assertSame([$inside], $this->getSiteIDs([$inside, $outside], 10));
	}

	public function testDefaultWarningPeriodIs180Days(): void
	{
		$inside  = $this->createSiteExpiringIn(170);
		$outside = $this->createSiteExpiringIn(190);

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

	public function testSitesWithUnknownExpirationAreNotSelected(): void
	{
		$inside       = $this->createSiteExpiringIn(5);
		$noWhois      = $this->createSiteWithConfig([]);
		$noExpiration = $this->createSiteWithConfig(['whois' => ['domain' => 'example.com']]);
		$emptyString  = $this->createSiteWithConfig(['whois' => ['expiration' => '']]);
		$zero         = $this->createSiteWithConfig(['whois' => ['expiration' => 0]]);
		$jsonNull     = $this->createSiteWithConfig(['whois' => ['expiration' => null]]);

		$ids = [$inside, $noWhois, $noExpiration, $emptyString, $zero, $jsonNull];

		$this->assertSame([$inside], $this->getSiteIDs($ids, 10));
		$this->assertSame([$inside], $this->getSiteIDs($ids, null));
	}

	private function getSiteIDs(array $ids, ?int $warnDays): array
	{
		$task   = new DomainExpiration($this->container);
		$method = new \ReflectionMethod($task, 'getSiteIDs');

		$returned = array_map('intval', $method->invoke($task, 0, 100, false, $ids, $warnDays));
		sort($returned);

		return $returned;
	}

	private function createSiteExpiringIn(int $days, int|string|null $warning = null): int
	{
		// WHOIS stores the expiration date as a UNIX timestamp.
		$config = [
			'whois' => [
				'expiration' => time() + $days * 86400,
			],
		];

		if ($warning !== null)
		{
			$config['config'] = ['domain' => ['warning' => $warning]];
		}

		return $this->createSiteWithConfig($config);
	}

	private function createSiteWithConfig(array $config): int
	{
		$site = $this->createSite(['config' => json_encode($config ?: new \stdClass())]);

		return (int) $site->getId();
	}
}
