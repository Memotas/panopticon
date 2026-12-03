<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\View\Sysconfig;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Library\Enumerations\CMSType;
use Akeeba\Panopticon\Model\Site;
use Akeeba\Panopticon\Tests\AbstractIntegrationTestCase;
use Akeeba\Panopticon\View\Sites\Html as SitesHtml;
use Akeeba\Panopticon\View\Sysconfig\Html as SysconfigHtml;

/**
 * The security override drop-downs are rendered for Joomla extensions only (gh-1120).
 */
class SecurityPreferenceColumnTest extends AbstractIntegrationTestCase
{
	private function preferences(): array
	{
		$make = fn(string $name, string $cms) => (object) [
			'cmsType'            => $cms,
			'type'               => 'component',
			'name'               => $name,
			'author'             => 'Author',
			'authorUrl'          => '',
			'authorEmail'        => '',
			'preference'         => '',
			'securityPreference' => $cms === 'joomla' ? 'high' : '',
		];

		return ['com_j' => $make('J', 'joomla'), 'com_w' => $make('W', 'wordpress')];
	}

	private function setProperty(object $object, string $name, mixed $value): void
	{
		$property = new \ReflectionProperty($object, $name);
		$property->setAccessible(true);
		$property->setValue($object, $value);
	}

	public function testSysconfigRendersSelectForJoomlaRowsOnly(): void
	{
		$view = new SysconfigHtml($this->container);
		$this->setProperty($view, 'extUpdatePreferences', $this->preferences());

		$html = $view->loadAnyTemplate('Sysconfig/default_extupdates');

		$this->assertStringContainsString('name="options[tasks_extupdate_security]"', $html);
		$this->assertStringContainsString('name="extupdates_security[com_j]"', $html);
		$this->assertStringNotContainsString('name="extupdates_security[com_w]"', $html);
	}

	/**
	 * @dataProvider siteProvider
	 */
	public function testSiteFormRendersColumnForJoomlaSitesOnly(CMSType $cmsType, bool $expected): void
	{
		$site = $this->createMock(Site::class);
		$site->method('cmsType')->willReturn($cmsType);
		$site->method('getConfig')->willReturn(new \Awf\Registry\Registry());

		$view = new SitesHtml($this->container);
		$this->setProperty($view, 'item', $site);
		$this->setProperty($view, 'extUpdatePreferences', $this->preferences());
		$this->setProperty($view, 'globalExtUpdatePreferences', $this->preferences());

		$html = $view->loadAnyTemplate('Sites/form_extupdate');

		if ($expected)
		{
			$this->assertStringContainsString('name="extupdates_security[com_j]"', $html);
			$this->assertStringContainsString(
				$view->getLanguage()->text('PANOPTICON_SYSCONFIG_LBL_EXTENSIONS_SECURITY_PREFERENCE'),
				$html
			);
		}
		else
		{
			$this->assertStringNotContainsString('extupdates_security', $html);
		}
	}

	public static function siteProvider(): array
	{
		return [
			'joomla'    => [CMSType::JOOMLA, true],
			'wordpress' => [CMSType::WORDPRESS, false],
		];
	}
}
