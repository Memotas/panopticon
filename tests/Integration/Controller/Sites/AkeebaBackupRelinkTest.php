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

/**
 * A failed Akeeba Backup relink must be reported as an error, not as an informational message.
 *
 * @since  2.5.0
 */
class AkeebaBackupRelinkTest extends AbstractControllerIntegrationTestCase
{
	private array $savedGet = [];

	protected function setUp(): void
	{
		parent::setUp();

		$this->savedGet = $_GET;
	}

	protected function tearDown(): void
	{
		$_GET = $this->savedGet;

		parent::tearDown();
	}

	public function testRelinkFailureIsReportedAsError(): void
	{
		$user = $this->createUser(['parameters' => ['acl.panopticon.super' => 1]]);
		$this->loginAs((int) $user->getId());

		// The connection test itself never throws (an unreachable site just leaves nothing to save), so the error
		// branch is reached through a failure of the relink, here a site which does not exist.
		$input = ['format' => 'json', 'ajax' => 1, 'id' => 999999, 'token' => $this->csrfToken()];
		$_GET  = $input;

		/** @var Sites $controller */
		$controller = $this->dispatch(Sites::class, 'akeebaBackupRelink', $input);

		$method = new \ReflectionMethod($controller, 'getAjaxResponseData');
		$method->setAccessible(true);
		$data = $method->invoke($controller);

		$this->assertSame('error', $data['type']);
		$this->assertNotSame('', $data['message']);
	}
}
