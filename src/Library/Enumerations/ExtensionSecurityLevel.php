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
 * NULL (no value) is different from NONE (0): NULL means "not a security release / no information", whereas NONE means
 * the developer explicitly marked the update as a security release with level None. Never use truthiness tests on a
 * security level; use `=== null` / `!== null` and integer comparisons.
 *
 * @since  __DEPLOY_VERSION__
 */
enum ExtensionSecurityLevel: int
{
	case NONE     = 0;
	case LOW      = 1;
	case MEDIUM   = 2;
	case HIGH     = 3;
	case CRITICAL = 4;

	/**
	 * Convert an int or numeric string to a security level. Anything else, or an out-of-range value, yields NULL.
	 *
	 * @param   mixed  $value  The raw value
	 *
	 * @return  self|null
	 * @since   __DEPLOY_VERSION__
	 */
	public static function fromMixed(mixed $value): ?self
	{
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
	 * Language key for the bare level name ("None", "Low", ...).
	 *
	 * @since  __DEPLOY_VERSION__
	 */
	public function languageKey(): string
	{
		return match ($this)
		{
			self::NONE => 'PANOPTICON_EXTSECURITY_LBL_LEVEL_NONE',
			self::LOW => 'PANOPTICON_EXTSECURITY_LBL_LEVEL_LOW',
			self::MEDIUM => 'PANOPTICON_EXTSECURITY_LBL_LEVEL_MEDIUM',
			self::HIGH => 'PANOPTICON_EXTSECURITY_LBL_LEVEL_HIGH',
			self::CRITICAL => 'PANOPTICON_EXTSECURITY_LBL_LEVEL_CRITICAL',
		};
	}

	/**
	 * Bootstrap badge class: amber for None, Low, Medium; red for High, Critical.
	 *
	 * @since  __DEPLOY_VERSION__
	 */
	public function badgeClass(): string
	{
		return match ($this)
		{
			self::NONE, self::LOW, self::MEDIUM => 'text-bg-warning',
			self::HIGH, self::CRITICAL => 'text-bg-danger',
		};
	}

	/**
	 * Does this level turn the extension updates badge red in the overview? True for level 1 or higher.
	 *
	 * @since  __DEPLOY_VERSION__
	 */
	public function raisesAlert(): bool
	{
		return $this->value >= 1;
	}
}
