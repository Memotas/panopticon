<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Unit\Library\Aes;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Library\Aes\Ctr;
use Akeeba\Panopticon\Tests\AbstractUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for the AES-CTR implementation used to talk to the remote site's restore.php during a Joomla update.
 *
 * The remote site decrypts with its own copy of the algorithm, so the ciphertexts must stay exactly what they were:
 * known-answer tests pin ciphertexts made before the PHP 8.5 deprecation fixes. A round trip alone cannot show this,
 * as a change to the key derivation affects encryption and decryption alike.
 */
class CtrTest extends AbstractUnitTestCase
{
	public static function provideKnownCiphertexts(): array
	{
		$plaintext = str_repeat('Known answer plaintext, block after block. ', 3);

		return [
			'short password, 128-bit' => [
				'USsJa0ZGRkZp3/DxMHvSsVGFoqyJM5lqRge/ouFwlvNC6xBZC3IYaAw64n5a55oTKP+W8+uRpm2jNH8w8OemCzx763wsDoZlxZpZYdeK7HTrzvwYtq213PVYJuAOzMfv2U9gcVRWVRk6VRXOrM4f0CR3rCRCpY+yUUi17alX9c3iMy/nTWrjp/s=',
				'short', 128, $plaintext,
			],
			'short password, 192-bit' => [
				'USsJa0dHR0dXAZAVsnsscMRaXZ6H55etfA3mygxNXSIUeueXAVP/XgGlKgSaHJqNENsHtYo3ipqbMiLFEK0Ls6N2PlJv3WLCa7/ROgK1fG+BQyg8ml+L+58ri3PhvwQ+lxWLu/wNwNpuDSEFPTTvLXRSceTm6SO0PRhGclEybV3NVGdZSn0020Q=',
				'short', 192, $plaintext,
			],
			'short password, 256-bit' => [
				'USsJa0dHR0fiPeGAzv2qikmM2GSR4wq/s7kdc+pIhIgBdpmmx2E8J4jXLkGBmK3fV33tytetPHZ4olmfeIS4LZHxHTwx8qTt5oG3YrygJgWZlsm4e+QmE+zqL9m9UAFtpbGVFWqWko5nHgKFZUc5b8T+oHGxhbF93D3bE8d8fphwwqKpXIbCobg=',
				'short', 256, $plaintext,
			],
			'long password, 256-bit'  => [
				'USsJa0hISEhBp/H7wwK/9tVXjSIDGMvBKxabs6jq',
				str_repeat('0123456789', 4), 256, 'Long password fixture.',
			],
		];
	}

	#[DataProvider('provideKnownCiphertexts')]
	public function testDecryptsKnownCiphertexts(string $ciphertext, string $password, int $nBits, string $expected): void
	{
		$this->assertSame($expected, Ctr::AESDecryptCtr($ciphertext, $password, $nBits));
	}

	public static function provideRoundTrips(): array
	{
		return [
			'empty, 128-bit'           => ['', 'short', 128],
			'short password, 128-bit'  => [str_repeat('Hello, World! ', 5), 'short', 128],
			'short password, 192-bit'  => [str_repeat('Hello, World! ', 5), 'short', 192],
			'short password, 256-bit'  => [str_repeat('Hello, World! ', 5), 'short', 256],
			'binary, long password'    => ["\x00\x01\x02\xff\xfe", str_repeat('x', 40), 128],
		];
	}

	/**
	 * Passwords shorter than the key, and the counter block arithmetic, raised deprecation notices on PHP 8.1+.
	 */
	#[DataProvider('provideRoundTrips')]
	public function testRoundTripRaisesNoDeprecationNotices(string $plaintext, string $password, int $nBits): void
	{
		$decrypted = null;
		$errors    = $this->collectNotices(
			function () use ($plaintext, $password, $nBits, &$decrypted) {
				$decrypted = Ctr::AESDecryptCtr(Ctr::AESEncryptCtr($plaintext, $password, $nBits), $password, $nBits);
			}
		);

		$this->assertSame($plaintext, $decrypted);
		$this->assertSame([], $errors);
	}

	/**
	 * A ciphertext shorter than its 8 byte nonce must not read past its end.
	 */
	public function testTruncatedCiphertextRaisesNoDeprecationNotices(): void
	{
		$decrypted = null;
		$errors    = $this->collectNotices(
			function () use (&$decrypted) {
				$decrypted = Ctr::AESDecryptCtr(base64_encode('abc'), 'password', 128);
			}
		);

		$this->assertSame('', $decrypted);
		$this->assertSame([], $errors);
	}

	/**
	 * Runs the callable and returns every deprecation notice, warning or notice it raised, without interrupting it.
	 *
	 * @return  string[]
	 */
	private function collectNotices(callable $callable): array
	{
		$errors = [];

		set_error_handler(
			function (int $errno, string $errstr, string $errfile = '', int $errline = 0) use (&$errors): bool {
				$errors[] = sprintf('%s in %s:%d', $errstr, $errfile, $errline);

				return true;
			},
			E_DEPRECATED | E_USER_DEPRECATED | E_WARNING | E_NOTICE
		);

		try
		{
			$callable();
		}
		finally
		{
			restore_error_handler();
		}

		return $errors;
	}
}
