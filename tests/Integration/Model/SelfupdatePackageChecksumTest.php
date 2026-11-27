<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\Model;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Container;
use Akeeba\Panopticon\Library\Http\HttpFactory;
use Akeeba\Panopticon\Library\SelfUpdate\VersionInformation;
use Akeeba\Panopticon\Model\Selfupdate;
use Akeeba\Panopticon\Tests\AbstractIntegrationTestCase;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;

/**
 * gh-1105: a downloaded update package is reused only if its SHA-256 checksum matches the release.
 *
 * No test touches the network: the container's HTTP factory returns a client with a Guzzle MockHandler.
 * The tests use the real update.zip location, so any existing file there is moved aside and restored.
 *
 * @since  2.5.0
 */
class SelfupdatePackageChecksumTest extends AbstractIntegrationTestCase
{
	private const GOOD = 'the genuine package';

	private ?string $backup = null;

	private string $target;

	private mixed $originalHttpFactory = null;

	private MockHandler $mock;

	protected function setUp(): void
	{
		parent::setUp();

		$this->target = APATH_TMP . '/update.zip';

		if (is_file($this->target))
		{
			$this->backup = $this->target . '.test-backup';
			rename($this->target, $this->backup);
		}

		$this->mock = new MockHandler([]);

		$this->originalHttpFactory = $this->container->httpFactory;
		$mock                      = $this->mock;

		unset($this->container['httpFactory']);
		$this->container['httpFactory'] = fn($c) => new class($c, $mock) extends HttpFactory {
			public function __construct(Container $container, private MockHandler $mock)
			{
				parent::__construct($container);
			}

			public function makeClient(
				?HandlerStack $stack = null, array $clientOptions = [], bool $cache = true, ?int $cacheTTL = null,
				bool $singleton = true
			): Client {
				return new Client(['handler' => HandlerStack::create($this->mock)]);
			}
		};
	}

	protected function tearDown(): void
	{
		unset($this->container['httpFactory']);
		$this->container['httpFactory'] = $this->originalHttpFactory;

		@unlink($this->target);

		if ($this->backup !== null)
		{
			rename($this->backup, $this->target);
		}

		parent::tearDown();
	}

	private function model(?string $sha256): Selfupdate
	{
		$version              = new VersionInformation();
		$version->version     = '99.0.0';
		$version->downloadUrl = 'https://example.invalid/panopticon.zip';
		$version->sha256      = $sha256;

		$model = $this->getMockBuilder(Selfupdate::class)
			->disableOriginalConstructor()
			->onlyMethods(['hasUpdate', 'getLatestVersion'])
			->getMock();

		// The constructor derives the model name from the class name, which a mock does not have.
		$property = new \ReflectionProperty(\Awf\Mvc\Model::class, 'container');
		$property->setValue($model, $this->container);
		$model->method('hasUpdate')->willReturn(true);
		$model->method('getLatestVersion')->willReturn($version);

		return $model;
	}

	/**
	 * Guzzle's MockHandler writes the response body to the request's `sink`, as a real download would.
	 */
	private function queueDownload(string $body): void
	{
		$this->mock->append(new Response(200, [], $body));
	}

	public function testReusesAMatchingFileWithoutDownloading(): void
	{
		file_put_contents($this->target, self::GOOD);

		$path = $this->model(hash('sha256', self::GOOD))->download();

		$this->assertSame($this->target, $path);
		$this->assertSame(self::GOOD, file_get_contents($this->target));
		$this->assertCount(0, $this->mock, 'Nothing was queued; any request would have thrown');
	}

	public function testDownloadsAgainWhenTheFileDoesNotMatch(): void
	{
		file_put_contents($this->target, 'a stale or partial file');
		$this->queueDownload(self::GOOD);

		$path = $this->model(hash('sha256', self::GOOD))->download();

		$this->assertSame(self::GOOD, file_get_contents($path));
		$this->assertCount(0, $this->mock, 'The download response was consumed');
	}

	public function testDownloadsAgainWhenNoChecksumIsKnown(): void
	{
		file_put_contents($this->target, self::GOOD);
		$this->queueDownload('fresh bytes');

		$path = $this->model(null)->download();

		$this->assertSame('fresh bytes', file_get_contents($path), 'Without a checksum, nothing is reused');
	}

	public function testMismatchingDownloadThrowsAndIsDeleted(): void
	{
		$this->queueDownload('tampered bytes');

		try
		{
			$this->model(hash('sha256', self::GOOD))->download();
			$this->fail('A download with the wrong checksum must throw');
		}
		catch (\RuntimeException $e)
		{
			$this->assertStringContainsString('checksum', $e->getMessage());
		}

		$this->assertFileDoesNotExist($this->target);
	}

	public function testMatchingDownloadIsAccepted(): void
	{
		$this->queueDownload(self::GOOD);

		$this->assertSame($this->target, $this->model(hash('sha256', self::GOOD))->download());
	}

	public function testDownloadWithoutChecksumIsNotVerified(): void
	{
		$this->queueDownload('whatever');

		$this->assertSame($this->target, $this->model(null)->download());
		$this->assertSame('whatever', file_get_contents($this->target));
	}

	public function testPackageMatchesLatest(): void
	{
		file_put_contents($this->target, self::GOOD);

		$this->assertTrue($this->model(hash('sha256', self::GOOD))->packageMatchesLatest($this->target));
		$this->assertFalse($this->model(hash('sha256', 'other'))->packageMatchesLatest($this->target));
		$this->assertFalse($this->model(null)->packageMatchesLatest($this->target));
		$this->assertFalse($this->model(hash('sha256', self::GOOD))->packageMatchesLatest($this->target . '.missing'));
	}
}
