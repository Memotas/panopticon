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
use Akeeba\Panopticon\Task\RefreshInstalledExtensions;
use Akeeba\Panopticon\Task\RefreshSiteInfo;
use Akeeba\Panopticon\Task\SSLTLSExpiration;
use Akeeba\Panopticon\Task\UptimeMonitor;
use Awf\Database\Query;
use Akeeba\Panopticon\Tests\Integration\Controller\AbstractControllerIntegrationTestCase;

/**
 * The site ID filter of the task site selection queries must have a space between the column name and IN.
 *
 * The site selection query is built in a private method; it is called through reflection because the task's entry
 * point commits the transaction before enqueueing emails, which would end the per-test transaction.
 *
 * The uptime monitor, site information refresh and installed extensions refresh tasks select their sites while the
 * sites table is locked, which commits the transaction. Their queries are built by separate private methods, which are
 * called through reflection and run without the lock.
 *
 * @see  https://github.com/getpanopticon/panopticon/issues/1119
 */
class SiteIdFilterSqlTest extends AbstractControllerIntegrationTestCase
{
	public function testSslTlsExpirationIdFilterIsWellFormed(): void
	{
		$this->invokeGetSiteIDs(new SSLTLSExpiration($this->container), [1, 2]);

		$this->assertStringContainsString(
			$this->container->db->quoteName('id') . ' IN (1,2)', (string) $this->container->db->getQuery()
		);
	}

	public function testDomainExpirationIdFilterIsWellFormed(): void
	{
		$this->invokeGetSiteIDs(new DomainExpiration($this->container), [1, 2]);

		$this->assertStringContainsString(
			$this->container->db->quoteName('id') . ' IN (1,2)', (string) $this->container->db->getQuery()
		);
	}

	public function testUptimeMonitorIdFilterIsWellFormed(): void
	{
		$query = $this->buildQuery(new UptimeMonitor($this->container), 'buildSiteIDsForFetchInfoQuery', [[1, 2]]);

		$this->assertStringContainsString($this->container->db->quoteName('id') . ' IN (1,2)', (string) $query);
	}

	public function testRefreshSiteInfoIdFilterIsWellFormed(): void
	{
		$query = $this->buildQuery(
			new RefreshSiteInfo($this->container), 'buildSiteIDsForFetchInfoQuery', [false, [1, 2]]
		);

		$this->assertStringContainsString($this->container->db->quoteName('id') . ' IN (1,2)', (string) $query);
	}

	public function testRefreshInstalledExtensionsIdFilterIsWellFormed(): void
	{
		$query = $this->buildQuery(
			new RefreshInstalledExtensions($this->container), 'buildSiteIDsForExtensionsRefreshQuery', [false, [1, 2]]
		);

		$this->assertStringContainsString($this->container->db->quoteName('id') . ' IN (1,2)', (string) $query);
	}

	public function testUptimeMonitorSelectsOnlyTheRequestedSites(): void
	{
		$this->assertOnlyRequestedSitesAreSelected(
			fn(array $ids) => $this->buildQuery(
				new UptimeMonitor($this->container), 'buildSiteIDsForFetchInfoQuery', [$ids]
			)
		);
	}

	public function testRefreshSiteInfoSelectsOnlyTheRequestedSites(): void
	{
		$this->assertOnlyRequestedSitesAreSelected(
			fn(array $ids) => $this->buildQuery(
				new RefreshSiteInfo($this->container), 'buildSiteIDsForFetchInfoQuery', [false, $ids]
			)
		);
	}

	public function testRefreshInstalledExtensionsSelectsOnlyTheRequestedSites(): void
	{
		$this->assertOnlyRequestedSitesAreSelected(
			fn(array $ids) => $this->buildQuery(
				new RefreshInstalledExtensions($this->container), 'buildSiteIDsForExtensionsRefreshQuery',
				[false, $ids]
			)
		);
	}

	public function testRefreshSiteInfoLastAttemptUpdateTouchesOnlyTheRequestedSites(): void
	{
		$this->assertLastAttemptUpdateTouchesOnlyTheRequestedSite(new RefreshSiteInfo($this->container), 'core');
	}

	public function testRefreshInstalledExtensionsLastAttemptUpdateTouchesOnlyTheRequestedSites(): void
	{
		$this->assertLastAttemptUpdateTouchesOnlyTheRequestedSite(
			new RefreshInstalledExtensions($this->container), 'extensions'
		);
	}

