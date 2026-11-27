<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

namespace Akeeba\Panopticon\Library\Error;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Factory;
use ReflectionObject;
use Throwable;

/**
 * Builds the redacted, JSON-serialisable error report shown in the "JSON" tab of the exception page.
 *
 * Users are asked to attach this report to public GitHub issues, so everything which could be a secret is replaced
 * with "[redacted]" (keys are kept, so we can still see which data existed). Nothing which can hold credentials is
 * collected in the first place: the application configuration, environment variables and the full $_SERVER array are
 * never read, and the arguments of stack frames are dropped.
 *
 * This code runs while handling an uncaught exception, possibly before the application has booted. It must never
 * throw, and it does not depend on the language system, the container being complete, or any Panopticon service.
 *
 * @since  2.5.0
 */
final class ErrorReport
{
	/**
	 * The replacement for any redacted value.
	 */
	public const REDACTED = '[redacted]';

	/**
	 * Names of values which are secret: case-insensitive substrings of an array key or header name.
	 */
	private const SECRET_KEY_PATTERN = '/token|secret|passw|pwd|passphrase|key|nonce|csrf|auth|cookie|credential|salt|'
	                                   . 'signature|session|sess|otp|mfa|dsn|bearer|jwt|private|cvv|pin$/i';

	/**
	 * A string which looks like a token: a long run of letters, digits, underscores and dashes.
	 */
	private const TOKEN_VALUE_PATTERN = '/^[A-Za-z0-9_\-]{20,}$/';

	/**
	 * Build the report array.
	 *
	 * @param   array   $exceptions  The result of exceptionCascade(), outermost exception first.
	 * @param   array   $logs        Log lines, if a debug logger is available.
	 * @param   string  $output      The output content that was buffered when the exception happened.
	 * @param   array   $environment The result of collectEnvironment().
	 *
	 * @return  array
	 */
	public static function build(array $exceptions, array $logs, string $output, array $environment): array
	{
		return [
			'generator'  => 'Akeeba Panopticon error report',
			'created'    => gmdate('Y-m-d\TH:i:s\Z'),
			'exceptions' => array_map([self::class, 'normaliseException'], array_values($exceptions)),
			'logs'       => array_map([self::class, 'normaliseLog'], array_values($logs)),
			'output'     => self::scrubString($output),
			'environment' => $environment,
		];
	}

	/**
	 * Convert a Symfony FlattenException into the list of exceptions build() expects: the exception itself, followed
	 * by every previous exception in the cascade.
	 *
	 * @param   object  $exception  A \Symfony\Component\ErrorHandler\Exception\FlattenException
	 *
	 * @return  array
	 */
	public static function exceptionCascade(object $exception): array
	{
		$ret = [];

		foreach (array_merge([$exception], $exception->getAllPrevious()) as $e)
		{
			$ret[] = [
				'class'   => $e->getClass(),
				'message' => $e->getMessage(),
				'code'    => $e->getCode(),
				'file'    => $e->getFile(),
				'line'    => $e->getLine(),
				'trace'   => $e->getTrace(),
			];
		}

		return $ret;
	}

	/**
	 * Convert the report array to pretty-printed JSON. Always returns valid JSON.
	 *
	 * @param   array  $report  The report, see build().
	 *
	 * @return  string
	 */
	public static function toJson(array $report): string
	{
		$flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
		         | JSON_PARTIAL_OUTPUT_ON_ERROR;

		$json = json_encode($report, $flags);

		return $json === false ? '{}' : $json;
	}

	/**
	 * Collect the environment information, with secrets redacted. Never throws.
	 *
	 * @return  array
	 */
	public static function collectEnvironment(): array
	{
		return [
			'system'  => self::collectSystem(),
			'request' => self::collectRequest(),
			'session' => self::collectSession(),
			'php'     => self::collectPhpSettings(),
			'extensions' => self::collectExtensions(),
		];
	}

