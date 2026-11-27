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
use Akeeba\Panopticon\Tests\Integration\Controller\RedirectCaptureTrait;
use OTPHP\TOTP as OtpTotp;

/**
 * Mfamethods::save() with an empty title.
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
}
