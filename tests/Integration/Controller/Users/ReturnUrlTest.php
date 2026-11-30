<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\Controller\Users;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Controller\Users;
use Akeeba\Panopticon\Tests\Integration\Controller\AbstractControllerIntegrationTestCase;
use Akeeba\Panopticon\Tests\Integration\Controller\RedirectCaptureTrait;
use Awf\Input\Input;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Users::onAfterApply() and Users::applySave() redirect to a base64 encoded return URL. It must never lead to
 * another site.
 */
class ReturnUrlTest extends AbstractControllerIntegrationTestCase
{
	use RedirectCaptureTrait;

	/**
	 * Run a protected controller method with the given request input; return the pending redirect.
	 */
	private function pendingRedirectAfter(string $method, array $input): ?string
	{
		$user = $this->createUser(['parameters' => ['acl.panopticon.super' => 1]]);
		$this->loginAs((int) $user->getId());

		$originalInput = $this->container->input;
		$newInput      = new Input($input);

		unset($this->container['input']);
		$this->container['input'] = fn() => $newInput;

		try
		{
			$controller = new Users($this->container);
			$reflection = new \ReflectionMethod($controller, $method);
			$reflection->setAccessible(true);
			$reflection->invoke($controller);

			return $this->pendingRedirect($controller);
		}
		finally
		{
			unset($this->container['input']);
			$this->container['input'] = fn() => $originalInput;
		}
	}

	public static function externalProvider(): array
	{
		return [
			'external'     => ['https://evil.example/phish'],
			'triple slash' => ['https:///evil.example/phish'],
			'scheme-less'  => ['//evil.example/phish'],
		];
	}

	#[DataProvider('externalProvider')]
	public function testOnAfterApplyDoesNotFollowExternalReturnUrl(string $url): void
	{
		$target = $this->pendingRedirectAfter(
			'onAfterApply',
			['view' => 'user', 'task' => 'apply', 'collapseForMFA' => 1, 'returnUrl' => base64_encode($url)]
		);

		$this->assertStringNotContainsString('evil.example', (string) $target);
	}

	public function testOnAfterApplyFollowsInternalReturnUrl(): void
	{
		$target = $this->pendingRedirectAfter(
			'onAfterApply',
			['view' => 'user', 'task' => 'apply', 'collapseForMFA' => 1, 'returnUrl' => base64_encode('index.php?view=main')]
		);

		$this->assertSame('index.php?view=main', $target);
	}

	public function testOnAfterApplyWithoutReturnUrlDoesNotRedirect(): void
	{
		$target = $this->pendingRedirectAfter(
			'onAfterApply',
			['view' => 'user', 'task' => 'apply', 'collapseForMFA' => 1]
		);

		$this->assertEmpty($target);
	}

	#[DataProvider('externalProvider')]
	public function testApplySaveErrorDoesNotFollowExternalReturnUrl(string $url): void
	{
		// A new user without a password fails validation, which redirects to the return URL.
		$target = $this->pendingRedirectAfter(
			'applySave',
			['view' => 'user', 'task' => 'save', 'id' => 0, 'username' => 'x', 'returnurl' => base64_encode($url)]
		);

		$this->assertNotEmpty($target);
		$this->assertStringNotContainsString('evil.example', (string) $target);
	}

	public function testApplySaveErrorFollowsInternalReturnUrl(): void
	{
		$target = $this->pendingRedirectAfter(
			'applySave',
			['view' => 'user', 'task' => 'save', 'id' => 0, 'username' => 'x', 'returnurl' => base64_encode('index.php?view=main')]
		);

		$this->assertSame('index.php?view=main', $target);
	}
}
