<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Unit\Library\Version;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Library\Version\ExtensionAutoUpdateResolver;
use Akeeba\Panopticon\Tests\AbstractUnitTestCase;

/**
 * Unit tests for the pure ExtensionAutoUpdateResolver decision helper.
 *
 * @since 1.1.0
 */
class ExtensionAutoUpdateResolverTest extends AbstractUnitTestCase
{
	// -------------------------------------------------------------------------
	// Guard: not an upgrade => always false
	// -------------------------------------------------------------------------

	public function testReturnsFalseWhenNewVersionIsOlder(): void
	{
		$this->assertFalse(
			ExtensionAutoUpdateResolver::willAutoUpdate('major', '2.0.0', '1.9.0')
		);
	}

	public function testReturnsFalseWhenNewVersionIsOlderWithNonePreference(): void
	{
		$this->assertFalse(
			ExtensionAutoUpdateResolver::willAutoUpdate('none', '2.0.0', '1.9.0')
		);
	}

	public function testReturnsFalseWhenVersionsAreEqual(): void
	{
		$this->assertFalse(
			ExtensionAutoUpdateResolver::willAutoUpdate('major', '1.2.3', '1.2.3')
		);
	}

	// -------------------------------------------------------------------------
	// Guard: empty version strings => always false
	// -------------------------------------------------------------------------

	public function testReturnsFalseWhenOldVersionIsEmpty(): void
	{
		$this->assertFalse(
			ExtensionAutoUpdateResolver::willAutoUpdate('major', '', '2.0.0')
		);
	}

	public function testReturnsFalseWhenNewVersionIsEmpty(): void
	{
		$this->assertFalse(
			ExtensionAutoUpdateResolver::willAutoUpdate('major', '1.0.0', '')
		);
	}

	public function testReturnsFalseWhenBothVersionsAreEmpty(): void
	{
		$this->assertFalse(
			ExtensionAutoUpdateResolver::willAutoUpdate('major', '', '')
		);
	}

	// -------------------------------------------------------------------------
	// Preference: major
	// -------------------------------------------------------------------------

	public function testReturnsTrueForMajorUpgradeWithMajorPreference(): void
	{
		$this->assertTrue(
			ExtensionAutoUpdateResolver::willAutoUpdate('major', '1.0.0', '2.0.0')
		);
	}

	public function testReturnsTrueForMinorUpgradeWithMajorPreference(): void
	{
		$this->assertTrue(
			ExtensionAutoUpdateResolver::willAutoUpdate('major', '1.2.0', '1.9.0')
		);
	}

	public function testReturnsTrueForPatchUpgradeWithMajorPreference(): void
	{
		$this->assertTrue(
			ExtensionAutoUpdateResolver::willAutoUpdate('major', '1.2.3', '1.2.9')
		);
	}

	// -------------------------------------------------------------------------
	// Preference: minor
	// -------------------------------------------------------------------------

	public function testReturnsTrueForMinorWhenSameMajor(): void
	{
		$this->assertTrue(
			ExtensionAutoUpdateResolver::willAutoUpdate('minor', '1.2.0', '1.9.0')
		);
	}

	public function testReturnsFalseForMinorWhenDifferentMajor(): void
	{
		$this->assertFalse(
			ExtensionAutoUpdateResolver::willAutoUpdate('minor', '1.9.0', '2.0.0')
		);
	}

	// -------------------------------------------------------------------------
	// Preference: patch
	// -------------------------------------------------------------------------

	public function testReturnsTrueForPatchWhenSameFamily(): void
	{
		$this->assertTrue(
			ExtensionAutoUpdateResolver::willAutoUpdate('patch', '1.2.3', '1.2.9')
		);
	}

	public function testReturnsFalseForPatchWhenDifferentMinor(): void
	{
		$this->assertFalse(
			ExtensionAutoUpdateResolver::willAutoUpdate('patch', '1.2.0', '1.3.0')
		);
	}

	public function testReturnsFalseForPatchWhenDifferentMajor(): void
	{
		$this->assertFalse(
			ExtensionAutoUpdateResolver::willAutoUpdate('patch', '1.9.0', '2.0.0')
		);
	}

	// -------------------------------------------------------------------------
	// Unknown / none / empty preference => always false (even for a real upgrade)
	// -------------------------------------------------------------------------

	public function testReturnsFalseForNonePreference(): void
	{
		$this->assertFalse(
			ExtensionAutoUpdateResolver::willAutoUpdate('none', '1.0.0', '2.0.0')
		);
	}

	public function testReturnsFalseForEmptyPreference(): void
	{
		$this->assertFalse(
			ExtensionAutoUpdateResolver::willAutoUpdate('', '1.0.0', '2.0.0')
		);
	}

