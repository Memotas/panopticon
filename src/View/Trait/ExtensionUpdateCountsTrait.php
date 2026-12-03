<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

namespace Akeeba\Panopticon\View\Trait;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Library\Enumerations\ExtensionSecurityLevel;

/**
 * Counts the extensions with available updates, and those which are security releases.
 *
 * @since  __DEPLOY_VERSION__
 */
trait ExtensionUpdateCountsTrait
{
	/**
	 * Retrieves the number of extensions that have updates available.
	 *
	 * @param   array  $extensions  An array of extension objects.
	 *
	 * @return  int  The number of extensions with available updates.
	 * @since   1.0.6
	 */
	protected function getNumberOfExtensionUpdates(array $extensions): int
	{
		return array_reduce(
			$extensions,
			fn(int $carry, object $item): int => $carry + ($this->extensionHasUpdate($item) ? 1 : 0),
			0
		);
	}

	/**
	 * Retrieves the number of extensions that have a security update available.
	 *
	 * Level 0 (not marked as a security release) does not count; see ExtensionSecurityLevel.
	 *
	 * @param   array  $extensions  An array of extension objects.
	 *
	 * @return  int  The number of extensions with an available security update.
	 * @since   __DEPLOY_VERSION__
	 */
	protected function getNumberOfExtensionSecurityUpdates(array $extensions): int
	{
		return array_reduce(
			$extensions,
			fn(int $carry, object $item): int => $carry + (
				$this->extensionHasUpdate($item)
				&& ExtensionSecurityLevel::fromExtension($item)?->raisesAlert() === true ? 1 : 0
				),
			0
		);
	}

	/**
	 * Does the extension have an update newer than the installed version?
	 *
	 * @param   object  $item  The extension object.
	 *
	 * @return  bool
	 * @since   __DEPLOY_VERSION__
	 */
	private function extensionHasUpdate(object $item): bool
	{
		$current = $item?->version?->current;
		$new     = $item?->version?->new;

		if (empty($new))
		{
			return false;
		}

		return !(empty($current) || version_compare($current, $new, 'ge'));
	}
}