	/**
	 * Redact an array (recursively): values with a secret-looking key, and token-looking strings, are replaced.
	 *
	 * Array keys which themselves look like a token (AWF accepts the anti-CSRF token as a parameter *name*, e.g.
	 * `&0123abcd...=1`) are replaced too.
	 *
	 * @param   array  $data         The data to redact.
	 * @param   bool   $redactAll    Redact every value, e.g. for cookies.
	 * @param   int    $depth        Recursion guard.
	 *
	 * @return  array
	 */
	public static function redact(array $data, bool $redactAll = false, int $depth = 0): array
	{
		$ret = [];

		foreach ($data as $key => $value)
		{
			$key = (string) $key;

			if (self::looksLikeTokenValue($key))
			{
				$key   = '[redacted key]';
				$value = self::REDACTED;
			}

			if ($redactAll || self::isSecretKey($key))
			{
				$ret[$key] = self::REDACTED;

				continue;
			}

			if (is_array($value))
			{
				$ret[$key] = $depth > 10 ? '[too deep]' : self::redact($value, false, $depth + 1);
			}
			elseif (is_string($value))
			{
				$ret[$key] = self::looksLikeTokenValue($value) ? self::REDACTED : self::scrubString($value);
			}
			elseif (is_scalar($value) || $value === null)
			{
				$ret[$key] = $value;
			}
			elseif (is_object($value))
			{
				$ret[$key] = '[object ' . get_class($value) . ']';
			}
			else
			{
				$ret[$key] = '[' . gettype($value) . ']';
			}
		}

		return $ret;
	}

	/**
	 * Does this array key or header name hold a secret?
	 */
	public static function isSecretKey(string $key): bool
	{
		return (bool) preg_match(self::SECRET_KEY_PATTERN, $key);
	}

	/**
	 * Does this string look like a token, e.g. a session ID or an anti-CSRF token?
	 */
	public static function looksLikeTokenValue(string $value): bool
	{
		return (bool) preg_match(self::TOKEN_VALUE_PATTERN, $value)
		       // Ordinary words, class names and paths are not tokens: tokens mix letters and digits.
		       && preg_match('/\d/', $value) && preg_match('/[A-Za-z]/', $value);
	}

	/**
	 * Remove inline secrets from free text such as exception messages and log lines: `password=foo`,
	 * `"token": "foo"`, `Authorization: Bearer foo`, and the user:password part of URLs.
	 */
	public static function scrubString(string $text): string
	{
		$redacted = self::REDACTED;

		// scheme://user:password@host
		$text = preg_replace('#([a-z][a-z0-9+.\-]*://)[^/\s:@]+:[^/\s@]+@#i', '$1' . $redacted . '@', $text) ?? $text;

		// Authorization: Bearer xxx / Basic xxx
		$text = preg_replace('/\b(Bearer|Basic)\s+[A-Za-z0-9+\/=_\-.]+/i', '$1 ' . $redacted, $text) ?? $text;

		// key=value, key: value, "key": "value" for secret-looking key names
		$text = preg_replace_callback(
			'/(["\']?)([A-Za-z0-9_.\-]*(?:token|secret|passw|pwd|passphrase|apikey|api[_-]key|nonce|csrf|credential|dsn)'
			. '[A-Za-z0-9_.\-]*)\1(\s*[=:]\s*)(["\']?)[^\s"\'&,;]+\4/i',
			fn(array $m) => $m[1] . $m[2] . $m[1] . $m[3] . $m[4] . $redacted . $m[4],
			$text
		) ?? $text;

		return $text;
	}

	/**
	 * Reduce a request URI to something safe to publish: secret-looking query parameters are redacted.
	 */
	public static function redactUri(string $uri): string
	{
		$parts = explode('?', $uri, 2);

		if (count($parts) < 2)
		{
			return self::scrubString($uri);
		}

		parse_str($parts[1], $query);

		return self::scrubString($parts[0]) . '?' . http_build_query(self::redact($query), '', '&', PHP_QUERY_RFC3986);
	}