	public function testReturnsFalseForUnknownPreference(): void
	{
		$this->assertFalse(
			ExtensionAutoUpdateResolver::willAutoUpdate('always', '1.0.0', '2.0.0')
		);
	}

	// -------------------------------------------------------------------------
	// decide() with the security override
	// -------------------------------------------------------------------------

	public static function decideProvider(): array
	{
		$rows = [];

		// Version preference x security preference x level, for a minor jump (1.2.0 -> 1.3.0) and a major jump
		// (1.2.0 -> 2.0.0). Expected values are written out by hand.
		$minor = ['1.2.0', '1.3.0'];
		$major = ['1.2.0', '2.0.0'];

		$expected = [
			// pref, jump, secPref, level => result
			['none', 'minor', 'none', null, 'none'],
			['none', 'minor', 'none', 0, 'none'],
			['none', 'minor', 'none', 3, 'none'],
			['none', 'minor', 'low', null, 'none'],
			['none', 'minor', 'low', 0, 'none'],
			['none', 'minor', 'low', 3, 'update'],
			['none', 'minor', 'high', null, 'none'],
			['none', 'minor', 'high', 0, 'none'],
			['none', 'minor', 'high', 3, 'update'],
			['none', 'major', 'high', 3, 'update'],
			['none', 'major', 'high', 0, 'none'],
			['email', 'minor', 'none', null, 'email'],
			['email', 'minor', 'none', 3, 'email'],
			['email', 'minor', 'low', null, 'email'],
			['email', 'minor', 'low', 0, 'email'],
			['email', 'minor', 'high', 0, 'email'],
			['email', 'minor', 'high', 3, 'update'],
			['major', 'major', 'none', null, 'update'],
			['major', 'major', 'high', 0, 'update'],
			['minor', 'minor', 'none', null, 'update'],
			['minor', 'major', 'none', null, 'email'],
			['minor', 'major', 'none', 4, 'email'],
			['minor', 'major', 'low', 0, 'email'],
			['patch', 'major', 'low', 0, 'email'],
			// 'any' is no longer a threshold: it is an unknown preference and never overrides
			['none', 'minor', 'any', 3, 'none'],
			['minor', 'major', 'high', 2, 'email'],
			['minor', 'major', 'high', 3, 'update'],
			['patch', 'minor', 'none', null, 'email'],
			['patch', 'major', 'none', 4, 'email'],
			['patch', 'major', 'critical', 4, 'update'],
			['patch', 'major', 'critical', 3, 'email'],
			['', 'minor', 'none', null, 'none'],
			['', 'minor', 'low', 0, 'none'],
			['', 'minor', 'high', 2, 'none'],
			['bogus', 'major', 'none', 3, 'none'],
			['bogus', 'major', 'low', 0, 'none'],
			['bogus', 'major', 'bogus', 3, 'none'],
		];

		foreach ($expected as [$pref, $jump, $secPref, $level, $result])
		{
			[$old, $new] = $jump === 'minor' ? $minor : $major;
			$rows[sprintf('%s/%s/%s/%s', $pref ?: 'empty', $jump, $secPref, $level ?? 'null')] =
				[$pref, $old, $new, $level, $secPref, $result];
		}

		return $rows;
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('decideProvider')]
	public function testDecide(
		string $pref, string $old, string $new, ?int $level, string $secPref, string $expected
	): void
	{
		$this->assertSame($expected, ExtensionAutoUpdateResolver::decide($pref, $old, $new, $level, $secPref));
		$this->assertSame(
			$expected === 'update',
			ExtensionAutoUpdateResolver::willAutoUpdate($pref, $old, $new, $level, $secPref)
		);
	}

	public static function notUpgradeProvider(): array
	{
		return [
			'same version'  => ['1.0.0', '1.0.0'],
			'older version' => ['2.0.0', '1.0.0'],
			'empty old'     => ['', '2.0.0'],
			'empty new'     => ['1.0.0', ''],
			'both empty'    => ['', ''],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('notUpgradeProvider')]
	public function testNotAnUpgradeIsAlwaysNoneEvenForCriticalSecurity(string $old, string $new): void
	{
		foreach (['none', 'email', 'major', 'minor', 'patch'] as $pref)
		{
			$this->assertSame('none', ExtensionAutoUpdateResolver::decide($pref, $old, $new, 4, 'any'));
		}
	}

	public function testDefaultSecurityArgumentsKeepOldBehaviour(): void
	{
		$this->assertSame('update', ExtensionAutoUpdateResolver::decide('major', '1.0.0', '2.0.0'));
		$this->assertSame('none', ExtensionAutoUpdateResolver::decide('none', '1.0.0', '2.0.0'));
	}
}
