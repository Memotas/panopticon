<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\View\Extensions;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Application;
use Akeeba\Panopticon\Controller\Extensions as ExtensionsController;
use Akeeba\Panopticon\Controller\Extupdates as ExtupdatesController;
use Akeeba\Panopticon\Tests\Integration\Controller\AbstractControllerIntegrationTestCase;
use Awf\Application\ApplicationServiceProvider;

/**
 * The security level filter and the security badge on the Extension Updates and Extensions pages (gh-1120).
 */
class SecurityFilterRenderTest extends AbstractControllerIntegrationTestCase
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

		$this->siteId = (int) $this->createSite(
			[
				'config' => json_encode(
					[
						'cmsType'    => 'joomla',
						'core'       => ['current' => ['version' => '5.4.1']],
						'extensions' => [
							'hasUpdates' => 1,
							'list'       => [
								'1' => [
									'extension_id'   => 1,
									'type'           => 'component',
									'element'        => 'com_secure',
									'folder'         => '',
									'client_id'      => 1,
									'name'           => 'Secure Thing',
									'author'         => 'Author',
									'authorUrl'      => '',
									'authorEmail'    => '',
									'hasUpdateSites' => true,
									'downloadkey'    => ['supported' => false, 'valid' => false],
									'naughtyUpdates' => null,
									'version'        => ['current' => '1.0.0', 'new' => '1.1.0', 'security' => 4],
								],
							],
						],
					]
				),
			]
		)->getId();
	}

	public static function pageProvider(): array
	{
		return [
			'Extupdates' => [ExtupdatesController::class],
			'Extensions' => [ExtensionsController::class],
		];
	}

	private function render(string $controllerClass, array $input): string
	{
		$name  = $controllerClass === ExtensionsController::class ? 'Extensions' : 'Extupdates';
		$class = 'Akeeba\\Panopticon\\View\\' . $name . '\\Html';

		// The model state is set directly: it must not depend on request or session state left over by other tests.
		$model = $this->container->mvcFactory->makeTempModel($name);
		$model->setIgnoreRequest(true);
		$model->setState('site_id', $this->siteId);
		$model->setState('limit', 50);

		foreach ($input as $k => $v)
		{
			$model->setState($k, $v);
		}

		$view = new $class($this->container);
		$view->setDefaultModel($model);
		$view->onBeforeMain();

		return (string) $view->loadAnyTemplate($name . '/default');
	}

	private function selectMarker(): string
	{
		return 'name="security_level"';
	}

	/**
	 * @dataProvider pageProvider
	 */
	public function testFilterIsShownWithoutCmsFilterAndForJoomla(string $class): void
	{
		$this->assertStringContainsString($this->selectMarker(), $this->render($class, []));
		$this->assertStringContainsString(
			$this->selectMarker(), $this->render($class, ['cmsFamily' => 'joomla.5.4'])
		);
	}

	/**
	 * @dataProvider pageProvider
	 */
	public function testFilterIsHiddenForWordPress(string $class): void
	{
		$html = $this->render($class, ['cmsFamily' => 'wordpress.6.8', 'security_level' => 'critical']);

		$this->assertStringNotContainsString($this->selectMarker(), $html);
	}

	/**
	 * @dataProvider pageProvider
	 */
	public function testFilterLabelsAreTranslated(string $class): void
	{
		$html = $this->render($class, []);
		$lang = $this->container->language;

		$this->assertStringContainsString(
			htmlentities($lang->text('PANOPTICON_EXTSECURITY_OPT_FILTER_ALL'), ENT_QUOTES, 'UTF-8'), $html
		);
		$this->assertStringContainsString($lang->text('PANOPTICON_EXTSECURITY_LBL_FILTER'), $html);
	}

	/**
	 * @dataProvider pageProvider
	 */
	public function testBadgeAppearsInVersionColumn(string $class): void
	{
		$html  = $this->render($class, []);
		$lang  = $this->container->language;
		$badge = sprintf(
			$lang->text('PANOPTICON_EXTSECURITY_LBL_BADGE'), $lang->text('PANOPTICON_EXTSECURITY_LBL_LEVEL_CRITICAL')
		);

		$this->assertStringContainsString('Secure Thing', $html);
		$this->assertStringContainsString($badge, $html);
	}
}
