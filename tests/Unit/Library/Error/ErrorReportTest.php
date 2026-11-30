<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Unit\Library\Error;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Library\Error\ErrorReport;
use Akeeba\Panopticon\Tests\AbstractUnitTestCase;
use Symfony\Component\ErrorHandler\Exception\FlattenException;

class ErrorReportTest extends AbstractUnitTestCase
{
	private function failingFunction(string $password): void
	{
		throw new \LogicException('Inner failure', 42);
	}

	private function cascade(): array
	{
		try
		{
			try
			{
				$this->failingFunction('hunter2-secret-password');
			}
			catch (\Throwable $inner)
			{
				throw new \RuntimeException('Outer failure, password=hunter2 here', 7, $inner);
			}
		}
		catch (\Throwable $outer)
		{
			return ErrorReport::exceptionCascade(FlattenException::createFromThrowable($outer));
		}
	}

	public function testCascadeContainsEveryExceptionWithItsTrace(): void
	{
		$report = ErrorReport::build($this->cascade(), [], '', []);

		$this->assertCount(2, $report['exceptions']);
		$this->assertSame(\RuntimeException::class, $report['exceptions'][0]['class']);
		$this->assertSame(\LogicException::class, $report['exceptions'][1]['class']);
		$this->assertSame(42, $report['exceptions'][1]['code']);
		$this->assertNotEmpty($report['exceptions'][1]['trace']);
		$this->assertNotEmpty($report['exceptions'][1]['file']);
		$this->assertGreaterThan(0, $report['exceptions'][1]['line']);
		$this->assertContains('failingFunction', array_column($report['exceptions'][1]['trace'], 'function'));
	}

	public function testJsonIsValidAndHasNoStackFrameArguments(): void
	{
		$json = ErrorReport::toJson(ErrorReport::build($this->cascade(), [], 'some output', []));
		$data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

		$this->assertSame(
			['generator', 'created', 'exceptions', 'logs', 'output', 'environment'], array_keys($data)
		);
		$this->assertStringNotContainsString('hunter2-secret-password', $json);
		$this->assertStringNotContainsString('hunter2', $json);
	}

	public function testLogsAreIncluded(): void
	{
		$report = ErrorReport::build(
			[], [['message' => 'Hello token=abc123', 'priorityName' => 'ERROR', 'context' => ['api_token' => 'x']]], '', []
		);

		$this->assertSame('ERROR', $report['logs'][0]['priority']);
		$this->assertStringNotContainsString('abc123', $report['logs'][0]['message']);
		$this->assertSame(ErrorReport::REDACTED, $report['logs'][0]['context']['api_token']);
	}

	public function testRedactionByKeyAndByValue(): void
	{
		$out = ErrorReport::redact([
			'csrf_token'  => 'abc',
			'password'    => 'p',
			'API_KEY'     => 'k',
			'nonce'       => 'n',
			'view'        => 'sites',
			'nested'      => ['client_secret' => 's', 'task' => 'browse'],
			'sid'         => 'a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6',
			'a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6' => '1',
		]);

		$this->assertSame(ErrorReport::REDACTED, $out['csrf_token']);
		$this->assertSame(ErrorReport::REDACTED, $out['password']);
		$this->assertSame(ErrorReport::REDACTED, $out['API_KEY']);
		$this->assertSame(ErrorReport::REDACTED, $out['nonce']);
		$this->assertSame('sites', $out['view']);
		$this->assertSame(ErrorReport::REDACTED, $out['nested']['client_secret']);
		$this->assertSame('browse', $out['nested']['task']);
		$this->assertSame(ErrorReport::REDACTED, $out['sid']);
		$this->assertArrayNotHasKey('a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6', $out);
		$this->assertArrayHasKey('[redacted key]', $out);
	}

	public function testCookiesAreFullyRedacted(): void
	{
		$out = ErrorReport::redact(['PHPSESSID' => 'x', 'lang' => 'en-GB'], true);

		$this->assertSame(['PHPSESSID' => ErrorReport::REDACTED, 'lang' => ErrorReport::REDACTED], $out);
	}

	public function testScrubString(): void
	{
		$s = ErrorReport::scrubString(
			'mysql://root:hunter2@db/x Authorization: Bearer abcDEF123 {"password": "p4ss"} secret=zzz plain text'
		);

		foreach (['hunter2', 'abcDEF123', 'p4ss', 'zzz'] as $leak)
		{
			$this->assertStringNotContainsString($leak, $s);
		}

		$this->assertStringContainsString('plain text', $s);
	}

	public function testRedactUri(): void
	{
		$uri = ErrorReport::redactUri('/index.php?view=sites&token=abc&0123456789abcdef0123456789abcdef=1');

		$this->assertStringContainsString('view=sites', $uri);
		$this->assertStringNotContainsString('abc&', $uri);
		$this->assertStringNotContainsString('0123456789abcdef0123456789abcdef', $uri);
	}

	public function testEnvironmentRedactsRequestData(): void
	{
		$backup = [$_GET, $_POST, $_COOKIE, $_REQUEST, $_SERVER];

		try
		{
			$_GET     = ['view' => 'sites'];
			$_POST    = ['password' => 'hunter2', 'title' => 'Hello'];
			$_COOKIE  = ['PanopticonSess' => 'cookievalue123'];
			$_REQUEST = $_POST;
			$_SERVER['HTTP_AUTHORIZATION']        = 'Bearer topsecrettoken';
			$_SERVER['HTTP_X_PANOPTICON_TOKEN']   = 'apitokenvalue';
			$_SERVER['HTTP_COOKIE']               = 'PanopticonSess=cookievalue123';
			$_SERVER['HTTP_ACCEPT_LANGUAGE']      = 'en-GB';

			$json = ErrorReport::toJson(ErrorReport::build([], [], '', ErrorReport::collectEnvironment()));
			json_decode($json, true, 512, JSON_THROW_ON_ERROR);

			foreach (['hunter2', 'cookievalue123', 'topsecrettoken', 'apitokenvalue'] as $leak)
			{
				$this->assertStringNotContainsString($leak, $json);
			}

			$this->assertStringContainsString('Hello', $json);
			$this->assertStringContainsString('en-GB', $json);
		}
		finally
		{
			[$_GET, $_POST, $_COOKIE, $_REQUEST, $_SERVER] = $backup;
		}
	}
}
