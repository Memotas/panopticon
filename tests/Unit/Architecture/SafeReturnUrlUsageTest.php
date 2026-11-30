<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Unit\Architecture;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Controller\Trait\SafeReturnUrlTrait;
use Akeeba\Panopticon\Tests\AbstractUnitTestCase;
use Awf\Mvc\DataController;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;

/**
 * Every controller extending AWF's DataController must use {@see SafeReturnUrlTrait} and call
 * guardReturnUrlInput() from its own execute(), before parent::execute().
 *
 * AWF's inherited tasks redirect to whatever the base64 encoded `returnurl` input says. The trait removes unsafe
 * values from the input first. A DataController subclass without it is an open redirect.
 *
 * @since 2.5.0
 */
class SafeReturnUrlUsageTest extends AbstractUnitTestCase
{
	/**
	 * @return  array<string, ReflectionClass>  DataController subclasses in src/Controller, keyed by class name.
	 */
	private static function dataControllers(): array
	{
		$root     = dirname(__DIR__, 3) . '/src/Controller';
		$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
		$found    = [];

		foreach ($iterator as $file)
		{
			if (!$file->isFile() || $file->getExtension() !== 'php')
			{
				continue;
			}

			$relative = substr($file->getPathname(), strlen($root) + 1, -4);
			$class    = 'Akeeba\\Panopticon\\Controller\\' . str_replace('/', '\\', $relative);

			if (!class_exists($class))
			{
				continue;
			}

			$reflection = new ReflectionClass($class);

			if ($reflection->isSubclassOf(DataController::class))
			{
				$found[$class] = $reflection;
			}
		}

		ksort($found);

		return $found;
	}

	public function testTheScanFindsDataControllers(): void
	{
		$this->assertGreaterThanOrEqual(10, count(self::dataControllers()));
	}

	public function testEveryDataControllerUsesTheGuard(): void
	{
		$offenders = [];

		foreach (self::dataControllers() as $class => $reflection)
		{
			$uses = in_array(SafeReturnUrlTrait::class, $this->allTraits($reflection), true);

			$execute = $reflection->hasMethod('execute') ? $reflection->getMethod('execute') : null;
			$calls   = false;

			if ($execute !== null && $execute->getDeclaringClass()->getName() === $class)
			{
				$lines  = array_slice(
					file($execute->getFileName()), $execute->getStartLine() - 1,
					$execute->getEndLine() - $execute->getStartLine() + 1
				);
				$body   = implode('', $lines);
				$guard  = strpos($body, 'guardReturnUrlInput(');
				$parent = strpos($body, 'parent::execute(');
				$calls  = $guard !== false && ($parent === false || $guard < $parent);
			}

			if (!$uses || !$calls)
			{
				$offenders[] = $class;
			}
		}

		$this->assertSame(
			[],
			$offenders,
			"These DataController subclasses must `use SafeReturnUrlTrait` and call "
			. "`\$this->guardReturnUrlInput();` at the start of their execute(), before parent::execute():\n  "
			. implode("\n  ", $offenders)
		);
	}

	/**
	 * @return  string[]  Traits used by the class and its parents.
	 */
	private function allTraits(ReflectionClass $reflection): array
	{
		$traits = [];

		do
		{
			$traits = array_merge($traits, $reflection->getTraitNames());
		} while ($reflection = $reflection->getParentClass());

		return $traits;
	}
}
