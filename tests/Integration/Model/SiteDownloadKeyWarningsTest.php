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
use RuntimeException;

/**
 * Extension entries cached from older connector versions may lack `downloadkey` or `description`. Site::saveDownloadKey()
 * must report that the extension does not support Download Keys, not raise PHP warnings (phpunit.xml has
 * failOnWarning="true", so any warning fails these tests).
 */
class SiteDownloadKeyWarningsTest extends AbstractIntegrationTestCase
{
	private function makeSite(array $extensions): Site
	{
		/** @var Site $site */
		$site = $this->container->mvcFactory->makeTempModel('Site');
		$site->bind(
			[
				'name'    => 'Download Key Test',
				'url'     => 'http://localhost/',
				'enabled' => 1,
				'config'  => json_encode(['cmsType' => 'joomla', 'extensions' => ['list' => $extensions]]),
			]
		);

		return $site;
	}

	public static function incompleteEntryProvider(): array
	{
		return [
			'no downloadkey, no description' => [['name' => 'foo']],
			'downloadkey without supported'  => [['name' => 'foo', 'downloadkey' => ['updatesites' => [1]]]],
			'downloadkey, no description'    => [['name' => 'foo', 'downloadkey' => ['supported' => false]]],
		];
	}

	#[DataProvider('incompleteEntryProvider')]
	public function testIncompleteExtensionEntryIsReportedWithoutWarnings(array $extension): void
	{
		$site = $this->makeSite(['7' => $extension]);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('does not support Download Keys');

		$site->saveDownloadKey(7, 'abcd');
	}
}
