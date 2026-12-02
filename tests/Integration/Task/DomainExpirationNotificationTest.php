<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\Task;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Library\Queue\QueueInterface;
use Akeeba\Panopticon\Library\Queue\QueueItem;
use Akeeba\Panopticon\Model\Site;
use Akeeba\Panopticon\Task\DomainExpiration;
use Akeeba\Panopticon\Tests\AbstractIntegrationTestCase;
use Awf\Registry\Registry;

/**
 * The domain expiration warning email must be queued, with the WHOIS dates formatted.
 *
 * The WHOIS creation and expiration dates are stored as UNIX timestamps. They were passed to `new DateTime()` as-is,
 * which throws for a bare number, so every domain expiry warning failed after its site had already been marked as
 * emailed, and no email was ever queued.
 *
 * The private sendExpirationNotification() is called through reflection. It commits the current transaction, so the
 * site is a bound model which is never saved, the mail queue is replaced with an in-memory queue (the real MySQLQueue
 * writes to the database), and immediate email sending is disabled.
 *
 * @see  https://github.com/getpanopticon/panopticon/issues/1119
 */
class DomainExpirationNotificationTest extends AbstractIntegrationTestCase
{
	/** 2021-01-01 00:00:00 UTC */
	private const CREATED = 1609459200;

	/** 2027-01-01 00:00:00 UTC */
	private const EXPIRATION = 1798761600;

	private mixed $originalQueueFactory = null;

	private mixed $originalImmediateEmail = null;

	private mixed $originalTimezone = null;

	private QueueInterface $queue;

	protected function setUp(): void
	{
		parent::setUp();

		$this->originalImmediateEmail = $this->container->appConfig->get('immediate_email', 1);
		$this->originalTimezone       = $this->container->appConfig->get('timezone', 'UTC');
		$this->container->appConfig->set('immediate_email', 0);
		$this->container->appConfig->set('timezone', 'UTC');

		$this->queue                = $this->makeInMemoryQueue();
		$this->originalQueueFactory = $this->container->queueFactory;
		unset($this->container['queueFactory']);
		$this->container['queueFactory'] = new class($this->queue) {
			public function __construct(private readonly QueueInterface $queue) {}

			public function makeQueue(string $queueIdentifier): QueueInterface
			{
				return $this->queue;
			}
		};
	}

	protected function tearDown(): void
	{
		unset($this->container['queueFactory']);
		$this->container['queueFactory'] = $this->originalQueueFactory;

		$this->container->appConfig->set('immediate_email', $this->originalImmediateEmail);
		$this->container->appConfig->set('timezone', $this->originalTimezone);

		parent::tearDown();
	}

	public function testEmailIsQueuedWithFormattedWhoisDates(): void
	{
		$this->sendNotification(
			[
				'whois' => [
					'domain'     => 'example.com',
					'created'    => self::CREATED,
					'expiration' => self::EXPIRATION,
				],
			]
		);

		$data = $this->popQueuedEmail();

		$this->assertSame('domain_expiring', $data->get('template'));
		$this->assertSame('example.com', $data->get('email_variables.DOMAIN'));
		$this->assertSame('Friday, 01 January 2021 00:00:00 UTC', $data->get('email_variables.CREATED'));
		$this->assertSame('Friday, 01 January 2027 00:00:00 UTC', $data->get('email_variables.EXPIRATION'));

		$byLanguage = (array) $data->get('email_variables_by_lang');

		$this->assertNotEmpty($byLanguage);

		foreach ($byLanguage as $lang => $variables)
		{
			$variables = (array) $variables;

			$this->assertStringContainsString('2021', $variables['CREATED'], $lang);
			$this->assertStringContainsString('2027', $variables['EXPIRATION'], $lang);
		}
	}

	public function testEmptyWhoisDatesAreLeftBlank(): void
	{
		$this->sendNotification(
			[
				'whois' => [
					'domain'     => 'example.com',
					'created'    => '',
					'expiration' => 0,
				],
			]
		);

		// Registry::get() returns null for an empty string, so look at the raw variables.
		$variables = (array) $this->popQueuedEmail()->get('email_variables');

		$this->assertSame('', $variables['CREATED']);
		$this->assertSame('', $variables['EXPIRATION']);
	}

	private function sendNotification(array $config): void
	{
		/** @var Site $site */
		$site = $this->container->mvcFactory->makeTempModel('Site');
		$site->bind(
			[
				'id'     => 999999,
				'name'   => 'Domain Expiration Test Site',
				'url'    => 'https://www.example.com/api',
				'config' => json_encode($config),
			]
		);

		$task   = new DomainExpiration($this->container);
		$method = new \ReflectionMethod($task, 'sendExpirationNotification');

		$method->invoke($task, $site);
	}

	private function popQueuedEmail(): Registry
	{
		$this->assertSame(1, $this->queue->countByCondition(), 'Exactly one email must be queued.');

		$item = $this->queue->pop();

		$this->assertInstanceOf(QueueItem::class, $item);
		$this->assertSame(999999, $item->getSiteId());

		return new Registry($item->getData());
	}

	private function makeInMemoryQueue(): QueueInterface
	{
		return new class implements QueueInterface {
			private array $items = [];

			public function push(QueueItem $item, \DateTime|int|string|null $time = null): void
			{
				$this->items[] = $item;
			}

			public function pop(): ?QueueItem
			{
				return array_shift($this->items);
			}

			public function clear(array $conditions = []): void
			{
				$this->items = [];
			}

			public function countByCondition(array $conditions = []): int
			{
				return count($this->items);
			}

			public function count(): int
			{
				return count($this->items);
			}
		};
	}
}
