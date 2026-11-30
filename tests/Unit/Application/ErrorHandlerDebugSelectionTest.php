<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Unit\Application;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Application\BootstrapUtilities;
use Akeeba\Panopticon\Tests\AbstractUnitTestCase;

/**
 * The Symfony debug exception page (stack trace, request and session data) must only be used when debugging was asked
 * for. It used to be selected whenever `error_reporting` was anything but `maximum`, i.e. on default installations.
 *
 * @since  2.5.0
 */
class ErrorHandlerDebugSelectionTest extends AbstractUnitTestCase
{
	public static function nonDebugProvider(): array
	{
		return [
			'default'                         => ['default'],
			'none'                            => ['none'],
			'simple'                          => ['simple'],
			'empty'                           => [''],
			'unknown value'                   => ['bogus'],
		];
	}

	/**
	 * @dataProvider nonDebugProvider
	 */
	public function testNoDebugPageWhenDebugIsOffAndReportingIsNotMaximum(string $errorReporting): void
	{
		$this->assertFalse(BootstrapUtilities::shouldUseDebugErrorHandler(true, false, false, $errorReporting));
	}

	public function testMaximumErrorReportingUsesDebugPage(): void
	{
		$this->assertTrue(BootstrapUtilities::shouldUseDebugErrorHandler(true, false, false, 'maximum'));
	}

	public function testDebugOptionUsesDebugPage(): void
	{
		$this->assertTrue(BootstrapUtilities::shouldUseDebugErrorHandler(true, false, true, 'default'));
	}

	public function testAkeebaDebugConstantUsesDebugPage(): void
	{
		$this->assertTrue(BootstrapUtilities::shouldUseDebugErrorHandler(true, true, false, 'default'));
	}

	public function testMissingConfigurationUsesDebugPage(): void
	{
		$this->assertTrue(BootstrapUtilities::shouldUseDebugErrorHandler(false, false, false, 'default'));
	}

	public function testSuperUserUsesDebugPage(): void
	{
		$this->assertTrue(BootstrapUtilities::shouldUseDebugErrorHandler(true, false, false, 'default', true));
	}

	public function testNoSuperUserAndNoDebugUsesNonDebugPage(): void
	{
		$this->assertFalse(BootstrapUtilities::shouldUseDebugErrorHandler(true, false, false, 'default', false));
	}

	public function testMissingConfigurationUsesDebugPageEvenWithoutSuperUser(): void
	{
		$this->assertTrue(BootstrapUtilities::shouldUseDebugErrorHandler(false, false, false, 'default', false));
	}

	public function testSuperUserIsDetectedFromTheUserProvider(): void
	{
		$user = new class {
			public function getId(): int { return 1; }
			public function getPrivilege(string $privilege, bool $default = false): bool
			{
				return $privilege === 'panopticon.super';
			}
		};

		$this->assertTrue(BootstrapUtilities::isSuperUser(fn() => $user, fn() => true));
	}

	public function testNonSuperUserIsNotASuperUser(): void
	{
		$user = new class {
			public function getId(): int { return 2; }
			public function getPrivilege(string $privilege, bool $default = false): bool { return false; }
		};

		$this->assertFalse(BootstrapUtilities::isSuperUser(fn() => $user, fn() => true));
	}

	public function testGuestIsNotASuperUserEvenIfThePrivilegeLookupSaysYes(): void
	{
		$user = new class {
			public function getId(): int { return 0; }
			public function getPrivilege(string $privilege, bool $default = false): bool { return true; }
		};

		$this->assertFalse(BootstrapUtilities::isSuperUser(fn() => $user, fn() => true));
	}

	public function testNoUserIsNotASuperUser(): void
	{
		$this->assertFalse(BootstrapUtilities::isSuperUser(fn() => null, fn() => true));
	}

	public function testExceptionWhileDetectingTheUserIsNotASuperUser(): void
	{
		$this->assertFalse(BootstrapUtilities::isSuperUser(function () { throw new \RuntimeException('No DB'); }, fn() => true));
	}

	public function testErrorWhileDetectingTheUserIsNotASuperUser(): void
	{
		$this->assertFalse(BootstrapUtilities::isSuperUser(function () { return (new \stdClass())->foo(); }, fn() => true));
	}

	private function superUser(): object
	{
		return new class {
			public function getId(): int { return 1; }
			public function getPrivilege(string $privilege, bool $default = false): bool { return true; }
		};
	}

	public function testSuperUserWhoHasNotCompletedMfaIsNotASuperUser(): void
	{
		$user = $this->superUser();

		$this->assertFalse(BootstrapUtilities::isSuperUser(fn() => $user, fn() => false));
	}

	public function testSuperUserWhoCompletedMfaIsASuperUser(): void
	{
		$user = $this->superUser();

		$this->assertTrue(BootstrapUtilities::isSuperUser(fn() => $user, fn() => true));
	}

	public function testFailureCheckingMfaIsNotASuperUser(): void
	{
		$user = $this->superUser();

		$this->assertFalse(
			BootstrapUtilities::isSuperUser(fn() => $user, function () { throw new \RuntimeException('No DB'); })
		);
	}

	public function testMfaIsCompleteWhenTheSessionFlagIsSet(): void
	{
		$this->assertTrue(BootstrapUtilities::isMfaSatisfied(true, fn() => true));
	}

	public function testMfaIsCompleteWhenTheUserHasNoUsableMfaMethods(): void
	{
		$this->assertTrue(BootstrapUtilities::isMfaSatisfied(false, fn() => false));
	}

	public function testMfaIsNotCompleteWhenTheUserHasMfaButNoFlag(): void
	{
		$this->assertFalse(BootstrapUtilities::isMfaSatisfied(false, fn() => true));
	}

	public function testMfaIsNotCompleteWhenTheMfaLookupFails(): void
	{
		$this->assertFalse(
			BootstrapUtilities::isMfaSatisfied(false, function () { throw new \RuntimeException('No DB'); })
		);
	}
}
