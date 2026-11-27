<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

namespace Akeeba\Panopticon\Controller\Trait;

use Akeeba\Panopticon\Library\Security\ReturnUrl;
use Awf\Input\Input;

defined('AKEEBA') || die;

/**
 * Drops an unsafe `returnurl` from the request input before an AWF DataController can act on it.
 *
 * The inherited AWF tasks (edit, apply, save, savenew, cancel, copy, publish, remove, ordering…) base64-decode the
 * `returnurl` input and redirect to it. Removing an unsafe value up front makes them use their own default targets.
 * The same removal stops form templates from copying a hostile `returnurl` into a hidden field.
 *
 * Every controller extending {@see \Awf\Mvc\DataController} must use this trait and call
 * {@see self::guardReturnUrlInput()} at the start of its `execute()`, before `parent::execute()`. This is enforced by
 * the architecture test `SafeReturnUrlUsageTest`.
 *
 * @since  2.5.0
 */
trait SafeReturnUrlTrait
{
	/**
	 * Remove the `returnurl` input value unless it is a base64 encoded URL which is safe to redirect to.
	 *
	 * The value is checked wherever it lives: the request input, and its GET and POST parts, which AWF keeps apart.
	 *
	 * @return  void
	 * @since   2.5.0
	 */
	protected function guardReturnUrlInput(): void
	{
		$input = $this->input ?? null;

		if (!$input instanceof Input)
		{
			return;
		}

		$this->guardReturnUrlIn($input);

		foreach (['get', 'post'] as $part)
		{
			$sub = $input->{$part};

			if ($sub instanceof Input)
			{
				$this->guardReturnUrlIn($sub);
			}
		}
	}

	/**
	 * @param   Input  $input  The input object to clean up.
	 *
	 * @return  void
	 */
	private function guardReturnUrlIn(Input $input): void
	{
		$data = $input->getData();

		if (!array_key_exists('returnurl', $data))
		{
			return;
		}

		$value = $data['returnurl'];

		// An empty value redirects nowhere. Anything else must decode to a safe URL.
		if ($value === '' || $value === null)
		{
			return;
		}

		if (is_string($value) && ReturnUrl::fromBase64((string) $input->getBase64('returnurl', ''), '') !== '')
		{
			return;
		}

		unset($data['returnurl']);
		$input->setData($data);
	}
}
