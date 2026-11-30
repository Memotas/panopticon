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
 * Renders the real debug exception page (templates/system/error) in a child process and checks the JSON tab, the new
 * message, and that nothing secret ends up in the HTML.
 */
class ExceptionPageRenderTest extends AbstractUnitTestCase
{
	private static string $html = '';

	public static function setUpBeforeClass(): void
	{
		$cmd  = escapeshellarg(PHP_BINARY) . ' -d display_errors=0 ' . escapeshellarg(__DIR__ . '/render_exception_page.php');
		$proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
		self::$html = (string) stream_get_contents($pipes[1]);
		fclose($pipes[1]);
		fclose($pipes[2]);
		proc_close($proc);
	}

	public function testJsonTabAndButtonsArePresent(): void
	{
		$this->assertStringContainsString('<h3 class="tab-title">JSON</h3>', self::$html);
		$this->assertStringContainsString('Download JSON', self::$html);
		$this->assertStringContainsString('id="report-json-copy"', self::$html);
	}

	public function testTheEmbeddedJsonIsValidEscapedAndComplete(): void
	{
		$this->assertSame(1, preg_match('#<textarea id="report-json"[^>]*>(.*?)</textarea>#s', self::$html, $m));

		$data = json_decode(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'), true, 512, JSON_THROW_ON_ERROR);

		$this->assertCount(2, $data['exceptions']);
		$this->assertSame('Boom </textarea><b>x</b>', $data['exceptions'][0]['message']);
		$this->assertSame('Inner cause', $data['exceptions'][1]['message']);
		$this->assertArrayHasKey('environment', $data);
	}

	public function testNoSecretIsInThePage(): void
	{
		$this->assertStringNotContainsString('hunter2-post', self::$html);
		$this->assertStringNotContainsString('cookiesecret999', self::$html);
		$this->assertStringContainsString('[redacted]', self::$html);
	}

	public function testNewMessageReplacesThePdfAdvice(): void
	{
		$this->assertStringContainsString('Download JSON', self::$html);
		$this->assertMatchesRegularExpression('/screenshot or a PDF printout of this page will\s+<strong>NOT<\/strong>/', self::$html);
		$this->assertStringNotContainsString('please print the page into a PDF', self::$html);
	}
}
