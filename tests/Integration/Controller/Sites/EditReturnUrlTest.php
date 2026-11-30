<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\Controller\Sites;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Controller\Sites;
use Akeeba\Panopticon\Tests\Integration\Controller\AbstractControllerIntegrationTestCase;
use Awf\Input\Input;

/**
 * When a user may not edit a site, Sites::onBeforeEdit() redirects them away. The target comes from the base64
 * encoded `returnurl` request parameter, which used to be followed even when it pointed to another host.
 */
class EditReturnUrlTest extends AbstractControllerIntegrationTestCase
{
	private mixed $originalApplication = null;

	protected function setUp(): void
	{
		parent::setUp();

		$this->originalApplication = $this->container->application;
	}

	protected function tearDown(): void
	{
		unset($this->container['application']);
		$original                        = $this->originalApplication;
		$this->container['application'] = fn() => $original;

		parent::tearDown();
	}

	private function installRedirectStub(): void
	{
		// Application::redirect() calls exit(), so capture the target instead.
		$original = $this->originalApplication;
		$stub     = new class($original) {
			public function __construct(private object $inner)
			{
			}

			public function redirect(string $url, string $msg = '', string $type = 'info'): void
			{
				throw new \RuntimeException('REDIRECT:' . $url);
			}

			public function __call(string $name, array $arguments): mixed
			{
				return $this->inner->$name(...$arguments);
			}
		};

		unset($this->container['application']);
		$this->container['application'] = $stub;
	}

	private function redirectTargetFor(string $returnUrl): string
	{
		$site = $this->createSite();
		$this->loginAs((int) $this->createUser()->getId());

		$this->installRedirectStub();

		$originalInput = $this->container->input;
		$newInput      = new Input(
			['view' => 'site', 'task' => 'edit', 'id' => (int) $site->getId(), 'returnurl' => base64_encode($returnUrl)]
		);

		unset($this->container['input']);
		$this->container['input'] = fn() => $newInput;

		try
		{
			$controller = new Sites($this->container);
			$method     = new \ReflectionMethod($controller, 'onBeforeEdit');
			$method->setAccessible(true);
			$method->invoke($controller);
		}
		catch (\RuntimeException $e)
		{
			$this->assertStringStartsWith('REDIRECT:', $e->getMessage());

			return substr($e->getMessage(), strlen('REDIRECT:'));
		}
		finally
		{
			unset($this->container['input']);
			$this->container['input'] = fn() => $originalInput;
		}

		$this->fail('Expected a redirect');
	}

	public function testExternalReturnUrlIsNotFollowed(): void
	{
		$target = $this->redirectTargetFor('https://evil.example/phish');

		$this->assertStringNotContainsString('evil.example', $target);
		$this->assertStringContainsStringIgnoringCase('view=sites', $target);
	}

	public function testExternalReturnUrlWithLookalikeHostIsNotFollowed(): void
	{
		$target = $this->redirectTargetFor('//evil.example/phish');

		$this->assertStringNotContainsString('evil.example', $target);
	}

	public function testTripleSlashReturnUrlIsNotFollowed(): void
	{
		// AWF's Uri::isInternal() accepts this, browsers treat it as https://evil.example/phish
		$target = $this->redirectTargetFor('https:///evil.example/phish');

		$this->assertStringNotContainsString('evil.example', $target);
		$this->assertStringContainsStringIgnoringCase('view=sites', $target);
	}

	public function testTabInSchemeReturnUrlIsNotFollowed(): void
	{
		$target = $this->redirectTargetFor("http\t://evil.example/phish");

		$this->assertStringNotContainsString('evil.example', $target);
	}

	public function testInternalReturnUrlIsStillFollowed(): void
	{
		$target = $this->redirectTargetFor('index.php?view=tasks');

		$this->assertSame('index.php?view=tasks', $target);
	}
}
