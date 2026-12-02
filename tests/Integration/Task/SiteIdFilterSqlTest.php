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
use Akeeba\Panopticon\Task\SSLTLSExpiration;
use Akeeba\Panopticon\Tests\Integration\Controller\AbstractControllerIntegrationTestCase;

/**
 * The site ID filter of the task site selection queries must have a space between the column name and IN.
 *
 * The site selection query is built in a private method; it is called through reflection because the task's entry
 * point commits the transaction before enqueueing emails, which would end the per-test transaction.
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

	private function invokeGetSiteIDs(object $task, array $ids): array
	{
		$method = new \ReflectionMethod($task, 'getSiteIDs');

		return $method->invoke($task, 0, 100, false, $ids, null);
	}
}
