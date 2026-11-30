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
use Akeeba\Panopticon\Tests\AbstractIntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Extension entries cached from older connector versions may lack properties. Site::hasAkeebaBackup() must treat a
 * missing property as "no match", not raise PHP warnings (phpunit.xml has failOnWarning="true", so any warning fails
 * these tests). Null-safe access (?->) does not silence "Undefined property" on a stdClass.
 */
class SiteHasAkeebaBackupWarningsTest extends AbstractIntegrationTestCase
{
	private function makeSite(string $cmsType, string $version, array $extensions): Site
	{
		/** @var Site $site */
		$site = $this->container->mvcFactory->makeTempModel('Site');
		$site->bind(
			[
				'name'    => 'Akeeba Backup Test',
				'url'     => 'http://localhost/',
				'enabled' => 1,
				'config'  => json_encode(
					[
						'cmsType'  => $cmsType,
						'core'     => ['current' => ['version' => $version]],
						'extensions' => ['list' => $extensions],
					]
				),
			]
		);

		return $site;
	}

	public static function incompleteEntryProvider(): array
	{
		return [
			'Joomla 5, empty entry'                       => ['joomla', '5.2.0', ['name' => 'foo']],
			'Joomla 5, package without downloadkey'       => ['joomla', '5.2.0', ['type' => 'package', 'element' => 'pkg_akeebabackup']],
			'Joomla 5, downloadkey without supported'     => [
				'joomla', '5.2.0',
				['type' => 'package', 'element' => 'pkg_akeebabackup', 'downloadkey' => ['updatesites' => [1]]],
			],
			'Joomla 3, empty entry'                       => ['joomla', '3.10.0', ['name' => 'foo']],
			'Joomla 3, package without description'       => ['joomla', '3.10.0', ['type' => 'package', 'element' => 'pkg_akeeba']],
			'WordPress, empty entry'                      => ['wordpress', '6.5.0', ['title' => 'foo']],
			'WordPress, plugin without name'              => ['wordpress', '6.5.0', ['type' => 'plugin', 'element' => 'akeebabackupwp.php']],
		];
	}

	#[DataProvider('incompleteEntryProvider')]
	public function testIncompleteExtensionEntryProducesNoWarnings(string $cmsType, string $version, array $extension): void
	{
		$site = $this->makeSite($cmsType, $version, ['7' => $extension]);

		$this->assertFalse($site->hasAkeebaBackup(true));
	}

	public function testCompleteEntriesStillMatch(): void
	{
		$joomla = $this->makeSite(
			'joomla', '5.2.0',
			['1' => ['type' => 'package', 'element' => 'pkg_akeebabackup', 'downloadkey' => ['supported' => true]]]
		);
		$this->assertTrue($joomla->hasAkeebaBackup(true));

		$wp = $this->makeSite(
			'wordpress', '6.5.0',
			['1' => ['type' => 'plugin', 'element' => 'akeebabackupwp.php', 'name' => 'Akeeba Backup Professional']]
		);
		$this->assertTrue($wp->hasAkeebaBackup(true));
	}
}
