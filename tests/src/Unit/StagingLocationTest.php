<?php

declare(strict_types=1);

namespace Drupal\Tests\filefield_paths\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Drupal\Tests\UnitTestCase;
use Drupal\filefield_paths\StagingLocation;

/**
 * Tests the staging location helper.
 *
 * @group filefield_paths
 * @covers \Drupal\filefield_paths\StagingLocation
 */
#[Group('filefield_paths')]
class StagingLocationTest extends UnitTestCase {

  /**
   * A configured location becomes a directory URI with one trailing slash.
   *
   * @dataProvider directoryProvider
   */
  #[DataProvider('directoryProvider')]
  public function testDirectory(mixed $location, string $expected): void {
    $this->assertSame($expected, StagingLocation::directory($location));
  }

  /**
   * Provides configured values and the directory each resolves to.
   *
   * @return array<string, array{mixed, string}>
   *   The configured value and the expected directory.
   */
  public static function directoryProvider(): array {
    return [
      'subdirectory' => ['temporary://filefield_paths', 'temporary://filefield_paths/'],
      'trailing slash' => ['temporary://filefield_paths/', 'temporary://filefield_paths/'],
      'nested' => ['public://custom/staging', 'public://custom/staging/'],
      'bare scheme root' => ['temporary://', 'temporary://'],
      'bare private root' => ['private://', 'private://'],
      'unset' => [NULL, 'temporary://'],
      'empty' => ['', 'temporary://'],
      'not a uri' => ['staging', 'temporary://'],
      'false' => [FALSE, 'temporary://'],
    ];
  }

  /**
   * Only a staging directory directly inside the location is recognised.
   *
   * @dataProvider isStagingDirectoryProvider
   */
  #[DataProvider('isStagingDirectoryProvider')]
  public function testIsStagingDirectory(string $directory, string $location, bool $expected): void {
    $this->assertSame($expected, StagingLocation::isStagingDirectory($directory, $location));
  }

  /**
   * Provides directories, locations and whether the directory is staging.
   *
   * @return array<string, array{string, string, bool}>
   *   The directory, the location and the expected result.
   */
  public static function isStagingDirectoryProvider(): array {
    return [
      'inside a subdirectory location' => ['temporary://filefield_paths/ffp-abc123', 'temporary://filefield_paths/', TRUE],
      'inside a scheme root' => ['temporary://ffp-abc123', 'temporary://', TRUE],
      'inside a private root' => ['private://ffp-abc123', 'private://', TRUE],
      'another location' => ['public://other/ffp-abc123', 'temporary://filefield_paths/', FALSE],
      'one level too deep' => ['temporary://filefield_paths/sub/ffp-abc123', 'temporary://filefield_paths/', FALSE],
      'not a staging name' => ['temporary://filefield_paths/uploads', 'temporary://filefield_paths/', FALSE],
      'the location itself' => ['temporary://filefield_paths', 'temporary://filefield_paths/', FALSE],
      'a slash in the name' => ['temporary://ffp-abc/123', 'temporary://', FALSE],
      'a token location' => ['temporary://filefield_paths/2026/ffp-abc123', 'temporary://filefield_paths/[date:custom:Y]/', TRUE],
      'a token with a slash in its value' => ['temporary://filefield_paths/2026/12/ffp-abc123', 'temporary://filefield_paths/[date:custom:Y/m]/', TRUE],
      'a token inside a name with a slash in its value' => ['temporary://filefield_paths/archive-2026/12/ffp-abc123', 'temporary://filefield_paths/archive-[date:custom:Y/m]/', TRUE],
      'a token before fixed text with a slash in its value' => ['temporary://filefield_paths/2026/12-uploads/ffp-abc123', 'temporary://filefield_paths/[date:custom:Y/m]-uploads/', TRUE],
      'the fixed text around a token is missing' => ['temporary://filefield_paths/2026/12/ffp-abc123', 'temporary://filefield_paths/archive-[date:custom:Y/m]/', FALSE],
      'a token that was empty' => ['temporary://filefield_paths/ffp-abc123', 'temporary://filefield_paths/[date:custom:Y]/', TRUE],
      'a fixed directory after the token' => ['temporary://filefield_paths/2026/uploads/ffp-abc123', 'temporary://filefield_paths/[date:custom:Y]/uploads/', TRUE],
      'the fixed directory after the token is missing' => ['temporary://filefield_paths/2026/other/ffp-abc123', 'temporary://filefield_paths/[date:custom:Y]/uploads/', FALSE],
      'outside the fixed part of a token location' => ['temporary://other/2026/ffp-abc123', 'temporary://filefield_paths/[date:custom:Y]/', FALSE],
      'a parent segment in a token location' => ['temporary://filefield_paths/../ffp-abc123', 'temporary://filefield_paths/[date:custom:Y]/', FALSE],
    ];
  }

  /**
   * The fixed part of a location is everything before its first token.
   *
   * @dataProvider baseProvider
   */
  #[DataProvider('baseProvider')]
  public function testBase(mixed $location, string $expected): void {
    $this->assertSame($expected, StagingLocation::base($location));
  }

