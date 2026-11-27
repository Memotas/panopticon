<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\Controller\Selfupdate;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Model\Selfupdate as SelfupdateModel;

/**
 * gh-1105: Selfupdate::postinstall() passed the success message to Router::route() (as its $rebase
 * argument) instead of setRedirect(), so the message was never shown.
 *
 * @since  2.5.0
 */
class PostinstallSuccessMessageTest extends AbstractSelfupdateTestCase
{
	public function testSuccessfulPostinstallQueuesTheSuccessMessage(): void
	{
		$model = $this->createMock(SelfupdateModel::class);
		$model->expects($this->once())->method('postUpdate');

		$controller = $this->runSelfupdate('postinstall', [], $model);
		$redirect   = $this->pendingRedirect($controller);

		$this->assertSame(
			$this->container->language->text('PANOPTICON_SELFUPDATE_LBL_SUCCESS'),
			$redirect['message'],
			'The success message must be queued with the redirect'
		);
		$this->assertSame('success', $redirect['type']);
		$this->assertStringContainsString('view=selfupdate', (string) $redirect['url']);
	}
}
