<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Unit\View\Trait;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Tests\AbstractUnitTestCase;
use Akeeba\Panopticon\View\Trait\ExtensionUpdateCountsTrait;

/**
 * Counting extension updates and security updates (gh-1120).
 */
class ExtensionUpdateCountsTraitTest extends AbstractUnitTestCase
{
	private function counter(): object
	{
		return new class {
			use ExtensionUpdateCountsTrait;

			public function updates(array $extensions): int
			{
				return $this->getNumberOfExtensionUpdates($extensions);
			}

			public function securityUpdates(array $extensions): int
			{
				return $this->getNumberOfExtensionSecurityUpdates($extensions);
			}
		};
	}

	private function extension(string $current, ?string $new, mixed $security = null): object
	{
		$version = (object) ['current' => $current, 'new' => $new];

		if ($security !== null)
		{
			$version->security = $security;
		}

		return (object) ['version' => $version];
	}

	public function testCountsUpdatesAndSecurityUpdates(): void
	{
		$extensions = [
			'noUpdate'        => $this->extension('1.0.0', null),
			'nullSecurity'    => $this->extension('1.0.0', '1.1.0'),
			// Joomla stores 0 for unmarked updates: not a security release.
			'zeroSecurity'    => $this->extension('1.0.0', '1.1.0', 0),
			'mediumSecurity'  => $this->extension('1.0.0', '1.1.0', 2),
			// Installed version is newer than the "new" one: not an update at all.
			'newerInstalled'  => $this->extension('2.0.0', '1.5.0', 4),
		];

		$counter = $this->counter();

		$this->assertSame(3, $counter->updates($extensions));
		$this->assertSame(1, $counter->securityUpdates($extensions));
	}

	public function testEmptyList(): void
	{
		$counter = $this->counter();

		$this->assertSame(0, $counter->updates([]));
		$this->assertSame(0, $counter->securityUpdates([]));
	}

	public function testStringSecurityLevelCounts(): void
	{
		$this->assertSame(1, $this->counter()->securityUpdates([$this->extension('1.0', '1.1', '4')]));
	}
}
