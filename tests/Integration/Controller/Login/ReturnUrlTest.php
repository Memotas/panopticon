<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\Controller\Login;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Controller\Login;
use Akeeba\Panopticon\Tests\Integration\Controller\AbstractControllerIntegrationTestCase;
use Awf\Input\Input;

/**
 * The post-login redirection target comes from the base64 encoded `return` request parameter. It must never lead
 * to another site.
 */
class ReturnUrlTest extends AbstractControllerIntegrationTestCase
{
	private function returnUrlFor(string $returnUrl): ?string
	{
		$originalInput = $this->container->input;
		$newInput      = new Input(['view' => 'login', 'return' => base64_encode($returnUrl)]);

		unset($this->container['input']);
		$this->container['input'] = fn() => $newInput;

		try
		{
			$controller = new Login($this->container);
			$method     = new \ReflectionMethod($controller, 'getReturnUrl');
			$method->setAccessible(true);

			return $method->invoke($controller);
		}
		finally
		{
			unset($this->container['input']);
			$this->container['input'] = fn() => $originalInput;
		}
	}

	public function testExternalReturnUrlIsIgnored(): void
	{
		$this->assertNull($this->returnUrlFor('https://evil.example/phish'));
	}

	public function testTripleSlashReturnUrlIsIgnored(): void
	{
		// AWF's Uri::isInternal() accepts this, browsers treat it as https://evil.example/phish
		$this->assertNull($this->returnUrlFor('https:///evil.example/phish'));
	}

	public function testInternalReturnUrlIsKept(): void
	{
		$this->assertSame('index.php?view=tasks', $this->returnUrlFor('index.php?view=tasks'));
	}
}