	/**
	 * Convert one exceptionCascade() entry into report data. Stack frame arguments are dropped, since they
	 * routinely contain passwords and tokens.
	 */
	private static function normaliseException(mixed $e): array
	{
		$e = is_array($e) ? $e : [];

		$frames = [];

		foreach (($e['trace'] ?? []) as $frame)
		{
			if (!is_array($frame))
			{
				continue;
			}

			$frames[] = [
				'class'    => ($frame['class'] ?? '') ?: null,
				'type'     => ($frame['type'] ?? '') ?: null,
				'function' => ($frame['function'] ?? '') ?: null,
				'file'     => ($frame['file'] ?? '') ?: null,
				'line'     => ($frame['line'] ?? 0) ?: null,
			];
		}

		return [
			'class'   => (string) ($e['class'] ?? ''),
			'message' => self::scrubString((string) ($e['message'] ?? '')),
			'code'    => $e['code'] ?? null,
			'file'    => $e['file'] ?? ($frames[0]['file'] ?? null),
			'line'    => $e['line'] ?? ($frames[0]['line'] ?? null),
			'trace'   => $frames,
		];
	}

	/**
	 * Convert one log record into report data.
	 */
	private static function normaliseLog(mixed $log): array
	{
		$log = is_array($log) ? $log : [];

		return [
			'time'     => $log['timestampRfc3339'] ?? ($log['timestamp'] ?? null),
			'channel'  => $log['channel'] ?? null,
			'priority' => $log['priorityName'] ?? ($log['priority'] ?? null),
			'message'  => self::scrubString((string) ($log['message'] ?? '')),
			'context'  => self::redact(is_array($log['context'] ?? null) ? $log['context'] : []),
		];
	}

	private static function collectSystem(): array
	{
		$info = [
			'os'                => PHP_OS,
			'php_version'       => PHP_VERSION,
			'php_uname'         => php_uname(),
			'php_sapi'          => PHP_SAPI,
			'server'            => (string) ($_SERVER['SERVER_SOFTWARE'] ?? (getenv('SERVER_SOFTWARE') ?: '')),
			'browser'           => (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''),
			'panopticon'        => defined('AKEEBA_PANOPTICON_VERSION') ? AKEEBA_PANOPTICON_VERSION : 'Unknown',
			'panopticon_date'   => defined('AKEEBA_PANOPTICON_DATE') ? AKEEBA_PANOPTICON_DATE : 'Unknown',
			'memory_limit'      => (string) ini_get('memory_limit'),
			'peak_memory_bytes' => memory_get_peak_usage(),
			'max_execution_time' => (string) ini_get('max_execution_time'),
		];

		try
		{
			$db = Factory::getContainer()?->db;

			if ($db !== null)
			{
				$info['database'] = [
					'driver'    => $db->name,
					'version'   => $db->getVersion(),
					'collation' => $db->getCollation(),
				];
			}
		}
		catch (Throwable)
		{
			// No database information is available. Not an issue.
		}

		return $info;
	}

	private static function collectRequest(): array
	{
		$headers = [];

		foreach ($_SERVER as $key => $value)
		{
			if (!is_string($key) || !str_starts_with($key, 'HTTP_') || !is_string($value))
			{
				continue;
			}

			$name = str_replace('_', '-', substr($key, 5));

			// Cookie values are fully redacted below; here we also never publish any authorisation or API token.
			if (self::isSecretKey($name) || self::looksLikeTokenValue($value))
			{
				$headers[$name] = self::REDACTED;
			}
			elseif ($name === 'REFERER')
			{
				$headers[$name] = self::redactUri($value);
			}
			else
			{
				$headers[$name] = self::scrubString($value);
			}
		}

		foreach (['CONTENT_TYPE', 'CONTENT_LENGTH'] as $key)
		{
			if (isset($_SERVER[$key]) && is_string($_SERVER[$key]))
			{
				$headers[str_replace('_', '-', $key)] = $_SERVER[$key];
			}
		}

		return [
			'method'  => (string) ($_SERVER['REQUEST_METHOD'] ?? ''),
			'uri'     => self::redactUri((string) ($_SERVER['REQUEST_URI'] ?? '')),
			'headers' => $headers,
			'get'     => self::redact($_GET),
			'post'    => self::redact($_POST),
			'cookie'  => self::redact($_COOKIE, true),
			'request' => self::redact($_REQUEST),
		];
	}

