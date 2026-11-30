<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\CliCommand;

defined('AKEEBA') || die;

use Akeeba\Panopticon\CliCommand\GroupAdd;
use Akeeba\Panopticon\CliCommand\UserAdd;
use Akeeba\Panopticon\CliCommand\UserCreate;
use Akeeba\Panopticon\Tests\AbstractIntegrationTestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * user:create, user:add and group:add must exit with 0 when they succeed, and with a non-zero code (and an error
 * message) when they fail. The success check must not depend on the return value of AWF's saveUser(), which is void.
 *
 * @since 2.5.0
 */
class UserAndGroupExitCodeTest extends AbstractIntegrationTestCase
{
	protected function setUp(): void
	{
		parent::setUp();

		// Skip the live haveibeenpwned.com call; it is irrelevant to what is being tested.
		$this->container->appConfig->set('password_hibp', 0);
	}

	public function testUserCreateSucceeds(): void
	{
		$username = $this->randomUsername();
		$tester   = $this->makeTester(new UserCreate(), 'user:create');

		$exitCode = $tester->execute($this->userOptions($username), ['interactive' => false]);

		$this->assertSame(Command::SUCCESS, $exitCode, $tester->getDisplay());
		$this->assertStringContainsString('Successfully saved user', $tester->getDisplay());

		$user = $this->container->userManager->getUserByUsername($username);
		$this->assertNotEmpty($user);
		$this->assertTrue($user->getPrivilege('panopticon.super'));
	}

	public function testUserCreateFailsForExistingUserWithoutOverwrite(): void
	{
		$username = $this->randomUsername();
		$tester   = $this->makeTester(new UserCreate(), 'user:create');

		$this->assertSame(Command::SUCCESS, $tester->execute($this->userOptions($username), ['interactive' => false]));
		$this->assertSame(Command::FAILURE, $tester->execute($this->userOptions($username), ['interactive' => false]));
		$this->assertStringContainsString('already exists', $tester->getDisplay());
	}

	public function testUserAddSucceeds(): void
	{
		$username = $this->randomUsername();
		$tester   = $this->makeTester(new UserAdd(), 'user:add');

		$exitCode = $tester->execute(
			$this->userOptions($username) + ['--permission' => ['panopticon.view']],
			['interactive' => false]
		);

		$this->assertSame(Command::SUCCESS, $exitCode, $tester->getDisplay());
		$this->assertStringContainsString('Successfully saved user', $tester->getDisplay());

		$user = $this->container->userManager->getUserByUsername($username);
		$this->assertNotEmpty($user);
		$this->assertTrue($user->getPrivilege('panopticon.view'));
	}

	public function testUserAddFailsForExistingUserWithoutOverwrite(): void
	{
		$username = $this->randomUsername();
		$tester   = $this->makeTester(new UserAdd(), 'user:add');

		$this->assertSame(Command::SUCCESS, $tester->execute($this->userOptions($username), ['interactive' => false]));
		$this->assertSame(Command::FAILURE, $tester->execute($this->userOptions($username), ['interactive' => false]));
		$this->assertStringContainsString('already exists', $tester->getDisplay());
	}

	public function testGroupAddSucceeds(): void
	{
		$title  = 'Test group ' . bin2hex(random_bytes(4));
		$tester = $this->makeTester(new GroupAdd(), 'group:add');

		$exitCode = $tester->execute(
			['--title' => $title, '--privilege' => ['panopticon.view']],
			['interactive' => false]
		);

		$this->assertSame(Command::SUCCESS, $exitCode, $tester->getDisplay());
		$this->assertStringContainsString('Successfully saved group', $tester->getDisplay());

		$model = $this->container->mvcFactory->makeTempModel('Groups');
		$model->setState('search', $title);
		$this->assertCount(1, $model->get(true)->filter(fn($x) => $x->title === $title));
	}

	public function testGroupAddFailsForExistingGroupWithoutOverwrite(): void
	{
		$title  = 'Test group ' . bin2hex(random_bytes(4));
		$tester = $this->makeTester(new GroupAdd(), 'group:add');
		$input  = ['--title' => $title, '--privilege' => ['panopticon.view']];

		$this->assertSame(Command::SUCCESS, $tester->execute($input, ['interactive' => false]));
		$this->assertSame(Command::FAILURE, $tester->execute($input, ['interactive' => false]));
		$this->assertStringContainsString('already exists', $tester->getDisplay());
	}

	private function makeTester(Command $command, string $name): CommandTester
	{
		$application = new Application('Akeeba Panopticon CLI', 'test');
		$application->setAutoExit(false);
		$application->add($command);

		return new CommandTester($application->find($name));
	}

	private function randomUsername(): string
	{
		return 'testuser_' . bin2hex(random_bytes(4));
	}

	private function userOptions(string $username): array
	{
		return [
			'--username' => $username,
			'--password' => 'Tst_' . bin2hex(random_bytes(12)),
			'--email'    => $username . '@example.invalid',
		];
	}
}
