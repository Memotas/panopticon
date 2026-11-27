<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\Controller\Tasks;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Controller\Tasks;
use Akeeba\Panopticon\Library\Task\Status;
use Akeeba\Panopticon\Tests\Integration\Controller\AbstractControllerIntegrationTestCase;
use Akeeba\Panopticon\Tests\Integration\Controller\RedirectCaptureTrait;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Removing or unpublishing a system task is refused with a redirect to the base64 encoded `returnurl`. It must never
 * lead to another site.
 */
class SystemTaskReturnUrlTest extends AbstractControllerIntegrationTestCase
{
	use RedirectCaptureTrait;

	private function redirectFor(string $task, string $returnUrl): string
	{
		$user = $this->createUser(['parameters' => ['acl.panopticon.super' => 1]]);
		$this->loginAs((int) $user->getId());

		$model = $this->container->mvcFactory->makeTempModel('Task');
		$model->save(
			[
				'site_id'         => null,
				'type'            => 'refreshsiteinfo',
				'params'          => '{}',
				'storage'         => '{}',
				'cron_expression' => '@daily',
				'enabled'         => 1,
				'last_exit_code'  => Status::INITIAL_SCHEDULE->value,
				'next_execution'  => $this->container->dateFactory('now +1 day')->toSql(),
			]
		);

		return $this->redirectTargetOf(
			fn() => $this->dispatch(
				Tasks::class, $task, [
					'view'      => 'tasks',
					'task'      => $task,
					'id'        => (int) $model->getId(),
					'returnurl' => base64_encode($returnUrl),
				]
			)
		);
	}

	public static function tasksProvider(): array
	{
		return [
			'remove'    => ['remove'],
			'unpublish' => ['unpublish'],
		];
	}

	#[DataProvider('tasksProvider')]
	public function testExternalReturnUrlIsNotFollowed(string $task): void
	{
		$target = $this->redirectFor($task, 'https://evil.example/phish');

		$this->assertStringNotContainsString('evil.example', $target);
		$this->assertStringContainsStringIgnoringCase('view=tasks', $target);
	}

	#[DataProvider('tasksProvider')]
	public function testTripleSlashReturnUrlIsNotFollowed(string $task): void
	{
		$this->assertStringNotContainsString('evil.example', $this->redirectFor($task, 'https:///evil.example/phish'));
	}

	#[DataProvider('tasksProvider')]
	public function testInternalReturnUrlIsFollowed(string $task): void
	{
		$this->assertSame('index.php?view=sites', $this->redirectFor($task, 'index.php?view=sites'));
	}
}
