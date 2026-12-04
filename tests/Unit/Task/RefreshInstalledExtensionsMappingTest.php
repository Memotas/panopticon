<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

namespace Akeeba\Panopticon\Tests\Unit\Task;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Task\RefreshInstalledExtensions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(RefreshInstalledExtensions::class)]
class RefreshInstalledExtensionsMappingTest extends TestCase
{
	public static function securityProvider(): array
	{
		return [
			'string 3'         => [['security' => '3'], 3],
			'string 0'         => [['security' => '0'], null],
			'int 0'            => [['security' => 0], null],
			'null'             => [['security' => null], null],
			'missing property' => [[], null],
			'out of range'     => [['security' => 9], null],
		];
	}

	#[DataProvider('securityProvider')]
	public function testSecurityIsMapped(array $extra, ?int $expected): void
	{
		$item = (object) array_merge(
			['extension_id' => 42, 'version' => '1.0.0', 'new_version' => '1.0.1'],
			$extra
		);

		$result = RefreshInstalledExtensions::mapJoomlaExtensionsList([$item]);

		$this->assertArrayHasKey(42, $result);
		$this->assertSame('1.0.0', $result[42]->version->current);
		$this->assertSame('1.0.1', $result[42]->version->new);
		$this->assertTrue(property_exists($result[42]->version, 'security'));
		$this->assertSame($expected, $result[42]->version->security);
	}
}
