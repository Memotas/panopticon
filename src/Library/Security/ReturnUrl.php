<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

namespace Akeeba\Panopticon\Library\Security;

defined('AKEEBA') || die;

use Awf\Uri\Uri;

/**
 * Validation of user-supplied "return URL" values before they are used as a redirection target.
 *
 * AWF's Uri::isInternal() accepts forms which browsers nevertheless follow to another site, e.g.
 * `https:///evil.example/` and `http<TAB>://evil.example/`. This class is stricter, so it keeps Panopticon safe
 * whichever AWF version is installed. It only ever accepts a relative URL, or an absolute http(s) URL with the same
 * scheme, host and port as the current request, and no userinfo.
 *
 * @since  2.5.0
 */
final class ReturnUrl
{
	/**
	 * Is this URL safe to redirect the user to?
	 *
	 * @param   string  $url  The URL to check.
	 *
	 * @return  bool
	 * @since   2.5.0
	 */
	public static function isSafe(string $url): bool
	{
		if ($url === '')
		{
			return false;
		}

		// Control characters, whitespace and DEL: browsers silently strip some of them, changing the URL's meaning.
		// Backslashes: browsers treat them as forward slashes.
		if (preg_match('/[\x00-\x20\x7F\\\\]/', $url))
		{
			return false;
		}

		// Scheme-relative URL
		if (str_starts_with($url, '//'))
		{
			return false;
		}

		$parts = parse_url($url);

		// Malformed, e.g. https:///evil.example/
		if ($parts === false)
		{
			return false;
		}

		$scheme = isset($parts['scheme']) ? strtolower($parts['scheme']) : null;
		$host   = $parts['host'] ?? null;

		if ($scheme !== null && !in_array($scheme, ['http', 'https'], true))
		{
			return false;
		}

		if (isset($parts['user']) || isset($parts['pass']))
		{
			return false;
		}

		if ($scheme !== null || $host !== null)
		{
			if ($host === null || $host === '')
			{
				return false;
			}

			if (!self::sameOrigin($scheme, strtolower($host), $parts['port'] ?? null))
			{
				return false;
			}
		}

		return Uri::isInternal($url);
	}

	/**
	 * Decode a base64 encoded return URL, returning it only if it is safe.
	 *
	 * @param   string|null  $encoded  The base64 encoded URL.
	 * @param   string       $default  Returned when the URL is missing, undecodable or unsafe.
	 *
	 * @return  string
	 * @since   2.5.0
	 */
	public static function fromBase64(?string $encoded, string $default): string
	{
		if ($encoded === null || $encoded === '')
		{
			return $default;
		}

		$url = @base64_decode($encoded);

		if (!is_string($url) || !self::isSafe($url))
		{
			return $default;
		}

		return $url;
	}

	private static function sameOrigin(?string $scheme, string $host, ?int $port): bool
	{
		$current = Uri::getInstance();

		$currentScheme = strtolower((string) ($current->getScheme() ?: 'http'));
		$currentHost   = strtolower((string) $current->getHost());
		$currentPort   = $current->getPort() ?: null;

		$scheme ??= $currentScheme;

		$default = static fn(string $s): int => $s === 'https' ? 443 : 80;

		return $scheme === $currentScheme
			&& $host === $currentHost
			&& ($port ?? $default($scheme)) === ((int) $currentPort ?: $default($currentScheme));
	}
}
