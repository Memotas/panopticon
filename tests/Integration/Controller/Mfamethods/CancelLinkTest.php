<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\Controller\Mfamethods;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Controller\Mfamethods;
use Akeeba\Panopticon\Library\MultiFactorAuth\Plugin\TOTP;
use Akeeba\Panopticon\Tests\Integration\Controller\AbstractControllerIntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The Cancel / Back link of the MFA method form is built from the request's `returnurl`. A `javascript:` URL survives
 * HTML escaping, so it must never reach the href.
 */
class CancelLinkTest extends AbstractControllerIntegrationTestCase
{
	private int $userId = 0;

	private ?TOTP $totpPlugin = null;

	private mixed $mfaCheckedBackup = null;

	protected function setUp(): void
	{
		parent::setUp();

		$user         = $this->createUser();
		$this->userId = (int) $user->getId();
		$this->loginAs($this->userId);

		$segment                = $this->container->segment;
		$this->mfaCheckedBackup = $segment->get('panopticon.mfa_checked', false);
		$segment->set('panopticon.mfa_checked', 1);

		// The Application registers the TOTP plugin, but not in the test environment.
		$this->totpPlugin = new TOTP($this->container->eventDispatcher, $this->container, $this->container->language);
	}

	protected function tearDown(): void
	{
		if ($this->totpPlugin !== null)
		{
			$this->container->eventDispatcher->detach($this->totpPlugin);
		}

		$this->container->segment->set('panopticon.mfa_checked', $this->mfaCheckedBackup);

		parent::tearDown();
	}

	public static function unsafeProvider(): array
	{
		return [
			'javascript'   => ['javascript:alert(1)'],
			'JavaScript'   => ['JaVaScRiPt:alert(document.cookie)'],
			'external'     => ['https://evil.example/phish'],
			'triple slash' => ['https:///evil.example/phish'],
			'scheme-less'  => ['//evil.example/phish'],
			'data'         => ['data:text/html,<script>alert(1)</script>'],
		];
	}

	/**
	 * Render the "add MFA method" form through the controller and return the HTML.
	 */
	private function renderAddForm(string $returnUrl): string
	{
		ob_start();

		try
		{
			$this->dispatch(
				Mfamethods::class, 'add', [
					'view'      => 'mfamethod',
					'task'      => 'add',
					'method'    => 'totp',
					'user_id'   => $this->userId,
					'returnurl' => base64_encode($returnUrl),
				]
			);
		}
		finally
		{
			$html = (string) ob_get_clean();
		}

		return $html;
	}

	private function userEditUrl(): string
	{
		return $this->container->router->route('index.php?view=users&task=edit&id=' . $this->userId);
	}

	#[DataProvider('unsafeProvider')]
	public function testUnsafeReturnUrlNeverReachesTheCancelHref(string $url): void
	{
		$html = $this->renderAddForm($url);

		$this->assertNotSame('', $html, 'The form did not render');
		$this->assertStringNotContainsString('evil.example', $html);
		$this->assertStringNotContainsStringIgnoringCase('javascript:', $html);
		$this->assertStringNotContainsStringIgnoringCase('data:text', $html);
		$this->assertStringNotContainsString('name="returnurl"', $html);
		$this->assertStringContainsString('href="' . htmlspecialchars($this->userEditUrl()) . '"', $html);
	}

	public function testInternalReturnUrlIsStillUsedForTheCancelHref(): void
	{
		$html = $this->renderAddForm('index.php?view=main');

		$this->assertStringContainsString('href="index.php?view=main"', $html);
	}

	/**
	 * The backup codes layout builds its Back button in the view, from the same method.
	 */
	#[DataProvider('unsafeProvider')]
	public function testViewCancelUrlFallsBackToTheUserEditPage(string $url): void
	{
		/** @var \Akeeba\Panopticon\View\Mfamethods\Html $view */
		$view            = new \Akeeba\Panopticon\View\Mfamethods\Html($this->container);
		$view->user      = $this->container->userManager->getUser($this->userId);
		$view->returnURL = base64_encode($url);

		$this->assertSame($this->userEditUrl(), $view->getCancelURL());

		$view->returnURL = base64_encode('index.php?view=main');

		$this->assertSame('index.php?view=main', $view->getCancelURL());
	}
}
