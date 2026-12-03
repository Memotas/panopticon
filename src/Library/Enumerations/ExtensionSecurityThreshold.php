<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

namespace Akeeba\Panopticon\Library\Enumerations;

defined('AKEEBA') || die;

/**
 * Minimum security level threshold, used by the auto-update preference and by the list filters.
 *
 * @since  __DEPLOY_VERSION__
 */
enum ExtensionSecurityThreshold: string
{
	case NONE     = 'none';
	case ANY      = 'any';
	case LOW      = 'low';
	case MEDIUM   = 'medium';
	case HIGH     = 'high';
	case CRITICAL = 'critical';

	/**
	 * Minimum security level which meets this threshold. NULL means "never".
	 *
	 * @since  __DEPLOY_VERSION__
	 */
	public function minimumLevel(): ?int
	{
		return match ($this)
		{
			self::NONE => null,
			self::ANY => 0,
			self::LOW => 1,
			self::MEDIUM => 2,
			self::HIGH => 3,
			self::CRITICAL => 4,
		};
	}

	/**
	 * Is this threshold met by the given security level? A NULL level never meets any threshold.
	 *
	 * @since  __DEPLOY_VERSION__
	 */
	public function isMetBy(?int $level): bool
	{
		$minimum = $this->minimumLevel();

		return $level !== null && $minimum !== null && $level >= $minimum;
	}

	/**
	 * Options for the auto-update preference drop-down: value => language key.
	 *
	 * @return  array<string, string>
	 * @since   __DEPLOY_VERSION__
	 */
	public static function preferenceOptions(): array
	{
		return [
			self::NONE->value     => 'PANOPTICON_EXTSECURITY_OPT_PREF_NONE',
			self::ANY->value      => 'PANOPTICON_EXTSECURITY_OPT_PREF_ANY',
			self::LOW->value      => 'PANOPTICON_EXTSECURITY_OPT_PREF_LOW',
			self::MEDIUM->value   => 'PANOPTICON_EXTSECURITY_OPT_PREF_MEDIUM',
			self::HIGH->value     => 'PANOPTICON_EXTSECURITY_OPT_PREF_HIGH',
			self::CRITICAL->value => 'PANOPTICON_EXTSECURITY_OPT_PREF_CRITICAL',
		];
	}

	/**
	 * Options for list filters: value => language key. The empty string means "no filtering".
	 *
	 * @return  array<string, string>
	 * @since   __DEPLOY_VERSION__
	 */
	public static function filterOptions(): array
	{
		return [
			''                    => 'PANOPTICON_EXTSECURITY_OPT_FILTER_ALL',
			self::ANY->value      => 'PANOPTICON_EXTSECURITY_OPT_FILTER_ANY',
			self::LOW->value      => 'PANOPTICON_EXTSECURITY_OPT_FILTER_LOW',
			self::MEDIUM->value   => 'PANOPTICON_EXTSECURITY_OPT_FILTER_MEDIUM',
			self::HIGH->value     => 'PANOPTICON_EXTSECURITY_OPT_FILTER_HIGH',
			self::CRITICAL->value => 'PANOPTICON_EXTSECURITY_OPT_FILTER_CRITICAL',
		];
	}
}
