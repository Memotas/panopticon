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
use Akeeba\Panopticon\Model\Sysconfig as SysconfigModel;
use Akeeba\Panopticon\Tests\Integration\Controller\AbstractControllerIntegrationTestCase;
use Awf\Input\Input;

/**
 * Sysconfig::save() stores the extension security override preferences, ignoring invalid values (gh-1120).
 */
class SaveSecurityPreferencesTest extends AbstractControllerIntegrationTestCase
{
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

	private function save(array $extra): void
	{
		$user = $this->createUser(['parameters' => ['acl.panopticon.super' => 1]]);
		$this->loginAs((int) $user->getId());

		$input = array_merge(
			['view' => 'sysconfig', 'task' => 'save', 'options' => [], 'token' => $this->csrfToken()],
			$extra
		);

		$originalInput = $this->container->input;
		$newInput      = new Input($input);

		unset($this->container['input']);
		$this->container['input'] = fn() => $newInput;

		try
		{
			(new Sysconfig($this->container))->save();
		}
		finally
		{
			unset($this->container['input']);
			$this->container['input'] = fn() => $originalInput;
		}
	}

	public function testPostedSecurityPreferenceIsStoredAndInvalidIgnored(): void
	{
		$extension = [
			'type' => 'component', 'element' => 'com_secpref', 'folder' => '', 'client_id' => 1, 'name' => 'Sec Pref',
			'author' => '', 'authorUrl' => '', 'authorEmail' => '',
		];
		$this->createSite(
			['config' => json_encode(['cmsType' => 'joomla', 'extensions' => ['list' => ['10' => $extension]]])]
		);

		/** @var SysconfigModel $model */
		$model = $this->container->mvcFactory->makeTempModel('Sysconfig');
		$key   = $model->getExtensionShortname('component', 'com_secpref', '', 1);

		$this->save(['extupdates_security' => [$key => 'high', 'plg_system_bogus' => 'nonsense']]);

		$meta = $model->getExtensionPreferencesAndMeta(null, true);

		$this->assertSame('high', $meta[$key]->securityPreference);

		// An invalid value must not overwrite the stored one
		$this->save(['extupdates_security' => [$key => 'bogus']]);

		$meta = $model->getExtensionPreferencesAndMeta(null, true);

		$this->assertSame('high', $meta[$key]->securityPreference);
	}
}
