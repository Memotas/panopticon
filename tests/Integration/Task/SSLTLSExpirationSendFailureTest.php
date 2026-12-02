<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\Task;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Library\Task\Attribute\AsTask;
use Akeeba\Panopticon\Library\Task\Status;
use Akeeba\Panopticon\Model\Site;
use Akeeba\Panopticon\Task\SSLTLSExpiration;
use Akeeba\Panopticon\Tests\Integration\Controller\AbstractControllerIntegrationTestCase;
use Awf\Registry\Registry;

/**
 * A site must only be marked as "already emailed" about its SSL/TLS certificate after the warning email was sent.
 *
 * The task used to save the auto_email.ssl.serial marker before sending, and nothing caught a failing send. A failed
 * send therefore left the site marked as emailed (the warning was lost for good), and a throwing send aborted the rest
 * of the batch.
 *
 * The send is replaced by a test double: the real one commits the current transaction, which would end the per-test
 * transaction.
 *
 * @see  https://github.com/getpanopticon/panopticon/issues/1119
 */
class SSLTLSExpirationSendFailureTest extends AbstractControllerIntegrationTestCase
{
	public function testFailedSendLeavesSiteUnmarkedAndBatchContinues(): void
	{
		$failing    = $this->createSiteExpiringIn(5, '0A1B2C');
		$succeeding = $this->createSiteExpiringIn(5, '3D4E5F');

		$task = $this->makeTask($failing);

		$storage = new Registry();
		$result  = $task(
			(object) ['params' => new Registry(['ids' => [$failing, $succeeding], 'warnDays' => 10])],
			$storage
		);

		$this->assertSame(Status::WILL_RESUME->value, $result);

		// Both sites were attempted, i.e. the failing send did not abort the batch.
		$this->assertSame([$failing, $succeeding], $task->attempted);

		// No site was marked before its email was sent.
		$this->assertSame([$failing => null, $succeeding => null], $task->markerAtSendTime);

		// The marker is only saved after a successful send.
		$this->assertNull($this->getMarker($failing, 'auto_email.ssl.serial'));
		$this->assertSame('3D4E5F', $this->getMarker($succeeding, 'auto_email.ssl.serial'));

		// The failed site stays selectable; the next resume skips past it so it cannot hog the batch.
		$this->assertSame(1, (int) $storage->get('limitStart'));
	}

	private function makeTask(int $failingSiteId): SSLTLSExpiration
	{
		// AbstractCallback reads the task name from the AsTask attribute of the concrete class; it is not inherited.
		return new #[AsTask(name: 'ssltlsexpiration', description: 'PANOPTICON_TASKTYPE_SSLTLSEXPIRATION')]
		class($this->container, $failingSiteId) extends SSLTLSExpiration {
			public array $attempted = [];

			public array $markerAtSendTime = [];

			public function __construct($container, private readonly int $failingSiteId)
			{
				parent::__construct($container);
			}

			protected function sendExpirationNotification(Site $site): void
			{
				$id = (int) $site->getId();

				$this->attempted[] = $id;

				/** @var Site $fresh */
				$fresh = $this->getContainer()->mvcFactory->makeTempModel('Site');
				$fresh->findOrFail($id);

				$this->markerAtSendTime[$id] = $fresh->getConfig()->get('auto_email.ssl.serial');

				if ($id === $this->failingSiteId)
				{
					throw new \RuntimeException('Simulated email failure');
				}
			}
		};
	}

	private function getMarker(int $siteId, string $key): mixed
	{
		/** @var Site $site */
		$site = $this->container->mvcFactory->makeTempModel('Site');
		$site->findOrFail($siteId);

		return $site->getConfig()->get($key);
	}

	private function createSiteExpiringIn(int $days, string $serialHex): int
	{
		// The SSL information stores the expiration date as a Y-m-d H:i:s string and the serial as a hex string.
		$config = [
			'ssl' => [
				'validTo'   => gmdate('Y-m-d H:i:s', time() + $days * 86400),
				'serialHex' => $serialHex,
			],
		];

		return (int) $this->createSite(['config' => json_encode($config)])->getId();
	}
}
