<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

namespace Akeeba\Panopticon\Tests\Unit\Library\Enumerations;

use Akeeba\Panopticon\Library\Enumerations\ExtensionSecurityLevel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExtensionSecurityLevel::class)]
class ExtensionSecurityLevelTest extends TestCase
{
	public static function fromMixedProvider(): array
	{
		return [
			'null'          => [null, null],
			'empty string'  => ['', null],
			'string 0'      => ['0', null],
			'int 0'         => [0, null],
			'float 0.0'     => [0.0, null],
			' 0 padded'     => [' 0 ', null],
			'string 3'      => ['3', ExtensionSecurityLevel::HIGH],
			'int 4'         => [4, ExtensionSecurityLevel::CRITICAL],
			'string 5'      => ['5', null],
			'int -1'        => [-1, null],
			'non-numeric'   => ['abc', null],
			'float 3.0'     => [3.0, ExtensionSecurityLevel::HIGH],
			'float 3.5'     => [3.5, null],
			'bool true'     => [true, null],
			'array'         => [[], null],
		];
	}

	#[DataProvider('fromMixedProvider')]
	public function testFromMixed(mixed $value, ?ExtensionSecurityLevel $expected): void
	{
		$this->assertSame($expected, ExtensionSecurityLevel::fromMixed($value));
	}

	public function testBadgeClass(): void
	{
		$this->assertSame('text-bg-warning', ExtensionSecurityLevel::LOW->badgeClass());
		$this->assertSame('text-bg-warning', ExtensionSecurityLevel::MEDIUM->badgeClass());
		$this->assertSame('text-bg-danger', ExtensionSecurityLevel::HIGH->badgeClass());
		$this->assertSame('text-bg-danger', ExtensionSecurityLevel::CRITICAL->badgeClass());
	}

	public function testRaisesAlert(): void
	{
		$this->assertTrue(ExtensionSecurityLevel::LOW->raisesAlert());
		$this->assertTrue(ExtensionSecurityLevel::MEDIUM->raisesAlert());
		$this->assertTrue(ExtensionSecurityLevel::HIGH->raisesAlert());
		$this->assertTrue(ExtensionSecurityLevel::CRITICAL->raisesAlert());
	}

	public function testLanguageKeys(): void
	{
		foreach (ExtensionSecurityLevel::cases() as $case)
		{
			$this->assertSame('PANOPTICON_EXTSECURITY_LBL_LEVEL_' . $case->name, $case->languageKey());
		}
	}

	public function testFromExtension(): void
	{
		$this->assertNull(ExtensionSecurityLevel::fromExtension((object) []));
		$this->assertNull(ExtensionSecurityLevel::fromExtension((object) ['version' => (object) ['current' => '1.0']]));
		$this->assertNull(ExtensionSecurityLevel::fromExtension((object) ['version' => (object) ['security' => null]]));
		// Joomla stores 0 for updates which are not marked as security releases
		$this->assertNull(ExtensionSecurityLevel::fromExtension((object) ['version' => (object) ['security' => 0]]));
		$this->assertNull(ExtensionSecurityLevel::fromExtension((object) ['version' => (object) ['security' => '0']]));
		$this->assertSame(
			ExtensionSecurityLevel::CRITICAL,
			ExtensionSecurityLevel::fromExtension((object) ['version' => (object) ['security' => 4]])
		);
	}
}
