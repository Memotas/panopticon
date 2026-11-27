<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Unit\Library\Cache;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Container;
use Akeeba\Panopticon\Library\Cache\CallbackController;
use Akeeba\Panopticon\Tests\AbstractUnitTestCase;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

/**
 * Tests the cache key requirements of CallbackController.
 *
 * A closure has nothing which identifies it from one request to the next, so a cache key generated for it could be
 * shared with an unrelated closure. The caller must therefore supply the key.
 */
class CallbackControllerTest extends AbstractUnitTestCase
{
	public static function closureCallbackProvider(): array
	{
		$closure = fn(): string => 'value';

		return [
			'closure'                        => [$closure, []],
			'first-class callable syntax'    => [strrev(...), ['eulav']],
			'closure in array callable form' => [[$closure, '__invoke'], []],
		];
	}

	#[DataProvider('closureCallbackProvider')]
	public function testClosureWithoutExplicitKeyIsRefused(callable $callback, array $args): void
	{
		$this->expectException(LogicException::class);

		$this->makeController()->get($callback, $args);
	}

	#[DataProvider('closureCallbackProvider')]
	public function testClosureWithExplicitKeyIsCached(callable $callback, array $args): void
	{
		$controller = $this->makeController();

		$this->assertSame('value', $controller->get($callback, $args, 'some-key', 60));
		$this->assertSame('value', $controller->get(fn(): string => 'other', [], 'some-key', 60));
	}

	public function testNonClosureCallbackDoesNotNeedAnExplicitKey(): void
	{
		$this->assertSame('value', $this->makeController()->get('strrev', ['eulav'], null, 60));
	}

	private function makeController(): CallbackController
	{
		return new CallbackController($this->createStub(Container::class), new ArrayAdapter());
	}
}
