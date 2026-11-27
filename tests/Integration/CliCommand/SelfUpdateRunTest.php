<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\CliCommand;

defined('AKEEBA') || die;

use Akeeba\Panopticon\CliCommand\SelfUpdateRun;
use Akeeba\Panopticon\Library\SelfUpdate\VersionInformation;
use Akeeba\Panopticon\Library\Task\TasksPausedTrait;
use Akeeba\Panopticon\Model\Selfupdate;
use Akeeba\Panopticon\Tests\AbstractIntegrationTestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * gh-1105: selfupdate:run follows the web rule. A failed extraction or post-update step leaves the scheduled tasks
 * paused, says so, and tells the operator how to resume them. A completed update leaves the resuming to
 * selfupdate:cleanup, as before.
 *
 * The model is mocked: nothing is downloaded or extracted. The command waits 5 seconds for running tasks, so each
 * test takes about that long.
 *
 * NOTE: TasksPausedTrait uses LOCK TABLES, which implicitly commits the transaction; the flag is reset afterwards.
 *
 * @since 2.5.0
 */
class SelfUpdateRunTest extends AbstractIntegrationTestCase
{
	private mixed $originalMvcFactory = null;

	protected function tearDown(): void
	{
		if ($this->originalMvcFactory !== null)
		{
			unset($this->container['mvcFactory']);
			$this->container['mvcFactory'] = $this->originalMvcFactory;
		}

		$this->flag(false);

		parent::tearDown();
	}

	private function flag(?bool $set = null): bool
	{
		return (new class {
			use TasksPausedTrait;

			public function run(?bool $set): bool
			{
				if ($set !== null)
				{
					$this->setTasksPausedFlag($set);
				}

				return $this->getTasksPausedFlag();
			}
		})->run($set);
	}

	private function runCommand(Selfupdate $model): array
	{
		$this->originalMvcFactory = $this->container->mvcFactory;
		$factory                  = new class($model) {
			public function __construct(private Selfupdate $model)
			{
			}

			public function makeTempModel(?string $name = null): Selfupdate
			{
				return $this->model;
			}
		};

		unset($this->container['mvcFactory']);
		$this->container['mvcFactory'] = fn() => $factory;

		$application = new Application('Akeeba Panopticon CLI', 'test');
		$application->setAutoExit(false);
		$application->add(new SelfUpdateRun());

		$tester   = new CommandTester($application->find('selfupdate:run'));
		$exitCode = $tester->execute([], ['interactive' => false]);

		return [$exitCode, $tester->getDisplay()];
	}

	private function model(): Selfupdate
	{
		$version          = new VersionInformation();
		$version->version = '99.0.0';

		$model = $this->createMock(Selfupdate::class);
		$model->method('getLatestVersion')->willReturn($version);
		$model->method('download')->willReturn('/tmp/update.zip');

		return $model;
	}

	public function testFailedPostUpdateLeavesTasksPausedAndSaysHowToResume(): void
	{
		$model = $this->model();
		$model->method('postUpdate')->willThrowException(new \RuntimeException('Post boom'));

		[$exitCode, $display] = $this->runCommand($model);

		$this->assertSame(Command::FAILURE, $exitCode);
		$this->assertTrue($this->flag(), 'A failed update must leave the tasks paused');
		$this->assertStringContainsString('Post boom', $display);
		$this->assertStringContainsString('remain paused', $display);
		$this->assertStringContainsString('task:unpause', $display);
		$this->assertStringNotContainsString('upgraded to version', $display);
	}

	public function testFailedExtractionLeavesTasksPaused(): void
	{
		$model = $this->model();
		$model->method('extract')->willThrowException(new \RuntimeException('Extract boom'));

		[$exitCode, $display] = $this->runCommand($model);

		$this->assertSame(Command::FAILURE, $exitCode);
		$this->assertTrue($this->flag());
		$this->assertStringContainsString('task:unpause', $display);
	}

	public function testCompletedUpdateLeavesResumingToSelfUpdateCleanup(): void
	{
		[$exitCode, $display] = $this->runCommand($this->model());

		$this->assertSame(Command::SUCCESS, $exitCode);
		$this->assertTrue($this->flag(), 'selfupdate:cleanup, which runs the new code, resumes the tasks');
		$this->assertStringContainsString('upgraded to version 99.0.0', $display);
	}
}
