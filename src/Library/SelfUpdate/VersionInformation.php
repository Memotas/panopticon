<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

namespace Akeeba\Panopticon\Library\SelfUpdate;

use DateTime;
use League\CommonMark\GithubFlavoredMarkdownConverter;

defined('AKEEBA') || die;

class VersionInformation
{
	public ?string $version = null;

	public ?string $infoUrl = null;

	public ?DateTime $releaseDate = null;

	public ?string $downloadUrl = null;

	public ?string $releaseNotes = null;

	public bool $preRelease = false;

	/**
	 * Expected SHA-256 checksum of the update package, lower-case hex. NULL when the feed does not provide one.
	 *
	 * @since  2.5.0
	 */
	public ?string $sha256 = null;

	/**
	 * Expected size of the update package in bytes. NULL when the feed does not provide one.
	 *
	 * @since  2.5.0
	 */
	public ?int $size = null;

	public static function fromUpdateJson(array $data): self
	{
		$item = new self();

		$item->version      = $data['version'] ?? null;
		$item->infoUrl      = $data['infoURL'] ?? null;
		$item->releaseNotes = $data['releaseNotes'] ?? null;
		$item->downloadUrl  = $data['download'] ?? null;
		$item->preRelease   = false;
		$item->sha256       = self::sanitiseSha256($data['sha256'] ?? null);
		$item->size         = self::sanitiseSize($data['size'] ?? null);

		if (!empty($data['date']))
		{
			try
			{
				$item->releaseDate = new DateTime($data['date']);
			}
			catch (\Exception)
			{
				$item->releaseDate = new DateTime();
			}
		}

		return $item;
	}

	public static function fromGitHubRelease(object $data): self
	{
		$item = new self();

		$item->version = $data->name ?? null;

		if (is_string($item->version) && str_starts_with($item->version, 'v.'))
		{
			$item->version = substr($item->version, 2);
		}

		$item->infoUrl      = $data->html_url ?? null;
		$item->preRelease   = $data->prerelease ?? false;
		$item->releaseDate  = new DateTime($data->published_at ?? 'now');
		$item->releaseNotes = $data->body ?? null;

		foreach ($data->assets ?? [] as $asset)
		{
			$name        = $asset->name ?? '';
			$contentType = $asset->content_type ?? '';
			$state       = $asset->state ?? '';

			if (!str_ends_with($name, '.zip') || $contentType !== 'application/zip' || $state !== 'uploaded')
			{
				continue;
			}

			$item->downloadUrl = $asset->browser_download_url ?? null;

			if (!empty($item->downloadUrl))
			{
				// GitHub reports the digest as "sha256:<hex>"
				$digest = $asset->digest ?? null;

				if (is_string($digest) && str_starts_with(strtolower($digest), 'sha256:'))
				{
					$item->sha256 = self::sanitiseSha256(substr($digest, 7));
				}

				$item->size = self::sanitiseSize($asset->size ?? null);

				break;
			}
		}

		return $item;
	}

	private static function sanitiseSha256(mixed $value): ?string
	{
		if (!is_string($value) || !preg_match('/^[0-9a-f]{64}$/i', $value))
		{
			return null;
		}

		return strtolower($value);
	}

	private static function sanitiseSize(mixed $value): ?int
	{
		if (is_string($value) && ctype_digit($value))
		{
			$value = (int) $value;
		}

		return is_int($value) && $value > 0 ? $value : null;
	}

	public function getReleaseNotes(): ?string
	{
		if (empty($this->releaseNotes))
		{
			return null;
		}

		$converter = new GithubFlavoredMarkdownConverter([
			'html_input'         => 'strip',
			'allow_unsafe_links' => false,
		]);

		return $converter->convert($this->releaseNotes);
	}
}