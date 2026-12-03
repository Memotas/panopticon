<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

namespace Akeeba\Panopticon\Library\Enumerations;

defined('AKEEBA') || die;

/**
 * Security level of an extension update, as declared by the extension developer in the update XML (`<security>`).
 *
 * There is no case for level 0. Joomla stores 0 for updates which are not marked as security releases (see
 * {@see self::fromMixed()}), so Panopticon treats 0 exactly like NULL: "not a security release". A security level is
 * therefore either one of the cases below, or NULL. Never use truthiness tests on a security level; use `=== null` /
 * `!== null`.
 *
 * @since  __DEPLOY_VERSION__
 */
enum ExtensionSecurityLevel: int
{
	case LOW      = 1;
	case MEDIUM   = 2;
	case HIGH     = 3;
	case CRITICAL = 4;

	/**
	 * Convert an int or numeric string to a security level. Anything else, an out-of-range value, and 0, yields NULL.
	 *
	 * Why 0 yields NULL: Joomla 5.4.9+ / 6.2 compute `#__updates.security` in
	 * `Joomla\CMS\Updater\Updater::findHighestSeverity()` as `(int) $update->security`, the highest level among all
	 * available versions newer than the installed one. That `(int)` cast turns a missing `<security>` element into 0.
	 * Therefore, practically every update row on a modern Joomla site reads 0, and 0 cannot be told apart from "not
	 * marked as a security release". Do NOT add a "None" case or make 0 return a level: every update would then look
	 * like a security release.
	 *
	 * @param   mixed  $value  The raw value
	 *
	 * @return  self|null
	 * @since   __DEPLOY_VERSION__
	 */
	public static function fromMixed(mixed $value): ?self
	{
		// tryFrom() returns NULL for 0, since there is no case for it.
		if (is_int($value))
		{
			return self::tryFrom($value);
		}

		if (is_string($value) && preg_match('/^\s*\d+\s*$/', $value))
		{
			return self::tryFrom((int) trim($value));
		}

		if (is_float($value) && is_finite($value) && floor($value) === $value)
		{
			return self::tryFrom((int) $value);
		}

		return null;
	}

	/**
	 * Get the security level of an extension item stored in the site's `extensions.list`.
	 *
	 * Old stored data has no `security` property; this is treated as NULL.
	 *
	 * @param   object  $extension  The extension item
	 *
	 * @return  self|null
	 * @since   __DEPLOY_VERSION__
	 */
	public static function fromExtension(object $extension): ?self
	{
		return self::fromMixed($extension?->version?->security ?? null);
	}

	/**
	 * Language key for the bare level name ("Low", "Medium", ...).
	 *
	 * @since  __DEPLOY_VERSION__
	 */
	public function languageKey(): string
	{
		return match ($this)
		{
			self::LOW => 'PANOPTICON_EXTSECURITY_LBL_LEVEL_LOW',
			self::MEDIUM => 'PANOPTICON_EXTSECURITY_LBL_LEVEL_MEDIUM',
			self::HIGH => 'PANOPTICON_EXTSECURITY_LBL_LEVEL_HIGH',
			self::CRITICAL => 'PANOPTICON_EXTSECURITY_LBL_LEVEL_CRITICAL',
		};
	}

	/**
	 * Bootstrap badge class: amber for Low and Medium; red for High, Critical.
	 *
	 * @since  __DEPLOY_VERSION__
	 */
	public function badgeClass(): string
	{
		return match ($this)
		{
			self::LOW, self::MEDIUM => 'text-bg-warning',
			self::HIGH, self::CRITICAL => 'text-bg-danger',
		};
	}

	/**
	 * Does this level turn the extension updates badge red in the overview? Always true: every case is a security release
	 * (level 1 or higher). Kept for readability; callers may simply test for a non-NULL level.
	 *
	 * @since  __DEPLOY_VERSION__
	 */
	public function raisesAlert(): bool
	{
		return true;
	}
}
