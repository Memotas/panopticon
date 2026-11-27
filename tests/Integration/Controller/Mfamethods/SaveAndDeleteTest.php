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
use OTPHP\TOTP as OtpTotp;

/**
 * Mfamethods::save() with an empty title, and the fallback redirect of Mfamethods::delete().
 */
class SaveAndDeleteTest extends AbstractControllerIntegrationTestCase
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

	public function testEmptyTitleFallsBackToTheMethodDisplayName(): void
	{
		$controller = $this->dispatch(
			Mfamethods::class, 'save', [
				'view'    => 'mfamethods',
				'task'    => 'save',
				'user_id' => $this->userId,
				'id'      => 0,
				'method'  => 'totp',
				'title'   => '   ',
				'secret'  => self::TOTP_SECRET,
				'code'    => OtpTotp::createFromSecret(self::TOTP_SECRET)->now(),
			]
		);

		$this->assertStringContainsString('view=users', (string) $this->pendingRedirect($controller));

		$db    = $this->container->db;
		$title = $db->setQuery(
			$db->getQuery(true)
				->select($db->quoteName('title'))
				->from($db->quoteName('#__mfa'))
				->where($db->quoteName('user_id') . ' = ' . (int) $this->userId)
				->where($db->quoteName('method') . ' = ' . $db->quote('totp'))
		)->loadResult();

		$this->assertSame($this->container->language->text('PANOPTICON_MFA_TOTP_LBL_DISPLAYEDAS'), $title);
	}

	public function testDeleteFallbackRedirectPointsToTheUserEditPage(): void
	{
		/** @var Mfa $record */
		$record = $this->container->mvcFactory->makeTempModel('Mfa');
		$record->save(
			[
				'user_id' => $this->userId,
				'title'   => 'Test',
				'method'  => 'totp',
				'default' => 0,
				'options' => json_encode(['totp_secret' => self::TOTP_SECRET]),
			]
		);

		$controller = $this->dispatch(
			Mfamethods::class, 'delete', [
				'view'    => 'mfamethods',
				'task'    => 'delete',
				'user_id' => $this->userId,
				'id'      => (int) $record->id,
			]
		);

		$target = (string) $this->pendingRedirect($controller);

		$this->assertStringContainsString('view=users', $target);
		$this->assertStringContainsString('task=edit', $target);
		$this->assertMatchesRegularExpression('/[?&]id=' . $this->userId . '(&|$)/', $target);
		$this->assertStringNotContainsString('id==', $target);
	}

	public function testSaveErrorRedirectUrlHasNoStrayAmpersand(): void
	{
		// A method plugin which rejects the submitted setup, as the Passkeys plugin does with a bad attestation.
		$dispatcher = $this->container->eventDispatcher;
		$rejecting  = new class($dispatcher, $this->container, $this->container->language) extends TOTP {
			public function onMfaSaveSetup(\Akeeba\Panopticon\Model\Mfa $record, \Awf\Input\Input $input): array
			{
				throw new \RuntimeException('Rejected');
			}
		};

		// The router normalises a stray "?&", so the visible redirect looks the same either way. Record what the
		// controller hands to the router instead.
		$originalRouter = $this->container->router;
		$routed         = [];
		$recorder       = new class($originalRouter, $routed) {
			public function __construct(private object $inner, private array &$routed)
			{
			}

			public function __call(string $name, array $arguments): mixed
			{
				if ($name === 'route')
				{
					$this->routed[] = $arguments[0];
				}

				return $this->inner->$name(...$arguments);
			}
		};

		unset($this->container['router']);
		$this->container['router'] = $recorder;

		try
		{
			$this->dispatch(
				Mfamethods::class, 'save', [
					'view'    => 'mfamethods',
					'task'    => 'save',
					'user_id' => $this->userId,
					'id'      => 0,
					'method'  => 'totp',
					'title'   => 'Test',
				]
			);
		}
		finally
		{
			unset($this->container['router']);
			$this->container['router'] = fn() => $originalRouter;
			$dispatcher->detach($rejecting);
		}

		$routed = array_values(array_filter($routed, fn(string $url) => str_contains($url, 'view=mfamethod')));

		$this->assertCount(1, $routed);
		$this->assertStringStartsWith('index.php?view=mfamethod', $routed[0]);
	}
}
