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
 * gh-1105: with no package handed over by the download step, install() used to install whatever update.zip it
 * found. It now installs a staged file only if it matches the release checksum; otherwise it goes back to the
 * download step.
 *
 * @since  2.5.0
 */
class InstallVerifiesStagedPackageTest extends AbstractSelfupdateTestCase
{
	private function model(?string $staged, bool $matches): SelfupdateModel
	{
		$model = $this->createMock(SelfupdateModel::class);
		$model->method('resolveUpdatePackagePath')->willReturn($staged);
		$model->method('packageMatchesLatest')->willReturn($matches);

		return $model;
	}

	public function testUnverifiedStagedFileIsNotInstalledAndTheDownloadStepRuns(): void
	{
		$model = $this->model('/tmp/update.zip', false);
		$model->expects($this->never())->method('performInstall');

		$controller = $this->runSelfupdate('install', [], $model);
		$redirect   = $this->pendingRedirect($controller);

		$this->assertStringContainsString('task=update', (string) $redirect['url']);
		$this->assertStringContainsString($this->csrfToken() . '=1', (string) $redirect['url']);
	}

	public function testMissingStagedFileGoesToTheDownloadStep(): void
	{
		$model = $this->model(null, false);
		$model->expects($this->never())->method('performInstall');

		$redirect = $this->pendingRedirect($this->runSelfupdate('install', [], $model));

		$this->assertStringContainsString('task=update', (string) $redirect['url']);
	}

	public function testVerifiedStagedFileIsInstalled(): void
	{
		$model = $this->model('/tmp/update.zip', true);
		$model->expects($this->once())->method('performInstall')->with('/tmp/update.zip');

		$redirect = $this->pendingRedirect($this->runSelfupdate('install', [], $model));

		$this->assertStringContainsString('task=postinstall', (string) $redirect['url']);
	}

	public function testFileHandedOverByTheDownloadStepIsInstalledWithoutAnotherCheck(): void
	{
		$this->container->segment->setFlash('selfupdate.localfile', '/tmp/handed-over.zip');

		$model = $this->createMock(SelfupdateModel::class);
		$model->expects($this->never())->method('resolveUpdatePackagePath');
		$model->expects($this->once())->method('performInstall')->with('/tmp/handed-over.zip');

		$redirect = $this->pendingRedirect($this->runSelfupdate('install', [], $model));

		$this->assertStringContainsString('task=postinstall', (string) $redirect['url']);
	}
}
