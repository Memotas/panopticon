<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Integration\Controller\Security;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Controller\Apitokens;
use Akeeba\Panopticon\Controller\Sites;
use Akeeba\Panopticon\Controller\Users;
use Akeeba\Panopticon\Tests\Integration\Controller\AbstractControllerIntegrationTestCase;
use Akeeba\Panopticon\Tests\Integration\Controller\RedirectCaptureTrait;
use Awf\Input\Input;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Every DataController subclass drops an unsafe `returnurl` before AWF's inherited tasks can follow it.
 */
class ReturnUrlInputGuardTest extends AbstractControllerIntegrationTestCase
{
	use RedirectCaptureTrait;

	protected function setUp(): void
	{
		parent::setUp();

		$user = $this->createUser(['parameters' => ['acl.panopticon.super' => 1]]);
		$this->loginAs((int) $user->getId());
	}

	public static function externalProvider(): array
	{
		return [
			'external'     => ['https://evil.example/phish'],
			'triple slash' => ['https:///evil.example/phish'],
			'scheme-less'  => ['//evil.example/phish'],
			'javascript'   => ['javascript:alert(1)'],
		];
	}

	public static function controllerProvider(): array
	{
		return [
			'apitokens' => [Apitokens::class, 'apitokens'],
			'users'     => [Users::class, 'users'],
		];
	}

	public static function externalPerControllerProvider(): array
	{
		$cases = [];

		foreach (self::controllerProvider() as $name => [$class, $view])
		{
			foreach (self::externalProvider() as $label => [$url])
			{
				$cases[$name . ': ' . $label] = [$class, $view, $url];
			}
		}

		return $cases;
	}

	#[DataProvider('externalPerControllerProvider')]
	public function testCancelDoesNotFollowExternalReturnUrl(string $class, string $view, string $url): void
	{
		$controller = $this->dispatch(
			$class, 'cancel', ['view' => $view, 'task' => 'cancel', 'returnurl' => base64_encode($url)]
		);

		$target = (string) $this->pendingRedirect($controller);

		$this->assertNotSame('', $target);
		$this->assertStringNotContainsString('evil.example', $target);
		$this->assertStringNotContainsString('javascript', $target);
		$this->assertStringContainsStringIgnoringCase('view=' . $view, $target);
	}

	#[DataProvider('controllerProvider')]
	public function testCancelFollowsInternalReturnUrl(string $class, string $view): void
	{
		$controller = $this->dispatch(
			$class, 'cancel', ['view' => $view, 'task' => 'cancel', 'returnurl' => base64_encode('index.php?view=main')]
		);

		$this->assertSame('index.php?view=main', $this->pendingRedirect($controller));
	}

	/**
	 * AWF keeps the GET and POST parts of the input separate; both must be cleaned.
	 */
	#[DataProvider('externalProvider')]
	public function testGetAndPostPartsAreCleaned(string $url): void
	{
		$encoded = base64_encode($url);
		$input   = new Input(['view' => 'apitokens', 'task' => 'cancel', 'returnurl' => $encoded]);

		// Input::__get() caches the GET and POST parts in a protected array; seed it through reflection.
		$reflection = new \ReflectionProperty(Input::class, 'inputs');
		$reflection->setAccessible(true);
		$reflection->setValue(
			$input, ['get' => new Input(['returnurl' => $encoded]), 'post' => new Input(['returnurl' => $encoded])]
		);

		$originalInput = $this->container->input;
		unset($this->container['input']);
		$this->container['input'] = fn() => $input;

		try
		{
			$controller = new Sites($this->container);
			$controller->execute('cancel');
		}
		finally
		{
			unset($this->container['input']);
			$this->container['input'] = fn() => $originalInput;
		}

		$this->assertSame('', $input->getBase64('returnurl', ''));
		$this->assertSame('', $input->get->getBase64('returnurl', ''));
		$this->assertSame('', $input->post->getBase64('returnurl', ''));
	}

	public function testHiddenFieldSourceIsEmptiedForTemplates(): void
	{
		// ViewTemplates/Sites/form.blade.php and dlkey.blade.php copy $this->input->getBase64('returnurl') into a
		// hidden field. After the guard ran, they must see nothing.
		$controller = $this->dispatch(
			Sites::class, 'cancel', ['view' => 'sites', 'task' => 'cancel', 'returnurl' => base64_encode('https://evil.example/')]
		);

		$property = new \ReflectionProperty(\Awf\Mvc\Controller::class, 'input');
		$property->setAccessible(true);

		$this->assertSame('', $property->getValue($controller)->getBase64('returnurl', ''));
	}
}
