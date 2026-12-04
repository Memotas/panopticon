<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Library\Version;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Library\Enumerations\ExtensionSecurityThreshold;

/**
 * Pure decision helper: should a given extension auto-update?
 *
 * Extracted from ExtensionAutoUpdateInfoTrait so the logic can be unit-tested
 * without a container or database.
 *
 * @since 1.1.0
 */
abstract class ExtensionAutoUpdateResolver
{
	/**
	 * Decide what to do about an available extension update.
	 *
	 * The security override beats every version preference, including `none`, but only turns a non-install into an
	 * install. The installed version must still be older than the available one.
	 *
	 * @param   string    $versionPreference   none|email|major|minor|patch (anything else => 'none')
	 * @param   string    $oldVersion          Installed version
	 * @param   string    $newVersion          Available version
	 * @param   int|null  $securityLevel       Security level of the update; NULL if not a security release / unknown
	 * @param   string    $securityPreference  An ExtensionSecurityThreshold value
	 *
	 * @return  string  'none' (do nothing) | 'email' (notify only) | 'update' (install)
	 * @since   __DEPLOY_VERSION__
	 */
	public static function decide(
		string $versionPreference, string $oldVersion, string $newVersion,
		?int $securityLevel = null, string $securityPreference = 'none'
	): string
	{
		// Not actually an upgrade => never do anything.
		if ($oldVersion === '' || $newVersion === '' || version_compare($oldVersion, $newVersion, 'ge'))
		{
			return 'none';
		}

		if (ExtensionSecurityThreshold::tryFrom($securityPreference)?->isMetBy($securityLevel) ?? false)
		{
			return 'update';
		}

		switch ($versionPreference)
		{
			case 'email':
				return 'email';

			case 'major':
				return 'update';

			case 'minor':
				return Version::create($oldVersion)->major() === Version::create($newVersion)->major()
					? 'update' : 'email';

			case 'patch':
				return Version::create($oldVersion)->versionFamily() === Version::create($newVersion)->versionFamily()
					? 'update' : 'email';

			default:
				return 'none';
		}
	}

	/**
	 * Decide whether an extension should auto-update (install), given the applicable preferences.
	 *
	 * @param   string    $preference          none|major|minor|patch (anything else => false)
	 * @param   string    $oldVersion          Installed version
	 * @param   string    $newVersion          Available version
	 * @param   int|null  $securityLevel       Security level of the update; NULL if not a security release / unknown
	 * @param   string    $securityPreference  An ExtensionSecurityThreshold value
	 */
	public static function willAutoUpdate(
		string $preference, string $oldVersion, string $newVersion,
		?int $securityLevel = null, string $securityPreference = 'none'
	): bool
	{
		return self::decide($preference, $oldVersion, $newVersion, $securityLevel, $securityPreference) === 'update';
	}
}
