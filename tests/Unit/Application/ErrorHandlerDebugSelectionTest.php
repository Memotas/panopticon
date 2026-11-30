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
}
