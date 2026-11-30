<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\Controller\Main;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Controller\Main;
use Akeeba\Panopticon\Tests\Integration\Controller\AbstractControllerIntegrationTestCase;
use Akeeba\Panopticon\Tests\Integration\Controller\RedirectCaptureTrait;

/**
 * Main::switchLanguage() redirects to the base64 encoded `returnurl`, which must never lead to another site.
 */
class SwitchLanguageReturnUrlTest extends AbstractControllerIntegrationTestCase
{
	use RedirectCaptureTrait;

	private function redirectFor(?string $returnUrl): string
	{
		$this->loginAs((int) $this->createUser()->getId());

		$input = ['view' => 'main', 'task' => 'switchLanguage', 'lang' => 'en-GB'];

		if ($returnUrl !== null)
		{
			$input['returnurl'] = base64_encode($returnUrl);
		}

		return (string) $this->pendingRedirect($this->dispatch(Main::class, 'switchLanguage', $input));
	}

	public function testExternalReturnUrlIsNotFollowed(): void
	{
		$this->assertStringNotContainsString('evil.example', $this->redirectFor('https://evil.example/phish'));
	}

	public function testTripleSlashReturnUrlIsNotFollowed(): void
	{
		$this->assertStringNotContainsString('evil.example', $this->redirectFor('https:///evil.example/phish'));
	}

	public function testExternalReturnUrlFallsBackToHome(): void
	{
		$this->assertSame(
			$this->redirectFor(null),
			$this->redirectFor('//evil.example/phish')
		);
	}

	public function testInternalReturnUrlIsFollowed(): void
	{
		$this->assertSame('index.php?view=tasks', $this->redirectFor('index.php?view=tasks'));
	}
}
