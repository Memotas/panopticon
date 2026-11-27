<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\Controller;

defined('AKEEBA') || die;

use Awf\Mvc\Controller;

/**
 * Helpers for tests which check where a controller wants to redirect to.
 *
 * Controller::setRedirect() only stores the target, so it can be read back with reflection. Application::redirect()
 * calls exit(), so code which calls Controller::redirect() needs the application stub installed first.
 */
trait RedirectCaptureTrait
{
	/**
	 * The target the controller has asked to redirect to, or null if none.
	 */
	protected function pendingRedirect(Controller $controller): ?string
	{
		$property = new \ReflectionProperty(Controller::class, 'redirect');
		$property->setAccessible(true);

		return $property->getValue($controller);
	}

	/**
	 * Replace the container's application with a stub whose redirect() throws RuntimeException('REDIRECT:<url>').
	 *
	 * @return  callable  Call it to restore the original application.
	 */
	protected function installRedirectStub(): callable
	{
		$original = $this->container->application;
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

		return function () use ($original): void {
			unset($this->container['application']);
			$this->container['application'] = fn() => $original;
		};
	}

	/**
	 * Run a callable which ends in Controller::redirect() and return the URL it redirected to.
	 */
	protected function redirectTargetOf(callable $callback): string
	{
		$restore = $this->installRedirectStub();

		try
		{
			$callback();
		}
		catch (\RuntimeException $e)
		{
			$this->assertStringStartsWith('REDIRECT:', $e->getMessage());

			return substr($e->getMessage(), strlen('REDIRECT:'));
		}
		finally
		{
			$restore();
		}

		$this->fail('Expected a redirect');
	}
}
