<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Unit\Library\Security;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Library\Security\ReturnUrl;
use Akeeba\Panopticon\Tests\AbstractUnitTestCase;
use Awf\Uri\Uri;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Unit tests for {@see ReturnUrl}.
 *
 * @since  2.5.0
 */
class ReturnUrlTest extends AbstractUnitTestCase
{
	private array $serverBackup = [];

	protected function setUp(): void
	{
		parent::setUp();

		$this->serverBackup = $_SERVER;

		$_SERVER['HTTP_HOST']   = 'panopticon.test';
		$_SERVER['PHP_SELF']    = '/index.php';
		$_SERVER['REQUEST_URI'] = '/index.php?view=main';
		unset($_SERVER['HTTPS']);

		Uri::reset();
	}

	protected function tearDown(): void
	{
		$_SERVER = $this->serverBackup;

		Uri::reset();

		parent::tearDown();
	}

	public static function unsafeProvider(): array
	{
		return [
			'empty'                       => [''],
			'triple slash'                => ['https:///evil.example/x'],
			'tab in scheme'               => ["http\t://evil.example/"],
			'slash backslash'             => ['/\\evil.example/x'],
			'double backslash'            => ['\\\\evil.example/x'],
			'slash tab slash'             => ["/\t/evil.example/x"],
			'scheme relative'             => ['//evil.example/x'],
			'other host https'            => ['https://evil.example/x'],
			'other host http'             => ['http://evil.example/x'],
			'tab in javascript'           => ["java\tscript:alert(1)"],
			'javascript'                  => ['javascript:alert(1)'],
			'data'                        => ['data:text/html,<script>alert(1)</script>'],
			'newline'                     => ["/index.php\nLocation: http://evil.example"],
			'NUL'                         => ["/index.php\0"],
			'DEL'                         => ["/index.php\x7F"],
			'space'                       => ['/index.php ?x'],
			'backslash in path'           => ['/foo\\bar'],
			'prefix host'                 => ['http://panopticon.test.evil.tld/'],
			'prefix host with path'       => ['http://panopticon.test.evil.tld/index.php'],
			'userinfo to evil'            => ['http://panopticon.test@evil.example/'],
			'userinfo to ourselves'       => ['http://evil.example@panopticon.test/'],
			'userinfo with password'      => ['http://a:b@panopticon.test/'],
			'empty host'                  => ['http:///index.php'],
			'scheme with no host'         => ['http:evil.example'],
			'different scheme same host'  => ['https://panopticon.test/index.php'],
			'different port same host'    => ['http://panopticon.test:8080/index.php'],
			'ftp'                         => ['ftp://panopticon.test/'],
		];
	}

	#[DataProvider('unsafeProvider')]
	public function testUnsafeUrlsAreRejected(string $url): void
	{
		$this->assertFalse(ReturnUrl::isSafe($url));
	}

	public static function safeProvider(): array
	{
		return [
			'relative'              => ['index.php?view=x'],
			'absolute path'         => ['/index.php?view=x'],
			'query only'            => ['?view=x'],
			'fragment only'         => ['#top'],
			'same host absolute'    => ['http://panopticon.test/index.php?view=x'],
			'same host, mixed case' => ['HTTP://Panopticon.TEST/index.php'],
			'same host, root'       => ['http://panopticon.test'],
			'same host, port 80'    => ['http://panopticon.test:80/index.php'],
		];
	}

	#[DataProvider('safeProvider')]
	public function testSafeUrlsAreAccepted(string $url): void
	{
		$this->assertTrue(ReturnUrl::isSafe($url));
	}

	public function testFromBase64ReturnsSafeUrl(): void
	{
		$this->assertSame(
			'index.php?view=tasks',
			ReturnUrl::fromBase64(base64_encode('index.php?view=tasks'), 'default')
		);
	}

	public static function fromBase64DefaultProvider(): array
	{
		return [
			'null'        => [null],
			'empty'       => [''],
			'unsafe'      => [base64_encode('https:///evil.example/x')],
			'external'    => [base64_encode('https://evil.example/x')],
			'not base64'  => ['!!!'],
			'decodes to ' => [base64_encode('')],
		];
	}

	#[DataProvider('fromBase64DefaultProvider')]
	public function testFromBase64FallsBackToDefault(?string $encoded): void
	{
		$this->assertSame('default', ReturnUrl::fromBase64($encoded, 'default'));
	}

	public function testHttpsRequestAcceptsHttpsSameHostOnly(): void
	{
		$_SERVER['HTTPS'] = 'on';
		Uri::reset();

		$this->assertTrue(ReturnUrl::isSafe('https://panopticon.test/index.php'));
		$this->assertFalse(ReturnUrl::isSafe('http://panopticon.test/index.php'));
	}
}
