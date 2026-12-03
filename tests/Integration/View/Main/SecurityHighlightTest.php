<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\View\Main;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Application;
use Akeeba\Panopticon\Model\Site;
use Akeeba\Panopticon\Tests\Integration\Controller\AbstractControllerIntegrationTestCase;
use Akeeba\Panopticon\View\Main\Html as MainHtml;
use Akeeba\Panopticon\View\Main\Json as MainJson;
use Akeeba\Panopticon\View\Sites\Html as SitesHtml;
use Awf\Application\ApplicationServiceProvider;
use Awf\Registry\Registry;

/**
 * Security releases are highlighted on the Sites overview, the dashboard JSON and the site page (gh-1120).
 */
class SecurityHighlightTest extends AbstractControllerIntegrationTestCase
{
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
	}

	private function extension(int $id, string $element, mixed $security): object
	{
		return (object) [
			'extension_id'   => $id,
			'type'           => 'component',
			'element'        => $element,
			'folder'         => '',
			'client_id'      => 1,
			'name'           => $element,
			'author'         => 'Author',
			'authorUrl'      => '',
			'authorEmail'    => '',
			'hasUpdateSites' => true,
			'downloadkey'    => (object) ['supported' => false, 'valid' => false],
			'naughtyUpdates' => null,
			'version'        => (object) ['current' => '1.0.0', 'new' => '1.1.0', 'security' => $security],
		];
	}

	private function siteWith(mixed ...$levels): Site
	{
		$list = [];

		foreach ($levels as $i => $level)
		{
			$list[(string) (100 + $i)] = $this->extension(100 + $i, 'com_ext' . $i, $level);
		}

		$site = $this->createSite(['config' => json_encode(['extensions' => ['list' => $list]])]);

		return $site;
	}

	private function renderOverviewCell(Site $site): string
	{
		$view = new MainHtml($this->container);

		return $view->loadAnyTemplate('Main/site_extensions', ['item' => $site, 'config' => $site->getConfig()]);
	}

	/**
	 * @dataProvider overviewProvider
	 */
	public function testOverviewBadgeColour(array $levels, string $expectedClass, string $unexpectedClass): void
	{
		$html = $this->renderOverviewCell($this->siteWith(...$levels));

		$this->assertStringContainsString('badge ' . $expectedClass, $html);
		$this->assertStringNotContainsString('badge ' . $unexpectedClass, $html);
	}

	public static function overviewProvider(): array
	{
		return [
			'high'        => [[3], 'text-bg-danger', 'text-bg-warning'],
			'medium'      => [[2], 'text-bg-danger', 'text-bg-warning'],
			'null and 0'  => [[null, 0], 'text-bg-warning', 'text-bg-danger'],
		];
	}

	public function testOverviewTooltipMentionsSecurityUpdates(): void
	{
		$html = $this->renderOverviewCell($this->siteWith(3, null));

		$this->assertStringContainsString($this->container->language->plural('PANOPTICON_MAIN_SITES_LBL_EXT_UPGRADE_N', 2) . ', '
			. $this->container->language->plural('PANOPTICON_MAIN_SITES_LBL_EXT_SECURITY_UPGRADE_N', 1), $html);
	}

	public function testJsonCarriesSecurityCount(): void
	{
		$site = $this->siteWith(3, 2, 0, null);

		// The Json view tweaks the output document, which only exists for format=json requests.
		$document = new class {
			public function __call(string $name, array $arguments): static
			{
				return $this;
			}
		};

		$realApplication = $this->container->application;
		$stubClass       = new class(null) extends Application {
			public object $stubDocument;

			public function __construct(?\Awf\Container\Container $container = null)
			{
				// Do not run the real constructor: it would reconfigure the shared container (e.g. its language).
			}

			public function getDocument()
			{
				return $this->stubDocument;
			}
		};
		$application     = $stubClass;
		$application->setContainer($this->container);
		$application->stubDocument = $document;

		unset($this->container['application']);
		$this->container['application'] = $application;

		$view  = new MainJson($this->container);
		$model = $this->container->mvcFactory->makeTempModel('Site');
		$view->setDefaultModel($model);

		$method = new \ReflectionMethod($view, 'onBeforeSites');
		$method->setAccessible(true);

		ob_start();

		try
		{
			$method->invoke($view);
		}
		finally
		{
			$output = ob_get_clean();
			unset($this->container['application']);
			$this->container['application'] = $realApplication;
		}

		$data = json_decode($output, true);

		$this->assertIsArray($data, $output);
		$this->assertNotEmpty($data);

		$rows = array_values(array_filter($data, fn(array $r) => (int) $r['id'] === (int) $site->getId()));

		$this->assertCount(1, $rows);

		$row = $rows[0];

		$this->assertSame(4, $row['extensions']);
		$this->assertSame(2, $row['extensionsSecurity']);
	}

	private function securityText(string $levelKey): string
	{
		$language = $this->container->language;

		return sprintf($language->text('PANOPTICON_EXTSECURITY_LBL_BADGE'), $language->text($levelKey));
	}

	private function renderSitePage(Site $site): string
	{
		$view = new SitesHtml($this->container);

		$set = function (string $name, mixed $value) use ($view): void {
			$property = new \ReflectionProperty($view, $name);
			$property->setAccessible(true);
			$property->setValue($view, $value);
		};

		$set('item', $site);
		$set('siteConfig', $site->getConfig());
		$set('extensions', $site->getExtensionsList());

		return $view->loadAnyTemplate('Sites/item_extensions');
	}

	public function testSitePageBadges(): void
	{
		$html = $this->renderSitePage($this->siteWith(3, 1, null, 0));

		$this->assertMatchesRegularExpression('/badge text-bg-danger">\s*<span[^>]*><\/span>\s*' . preg_quote($this->securityText('PANOPTICON_EXTSECURITY_LBL_LEVEL_HIGH'), '/') . '/', $html);
		$this->assertMatchesRegularExpression('/badge text-bg-warning">\s*<span[^>]*><\/span>\s*' . preg_quote($this->securityText('PANOPTICON_EXTSECURITY_LBL_LEVEL_LOW'), '/') . '/', $html);
		$this->assertSame(
			2,
			preg_match_all('/badge text-bg-(?:danger|warning)">\s*<span class="fa fa-shield-halved"/', $html)
		);
		$this->assertSame(2, substr_count($html, 'extension-row filter-update filter-security'));
	}
}
