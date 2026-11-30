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
use Akeeba\Panopticon\Model\Mfa;
use Akeeba\Panopticon\Tests\Integration\Controller\AbstractControllerIntegrationTestCase;
use Akeeba\Panopticon\Tests\Integration\Controller\RedirectCaptureTrait;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Mfamethods::disable(), ::save() and ::delete() redirect to the base64 encoded `returnurl`. It must never lead to
 * another site.
 */
class ReturnUrlTest extends AbstractControllerIntegrationTestCase
{
	use RedirectCaptureTrait;

	private const TOTP_SECRET = 'JBSWY3DPEHPK3PXP';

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

		// The TOTP plugin handles onMfaSaveSetup. The Application registers it, but not in the test environment.
		$dispatcher       = $this->container->eventDispatcher;
		$this->totpPlugin = new TOTP($dispatcher, $this->container, $this->container->language);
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

	private function createMfaRecord(): Mfa
	{
		/** @var Mfa $record */
		$record = $this->container->mvcFactory->makeTempModel('Mfa');
		$record->save(
			[
				'user_id'  => $this->userId,
				'title'    => 'Test',
				'method'   => 'totp',
				'default'  => 0,
				'options'  => json_encode(['totp_secret' => self::TOTP_SECRET]),
			]
		);

		return $record;
	}

	private function redirectFor(string $task, string $returnUrl, array $extra = []): string
	{
		$controller = $this->dispatch(
			Mfamethods::class, $task, array_merge(
				[
					'view'      => 'mfamethods',
					'task'      => $task,
					'user_id'   => $this->userId,
					'returnurl' => base64_encode($returnUrl),
				], $extra
			)
		);

		return (string) $this->pendingRedirect($controller);
	}

	private function redirectForTask(string $task, string $returnUrl): string
	{
		return match ($task)
		{
			'disable' => $this->redirectFor('disable', $returnUrl),
			'delete'  => $this->redirectFor('delete', $returnUrl, ['id' => (int) $this->createMfaRecord()->id]),
			'save'    => $this->redirectFor(
				'save', $returnUrl, [
					'id'     => 0,
					'method' => 'totp',
					'title'  => 'Mine',
					'secret' => self::TOTP_SECRET,
					// Saving a TOTP method verifies the code, so it has to be a valid one for the secret.
					'code'   => \OTPHP\TOTP::createFromSecret(self::TOTP_SECRET)->now(),
				]
			),
		};
	}

	public static function externalProvider(): array
	{
		$cases = [];

		foreach (['disable', 'delete', 'save'] as $task)
		{
			$cases[$task . ': external']     = [$task, 'https://evil.example/phish'];
			$cases[$task . ': triple slash'] = [$task, 'https:///evil.example/phish'];
			$cases[$task . ': scheme-less']  = [$task, '//evil.example/phish'];
		}

		return $cases;
	}

	#[DataProvider('externalProvider')]
	public function testExternalReturnUrlIsNotFollowed(string $task, string $url): void
	{
		$target = $this->redirectForTask($task, $url);

		$this->assertNotSame('', $target);
		$this->assertStringNotContainsString('evil.example', $target);
		$this->assertStringContainsString('view=users', $target);
	}

	public static function taskProvider(): array
	{
		return [['disable'], ['delete'], ['save']];
	}

	#[DataProvider('taskProvider')]
	public function testInternalReturnUrlIsFollowed(string $task): void
	{
		$this->assertSame('index.php?view=main', $this->redirectForTask($task, 'index.php?view=main'));
	}
}
