<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\Library\MultiFactorAuth;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Library\MultiFactorAuth\Plugin\TOTP;
use Akeeba\Panopticon\Model\Mfa;
use Akeeba\Panopticon\Tests\AbstractIntegrationTestCase;
use Awf\Input\Input;
use ParagonIE\ConstantTime\Base32;
use RuntimeException;

/**
 * Saving a TOTP method must prove the user can generate codes from the secret, otherwise a typo locks them out.
 */
class TotpSetupTest extends AbstractIntegrationTestCase
{
	private mixed $originalSecret = null;

	protected function setUp(): void
	{
		parent::setUp();

		$this->originalSecret = $this->container->segment->get('totp.secret', null);
	}

	protected function tearDown(): void
	{
		$this->container->segment->set('totp.secret', $this->originalSecret);

		parent::tearDown();
	}

	public function testWrongCodeIsRejectedAndSecretIsKept(): void
	{
		$secret = Base32::encodeUpper(random_bytes(30));
		$this->container->segment->set('totp.secret', $secret);

		$valid = \OTPHP\TOTP::createFromSecret($secret)->now();
		$wrong = $valid === '000000' ? '111111' : '000000';

		$this->expectException(RuntimeException::class);

		try
		{
			$this->makePlugin()->onMfaSaveSetup($this->makeRecord(), new Input(['secret' => $secret, 'code' => $wrong]));
		}
		finally
		{
			$this->assertSame($secret, $this->container->segment->get('totp.secret', null));
		}
	}

	public function testCorrectCodeIsAccepted(): void
	{
		$secret = Base32::encodeUpper(random_bytes(30));
		$this->container->segment->set('totp.secret', $secret);

		$code   = \OTPHP\TOTP::createFromSecret($secret)->now();
		$result = $this->makePlugin()->onMfaSaveSetup($this->makeRecord(), new Input(['secret' => $secret, 'code' => $code]));

		$this->assertSame(['totp_secret' => $secret], $result);
		$this->assertNull($this->container->segment->get('totp.secret', null));
	}

	private function makePlugin(): TOTP
	{
		$dispatcher = $this->container->eventDispatcher;

		return new TOTP($dispatcher, $this->container);
	}

	private function makeRecord(): Mfa
	{
		$record         = new Mfa($this->container);
		$record->method = 'totp';

		return $record;
	}
}