  /**
   * Provides configured values and the fixed directory of each.
   *
   * @return array<string, array{mixed, string}>
   *   The configured value and the expected fixed directory.
   */
  public static function baseProvider(): array {
    return [
      'no token' => ['temporary://filefield_paths', 'temporary://filefield_paths/'],
      'a token segment' => ['temporary://filefield_paths/[date:custom:Y]', 'temporary://filefield_paths/'],
      'a fixed directory after the token' => ['temporary://filefield_paths/[date:custom:Y]/uploads', 'temporary://filefield_paths/'],
      'a token inside a segment' => ['temporary://filefield_paths/up-[date:custom:Y]', 'temporary://filefield_paths/'],
      'a token at the root' => ['temporary://[date:custom:Y]', 'temporary://'],
      'square brackets that are not a token' => ['temporary://files[1]', 'temporary://files[1]/'],
      'unset' => [NULL, 'temporary://'],
    ];
  }

  /**
   * A location holds tokens only when it is a string with a real token.
   *
   * @dataProvider hasTokensProvider
   */
  #[DataProvider('hasTokensProvider')]
  public function testHasTokens(mixed $location, bool $expected): void {
    $this->assertSame($expected, StagingLocation::hasTokens($location));
  }

  /**
   * Provides configured values and whether each holds a token.
   *
   * @return array<string, array{mixed, bool}>
   *   The configured value and the expected result.
   */
  public static function hasTokensProvider(): array {
    return [
      'a token' => ['temporary://filefield_paths/[date:custom:Y]', TRUE],
      'a token inside a name' => ['temporary://up-[date:custom:Y]', TRUE],
      'no token' => ['temporary://filefield_paths', FALSE],
      'square brackets that are not a token' => ['temporary://files[1]', FALSE],
      'empty' => ['', FALSE],
      'unset' => [NULL, FALSE],
      'not a string' => [['[date:custom:Y]'], FALSE],
    ];
  }

  /**
   * A token location needs a fixed directory before its first token.
   *
   * @dataProvider hasFixedDirectoryProvider
   */
  #[DataProvider('hasFixedDirectoryProvider')]
  public function testHasFixedDirectory(mixed $location, bool $expected): void {
    $this->assertSame($expected, StagingLocation::hasFixedDirectory($location));
  }

  /**
   * Provides configured values and whether each keeps a fixed directory.
   *
   * @return array<string, array{mixed, bool}>
   *   The configured value and the expected result.
   */
  public static function hasFixedDirectoryProvider(): array {
    return [
      'a fixed directory before the token' => ['temporary://filefield_paths/[date:custom:Y]', TRUE],
      'no token' => ['temporary://filefield_paths', TRUE],
      'a scheme root with no token' => ['temporary://', TRUE],
      'a token at the root' => ['temporary://[date:custom:Y]', FALSE],
      'a token inside the first name' => ['temporary://up-[date:custom:Y]/uploads', FALSE],
      'unset' => [NULL, TRUE],
    ];
  }

  /**
   * A URI is inside a location when it sits below the resolved location.
   *
   * @dataProvider containsProvider
   */
  #[DataProvider('containsProvider')]
  public function testContains(string $uri, string $location, bool $expected): void {
    $this->assertSame($expected, StagingLocation::contains($uri, $location));
  }

  /**
   * Provides URIs, locations and whether the URI is inside the location.
   *
   * @return array<string, array{string, string, bool}>
   *   The URI, the location and the expected result.
   */
  public static function containsProvider(): array {
    return [
      'inside a location' => ['temporary://filefield_paths/ffp-abc/image.png', 'temporary://filefield_paths', TRUE],
      'directly inside a location' => ['temporary://filefield_paths/image.png', 'temporary://filefield_paths/', TRUE],
      'outside a location' => ['temporary://other/image.png', 'temporary://filefield_paths', FALSE],
      'a sibling with the same start' => ['temporary://filefield_paths_old/image.png', 'temporary://filefield_paths', FALSE],
      'the location itself' => ['temporary://filefield_paths', 'temporary://filefield_paths', FALSE],
      'inside a token location' => ['temporary://filefield_paths/2026/ffp-abc/image.png', 'temporary://filefield_paths/[date:custom:Y]', TRUE],
      'a token that was empty' => ['temporary://filefield_paths/ffp-abc/image.png', 'temporary://filefield_paths/[date:custom:Y]', TRUE],
      'inside a token location with a slash in a name' => ['temporary://filefield_paths/archive-2026/12/uploads/ffp-abc/image.png', 'temporary://filefield_paths/archive-[date:custom:Y/m]/uploads', TRUE],
      'a parent segment inside a token name' => ['temporary://filefield_paths/archive-2026/../../etc/passwd', 'temporary://filefield_paths/archive-[date:custom:Y]', FALSE],
      'outside a token location' => ['temporary://other/2026/image.png', 'temporary://filefield_paths/[date:custom:Y]', FALSE],
      'a parent segment' => ['temporary://filefield_paths/../etc/passwd', 'temporary://filefield_paths/[date:custom:Y]', FALSE],
      'another scheme' => ['public://filefield_paths/2026/image.png', 'temporary://filefield_paths/[date:custom:Y]', FALSE],
    ];
  }

}
