<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\Controller\Overrides;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Application;
use Akeeba\Panopticon\Controller\Overrides;
use Akeeba\Panopticon\Tests\Integration\Controller\AbstractControllerIntegrationTestCase;
use Awf\Application\ApplicationServiceProvider;
use Akeeba\Panopticon\Library\Http\HttpFactory;
use Awf\Uri\Uri;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;

/**
 * The overrides page for a site we cannot reach must render an error alert, not throw (HTTP 500).
 */
class UnreachableSiteTest extends AbstractControllerIntegrationTestCase
{
	private array $savedServer = [];

	private array $savedMvcConfig = [];

	protected function setUp(): void
	{
		parent::setUp();

		$this->savedMvcConfig          = $this->container['mvc_config'] ?? [];
		$this->container['mvc_config'] = [];

		if (!($this->container->application instanceof Application))
		{
			unset($this->container['application']);
			$this->container['application'] = new ApplicationServiceProvider();
		}

		$this->savedServer = $_SERVER;

		$this->loginAs((int) $this->createUser(['parameters' => ['acl.panopticon.super' => 1]])->getId());
	}

	protected function tearDown(): void
	{
		$_SERVER                       = $this->savedServer;
		$this->container['mvc_config'] = $this->savedMvcConfig;

		Uri::reset();

		parent::tearDown();
	}

	public function testUnreachableSiteRendersAnErrorAlertInsteadOfThrowing(): void
	{
		// Port 1 on localhost refuses connections; the site config marks it as not a real remote.
		$site = $this->createSite(['url' => 'http://127.0.0.1:1/']);

		$html = $this->render(['view' => 'overrides', 'task' => 'browse', 'site_id' => (int) $site->getId()]);

		$this->assertStringContainsString('alert-danger', $html);
		$this->assertStringContainsString(
			$this->container->language->text('PANOPTICON_SITES_ERR_CONNECTION_ERROR'),
			$html
		);
		$this->assertStringContainsString(
			$this->container->language->text('PANOPTICON_SITES_LBL_REFRESH_AND_RETRY'),
			$html
		);
	}

	public function testSiteAnsweringWithAnHttpErrorRendersAnErrorAlertInsteadOfThrowing(): void
	{
		$handler = new MockHandler([new Response(500, [], 'Internal Server Error')]);

		$originalHttpFactory = $this->container->httpFactory;
		unset($this->container['httpFactory']);
		$this->container['httpFactory'] = fn($c) => new class($c, $handler) extends HttpFactory {
			public function __construct($container, private MockHandler $handler)
			{
				parent::__construct($container);
			}

			public function makeClient(
				?HandlerStack $stack = null,
				array $clientOptions = [],
				bool $cache = true,
				?int $cacheTTL = null,
				bool $singleton = true
			): Client
			{
				return new Client(['handler' => HandlerStack::create($this->handler)]);
			}
		};

		try
		{
			$site = $this->createSite(['url' => 'https://test-http-error.example/']);
			$html = $this->render(['view' => 'overrides', 'task' => 'browse', 'site_id' => (int) $site->getId()]);
		}
		finally
		{
			unset($this->container['httpFactory']);
			$this->container['httpFactory'] = $originalHttpFactory;
		}

		$this->assertStringContainsString('alert-danger', $html);
		$this->assertStringContainsString(
			sprintf($this->container->language->text('PANOPTICON_SITES_ERR_HTTP_ERROR'), 500),
			$html
		);
		$this->assertStringContainsString(
			$this->container->language->text('PANOPTICON_SITES_LBL_REFRESH_AND_RETRY'),
			$html
		);
	}

	private function render(array $query): string
	{
		$_SERVER['HTTP_HOST']   = 'panopticon.test';
		$_SERVER['PHP_SELF']    = '/index.php';
		$_SERVER['REQUEST_URI'] = '/index.php?' . http_build_query($query);
		unset($_SERVER['HTTPS']);

		Uri::reset();

		ob_start();

		try
		{
			$this->dispatch(Overrides::class, $query['task'], $query, false);
		}
		finally
		{
			$html = ob_get_clean();
		}

		return $html;
	}
}
