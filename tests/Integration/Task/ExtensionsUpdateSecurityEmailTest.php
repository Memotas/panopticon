<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\Task;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Model\Mailtemplates;
use Akeeba\Panopticon\Model\Site;
use Akeeba\Panopticon\Task\ExtensionsUpdate;
use Akeeba\Panopticon\Tests\AbstractIntegrationTestCase;

/**
 * The "update found" email of an extension uses the security template when the update has a security level.
 *
 * ExtensionsUpdate::getUpdateEmailData() builds the mail queue item data for enqueueUpdateEmail(), without queueing
 * anything, so it can be tested directly.
 *
 * @since  __DEPLOY_VERSION__
 */
class ExtensionsUpdateSecurityEmailTest extends AbstractIntegrationTestCase
{
	public function testSecurityLevelThreeUsesTheSecurityTemplate(): void
	{
		$data = $this->getEmailData(3);

		$this->assertSame('extension_security_update_found', $data->get('template'));

		$variables = (array) $data->get('email_variables');

		$this->assertSame('High', $variables['SECURITY_LEVEL']);
		$this->assertSame('Test Extension', $variables['EXTENSION_NAME']);
		$this->assertSame('1.0.0', $variables['OLD_VERSION']);
		$this->assertSame('1.0.1', $variables['NEW_VERSION']);

		$byLanguage = (array) $data->get('email_variables_by_lang');

		$this->assertNotEmpty($byLanguage);
		$this->assertSame('High', ((array) $byLanguage['en-GB'])['SECURITY_LEVEL']);
		$this->assertArrayHasKey('de-DE', $byLanguage);
		$this->assertSame('Hoch', ((array) $byLanguage['de-DE'])['SECURITY_LEVEL']);

		foreach ($byLanguage as $lang => $langVariables)
		{
			$this->assertNotSame('', ((array) $langVariables)['SECURITY_LEVEL'], $lang);
			$this->assertStringStartsNotWith('PANOPTICON_', ((array) $langVariables)['SECURITY_LEVEL'], $lang);
		}
	}

	public function testLevelZeroIsNotASecurityRelease(): void
	{
		$data = $this->getEmailData(0);

		$this->assertSame('extension_update_found', $data->get('template'));
		$this->assertArrayNotHasKey('SECURITY_LEVEL', (array) $data->get('email_variables'));
		$this->assertEmpty($data->get('email_variables_by_lang'));
	}

	public function testNullOrAbsentLevelUsesTheNormalTemplate(): void
	{
		foreach ([null, 'absent'] as $level)
		{
			$data = $this->getEmailData($level);

			$this->assertSame('extension_update_found', $data->get('template'));
			$this->assertArrayNotHasKey('SECURITY_LEVEL', (array) $data->get('email_variables'));
			$this->assertEmpty($data->get('email_variables_by_lang'));
		}
	}

	public function testNullExtensionUsesTheNormalTemplate(): void
	{
		$data = (new ExtensionsUpdate($this->container))->getUpdateEmailData($this->makeSite(), null);

		$this->assertSame('extension_update_found', $data->get('template'));
	}

	public function testSecurityTemplateIsSelectableAndInstalled(): void
	{
		$this->assertArrayHasKey('extension_security_update_found', Mailtemplates::getMailTypeOptions());

		$db    = $this->container->db;
		$query = $db->getQuery(true)
			->select('COUNT(*)')
			->from($db->quoteName('#__mailtemplates'))
			->where($db->quoteName('type') . ' = ' . $db->quote('extension_security_update_found'));

		$this->assertSame(1, (int) $db->setQuery($query)->loadResult());
	}

	private function getEmailData(int|string|null $securityLevel): \Awf\Registry\Registry
	{
		$version = (object) ['current' => '1.0.0', 'new' => '1.0.1'];

		if ($securityLevel !== 'absent')
		{
			$version->security = $securityLevel;
		}

		$extension = (object) [
			'name'        => 'Test Extension',
			'type'        => 'component',
			'description' => 'A test',
			'author'      => 'Someone',
			'version'     => $version,
		];

		return (new ExtensionsUpdate($this->container))->getUpdateEmailData($this->makeSite(), $extension);
	}

	private function makeSite(): Site
	{
		/** @var Site $site */
		$site = $this->container->mvcFactory->makeTempModel('Site');
		$site->bind(
			[
				'id'     => 999999,
				'name'   => 'Security Mail Test Site',
				'url'    => 'https://www.example.com/api',
				'config' => '{}',
			]
		);

		return $site;
	}
}
