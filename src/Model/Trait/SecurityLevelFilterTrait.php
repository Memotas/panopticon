<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

namespace Akeeba\Panopticon\Model\Trait;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Library\Enumerations\CMSType;
use Akeeba\Panopticon\Library\Enumerations\ExtensionSecurityLevel;
use Akeeba\Panopticon\Library\Enumerations\ExtensionSecurityThreshold;

/**
 * Security level filter for the Extensions and Extension Updates lists.
 *
 * Requires the CmsFamilyFilterSeparatorTrait and a getState() method on the using class.
 *
 * @since  __DEPLOY_VERSION__
 */
trait SecurityLevelFilterTrait
{
	/**
	 * Is the security level filter applicable? It only is when the selected CMS version is empty or a Joomla version.
	 *
	 * The templates use this to decide whether to render the filter, so that they cannot disagree with the model.
	 *
	 * @since  __DEPLOY_VERSION__
	 */
	public function isSecurityFilterApplicable(): bool
	{
		[$fltCmsType] = $this->separateCmsFamilyFilter($this->getState('cmsFamily', null, 'cmd'));

		return empty($fltCmsType) || $fltCmsType === CMSType::JOOMLA->value;
	}

	/**
	 * Get the active security threshold. NULL means the filter is off, unset, invalid or not applicable.
	 *
	 * @since  __DEPLOY_VERSION__
	 */
	public function getActiveSecurityThreshold(): ?ExtensionSecurityThreshold
	{
		if (!$this->isSecurityFilterApplicable())
		{
			return null;
		}

		$threshold = ExtensionSecurityThreshold::tryFrom(
			strtolower((string) $this->getState('security_level', '', 'cmd'))
		);

		return $threshold === ExtensionSecurityThreshold::NONE ? null : $threshold;
	}

	/**
	 * Does the extension's security level meet the threshold?
	 *
	 * @since  __DEPLOY_VERSION__
	 */
	private function meetsSecurityThreshold(object $extension, ExtensionSecurityThreshold $threshold): bool
	{
		return $threshold->isMetBy(ExtensionSecurityLevel::fromExtension($extension)?->value);
	}
}
