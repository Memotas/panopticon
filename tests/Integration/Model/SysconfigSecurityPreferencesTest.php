<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\Model;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Model\Site;
use Akeeba\Panopticon\Model\Sysconfig;
use Akeeba\Panopticon\Tests\AbstractIntegrationTestCase;

/**
 * Extension security (auto-update threshold) preferences: storage, cache busting and three-tier inheritance (gh-1120).
 */
class SysconfigSecurityPreferencesTest extends AbstractIntegrationTestCase
{
	private const EXT = [
		'type' => 'component', 'element' => 'com_foo', 'folder' => '', 'client_id' => 1, 'name' => 'Foo',
		'author' => '', 'authorUrl' => '', 'authorEmail' => '',
	];

	private function sysconfig(): Sysconfig
	{
		/** @var Sysconfig $model */
		$model = $this->container->mvcFactory->makeTempModel('Sysconfig');

		return $model;
	}

	private function makeSite(): int
	{
		/** @var Site $site */
		$site = $this->container->mvcFactory->makeTempModel('Site');
		$site->bind(
			[
				'name'    => 'Security Pref Test',
				'url'     => 'http://localhost/',
				'enabled' => 1,
				'created_by' => $this->createUser()->getId(),
				'config'  => json_encode(['cmsType' => 'joomla', 'extensions' => ['list' => ['10' => self::EXT]]]),
			]
		);
		$site->save();

		return (int) $site->getId();
	}

	private function key(Sysconfig $model): string
	{
		return $model->getExtensionShortname('component', 'com_foo', '', 1);
	}

	public function testSiteRoundTripExposesPreferenceInMeta(): void
	{
		$model  = $this->sysconfig();
		$siteId = $this->makeSite();
		$key    = $this->key($model);

		// Prime the cache with the pre-save state
		$before = $model->getExtensionPreferencesAndMeta($siteId, true);
		$this->assertSame('', $before[$key]->securityPreference);

		$model->saveExtensionSecurityPreferences([$key => 'high'], $siteId);

		$after = $model->getExtensionPreferencesAndMeta($siteId);
		$this->assertSame('high', $after[$key]->securityPreference);
		// The version preference is independent
		$this->assertSame('', $after[$key]->preference);
	}

	public function testGlobalRoundTripAndInvalidValuesAreDropped(): void
	{
		$model = $this->sysconfig();
		$this->makeSite();
		$key = $this->key($model);

		$model->saveExtensionSecurityPreferences([$key => 'medium', 'plg_bad_one' => 'bogus', 'plg_bad_two' => 7, 'plg_old_any' => 'any']);

		$meta = $model->getExtensionPreferencesAndMeta(null, true);
		$this->assertSame('medium', $meta[$key]->securityPreference);

		$db    = $this->container->db;
		$query = $db->getQuery(true)
			->select($db->quoteName('value'))
			->from($db->quoteName('#__akeeba_common'))
			->where($db->quoteName('key') . ' = ' . $db->quote('extensions_security.all'));
		$stored = json_decode((string) $db->setQuery($query)->loadResult(), true);

		$this->assertSame('medium', $stored[$key]);
		$this->assertArrayNotHasKey('plg_bad_one', $stored);
		$this->assertArrayNotHasKey('plg_bad_two', $stored);
		// 'any' used to be a threshold; it no longer is, since level 0 is not a security release
		$this->assertArrayNotHasKey('plg_old_any', $stored);
	}

	public function testEmptyStringIsAcceptedAndMergesWithExistingValues(): void
	{
		$model  = $this->sysconfig();
		$siteId = $this->makeSite();
		$key    = $this->key($model);

		$model->saveExtensionSecurityPreferences([$key => 'low', 'com_other' => 'medium'], $siteId);
		$model->saveExtensionSecurityPreferences([$key => ''], $siteId);

		$meta = $model->getExtensionPreferencesAndMeta($siteId);
		$this->assertSame('', $meta[$key]->securityPreference);
	}

	public function testEffectivePreferenceInheritance(): void
	{
		$model = $this->sysconfig();
		$key   = 'com_foo';
		$mk    = fn(string $pref) => [$key => (object) ['securityPreference' => $pref]];

		$this->container->appConfig->set('tasks_extupdate_security', 'critical');

		// Everything empty => global default
		$this->assertSame('critical', $model->getEffectiveExtensionSecurityPreference($key, $mk(''), $mk('')));
		// Global per-extension beats default
		$this->assertSame('medium', $model->getEffectiveExtensionSecurityPreference($key, $mk(''), $mk('medium')));
		// Site beats global
		$this->assertSame('low', $model->getEffectiveExtensionSecurityPreference($key, $mk('low'), $mk('medium')));
		// An explicit none at site level beats a global high
		$this->assertSame('none', $model->getEffectiveExtensionSecurityPreference($key, $mk('none'), $mk('high')));
		// Old cached meta objects without the property inherit
		$this->assertSame(
			'critical',
			$model->getEffectiveExtensionSecurityPreference($key, [$key => (object) []], [])
		);

		// No default configured => none
		$this->container->appConfig->set('tasks_extupdate_security', '');
		$this->assertSame('none', $model->getEffectiveExtensionSecurityPreference($key, [], []));

		$this->container->appConfig->set('tasks_extupdate_security', 'none');
	}
}