	private static function collectSession(): array
	{
		try
		{
			$segment = Factory::getContainer()?->segment;

			if ($segment === null)
			{
				return [];
			}

			$refProp = (new ReflectionObject($segment))->getProperty('data');
			$data    = $refProp->getValue($segment);

			return is_array($data) ? self::redact($data) : [];
		}
		catch (Throwable)
		{
			return [];
		}
	}

	private static function collectPhpSettings(): array
	{
		try
		{
			return [
				'memory_limit'        => ini_get('memory_limit'),
				'upload_max_filesize' => ini_get('upload_max_filesize'),
				'post_max_size'       => ini_get('post_max_size'),
				'display_errors'      => ini_get('display_errors') == '1',
				'short_open_tag'      => ini_get('short_open_tag') == '1',
				'file_uploads'        => ini_get('file_uploads') == '1',
				'output_buffering'    => (int) ini_get('output_buffering') !== 0,
				'open_basedir'        => ini_get('open_basedir'),
				'session.save_path'   => ini_get('session.save_path'),
				'session.auto_start'  => ini_get('session.auto_start'),
				'disable_functions'   => ini_get('disable_functions'),
				'xml'                 => \extension_loaded('xml'),
				'zlib'                => \extension_loaded('zlib'),
				'zip'                 => \function_exists('zip_open') && \function_exists('zip_read'),
				'mbstring'            => \extension_loaded('mbstring'),
				'fileinfo'            => \extension_loaded('fileinfo'),
				'gd'                  => \extension_loaded('gd'),
				'iconv'               => \function_exists('iconv'),
				'intl'                => \function_exists('transliterator_transliterate'),
				'max_input_vars'      => ini_get('max_input_vars'),
			];
		}
		catch (Throwable)
		{
			return [];
		}
	}

	/**
	 * The settings of a few PHP extensions which matter for troubleshooting, parsed out of phpinfo().
	 */
	private static function collectExtensions(): array
	{
		try
		{
			ob_start();
			phpinfo(INFO_GENERAL | INFO_CONFIGURATION | INFO_MODULES);
			$phpInfo = (string) ob_get_clean();

			// In CLI, phpinfo() outputs plain text. We only know how to parse the HTML version.
			if (!preg_match('#<body[^>]*>(.*)</body>#siU', $phpInfo, $html))
			{
				return [];
			}

			$html = $html[1];
			$html = strip_tags($html, '<h2><th><td>');
			$html = preg_replace('/<th[^>]*>([^<]+)<\/th>/', '<info>\1</info>', $html);
			$html = preg_replace('/<td[^>]*>([^<]+)<\/td>/', '<info>\1</info>', $html);
			$t    = preg_split('/(<h2[^>]*>[^<]+<\/h2>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
			$r    = [];
			$p1   = '<info>([^<]+)<\/info>';
			$p2   = '/' . $p1 . '\s*' . $p1 . '\s*' . $p1 . '/';
			$p3   = '/' . $p1 . '\s*' . $p1 . '/';

			for ($i = 1; $i < count($t); $i++)
			{
				if (!preg_match('/<h2[^>]*>([^<]+)<\/h2>/', $t[$i], $matches))
				{
					continue;
				}

				$name = trim($matches[1]);

				if (!in_array($name, ['curl', 'openssl', 'ssh2', 'ftp', 'session', 'tokenizer'], true))
				{
					continue;
				}

				foreach (explode("\n", $t[$i + 1] ?? '') as $val)
				{
					if (preg_match($p2, $val, $matches))
					{
						$r[$name][trim($matches[1])] = [trim($matches[2]), trim($matches[3])];
					}
					elseif (preg_match($p3, $val, $matches))
					{
						$r[$name][trim($matches[1])] = trim($matches[2]);
					}
				}
			}

			return $r;
		}
		catch (Throwable)
		{
			return [];
		}
	}
}
