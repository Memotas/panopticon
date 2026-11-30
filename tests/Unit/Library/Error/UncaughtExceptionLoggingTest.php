<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Unit\Library\Error;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Tests\AbstractUnitTestCase;

/**
 * Our exception handler replaces Symfony's own, which is what logs uncaught exceptions to PHP's error log. We must
 * still log them.
 */
class UncaughtExceptionLoggingTest extends AbstractUnitTestCase
{
	private function runChild(): array
	{
		$log = tempnam(sys_get_temp_dir(), 'pano');
		$cmd = escapeshellarg(PHP_BINARY)
		       . ' -d log_errors=1 -d display_errors=0 -d error_reporting=32767 -d error_log=' . escapeshellarg($log)
		       . ' ' . escapeshellarg(__DIR__ . '/uncaught_exception.php');
		$proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
		$out  = (string) stream_get_contents($pipes[1]);
		fclose($pipes[1]);
		fclose($pipes[2]);
		proc_close($proc);

		$logged = (string) file_get_contents($log);
		@unlink($log);

		return [$out, $logged];
	}

	public function testUncaughtExceptionIsWrittenToTheErrorLogAndStillRendered(): void
	{
		[$out, $logged] = $this->runChild();

		$this->assertStringContainsString('PHP Fatal error:  Uncaught RuntimeException: Uncaught for the log', $logged);
		$this->assertStringContainsString('thrown in', $logged);
		$this->assertStringContainsString('Uncaught for the log', $out);
	}
}
