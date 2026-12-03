<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

namespace Akeeba\Panopticon\Tests\Unit\Library\Enumerations;

use Akeeba\Panopticon\Library\Enumerations\ExtensionSecurityThreshold;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExtensionSecurityThreshold::class)]
class ExtensionSecurityThresholdTest extends TestCase
{
	public static function isMetByProvider(): array
	{
		$minimums = ['none' => null, 'low' => 1, 'medium' => 2, 'high' => 3, 'critical' => 4];
		$rows     = [];

		foreach ($minimums as $value => $min)
		{
			foreach ([null, 0, 1, 2, 3, 4] as $level)
			{
				$rows[sprintf('%s / %s', $value, $level ?? 'null')] = [
					$value,
					$level,
					$level !== null && $min !== null && $level >= $min,
				];
			}
		}

		return $rows;
	}

	#[DataProvider('isMetByProvider')]
	public function testIsMetBy(string $threshold, ?int $level, bool $expected): void
	{
		$case = ExtensionSecurityThreshold::from($threshold);

		$this->assertSame($expected, $case->isMetBy($level));
	}

	public function testNoneIsNeverMetAndLevelZeroNeverMeetsAnything(): void
	{
		foreach ([null, 0, 1, 2, 3, 4] as $level)
		{
			$this->assertFalse(ExtensionSecurityThreshold::NONE->isMetBy($level));
		}

		foreach (ExtensionSecurityThreshold::cases() as $case)
		{
			$this->assertFalse($case->isMetBy(0));
			$this->assertFalse($case->isMetBy(null));
		}

		$this->assertNull(ExtensionSecurityThreshold::tryFrom('any'));
	}

	public function testMinimumLevels(): void
	{
		$this->assertNull(ExtensionSecurityThreshold::NONE->minimumLevel());
		$this->assertSame(1, ExtensionSecurityThreshold::LOW->minimumLevel());
		$this->assertSame(4, ExtensionSecurityThreshold::CRITICAL->minimumLevel());
	}

	public function testPreferenceOptions(): void
	{
		$options = ExtensionSecurityThreshold::preferenceOptions();

		$this->assertSame(['none', 'low', 'medium', 'high', 'critical'], array_keys($options));
		$this->assertSame('PANOPTICON_EXTSECURITY_OPT_PREF_NONE', $options['none']);
		$this->assertSame('PANOPTICON_EXTSECURITY_OPT_PREF_CRITICAL', $options['critical']);
	}

	public function testFilterOptions(): void
	{
		$options = ExtensionSecurityThreshold::filterOptions();

		$this->assertSame(['', 'low', 'medium', 'high', 'critical'], array_map('strval', array_keys($options)));
		$this->assertSame('PANOPTICON_EXTSECURITY_OPT_FILTER_ALL', $options['']);
		$this->assertArrayNotHasKey('none', $options);
	}
}
