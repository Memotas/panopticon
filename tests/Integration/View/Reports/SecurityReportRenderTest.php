<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\View\Reports;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Application;
use Akeeba\Panopticon\Library\Enumerations\ExtensionSecurityLevel;
use Akeeba\Panopticon\Model\Reports;
use Akeeba\Panopticon\Tests\Integration\Controller\AbstractControllerIntegrationTestCase;
use Akeeba\Panopticon\View\Mailtemplates\Html as MailtemplatesHtml;
use Akeeba\Panopticon\View\Reports\Html as ReportsHtml;
use Awf\Application\ApplicationServiceProvider;
use DateTime;

/**
 * Security levels in Site Reports entries, the Reports page and the Action Summary / Scheduled Update Summary emails
 * (gh-1120).
 */
class SecurityReportRenderTest extends AbstractControllerIntegrationTestCase
{
	private int $siteId = 0;

	protected function setUp(): void
	{
		parent::setUp();

		// The API tests leave a stub application in the shared container. Rendering the templates needs the real one.
		if (!($this->container->application instanceof Application))
		{
			unset($this->container['application']);
			$this->container['application'] = new ApplicationServiceProvider();
		}

		$this->loginAs((int) $this->createUser(['parameters' => ['acl.panopticon.super' => 1]])->getId());

		$this->siteId = (int) $this->createSite(['config' => json_encode(['cmsType' => 'joomla'])])->getId();
	}

	private function badge(ExtensionSecurityLevel $level): string
	{
		$lang = $this->container->language;

		return sprintf($lang->text('PANOPTICON_EXTSECURITY_LBL_BADGE'), $lang->text($level->languageKey()));
	}

	private function reload(Reports $report): Reports
	{
		/** @var Reports $copy */
		$copy = $this->container->mvcFactory->makeTempModel('Reports');
		$copy->findOrFail($report->getId());

		return $copy;
	}

	public function testFoundReportStoresAndReloadsSecurityLevel(): void
	{
		$report = Reports::fromExtensionUpdateFound($this->siteId, 'com_foo', 'Foo', '1.0.0', '1.0.1', 3);
		$report->save();

		$copy = $this->reload($report);

		$this->assertSame(3, $copy->context->get('security'));
		$this->assertSame(ExtensionSecurityLevel::HIGH, $copy->getSecurityLevel());
	}

	public function testLevelZeroIsNotASecurityRelease(): void
	{
		$report = Reports::fromExtensionUpdateInstalled($this->siteId, 'com_foo', 'Foo', '1.0.0', '1.0.1', true, null, 0);
		$report->save();

		$copy = $this->reload($report);

		$this->assertSame(0, $copy->context->get('security'));
		$this->assertNull($copy->getSecurityLevel());
	}

	public function testNullLevelIsStoredAsNull(): void
	{
		$report = Reports::fromExtensionUpdateFound($this->siteId, 'com_foo', 'Foo', '1.0.0', '1.0.1');
		$report->save();

		$copy = $this->reload($report);

		$this->assertNull($copy->context->get('security'));
		$this->assertNull($copy->getSecurityLevel());
	}

	public function testOldStyleRowWithoutTheKeyHasNoLevel(): void
	{
		$report = Reports::fromExtensionUpdateFound($this->siteId, 'com_foo', 'Foo', '1.0.0', '1.0.1');
		$report->context = ['extension' => ['key' => 'com_foo', 'name' => 'Foo'], 'oldVersion' => '1.0.0'];
		$report->save();

		$copy = $this->reload($report);

		$this->assertNull($copy->context->get('security', null));
		$this->assertNull($copy->getSecurityLevel());
	}

	private function renderReportsItem(string $template, Reports $report): string
	{
		$view = new ReportsHtml($this->container);

		return (string) $view->loadAnyTemplate('Reports/' . $template, ['item' => $report]);
	}

