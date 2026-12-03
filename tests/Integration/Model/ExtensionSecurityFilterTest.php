<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\Model;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Model\Extensions;
use Akeeba\Panopticon\Model\Extupdates;
use Akeeba\Panopticon\Tests\Integration\Controller\AbstractControllerIntegrationTestCase;

/**
 * The security level filter of the Extension Updates and Extensions pages (gh-1120).
 */
class ExtensionSecurityFilterTest extends AbstractControllerIntegrationTestCase
{
	/** @var array<string, int> Site IDs: joomla1, joomla2, wordpress */
	private array $sites = [];

	protected function setUp(): void
	{
		parent::setUp();

		$this->loginAs((int) $this->createUser(['parameters' => ['acl.panopticon.super' => 1]])->getId());

		$this->sites['joomla1']   = $this->makeSite('joomla', [
			$this->ext('a_null', null), $this->ext('a_zero', 0), $this->ext('a_two', 2), $this->ext('a_four', 4),
			$this->ext('a_stale', 4, false),
		]);
		$this->sites['joomla2']   = $this->makeSite('joomla', [
			$this->ext('b_one', 1), $this->ext('b_three', 3),
		]);
		$this->sites['wordpress'] = $this->makeSite('wordpress', [
			$this->ext('w_null', null), $this->ext('w_also_null', null),
		]);
	}

	private function ext(string $element, mixed $security, bool $hasUpdate = true): object
	{
		return (object) [
			'extension_id'   => $element,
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
			'version'        => (object) [
				'current'  => '1.0.0',
				'new'      => $hasUpdate ? '1.1.0' : '1.0.0',
				'security' => $security,
			],
		];
	}

	private function makeSite(string $cmsType, array $extensions): int
	{
		$list = [];

		foreach ($extensions as $ext)
		{
			$list[$ext->element] = $ext;
		}

		return (int) $this->createSite(
			[
				'config' => json_encode(
					[
						'cmsType'    => $cmsType,
						'core'       => ['current' => ['version' => $cmsType === 'joomla' ? '5.4.1' : '6.8.1']],
						'extensions' => ['hasUpdates' => 1, 'list' => $list],
					]
				),
			]
		)->getId();
	}

	/**
	 * @return  string[]  Sorted element names of the own sites' extensions returned by the model.
	 */
	private function elements(string $modelClass, array $state): array
	{
		/** @var Extupdates|Extensions $model */
		$model = new $modelClass($this->container);
		$model->setIgnoreRequest(true);

		foreach ($state as $k => $v)
		{
			$model->setState($k, $v);
		}

		$own = array_values($this->sites);
		$out = [];

		foreach ($model->getExtensions(false, 0, 100000) as $e)
		{
			if (in_array((int) $e->site_id, $own, true))
			{
				$out[] = $e->element;
			}
		}

		sort($out);

		return $out;
	}

	public static function modelProvider(): array
	{
		return [
			'Extupdates' => [Extupdates::class, ['a_stale']],
			'Extensions' => [Extensions::class, []],
		];
	}

	/**
	 * @dataProvider modelProvider
	 */
	public function testEmptyFilterReturnsEverything(string $class, array $noUpdate): void
	{
		$all = ['a_four', 'a_null', 'a_two', 'a_zero', 'b_one', 'b_three', 'w_also_null', 'w_null'];

		if (!empty($noUpdate))
		{
			$expected = $all;
		}
		else
		{
			$expected = array_merge($all, ['a_stale']);
			sort($expected);
		}

		$this->assertSame($expected, $this->elements($class, []));
		$this->assertSame($expected, $this->elements($class, ['security_level' => '']));
	}

	/**
	 * @dataProvider modelProvider
	 */
	public function testThresholds(string $class): void
	{
		$this->assertSame(
			['a_four', 'a_two', 'b_one', 'b_three'], $this->elements($class, ['security_level' => 'low'])
		);
		$this->assertSame(
			['a_four', 'a_two', 'b_three'], $this->elements($class, ['security_level' => 'medium'])
		);
		$this->assertSame(['a_four', 'b_three'], $this->elements($class, ['security_level' => 'high']));
		$this->assertSame(['a_four'], $this->elements($class, ['security_level' => 'critical']));
	}

	/**
	 * @dataProvider modelProvider
	 */
	public function testNoUpdateExtensionIsNeverReturned(string $class): void
	{
		$this->assertNotContains('a_stale', $this->elements($class, ['security_level' => 'critical']));
		$this->assertNotContains('a_stale', $this->elements($class, ['security_level' => 'low']));
	}

	/**
	 * @dataProvider modelProvider
	 */
	public function testFilterIsIgnoredForWordPress(string $class): void
	{
		$plain = $this->elements($class, ['cmsFamily' => 'wordpress.6.8']);

		$this->assertSame(['w_also_null', 'w_null'], $plain);
		$this->assertSame(
			$plain, $this->elements($class, ['cmsFamily' => 'wordpress.6.8', 'security_level' => 'critical'])
		);
	}

	/**
	 * @dataProvider modelProvider
	 */
	public function testNoneAnyAndBogusBehaveLikeEmpty(string $class): void
	{
		$expected = $this->elements($class, []);

		foreach (['none', 'any', 'bogus', 'NONE'] as $value)
		{
			$this->assertSame($expected, $this->elements($class, ['security_level' => $value]), $value);
		}
	}

	/**
	 * @dataProvider modelProvider
	 */
	public function testApplicability(string $class): void
	{
		$applicable = function (array $state) use ($class): bool
		{
			$model = new $class($this->container);
			$model->setIgnoreRequest(true);

			foreach ($state as $k => $v)
			{
				$model->setState($k, $v);
			}

			return $model->isSecurityFilterApplicable();
		};

		$this->assertTrue($applicable([]));
		$this->assertTrue($applicable(['cmsFamily' => 'joomla.5.4']));
		$this->assertTrue($applicable(['cmsFamily' => '5.4']));
		$this->assertFalse($applicable(['cmsFamily' => 'wordpress.6.8']));
	}
}
