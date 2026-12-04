<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\Task;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Library\Mcp\Tool\ListSiteExtensions;
use Akeeba\Panopticon\Task\UpdateSummaryEmail;
use Akeeba\Panopticon\Tests\Integration\Controller\AbstractControllerIntegrationTestCase;

/**
 * The security level in the Scheduled Update Summary email data and in the MCP list_site_extensions tool (gh-1120).
 */
class SecurityLevelReportingTest extends AbstractControllerIntegrationTestCase
{
	private function makeExtension(int $id, string $name, ?int $security, bool $absent = false): array
	{
		$version = ['current' => '1.0.0', 'new' => '1.1.0'];

		if (!$absent)
		{
			$version['security'] = $security;
		}

		return [
			'extension_id'   => $id,
			'type'           => 'component',
			'element'        => 'com_ext' . $id,
			'folder'         => '',
			'client_id'      => 1,
			'name'           => $name,
			'author'         => 'Author',
			'authorUrl'      => '',
			'authorEmail'    => '',
			'hasUpdateSites' => true,
			'downloadkey'    => ['supported' => false, 'valid' => false],
			'naughtyUpdates' => null,
			'version'        => $version,
		];
	}

	private function makeSite(): \Akeeba\Panopticon\Model\Site
	{
		$this->loginAs((int) $this->createUser(['parameters' => ['acl.panopticon.super' => 1]])->getId());

		return $this->createSite(
			[
				'config' => json_encode(
					[
						'cmsType'    => 'joomla',
						'extensions' => [
							'hasUpdates' => 1,
							'list'       => [
								'1' => $this->makeExtension(1, 'Alpha', 3),
								'2' => $this->makeExtension(2, 'Beta', 0),
								'3' => $this->makeExtension(3, 'Gamma', null),
								'4' => $this->makeExtension(4, 'Delta', null, true),
							],
						],
					]
				),
			]
		);
	}

	public function testUpdateSummaryEmailItemsCarryTheLevel(): void
	{
		$site = $this->makeSite();
		$task = new UpdateSummaryEmail($this->container);

		$ref = new \ReflectionObject($task);
		$ref->getProperty('site')->setValue($task, $site);
		$ref->getMethod('findExtensionUpdates')->invoke($task);

		$items = $ref->getProperty('extensionUpdates')->getValue($task);
		$byName = array_column($items, null, 'name');

		$this->assertCount(4, $items);

		foreach ($items as $item)
		{
			$this->assertArrayHasKey('security', $item);
		}

		$this->assertSame(3, $byName['Alpha']['security']);
		$this->assertNull($byName['Beta']['security'], 'Level 0 is not a security release');
		$this->assertNull($byName['Gamma']['security']);
		$this->assertNull($byName['Delta']['security'], 'Old data without the property');
	}

	public function testMcpListSiteExtensionsReportsTheLevel(): void
	{
		$site   = $this->makeSite();
		$tool   = new ListSiteExtensions($this->container);
		$result = $tool->__invoke((int) $site->getId());
		$byName = array_column($result['extensions'], null, 'name');

		$this->assertSame(3, $byName['Alpha']['security']);
		$this->assertNull($byName['Beta']['security']);
		$this->assertNull($byName['Gamma']['security']);
		$this->assertNull($byName['Delta']['security']);
		$this->assertSame(4, $result['summary']['updates']);
		$this->assertSame(1, $result['summary']['security_updates']);
		$this->assertStringContainsString('security', $tool->getDescription());
	}
}
