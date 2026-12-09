<?php

declare(strict_types=1);

namespace Drupal\filefield_paths;

use Drupal\Core\StreamWrapper\StreamWrapperManager;

/**
 * Resolves the directory uploads are staged in.
 *
 * Every upload is staged in a directory of its own inside the staging
 * location, so two files with one name never share a staged path. The widget
 * builds that directory, and the file delete hook removes it once it is
 * empty. Both must agree on what the staging location is.
 *
 * A location can hold global tokens, such as [date:custom:Y-m]. The
 * widget replaces them for each upload. Everything else matches a file
 * against the location with each token standing for any value.
 */
final class StagingLocation {

  /**
   * The staging location when none is configured.
   *
   * Core stages an upload with no destination at the root of the temporary
   * scheme. Do the same, so a site whose settings lack a location still
   * works.
   */
  public const DEFAULT = 'temporary://';

  /**
   * The prefix of a staging directory name.
   */
  public const PREFIX = 'ffp-';

  /**
   * Matches a token, such as [date:custom:Y].
   *
   * This is the pattern \Drupal\Core\Utility\Token::scan() uses.
   */
  public const TOKEN = '/\[[^\s\[\]:]+:[^\[\]]+\]/';

  /**
   * Normalises a configured staging location to a directory URI.
   *
   * @param mixed $location
   *   The configured value. It may be unset or empty.
   *
   * @return string
   *   The location with exactly one trailing slash, for example
   *   "temporary://filefield_paths/", or "temporary://" for a bare scheme
   *   root. The default when the value is not a URI with a scheme.
   */
  public static function directory(mixed $location): string {
    if (!is_string($location) || $location === '') {
      return self::DEFAULT;
    }
    $scheme = StreamWrapperManager::getScheme($location);
    if ($scheme === FALSE) {
      return self::DEFAULT;
    }
    $target = trim((string) StreamWrapperManager::getTarget($location), '/');
    // A token with no value leaves two slashes behind. Join them.
    $target = (string) preg_replace('#/{2,}#', '/', $target);
    return $target === '' ? $scheme . '://' : $scheme . '://' . $target . '/';
  }

  /**
   * Checks whether a location holds a token.
   *
   * @param mixed $location
   *   The configured value.
   *
   * @return bool
   *   TRUE if the location holds at least one token.
   */
  public static function hasTokens(mixed $location): bool {
    return is_string($location) && preg_match(self::TOKEN, $location) === 1;
  }

  /**
   * Checks whether a location keeps a fixed directory before its tokens.
   *
   * Previews, redirects and cleanup only know the part before the first
   * token. At the scheme root that part would match every file there, so
   * they ignore such a location.
   *
   * @param mixed $location
   *   The configured value.
   *
   * @return bool
   *   TRUE if the location holds no token, or at least one fixed directory
   *   comes before the first token.
   */
  public static function hasFixedDirectory(mixed $location): bool {
    if (!self::hasTokens($location)) {
      return TRUE;
    }
    return trim((string) StreamWrapperManager::getTarget(self::base($location)), '/') !== '';
  }

  /**
   * Returns the fixed part of a location, before its first token.
   *
   * @param mixed $location
   *   The configured value.
   *
   * @return string
   *   The directory up to the segment that holds the first token, for
   *   example "temporary://filefield_paths/" for
   *   "temporary://filefield_paths/[date:custom:Y]". The same as
   *   directory() when the location holds no token.
   */
  public static function base(mixed $location): string {
    $directory = self::directory($location);
    if (!preg_match(self::TOKEN, $directory, $match, PREG_OFFSET_CAPTURE)) {
      return $directory;
    }
    // Keep whole segments only. A token inside a segment changes its name.
    $fixed = substr($directory, 0, $match[0][1]);
    return substr($fixed, 0, strrpos($fixed, '/') + 1);
  }

  /**
   * Checks whether a URI sits inside a location, at any depth.
   *
   * @param string $uri
   *   The file or directory URI.
   * @param mixed $location
   *   The configured value. It may hold tokens.
   *
   * @return bool
   *   TRUE if the URI is below the location.
   */
  public static function contains(string $uri, mixed $location): bool {
    if (self::hasParentSegment($uri)) {
      return FALSE;
    }
    return preg_match(self::pattern($location) . '.+$#', $uri) === 1;
  }

  /**
   * Checks whether a directory is a staging directory inside a location.
   *
   * @param string $directory
   *   The directory URI, without a trailing slash.
   * @param string $location
   *   A staging location as returned by directory().
   *
   * @return bool
   *   TRUE if the directory sits directly inside the location and carries a
   *   staging directory name. In a location with tokens, the tokens may
   *   stand for any value.
   */
  public static function isStagingDirectory(string $directory, string $location): bool {
    if (self::hasParentSegment($directory)) {
      return FALSE;
    }
    return preg_match(self::pattern($location) . preg_quote(self::PREFIX, '#') . '[A-Za-z0-9_-]+$#', $directory) === 1;
  }

  /**
   * Builds the start of a pattern that matches a location.
   *
   * @param mixed $location
   *   The configured value. It may hold tokens.
   *
   * @return string
   *   An open pattern that matches the location and its trailing slash. A
   *   segment that is only tokens matches any number of segments, none
   *   included, since a token value can hold a slash or be empty. A token
   *   inside a segment matches any text, slashes included, for the same
   *   reason. Callers reject parent segments before they match.
   */
  private static function pattern(mixed $location): string {
    $directory = self::directory($location);
    $root = strpos($directory, '://') + 3;
    $pattern = '#^' . preg_quote(substr($directory, 0, $root), '#');
    $target = substr($directory, $root);
    if ($target === '') {
      return $pattern;
    }
    // A token can hold a slash, as in [date:custom:Y/m]. Swap each token for
    // a marker before the path is split into segments.
    $target = (string) preg_replace(self::TOKEN, "\0", $target);
    foreach (explode('/', rtrim($target, '/')) as $segment) {
      if (str_replace("\0", '', $segment) === '') {
        $pattern .= '(?:[^/]+/)*';
        continue;
      }
      $parts = explode("\0", $segment);
      $pattern .= implode('.*', array_map(static fn (string $part): string => preg_quote($part, '#'), $parts)) . '/';
    }
    return $pattern;
  }

  /**
   * Checks whether a URI holds a parent directory segment.
   */
  private static function hasParentSegment(string $uri): bool {
    return preg_match('#(^|/)\.\.(/|$)#', str_replace('\\', '/', $uri)) === 1;
  }

}
