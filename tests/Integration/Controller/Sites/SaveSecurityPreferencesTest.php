<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\Controller\Sites;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Controller\Sites;
use Akeeba\Panopticon\Model\Sysconfig as SysconfigModel;
use Akeeba\Panopticon\Tests\Integration\Controller\AbstractControllerIntegrationTestCase;
use Awf\Input\Input;

/**
 * Saving a site stores its extension security override preferences, for Joomla sites only (gh-1120).
 */
class SaveSecurityPreferencesTest extends AbstractControllerIntegrationTestCase
{
	private const EXT = [
		'type' => 'component', 'element' => 'com_secpref', 'folder' => '', 'client_id' => 1, 'name' => 'Sec Pref',
		'author' => '', 'authorUrl' => '', 'authorEmail' => '',
	];

	private function saveSite(string $cmsType, array $posted): array
	{
		$user = $this->createUser(['parameters' => ['acl.panopticon.super' => 1]]);
		$this->loginAs((int) $user->getId());

		$site = $this->createSite(
			[
				'created_by' => (int) $user->getId(),
				'config'     => json_encode(
					[
						'cmsType'    => $cmsType,
						'core'       => ['php' => '8.3.0'],
						'extensions' => ['list' => ['10' => self::EXT]],
					]
				),
			]
		);

		/** @var SysconfigModel $sysconfig */
		$sysconfig = $this->container->mvcFactory->makeTempModel('Sysconfig');
		$key       = $sysconfig->getExtensionShortname('component', 'com_secpref', '', 1);

		$originalInput = $this->container->input;
		$newInput      = new Input(
			[
				'view'                => 'site',
				'task'                => 'save',
				'id'                  => (int) $site->getId(),
				'apiToken'            => base64_encode('token'),
				'url'                 => $site->url,
				'name'                => $site->name,
				'enabled'             => 'on',
				'extupdates_security' => [$key => $posted[0]],
			]
		);

		unset($this->container['input']);
		$this->container['input'] = fn() => $newInput;

		try
		{
			$controller = new Sites($this->container);
			$method     = new \ReflectionMethod($controller, 'applySave');
			$method->setAccessible(true);
			$this->assertTrue($method->invoke($controller));
		}
		finally
		{
			unset($this->container['input']);
			$this->container['input'] = fn() => $originalInput;
		}

		return [$sysconfig->getExtensionPreferencesAndMeta((int) $site->getId(), true), $key, $this->storedRowCount((int) $site->getId())];
	}

	private function storedRowCount(int $siteId): int
	{
		$db    = $this->container->db;
		$query = $db->getQuery(true)
			->select('COUNT(*)')
			->from($db->quoteName('#__akeeba_common'))
			->where($db->quoteName('key') . ' = ' . $db->quote('extensions_security.site.' . $siteId));

		return (int) $db->setQuery($query)->loadResult();
	}

	public function testJoomlaSiteStoresSecurityPreference(): void
	{
		[$meta, $key,] = $this->saveSite('joomla', ['critical']);

		$this->assertSame('critical', $meta[$key]->securityPreference);
	}

	public function testInvalidValueIsIgnored(): void
	{
		[$meta, $key,] = $this->saveSite('joomla', ['bogus']);

		$this->assertSame('', $meta[$key]->securityPreference);
	}

	public function testWordPressSiteDoesNotStoreSecurityPreference(): void
	{
		[, , $stored] = $this->saveSite('wordpress', ['critical']);

		$this->assertSame(0, $stored);
	}
}
