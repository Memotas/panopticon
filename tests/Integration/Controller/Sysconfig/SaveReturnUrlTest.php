<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\Controller\Sysconfig;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Application\Configuration;
use Akeeba\Panopticon\Controller\Sysconfig;
use Akeeba\Panopticon\Tests\Integration\Controller\AbstractControllerIntegrationTestCase;
use Akeeba\Panopticon\Tests\Integration\Controller\RedirectCaptureTrait;
use Awf\Input\Input;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Sysconfig::save() redirects to the base64 encoded `urlredirect`. It must never lead to another site.
 *
 * The test environment's configuration is read-only. The test makes it writable, but points it at a throwaway file and
 * restores the in-memory configuration afterwards.
 */
class SaveReturnUrlTest extends AbstractControllerIntegrationTestCase
{
	use RedirectCaptureTrait;

	private mixed $dataBackup = null;

	private ?string $pathBackup = null;

	private bool $rwBackup = false;

	private string $tempFile = '';

	protected function setUp(): void
	{
		parent::setUp();

		$config = $this->container->appConfig;

		$this->tempFile = tempnam(sys_get_temp_dir(), 'panopticon-config-');

		$dataProperty = new \ReflectionProperty(\Awf\Registry\Registry::class, 'data');
		$dataProperty->setAccessible(true);
		$this->dataBackup = unserialize(serialize($dataProperty->getValue($config)));

		$rwProperty = new \ReflectionProperty(Configuration::class, 'isReadWrite');
		$rwProperty->setAccessible(true);
		$this->rwBackup = $rwProperty->getValue($config);
		$rwProperty->setValue($config, true);

		$this->pathBackup = (new \ReflectionProperty(\Awf\Application\Configuration::class, 'defaultPath'))->getValue($config);
		$config->setDefaultPath($this->tempFile);
	}

	protected function tearDown(): void
	{
		$config = $this->container->appConfig;

		$dataProperty = new \ReflectionProperty(\Awf\Registry\Registry::class, 'data');
		$dataProperty->setAccessible(true);
		$dataProperty->setValue($config, $this->dataBackup);

		$rwProperty = new \ReflectionProperty(Configuration::class, 'isReadWrite');
		$rwProperty->setAccessible(true);
		$rwProperty->setValue($config, $this->rwBackup);

		$config->setDefaultPath($this->pathBackup);

		@unlink($this->tempFile);

		parent::tearDown();
	}

	private function redirectFor(?string $returnUrl): string
	{
		$user = $this->createUser(['parameters' => ['acl.panopticon.super' => 1]]);
		$this->loginAs((int) $user->getId());

		$input = ['view' => 'sysconfig', 'task' => 'save', 'options' => []];

		if ($returnUrl !== null)
		{
			$input['urlredirect'] = base64_encode($returnUrl);
		}

		$input['token'] = $this->csrfToken();

		$originalInput = $this->container->input;
		$newInput      = new Input($input);

		unset($this->container['input']);
		$this->container['input'] = fn() => $newInput;

		try
		{
			// Call save() directly: execute() refuses to run when the test environment uses .env configuration.
			$controller = new Sysconfig($this->container);
			$controller->save();

			return (string) $this->pendingRedirect($controller);
		}
		finally
		{
			unset($this->container['input']);
			$this->container['input'] = fn() => $originalInput;
		}
	}

	public static function externalProvider(): array
	{
		return [
			'external'     => ['https://evil.example/phish'],
			'triple slash' => ['https:///evil.example/phish'],
			'scheme-less'  => ['//evil.example/phish'],
		];
	}

	#[DataProvider('externalProvider')]
	public function testExternalReturnUrlIsNotFollowed(string $url): void
	{
		$target = $this->redirectFor($url);

		$this->assertNotSame('', $target);
		$this->assertStringNotContainsString('evil.example', $target);
		$this->assertSame($this->redirectFor(null), $target);
	}

	public function testInternalReturnUrlIsFollowed(): void
	{
		$this->assertSame('index.php?view=main', $this->redirectFor('index.php?view=main'));
	}
}