	public function testReportsPageShowsLevelForFoundAndInstalled(): void
	{
		$found     = Reports::fromExtensionUpdateFound($this->siteId, 'com_foo', 'Foo', '1.0.0', '1.0.1', 3);
		$installed = Reports::fromExtensionUpdateInstalled($this->siteId, 'com_foo', 'Foo', '1.0.0', '1.0.1', true, null, 3);
		$lang      = $this->container->language;

		$foundHtml     = $this->renderReportsItem('default_ext_update_found', $found);
		$installedHtml = $this->renderReportsItem('default_ext_update_installed', $installed);

		$this->assertStringContainsString(htmlentities($this->badge(ExtensionSecurityLevel::HIGH), ENT_QUOTES, 'UTF-8'), $foundHtml);
		$this->assertStringContainsString(htmlentities($this->badge(ExtensionSecurityLevel::HIGH), ENT_QUOTES, 'UTF-8'), $installedHtml);
		$this->assertStringContainsString(
			htmlentities(
				sprintf(
					$lang->text('PANOPTICON_REPORTS_LBL_EXT_UPDATE_SECURITY_INSTALLED'),
					$lang->text('PANOPTICON_EXTSECURITY_LBL_LEVEL_HIGH')
				), ENT_QUOTES, 'UTF-8'
			),
			$installedHtml
		);
	}

	public function testReportsPageShowsNothingWithoutLevel(): void
	{
		foreach ([null, 0] as $level)
		{
			$found     = Reports::fromExtensionUpdateFound($this->siteId, 'com_foo', 'Foo', '1.0.0', '1.0.1', $level);
			$installed = Reports::fromExtensionUpdateInstalled($this->siteId, 'com_foo', 'Foo', '1.0.0', '1.0.1', true, null, $level);

			$this->assertStringNotContainsString('badge', $this->renderReportsItem('default_ext_update_found', $found));
			$this->assertStringNotContainsString('badge', $this->renderReportsItem('default_ext_update_installed', $installed));
		}
	}

	public function testActionSummaryEmailIncludesLevel(): void
	{
		$found     = Reports::fromExtensionUpdateFound($this->siteId, 'com_foo', 'Foo', '1.0.0', '1.0.1', 4);
		$installed = Reports::fromExtensionUpdateInstalled($this->siteId, 'com_bar', 'Bar', '2.0.0', '2.0.1', true, null, 2);
		$plain     = Reports::fromExtensionUpdateFound($this->siteId, 'com_baz', 'Baz', '3.0.0', '3.0.1', 0);

		$view = new MailtemplatesHtml($this->container);
		$html = (string) $view->loadAnyTemplate(
			'Mailtemplates/mail_action_summary',
			[
				'site'    => $this->container->mvcFactory->makeTempModel('Sites')->findOrFail($this->siteId),
				'records' => [$found, $installed, $plain],
				'start'   => new DateTime('2026-01-01'),
				'end'     => new DateTime('2026-01-31'),
			]
		);

		$this->assertStringContainsString(
			htmlentities($this->badge(ExtensionSecurityLevel::CRITICAL), ENT_QUOTES, 'UTF-8'), $html
		);
		$this->assertStringContainsString(
			htmlentities($this->badge(ExtensionSecurityLevel::MEDIUM), ENT_QUOTES, 'UTF-8'), $html
		);
		$this->assertSame(2, substr_count($html, '🛡️'), 'Only the two security entries show a level');
	}

	public static function summaryTemplateProvider(): array
	{
		return [
			'html' => ['Mailtemplates/mail_scheduled_update_summary'],
			'text' => ['Mailtemplates/mail_scheduled_update_summary.text'],
		];
	}

	/**
	 * @dataProvider summaryTemplateProvider
	 */
	public function testScheduledUpdateSummaryIncludesLevel(string $template): void
	{
		$base = ['author' => 'A', 'author_url' => '', 'type' => 'component'];
		$view = new MailtemplatesHtml($this->container);
		$out  = (string) $view->loadAnyTemplate(
			$template,
			[
				'reportCoreUpdates'      => false,
				'coreUpdates'            => null,
				'reportExtensionUpdates' => true,
				'extensionUpdates'       => [
					$base + ['id' => 11, 'name' => 'SecureThing', 'current' => '1.0', 'new' => '1.1', 'security' => 3],
					$base + ['id' => 12, 'name' => 'PlainThing', 'current' => '1.0', 'new' => '1.1', 'security' => 0],
					$base + ['id' => 13, 'name' => 'OldThing', 'current' => '1.0', 'new' => '1.1'],
				],
				'site'                   => $this->container->mvcFactory->makeTempModel('Site')->findOrFail($this->siteId),
			]
		);

		$this->assertSame(
			1, substr_count($out, htmlentities($this->badge(ExtensionSecurityLevel::HIGH), ENT_QUOTES, 'UTF-8'))
		);
	}
}
