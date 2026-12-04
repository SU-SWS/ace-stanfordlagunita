<?php

declare(strict_types=1);

namespace Drupal\Tests\sul_helper\Unit\Plugin\migrate\process;

use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\Row;
use Drupal\sul_helper\Plugin\migrate\process\OrcidUrlProcess;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the sul_orcid_url process plugin.
 */
#[Group('sul_helper')]
#[CoversClass(OrcidUrlProcess::class)]
class OrcidUrlProcessTest extends UnitTestCase {

  /**
   * Test the transform of various CAP values.
   */
  #[DataProvider('transformProvider')]
  public function testTransform(mixed $value, ?string $expected): void {
    $plugin = new OrcidUrlProcess([], 'sul_orcid_url', []);
    $executable = $this->createMock(MigrateExecutableInterface::class);
    $row = $this->createMock(Row::class);
    $this->assertSame($expected, $plugin->transform($value, $executable, $row, 'sul_person__orcid/uri'));
  }

  /**
   * Data provider for testTransform().
   */
  public static function transformProvider(): array {
    return [
      'cap object with full url' => [
        [
          'full' => [
            'text' => 'https://orcid.org/0000-0002-1825-0097',
            'html' => '<a href="https://orcid.org/0000-0002-1825-0097">https://orcid.org/0000-0002-1825-0097</a>',
          ],
          'compact' => [
            'text' => '0000-0002-1825-0097',
            'html' => '<a href="https://orcid.org/0000-0002-1825-0097">0000-0002-1825-0097</a>',
          ],
        ],
        'https://orcid.org/0000-0002-1825-0097',
      ],
      'cap object with only compact html' => [
        ['compact' => ['html' => '<span>0000-0002-1694-233x</span>']],
        'https://orcid.org/0000-0002-1694-233X',
      ],
      'bare string' => ['0000-0001-5109-3700', 'https://orcid.org/0000-0001-5109-3700'],
      'http url string' => ['http://orcid.org/0000-0001-5109-3700', 'https://orcid.org/0000-0001-5109-3700'],
      'invalid checksum' => ['0000-0002-1825-0098', NULL],
      'invalid then valid' => [
        ['full' => ['text' => '0000-0002-1825-0098'], 'compact' => ['text' => '0000-0002-1825-0097']],
        'https://orcid.org/0000-0002-1825-0097',
      ],
      'whitespace padded string' => [" 0000-0002-1825-0097\n", 'https://orcid.org/0000-0002-1825-0097'],
      'uppercase x bare string' => ['0000-0002-1694-233X', 'https://orcid.org/0000-0002-1694-233X'],
      'url with trailing slash' => ['https://orcid.org/0000-0002-1825-0097/', 'https://orcid.org/0000-0002-1825-0097'],
      'two valid ids returns the first in source order' => [
        ['full' => ['text' => '0000-0001-5109-3700'], 'compact' => ['text' => '0000-0002-1825-0097']],
        'https://orcid.org/0000-0001-5109-3700',
      ],
      'invalid id in href, valid id in text' => [
        ['full' => ['html' => '<a href="https://orcid.org/0000-0002-1825-0098">0000-0002-1825-0097</a>']],
        'https://orcid.org/0000-0002-1825-0097',
      ],
      'x in a non-check position' => ['0000-0002-182X-0097', NULL],
      'unhyphenated digits are not matched' => ['0000000218250097', NULL],
      'cap object with only empty strings' => [
        ['full' => ['text' => '', 'html' => ''], 'compact' => ['text' => '', 'html' => '']],
        NULL,
      ],
      'array with non-string leaves' => [['full' => ['text' => NULL, 'html' => 12345], 'compact' => FALSE], NULL],
      'boolean false' => [FALSE, NULL],
      'not an orcid' => ['N/A', NULL],
      'empty string' => ['', NULL],
      'null' => [NULL, NULL],
      'empty array' => [[], NULL],
      'integer' => [12345, NULL],
    ];
  }

  /**
   * Test the checksum validator directly.
   */
  public function testIsValidOrcid(): void {
    $this->assertTrue(OrcidUrlProcess::isValidOrcid('0000-0002-1825-0097'));
    $this->assertTrue(OrcidUrlProcess::isValidOrcid('0000-0002-1694-233X'));
    $this->assertTrue(OrcidUrlProcess::isValidOrcid('0000-0002-1694-233x'));
    $this->assertFalse(OrcidUrlProcess::isValidOrcid('0000-0002-1825-0098'));
    $this->assertFalse(OrcidUrlProcess::isValidOrcid('0000-0002-1825'));
    $this->assertFalse(OrcidUrlProcess::isValidOrcid('abcd-0002-1825-0097'));
    $this->assertFalse(OrcidUrlProcess::isValidOrcid('0000-0002-1825-009X'));
    $this->assertFalse(OrcidUrlProcess::isValidOrcid('0000-0002-1694-2330'));
    $this->assertFalse(OrcidUrlProcess::isValidOrcid(''));
  }

  /**
   * Exactly one check character (0-9 or X) is valid for any 15-digit base.
   */
  public function testExactlyOneCheckCharacterIsValid(): void {
    $bases = [
      '000000021825009',
      '000000015109370',
      '000000021694233',
      '000000000000000',
      '999999999999999',
      '123456789012345',
      '000000031415926',
    ];
    $checks = array_merge(array_map('strval', range(0, 9)), ['X']);
    $seen_x = FALSE;
    foreach ($bases as $base) {
      $valid = [];
      foreach ($checks as $check) {
        $id = implode('-', str_split($base . $check, 4));
        if (OrcidUrlProcess::isValidOrcid($id)) {
          $valid[] = $check;
        }
      }
      $this->assertCount(1, $valid, "Base $base should have exactly one valid check character.");
      $this->assertSame(self::referenceCheckCharacter($base), $valid[0]);
      $seen_x = $seen_x || $valid[0] === 'X';
    }
    $this->assertTrue($seen_x, 'At least one base exercises the X check character.');
  }

  /**
   * Independent ISO 7064 MOD 11-2 implementation, per ORCID's documentation.
   */
  protected static function referenceCheckCharacter(string $base): string {
    $sum = 0;
    foreach (str_split($base) as $digit) {
      $sum = ($sum + (int) $digit) * 2;
    }
    $check = (12 - $sum % 11) % 11;
    return $check === 10 ? 'X' : (string) $check;
  }

}
