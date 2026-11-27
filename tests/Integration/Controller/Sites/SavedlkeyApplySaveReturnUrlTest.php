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
use Akeeba\Panopticon\Tests\Integration\Controller\RedirectCaptureTrait;
use Awf\Input\Input;

/**
 * Sites::savedlkey() and Sites::applySave() redirect to the base64 encoded `returnurl`. It must never lead to another
 * site.
 */
class SavedlkeyApplySaveReturnUrlTest extends AbstractControllerIntegrationTestCase
{
	use RedirectCaptureTrait;

	private function superUser(): void
	{
		$user = $this->createUser(['parameters' => ['acl.panopticon.super' => 1]]);
		$this->loginAs((int) $user->getId());
	}

	private function savedlkeyRedirect(string $returnUrl): string
	{
		$this->superUser();

		$site = $this->createSite(['config' => json_encode(['extensions' => ['list' => ['5' => ['description' => 'x', 'downloadkey' => ['supported' => false]]]]])]);

		$controller = $this->dispatch(
			Sites::class, 'savedlkey', [
				'view'      => 'sites',
				'task'      => 'savedlkey',
				'id'        => (int) $site->getId(),
				'extension' => 5,
				'dlkey'     => 'abc',
				'returnurl' => base64_encode($returnUrl),
			]
		);

		return (string) $this->pendingRedirect($controller);
	}

	private function applySaveRedirect(string $returnUrl): string
	{
		$this->superUser();

		$originalInput = $this->container->input;
		$newInput      = new Input(
			['view' => 'site', 'task' => 'save', 'returnurl' => base64_encode($returnUrl)]
		);

		unset($this->container['input']);
		$this->container['input'] = fn() => $newInput;

		try
		{
			// No API token: applySave() fails, and redirects to the return URL.
			$controller = new Sites($this->container);
			$method     = new \ReflectionMethod($controller, 'applySave');
			$method->setAccessible(true);
			$this->assertFalse($method->invoke($controller));

			return (string) $this->pendingRedirect($controller);
		}
		finally
		{
			unset($this->container['input']);
			$this->container['input'] = fn() => $originalInput;
		}
	}

	public function testSavedlkeyExternalReturnUrlIsNotFollowed(): void
	{
		$this->assertStringNotContainsString('evil.example', $this->savedlkeyRedirect('https://evil.example/phish'));
	}

	public function testSavedlkeyTripleSlashReturnUrlIsNotFollowed(): void
	{
		$this->assertStringNotContainsString('evil.example', $this->savedlkeyRedirect('https:///evil.example/phish'));
	}

	public function testSavedlkeyInternalReturnUrlIsFollowed(): void
	{
		$this->assertSame('index.php?view=tasks', $this->savedlkeyRedirect('index.php?view=tasks'));
	}

	public function testApplySaveExternalReturnUrlIsNotFollowed(): void
	{
		$target = $this->applySaveRedirect('https://evil.example/phish');

		$this->assertStringNotContainsString('evil.example', $target);
		$this->assertNotSame('', $target);
	}

	public function testApplySaveTripleSlashReturnUrlIsNotFollowed(): void
	{
		$this->assertStringNotContainsString('evil.example', $this->applySaveRedirect('https:///evil.example/phish'));
	}

	public function testApplySaveInternalReturnUrlIsFollowed(): void
	{
		$this->assertSame('index.php?view=tasks', $this->applySaveRedirect('index.php?view=tasks'));
	}
}