	/**
	 * Builds the lastAttempt update query for some sites, runs it, and checks which sites it changed and how.
	 *
	 * JSON_SET() does not create a missing parent object, so the query must create the section itself when it is
	 * missing, JSON null, or the whole config is NULL (a new site which was never refreshed). Every other key, also
	 * inside an existing section, must be kept.
	 *
	 * The task's wrapper runs this query while the sites table is locked; here it runs inside the per-test transaction
	 * without the lock.
	 *
	 * @param   object  $task     The task whose buildLastAttemptUpdateQuery() is tested.
	 * @param   string  $section  The config section holding lastAttempt: core or extensions.
	 */
	private function assertLastAttemptUpdateTouchesOnlyTheRequestedSite(object $task, string $section): void
	{
		$noSection   = (int) $this->createSite(['config' => json_encode(['marker' => 1])])->getId();
		$withSection = (int) $this->createSite(
			['config' => json_encode(['marker' => 2, $section => ['x' => 2, 'lastAttempt' => 5]])]
		)->getId();
		$nullSection = (int) $this->createSite(['config' => json_encode(['marker' => 3, $section => null])])->getId();
		$nullConfig  = (int) $this->createSite(['config' => null])->getId();
		$untouched   = (int) $this->createSite(['config' => json_encode(['marker' => 4, $section => ['x' => 4]])])
			->getId();
		$db          = $this->container->db;

		$this->assertSame('', $this->loadSiteConfig($nullConfig), 'The site without configuration must store NULL');

		$untouchedConfigBefore = $this->loadSiteConfig($untouched);

		$query = (new \ReflectionMethod($task, 'buildLastAttemptUpdateQuery'))
			->invoke($task, [$noSection, $withSection, $nullSection, $nullConfig]);

		$this->assertInstanceOf(Query::class, $query);
		$this->assertStringContainsString($db->quoteName('id') . ' IN (', (string) $query);

		$db->setQuery($query)->execute();

		$configs = array_map(
			fn(int $id) => json_decode($this->loadSiteConfig($id), true),
			[
				'no section'   => $noSection,
				'with section' => $withSection,
				'null section' => $nullSection,
				'null config'  => $nullConfig,
			]
		);

		$withoutLastAttempt = array_keys(
			array_filter($configs, fn(?array $config) => !is_int($config[$section]['lastAttempt'] ?? null))
		);

		$this->assertSame([], $withoutLastAttempt, 'These sites did not get an integer lastAttempt');

		$this->assertGreaterThan(5, $configs['with section'][$section]['lastAttempt']);
		$this->assertSame(1, $configs['no section']['marker']);
		$this->assertSame(2, $configs['with section']['marker']);
		$this->assertSame(2, $configs['with section'][$section]['x']);
		$this->assertSame(3, $configs['null section']['marker']);
		$this->assertSame($untouchedConfigBefore, $this->loadSiteConfig($untouched));
		$this->assertArrayNotHasKey('lastAttempt', json_decode($this->loadSiteConfig($untouched), true)[$section]);
	}

	private function loadSiteConfig(int $id): string
	{
		$db    = $this->container->db;
		$query = $db->getQuery(true)
			->select($db->quoteName('config'))
			->from($db->quoteName('#__sites'))
			->where($db->quoteName('id') . ' = ' . $id);

		return (string) $db->setQuery($query)->loadResult();
	}

	/**
	 * Runs the query built for one and for both of two eligible sites, and checks which sites it returns.
	 *
	 * The sites are enabled and have no configuration, so they have neither disabled uptime monitoring nor a last
	 * attempt; they satisfy all three queries' other conditions.
	 *
	 * @param   callable  $buildQuery  Returns the site selection query for the given site IDs.
	 */
	private function assertOnlyRequestedSitesAreSelected(callable $buildQuery): void
	{
		$first  = (int) $this->createSite()->getId();
		$second = (int) $this->createSite()->getId();
		$db     = $this->container->db;

		$this->assertSame([$first], array_map('intval', $db->setQuery($buildQuery([$first]))->loadColumn()));

		$both = array_map('intval', $db->setQuery($buildQuery([$first, $second]))->loadColumn());
		sort($both);

		$this->assertSame([$first, $second], $both);
	}

	private function buildQuery(object $task, string $methodName, array $args): Query
	{
		$method = new \ReflectionMethod($task, $methodName);

		return $method->invokeArgs($task, $args);
	}

	private function invokeGetSiteIDs(object $task, array $ids): array
	{
		$method = new \ReflectionMethod($task, 'getSiteIDs');

		return $method->invoke($task, 0, 100, false, $ids, null);
	}
}
