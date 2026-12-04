<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\Model;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Model\Extupdates;
use Akeeba\Panopticon\Tests\Integration\Controller\AbstractControllerIntegrationTestCase;

/**
 * Pagination of the Extension Updates page, including the "All" page size (limit 0).
 */
class ExtupdatesPagingTest extends AbstractControllerIntegrationTestCase
{
	/** @var int[] */
	private array $siteIds = [];

	protected function setUp(): void
	{
		parent::setUp();

		$this->loginAs((int) $this->createUser(['parameters' => ['acl.panopticon.super' => 1]])->getId());

		$this->siteIds[] = $this->makeSite('pa', 3);
		$this->siteIds[] = $this->makeSite('pb', 4);
		$this->siteIds[] = $this->makeSite('pc', 2);
	}

	private function makeSite(string $prefix, int $count): int
	{
		$list = [];

		for ($i = 1; $i <= $count; $i++)
		{
			$element        = sprintf('%s_%d', $prefix, $i);
			$list[$element] = (object) [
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
				'version'        => (object) ['current' => '1.0.0', 'new' => '1.1.0'],
			];
		}

		return (int) $this->createSite(
			[
				'config' => json_encode(
					[
						'cmsType'    => 'joomla',
						'core'       => ['current' => ['version' => '5.4.1']],
						'extensions' => ['hasUpdates' => 1, 'list' => $list],
					]
				),
			]
		)->getId();
	}

	/**
	 * @return  string[]  "site_id:element" of every item, in the order the model returns them.
	 */
	private function page(bool $ignoreLimits, int $from, int $limit, ?int &$total = null): array
	{
		$model = new Extupdates($this->container);
		$model->setIgnoreRequest(true);

		$items = $model->getExtensions($ignoreLimits, $from, $limit);
		$total = $model->getTotalExtensions();

		return array_values(array_map(fn($e) => $e->site_id . ':' . $e->element, $items));
	}

	/**
	 * @return  string[]  The test sites' items found in a list.
	 */
	private function own(array $items): array
	{
		$own = array_filter(
			$items, fn(string $x) => in_array((int) explode(':', $x)[0], $this->siteIds, true)
		);

		sort($own);

		return array_values($own);
	}

	public function testAllPageSizeReturnsEverything(): void
	{
		$all = $this->page(false, 0, 0, $total);

		$this->assertCount(9, $this->own($all), 'The "All" page size (limit 0) must return every extension update');
		$this->assertCount($total, $all, 'The "All" page size must return as many items as the total count');
	}

	public function testIgnoreLimitsReturnsEverything(): void
	{
		$all = $this->page(true, 10, 2, $total);

		$this->assertCount(9, $this->own($all));
		$this->assertCount($total, $all);
	}

	public function testPagesAreSlicesOfTheFullList(): void
	{
		$all = $this->page(false, 0, 0, $total);

		$this->assertGreaterThanOrEqual(9, $total);

		foreach ([[0, 2], [2, 2], [2, 5], [3, 4], [5, 3], [8, 50], [$total - 1, 5], [$total + 5, 5]] as [$from, $limit])
		{
			$this->assertSame(
				array_slice($all, $from, $limit),
				$this->page(false, $from, $limit, $pageTotal),
				sprintf('Page from=%d limit=%d', $from, $limit)
			);
			$this->assertSame($total, $pageTotal, 'The total must not depend on the page');
		}
	}

	public function testAllPageSizeHonoursTheStartOffset(): void
	{
		$all = $this->page(false, 0, 0);

		$this->assertSame(array_slice($all, 4), $this->page(false, 4, 0));
	}
}
