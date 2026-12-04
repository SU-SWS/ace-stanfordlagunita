<?php

declare(strict_types=1);

namespace Drupal\sul_helper\Plugin\migrate\process;

use Drupal\migrate\Attribute\MigrateProcess;
use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\ProcessPluginBase;
use Drupal\migrate\Row;

/**
 * Converts a CAP ORCID value into a canonical https://orcid.org/ URL.
 *
 * The CAP API returns "orcid" as an object with full/compact text and html
 * variations. This plugin accepts that object (or any string) and returns the
 * canonical ORCID URL for the first valid ORCID iD it finds, or NULL.
 *
 * Usage:
 *
 * @code
 * process:
 *   sul_person__orcid/uri:
 *     plugin: sul_orcid_url
 *     source: orcid
 * @endcode
 */
#[MigrateProcess(
  id: 'sul_orcid_url',
  handle_multiples: TRUE,
)]
class OrcidUrlProcess extends ProcessPluginBase {

  /**
   * Base URL for ORCID iD links.
   */
  const string ORCID_BASE_URL = 'https://orcid.org/';

  /**
   * Pattern that matches an ORCID iD (16 characters in groups of four).
   */
  const string ORCID_PATTERN = '/(\d{4}-\d{4}-\d{4}-\d{3}[\dX])/i';

  /**
   * {@inheritDoc}
   */
  public function transform($value, MigrateExecutableInterface $migrate_executable, Row $row, $destination_property): ?string {
    foreach (self::getCandidateStrings($value) as $candidate) {
      if (!preg_match_all(self::ORCID_PATTERN, $candidate, $matches)) {
        continue;
      }
      foreach ($matches[1] as $orcid) {
        $orcid = strtoupper($orcid);
        if (self::isValidOrcid($orcid)) {
          return self::ORCID_BASE_URL . $orcid;
        }
      }
    }
    return NULL;
  }

  /**
   * Flatten the source value into a list of strings to search.
   *
   * @param mixed $value
   *   Source value: a string, or a (nested) array such as the CAP object.
   *
   * @return string[]
   *   List of strings.
   */
  protected static function getCandidateStrings(mixed $value): array {
    if (is_string($value)) {
      return [$value];
    }
    $strings = [];
    if (is_array($value)) {
      array_walk_recursive($value, function ($item) use (&$strings) {
        if (is_string($item)) {
          $strings[] = $item;
        }
      });
    }
    return $strings;
  }

  /**
   * Validate the ORCID iD check digit (ISO 7064 11,2).
   *
   * @param string $orcid
   *   ORCID iD in the form 0000-0000-0000-000X.
   *
   * @return bool
   *   TRUE if the check digit is valid.
   *
   * @see https://support.orcid.org/hc/en-us/articles/360006897674
   */
  public static function isValidOrcid(string $orcid): bool {
    $digits = str_replace('-', '', strtoupper($orcid));
    if (!preg_match('/^\d{15}[\dX]$/', $digits)) {
      return FALSE;
    }
    $total = 0;
    for ($i = 0; $i < 15; $i++) {
      $total = ($total + (int) $digits[$i]) * 2;
    }
    $result = (12 - ($total % 11)) % 11;
    $check = $result === 10 ? 'X' : (string) $result;
    return $digits[15] === $check;
  }

}
