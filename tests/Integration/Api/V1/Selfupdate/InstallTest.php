<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\Api\V1\Selfupdate;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Controller\Api\V1\Selfupdate\Install;
use Akeeba\Panopticon\Model\Selfupdate as SelfupdateModel;
use Akeeba\Panopticon\Tests\Integration\Api\AbstractApiIntegrationTestCase;

/**
 * Integration tests for GET /v1/selfupdate/install.
 *
 * The happy path is NOT exercised against a real ZIP: it would extract over APATH_ROOT and replace running PHP
 * files. The auth boundary is asserted, and the model is mocked to prove an unverified package is never installed.
 *
 * @since  1.4.0
 */
class InstallTest extends AbstractApiIntegrationTestCase
{
	public function testUnauthorisedWithNoToken(): void
	{
		$response = $this->dispatchApi('V1\\Selfupdate\\Install');

		$this->assertSame(401, $response['status']);
		$this->assertSame('auth.invalid_token', $response['body']['code']);
	}

	public function testForbiddenForNonSuper(): void
	{
		$user = $this->createUser();
		$this->loginAs((int) $user->getId());

		$response = $this->invokeHandler(Install::class);

		$this->assertSame(403, $response['status']);
		$this->assertSame('auth.forbidden', $response['body']['code']);
	}

	private mixed $originalMvcFactory = null;

	protected function tearDown(): void
	{
		if ($this->originalMvcFactory !== null)
		{
			unset($this->container['mvcFactory']);
			$this->container['mvcFactory'] = $this->originalMvcFactory;
			$this->originalMvcFactory      = null;
		}

		parent::tearDown();
	}

	private function loginAsSuperWithModel(SelfupdateModel $model): void
	{
		$user = $this->createUser(['parameters' => ['acl.panopticon.super' => 1]]);
		$this->loginAs((int) $user->getId());

		$this->originalMvcFactory = $this->container->mvcFactory;
		$factory                  = new class($model) {
			public function __construct(private SelfupdateModel $model)
			{
			}

			public function makeTempModel(?string $name = null): SelfupdateModel
			{
				return $this->model;
			}
		};

		unset($this->container['mvcFactory']);
		$this->container['mvcFactory'] = fn() => $factory;
	}

	/**
	 * gh-1105: the API installed whatever update.zip was staged, even a leftover or incomplete file.
	 */
	public function testStagedPackageWithWrongChecksumIsNotInstalled(): void
	{
		$model = $this->createMock(SelfupdateModel::class);
		$model->method('resolveUpdatePackagePath')->willReturn('/tmp/update.zip');
		$model->method('packageMatchesLatest')->willReturn(false);
		$model->expects($this->never())->method('performInstall');

		$this->loginAsSuperWithModel($model);

		$response = $this->invokeHandler(Install::class);

		$this->assertSame(409, $response['status']);
		$this->assertSame('selfupdate.package_mismatch', $response['body']['code']);
		$this->assertStringContainsString('/v1/selfupdate/download', $response['body']['message']);
	}

	public function testStagedPackageWithMatchingChecksumIsInstalled(): void
	{
		$model = $this->createMock(SelfupdateModel::class);
		$model->method('resolveUpdatePackagePath')->willReturn('/tmp/update.zip');
		$model->method('packageMatchesLatest')->willReturn(true);
		$model->expects($this->once())->method('performInstall')->with('/tmp/update.zip');

		$this->loginAsSuperWithModel($model);

		$response = $this->invokeHandler(Install::class);

		$this->assertSame(200, $response['status']);
	}
}
