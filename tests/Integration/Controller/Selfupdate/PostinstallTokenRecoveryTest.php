<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\Controller\Selfupdate;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Model\Selfupdate as SelfupdateModel;

/**
 * gh-1105: when the post-install step arrives with a missing or rejected anti-CSRF token, the updater
 * must not die with an HTTP 500. It shows a confirmation page whose button POSTs a fresh token. The
 * post-install work still requires a valid token, and no other self-update task is relaxed.
 *
 * @since  2.5.0
 */
class PostinstallTokenRecoveryTest extends AbstractSelfupdateTestCase
{
	private function neverRunningModel(): SelfupdateModel
	{
		$model = $this->createMock(SelfupdateModel::class);
		$model->expects($this->never())->method('postUpdate');

		return $model;
	}

	/**
	 * @return  array{0: \Akeeba\Panopticon\Controller\Selfupdate, 1: string}
	 */
	private function runCapturingOutput(string $task, array $input, SelfupdateModel $model): array
	{
		ob_start();

		try
		{
			$controller = $this->runSelfupdate($task, $input, $model);
		}
		finally
		{
			$output = (string) ob_get_clean();
		}

		return [$controller, $output];
	}

	public function testInvalidTokenShowsConfirmationPageAndDoesNothing(): void
	{
		[$controller, $html] = $this->runCapturingOutput(
			'postinstall', ['token' => 'not-the-token'], $this->neverRunningModel()
		);

		$this->assertNull($this->pendingRedirect($controller)['url'], 'The confirmation page must not redirect');
		$this->assertStringContainsString('method="post"', $html);
		$this->assertStringContainsString('task=postinstall', $html);
		$this->assertStringContainsString(
			'name="token" value="' . $this->csrfToken() . '"', $html, 'The form must carry a fresh, valid token'
		);
		$this->assertStringNotContainsString('not-the-token', $html, 'The rejected value must not be echoed');
	}

	public function testMissingTokenShowsConfirmationPageAndDoesNothing(): void
	{
		// runSelfupdate() adds a valid token unless one is given; give it an empty one, i.e. none.
		[$controller, $html] = $this->runCapturingOutput('postinstall', ['token' => ''], $this->neverRunningModel());

		$this->assertNull($this->pendingRedirect($controller)['url']);
		$this->assertStringContainsString('task=postinstall', $html);
	}

	public function testAltTokenInTheQueryStringRunsPostUpdate(): void
	{
		$model = $this->createMock(SelfupdateModel::class);
		$model->expects($this->once())->method('postUpdate');

		// The form the old install() step redirects to: ?<token>=1
		$controller = $this->runSelfupdate('postinstall', ['token' => '', $this->csrfToken() => '1'], $model);

		$this->assertSame('success', $this->pendingRedirect($controller)['type']);
	}

	public function testPostedTokenRunsPostUpdate(): void
	{
		$model = $this->createMock(SelfupdateModel::class);
		$model->expects($this->once())->method('postUpdate');

		$controller = $this->runSelfupdate('postinstall', ['token' => $this->csrfToken()], $model);

		$this->assertSame('success', $this->pendingRedirect($controller)['type']);
	}

	public function testOtherTasksStillRejectAnInvalidToken(): void
	{
		$this->expectException(\Exception::class);
		$this->expectExceptionMessage('Invalid security token');

		$this->runSelfupdate('install', ['token' => 'not-the-token'], $this->createMock(SelfupdateModel::class));
	}
}
