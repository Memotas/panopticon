<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\Controller\Sites;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Controller\Sites;
use Akeeba\Panopticon\Exception\AccessDenied;
use Akeeba\Panopticon\Tests\Integration\Controller\AbstractControllerIntegrationTestCase;
use Awf\Input\Input;

/**
 * The `read` task of the Sites controller opens a site's overview page. Its ACL entry is `*`, so the per-site
 * check lives in Sites::onBeforeRead(). Any logged-in user used to be able to open any site.
 */
class ReadAccessTest extends AbstractControllerIntegrationTestCase
{
	/**
	 * Run only the onBeforeRead() gate (not the page rendering) for the given site and current user.
	 */
	private function runReadGate(int $siteId): bool
	{
		$originalInput = $this->container->input;
		$newInput      = new Input(['view' => 'site', 'task' => 'read', 'id' => $siteId]);

		unset($this->container['input']);
		$this->container['input'] = fn() => $newInput;

		try
		{
			$controller = new Sites($this->container);
			$method     = new \ReflectionMethod($controller, 'onBeforeRead');
			$method->setAccessible(true);

			return (bool) $method->invoke($controller);
		}
		finally
		{
			unset($this->container['input']);
			$this->container['input'] = fn() => $originalInput;
		}
	}

	public function testUserWithoutPrivilegesIsDeniedReadingSomeoneElsesSite(): void
	{
		$site     = $this->createSite();
		$intruder = $this->createUser();
		$this->loginAs((int) $intruder->getId());

		$this->expectException(AccessDenied::class);
		$this->runReadGate((int) $site->getId());
	}

	public function testUserWithOnlyEditownIsDeniedReadingSomeoneElsesSite(): void
	{
		$site = $this->createSite();
		$user = $this->createUser(['parameters' => ['acl.panopticon.editown' => 1]]);
		$this->loginAs((int) $user->getId());

		$this->expectException(AccessDenied::class);
		$this->runReadGate((int) $site->getId());
	}

	public function testUserWithViewPrivilegeMayReadSite(): void
	{
		$site   = $this->createSite();
		$reader = $this->createUser(['parameters' => ['acl.panopticon.view' => 1]]);
		$this->loginAs((int) $reader->getId());

		$this->assertTrue($this->runReadGate((int) $site->getId()));
	}

	public function testSuperUserMayReadAnySite(): void
	{
		$site  = $this->createSite();
		$super = $this->createUser(['parameters' => ['acl.panopticon.super' => 1]]);
		$this->loginAs((int) $super->getId());

		$this->assertTrue($this->runReadGate((int) $site->getId()));
	}

	public function testCreatorMayReadOwnSiteWithoutViewPrivilege(): void
	{
		// The Browse page lists a user's own sites even without `view`; opening them must work too.
		$owner = $this->createUser();
		$site  = $this->createSite(['created_by' => (int) $owner->getId()]);
		$this->loginAs((int) $owner->getId());

		$this->assertTrue($this->runReadGate((int) $site->getId()));
	}

	public function testReadTaskDispatchDeniesUnprivilegedUserWith403(): void
	{
		$site     = $this->createSite();
		$intruder = $this->createUser();
		$this->loginAs((int) $intruder->getId());

		try
		{
			$this->dispatch(Sites::class, 'read', ['view' => 'site', 'id' => (int) $site->getId()]);
			$this->fail('Expected a 403');
		}
		catch (AccessDenied $e)
		{
			$this->assertSame(403, $e->getCode());
		}
	}
}
