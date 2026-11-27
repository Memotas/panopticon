<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\Controller\Selfupdate;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Controller\Selfupdate;
use Akeeba\Panopticon\Model\Selfupdate as SelfupdateModel;
use Akeeba\Panopticon\Tests\Integration\Controller\AbstractControllerIntegrationTestCase;
use Awf\Input\Input;
use Awf\Mvc\Controller;

/**
 * Shared harness for the self-update controller tests.
 *
 * The real self-update model downloads and extracts packages over the whole application, so the
 * tests substitute a mock model (via Controller::setModel()) and read the controller's pending
 * redirect through reflection; Controller::redirect() would exit the process.
 *
 * @since  2.5.0
 */
abstract class AbstractSelfupdateTestCase extends AbstractControllerIntegrationTestCase
{
	protected function setUp(): void
	{
		parent::setUp();

		$admin = $this->createUser(['parameters' => ['acl.panopticon.super' => 1]]);
		$this->loginAs((int) $admin->getId());
	}

	/**
	 * Run a Selfupdate task with the model replaced by $model.
	 *
	 * @param   string               $task   The task to run.
	 * @param   array<string,mixed>  $input  Request parameters. A valid token is added unless 'token' is set.
	 * @param   SelfupdateModel|null $model  The model to inject. NULL uses the real one.
	 *
	 * @return  Selfupdate
	 */
	protected function runSelfupdate(string $task, array $input = [], ?SelfupdateModel $model = null): Selfupdate
	{
		if (!isset($input['token']))
		{
			$input['token'] = $this->csrfToken();
		}

		$originalInput = $this->container->input;
		$newInput      = new Input($input);

		unset($this->container['input']);
		$this->container['input'] = fn() => $newInput;

		try
		{
			$controller = new Selfupdate($this->container);

			if ($model !== null)
			{
				$controller->setModel('selfupdate', $model);
			}

			$controller->execute($task);

			return $controller;
		}
		finally
		{
			unset($this->container['input']);
			$this->container['input'] = fn() => $originalInput;
		}
	}

	/**
	 * Read a protected property of the controller.
	 */
	protected function controllerProperty(Controller $controller, string $name): mixed
	{
		$property = new \ReflectionProperty(Controller::class, $name);
		$property->setAccessible(true);

		return $property->getValue($controller);
	}

	/**
	 * @return  array{url: ?string, message: ?string, type: ?string}
	 */
	protected function pendingRedirect(Controller $controller): array
	{
		return [
			'url'     => $this->controllerProperty($controller, 'redirect'),
			'message' => $this->controllerProperty($controller, 'message'),
			'type'    => $this->controllerProperty($controller, 'messageType'),
		];
	}
}
