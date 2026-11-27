<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Akeeba\Panopticon\Tests\Unit\Library\SelfUpdate;

defined('AKEEBA') || die;

use Akeeba\Panopticon\Library\SelfUpdate\VersionInformation;
use Akeeba\Panopticon\Tests\AbstractUnitTestCase;

/**
 * gh-1105: the checksum and size of the update package, read from either update feed.
 *
 * @since  2.5.0
 */
class VersionInformationChecksumTest extends AbstractUnitTestCase
{
	private const HASH = '804f688afe562ad8e598a187ead134b6b85371994b745100cf28db36b7bae0c6';

	private function release(array $assets): object
	{
		return json_decode(json_encode([
			'name'         => 'v.2.4.0',
			'html_url'     => 'https://example.com/release',
			'prerelease'   => false,
			'published_at' => '2026-01-01T00:00:00Z',
			'body'         => '',
			'assets'       => $assets,
		]));
	}

	private function asset(array $extra = []): array
	{
		return array_merge([
			'name'                 => 'panopticon-2.4.0.zip',
			'content_type'         => 'application/zip',
			'state'                => 'uploaded',
			'browser_download_url' => 'https://example.com/panopticon-2.4.0.zip',
		], $extra);
	}

	public function testGitHubReleaseReadsDigestAndSize(): void
	{
		$info = VersionInformation::fromGitHubRelease(
			$this->release([$this->asset(['digest' => 'sha256:' . strtoupper(self::HASH), 'size' => 1234])])
		);

		$this->assertSame(self::HASH, $info->sha256);
		$this->assertSame(1234, $info->size);
	}

	/**
	 * @dataProvider badDigestProvider
	 */
	public function testGitHubReleaseIgnoresBadDigests(mixed $digest): void
	{
		$info = VersionInformation::fromGitHubRelease($this->release([$this->asset(['digest' => $digest])]));

		$this->assertNull($info->sha256);
	}

	public static function badDigestProvider(): array
	{
		return [
			'sha512 algorithm' => ['sha512:' . self::HASH],
			'too short'        => ['sha256:abcd'],
			'not hex'          => ['sha256:' . str_repeat('z', 64)],
			'no prefix'        => [self::HASH],
			'null'             => [null],
			'array'            => [[self::HASH]],
		];
	}

	public function testGitHubReleaseWithoutDigest(): void
	{
		$info = VersionInformation::fromGitHubRelease($this->release([$this->asset()]));

		$this->assertNull($info->sha256);
		$this->assertNull($info->size);
	}

	public function testGitHubReleaseTakesTheChecksumOfTheChosenAsset(): void
	{
		$info = VersionInformation::fromGitHubRelease($this->release([
			$this->asset(['name' => 'notes.txt', 'content_type' => 'text/plain', 'digest' => 'sha256:' . str_repeat('a', 64)]),
			$this->asset(['digest' => 'sha256:' . self::HASH, 'size' => 99]),
		]));

		$this->assertSame(self::HASH, $info->sha256);
		$this->assertSame(99, $info->size);
	}

	public function testUpdateJsonReadsShaAndSize(): void
	{
		$info = VersionInformation::fromUpdateJson(['version' => '2.4.0', 'sha256' => strtoupper(self::HASH), 'size' => '4321']);

		$this->assertSame(self::HASH, $info->sha256);
		$this->assertSame(4321, $info->size);
	}

	public function testUpdateJsonWithoutChecksum(): void
	{
		$info = VersionInformation::fromUpdateJson(['version' => '2.4.0']);

		$this->assertNull($info->sha256);
		$this->assertNull($info->size);
	}

	/**
	 * @dataProvider badShaProvider
	 */
	public function testUpdateJsonIgnoresBadValues(mixed $sha, mixed $size): void
	{
		$info = VersionInformation::fromUpdateJson(['version' => '2.4.0', 'sha256' => $sha, 'size' => $size]);

		$this->assertNull($info->sha256);
		$this->assertNull($info->size);
	}

	public static function badShaProvider(): array
	{
		return [
			'short'    => ['abcd', 'big'],
			'not hex'  => [str_repeat('g', 64), -5],
			'with tag' => ['sha256:' . self::HASH, 0],
			'array'    => [[self::HASH], []],
		];
	}
}
