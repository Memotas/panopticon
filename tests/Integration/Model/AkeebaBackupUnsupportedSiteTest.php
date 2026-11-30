<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\Model;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Library\Enumerations\CMSType;
use Akeeba\Panopticon\Model\Exception\AkeebaBackupCannotConnectException;
use Akeeba\Panopticon\Model\Site;
use Akeeba\Panopticon\Tests\AbstractIntegrationTestCase;

/**
 * Site::testAkeebaBackupConnection() on a site which is neither Joomla nor WordPress has no URL to call.
 */
class AkeebaBackupUnsupportedSiteTest extends AbstractIntegrationTestCase
{
	private function makeUnsupportedSite(): Site
	{
		$site = new class($this->container) extends Site {
			public function cmsType(): CMSType
			{
				return CMSType::UNKNOWN;
			}
		};

		$site->bind(
			[
				'name'    => 'Unsupported',
				'url'     => 'http://localhost/',
				'enabled' => 1,
			]
		);

		return $site;
	}

	public function testThrowsACleanExceptionWhenAskedTo(): void
	{
		$this->expectException(AkeebaBackupCannotConnectException::class);

		$this->makeUnsupportedSite()->testAkeebaBackupConnection(true, true);
	}

	public function testRecordsTheFailureWhenNotAskedToThrow(): void
	{
		$site = $this->makeUnsupportedSite();

		$this->assertTrue($site->testAkeebaBackupConnection(true, false));
		$this->assertNotTrue($site->getConfig()->get('akeebabackup.info.installed', false));
		$this->assertNull($site->getConfig()->get('akeebabackup.endpoint'));
	}
}
