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
 * gh-1105: a failed download / extraction / post-install step was queued as an `info` message and
 * the updater carried on to the next step, because the catch blocks did not return.
 *
 * @since  2.5.0
 */
class FailedStepStopsUpdateTest extends AbstractSelfupdateTestCase
{
	private function assertStoppedWithError(array $redirect, string $languageKey, string $detail): void
	{
		$this->assertSame('error', $redirect['type'], 'The failure must be reported as an error');
		$this->assertSame(
			$this->container->language->text($languageKey) . ' ' . $detail,
			$redirect['message']
		);
		$this->assertStringContainsString('view=selfupdate', (string) $redirect['url']);
		$this->assertStringNotContainsString('task=', (string) $redirect['url'], 'Must not move on to the next step');
	}

	public function testFailedDownloadStopsAtTheSelfUpdatePage(): void
	{
		$model = $this->createMock(SelfupdateModel::class);
		$model->method('download')->willThrowException(new \RuntimeException('Download boom'));

		$controller = $this->runSelfupdate('update', [], $model);

		$this->assertStoppedWithError(
			$this->pendingRedirect($controller), 'PANOPTICON_SELFUPDATE_ERR_DOWNLOADFAILED', 'Download boom'
		);
	}

	public function testFailedExtractionStopsAtTheSelfUpdatePage(): void
	{
		$model = $this->createMock(SelfupdateModel::class);
		$model->method('performInstall')->willThrowException(new \RuntimeException('Extract boom'));

		// The package the download step handed over.
		$this->container->segment->setFlash('selfupdate.localfile', '/tmp/update.zip');

		$controller = $this->runSelfupdate('install', [], $model);

		$this->assertStoppedWithError(
			$this->pendingRedirect($controller), 'PANOPTICON_SELFUPDATE_ERR_EXTRACTFAILED', 'Extract boom'
		);
	}

	public function testFailedPostUpdateStopsAtTheSelfUpdatePage(): void
	{
		$model = $this->createMock(SelfupdateModel::class);
		$model->method('postUpdate')->willThrowException(new \RuntimeException('Post boom'));

		$controller = $this->runSelfupdate('postinstall', [], $model);

		$this->assertStoppedWithError(
			$this->pendingRedirect($controller), 'PANOPTICON_SELFUPDATE_ERR_POSTINSTALLFAILED', 'Post boom'
		);
	}

	public function testFailedPostUpdateDoesNotShowTheSuccessMessage(): void
	{
		$model = $this->createMock(SelfupdateModel::class);
		$model->method('postUpdate')->willThrowException(new \RuntimeException('Post boom'));

		$controller = $this->runSelfupdate('postinstall', [], $model);

		$this->assertStringNotContainsString(
			$this->container->language->text('PANOPTICON_SELFUPDATE_LBL_SUCCESS'),
			(string) $this->pendingRedirect($controller)['message']
		);
	}
}
