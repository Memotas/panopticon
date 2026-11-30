<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\Controller\Backuptasks;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Application;
use Akeeba\Panopticon\Controller\Backuptasks;
use Akeeba\Panopticon\Tests\Integration\Controller\AbstractControllerIntegrationTestCase;
use Awf\Application\ApplicationServiceProvider;
use Awf\Uri\Uri;

/**
 * The backup schedules page for a site without (retrievable) Akeeba Backup information must render an error alert,
 * not throw (HTTP 500).
 */
class NoAkeebaBackupInfoTest extends AbstractControllerIntegrationTestCase
{
	private array $savedServer = [];

	private array $savedMvcConfig = [];

	protected function setUp(): void
	{
		parent::setUp();

		$this->savedMvcConfig          = $this->container['mvc_config'] ?? [];
		$this->container['mvc_config'] = [];

		if (!($this->container->application instanceof Application))
		{
			unset($this->container['application']);
			$this->container['application'] = new ApplicationServiceProvider();
		}

		$this->savedServer = $_SERVER;

		$this->loginAs((int) $this->createUser(['parameters' => ['acl.panopticon.super' => 1]])->getId());
	}

	protected function tearDown(): void
	{
		$_SERVER                       = $this->savedServer;
		$this->container['mvc_config'] = $this->savedMvcConfig;

		Uri::reset();

		parent::tearDown();
	}

	public function testSiteWithoutAkeebaBackupInfoRendersAnErrorAlertInsteadOfThrowing(): void
	{
		// The connector reported Akeeba Backup information without an API entry, i.e. Akeeba Backup is not detected.
		$site = $this->createSite(['config' => json_encode(['akeebabackup' => ['info' => ['api' => null]]])]);

		$html = $this->render(['view' => 'backuptasks', 'task' => 'browse', 'site_id' => (int) $site->getId()]);

		$this->assertStringContainsString('alert-danger', $html);
		$this->assertStringContainsString(
			$this->container->language->text('PANOPTICON_SITES_LBL_AKEEBABACKUP_NOTLINKED_HEAD'),
			$html
		);
		$this->assertStringContainsString(
			$this->container->language->text('PANOPTICON_SITES_LBL_REFRESH_AND_RETRY'),
			$html
		);
	}

	private function render(array $query): string
	{
		$_SERVER['HTTP_HOST']   = 'panopticon.test';
		$_SERVER['PHP_SELF']    = '/index.php';
		$_SERVER['REQUEST_URI'] = '/index.php?' . http_build_query($query);
		unset($_SERVER['HTTPS']);

		Uri::reset();

		ob_start();

		try
		{
			$this->dispatch(Backuptasks::class, $query['task'], $query, false);
		}
		finally
		{
			$html = ob_get_clean();
		}

		return $html;
	}
}
