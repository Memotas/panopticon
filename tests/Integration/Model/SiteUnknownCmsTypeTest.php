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
use Akeeba\Panopticon\View\Sites\Html;
use Akeeba\Panopticon\Tests\Integration\Controller\AbstractControllerIntegrationTestCase;

/**
 * A site whose stored CMS type is not one we know about (e.g. left behind by a newer version or a hand-edited
 * database) used to make Site::cmsType() throw a ValueError, taking down every page which touched the site.
 *
 * @since  2.5.0
 */
class SiteUnknownCmsTypeTest extends AbstractControllerIntegrationTestCase
{
	private function siteWithCmsType(string $cmsType): \Akeeba\Panopticon\Model\Site
	{
		$site = $this->createSite();
		$site->setFieldValue('config', json_encode(['cmsType' => $cmsType]));

		return $site;
	}

	public function testUnrecognisedCmsTypeIsUnknown(): void
	{
		$this->assertSame(CMSType::UNKNOWN, $this->siteWithCmsType('drupal')->cmsType());
	}

	public function testEmptyCmsTypeStillFallsBackToJoomla(): void
	{
		$this->assertSame(CMSType::JOOMLA, $this->siteWithCmsType('')->cmsType());
	}

	public function testKnownCmsTypesAreUnchanged(): void
	{
		$this->assertSame(CMSType::WORDPRESS, $this->siteWithCmsType('wordpress')->cmsType());
		$this->assertSame(CMSType::JOOMLA, $this->siteWithCmsType('joomla')->cmsType());
	}

	public function testAdminUrlOfUnknownSiteDoesNotThrow(): void
	{
		$site = $this->siteWithCmsType('drupal');

		$this->assertIsString($site->getAdminUrl());
		$this->assertIsString($site->getAdminUrl(false));
	}

	public function testSiteOverviewDataIsPreparedForUnknownCmsType(): void
	{
		$site = $this->createSite(['config' => json_encode(['cmsType' => 'drupal'])]);

		$super = $this->createUser(['parameters' => ['acl.panopticon.super' => 1]]);
		$this->loginAs((int) $super->getId());

		$view = new Html($this->container);
		$view->setDefaultModel($site);

		// The preparation also tries to reach the (non-existent) remote site. Before the Akeeba Backup connection test
		// fix, that raises an unrelated "Undefined variable $response" warning; ignore only that one.
		set_error_handler(
			static fn(int $no, string $str) => str_contains($str, 'Undefined variable $response'),
			E_WARNING
		);

		try
		{
			// This is what the site overview ("read") page does first; it is where the ValueError used to surface.
			$view->prepareSiteReadData();
		}
		finally
		{
			restore_error_handler();
		}

		$this->assertSame(CMSType::UNKNOWN, $site->cmsType());
	}
}
