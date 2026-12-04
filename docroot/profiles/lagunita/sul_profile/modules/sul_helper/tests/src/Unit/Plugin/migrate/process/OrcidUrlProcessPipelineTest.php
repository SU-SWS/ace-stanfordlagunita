<?php

declare(strict_types=1);

namespace Drupal\Tests\sul_helper\Unit\Plugin\migrate\process;

use Drupal\migrate\Attribute\MigrateProcess;
use Drupal\migrate\MigrateExecutable;
use Drupal\migrate\Plugin\MigrateIdMapInterface;
use Drupal\migrate\Plugin\MigrationInterface;
use Drupal\migrate\Plugin\migrate\process\Get;
use Drupal\migrate\Row;
use Drupal\sul_helper\Plugin\migrate\process\OrcidUrlProcess;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Runs sul_orcid_url through the real migrate process pipeline.
 */
#[Group('sul_helper')]
#[CoversClass(OrcidUrlProcess::class)]
class OrcidUrlProcessPipelineTest extends UnitTestCase {

  /**
   * The destination property used by the su_stanford_person migration.
   */
  const string DESTINATION = 'sul_person__orcid/uri';

  /**
   * An ORCID value shaped like the CAP API response.
   */
  const array CAP_ORCID = [
    'compact' => [
      'html' => '<a href="https://orcid.org/0000-0002-1825-0097">0000-0002-1825-0097</a>',
      'text' => '0000-0002-1825-0097',
    ],
    'full' => [
      'html' => '<a href="https://orcid.org/0000-0002-1825-0097">https://orcid.org/0000-0002-1825-0097</a>',
      'text' => 'https://orcid.org/0000-0002-1825-0097',
    ],
  ];

  /**
   * The plugin attribute declares that it handles multiples.
   */
  public function testAttributeHandlesMultiples(): void {
    $definition = self::definitionFromAttribute(OrcidUrlProcess::class);
    $this->assertSame('sul_orcid_url', $definition['id']);
    $this->assertTrue($definition['handle_multiples']);
  }

  /**
   * The CAP array reaches transform() whole and yields a single URL string.
   */
  public function testCapArrayThroughPipeline(): void {
    $row = $this->runPipeline(['orcid' => self::CAP_ORCID]);
    $this->assertSame('https://orcid.org/0000-0002-1825-0097', $row->getDestinationProperty(self::DESTINATION));
  }

  /**
   * A person without an ORCID gets an empty destination, not an array.
   */
  public function testMissingOrcidThroughPipeline(): void {
    $row = $this->runPipeline([]);
    $this->assertNull($row->getDestinationProperty(self::DESTINATION));
    $this->assertContains(self::DESTINATION, $row->getEmptyDestinationProperties());
  }

  /**
   * A CAP array with no valid iD gets an empty destination.
   */
  public function testInvalidOrcidThroughPipeline(): void {
    $row = $this->runPipeline(['orcid' => ['full' => ['text' => 'n/a'], 'compact' => ['text' => '']]]);
    $this->assertNull($row->getDestinationProperty(self::DESTINATION));
    $this->assertContains(self::DESTINATION, $row->getEmptyDestinationProperties());
  }

  /**
   * Control: without handle_multiples the pipeline fails.
   */
  public function testWithoutHandleMultiplesReproducesBug(): void {
    $row = $this->runPipeline(['orcid' => self::CAP_ORCID], FALSE);
    $value = $row->getDestinationProperty(self::DESTINATION);
    $this->assertIsArray($value);
    $this->assertCount(2, $value);
  }

  /**
   * Run the get + sul_orcid_url pipeline the way the migration configures it.
   *
   * @param array $source
   *   Source row values.
   * @param bool|null $handle_multiples
   *   Override handle_multiples in the plugin definition, or NULL to use the
   *   definition built from the plugin's attribute.
   *
   * @return \Drupal\migrate\Row
   *   The processed row.
   */
  protected function runPipeline(array $source, ?bool $handle_multiples = NULL): Row {
    $orcid_definition = self::definitionFromAttribute(OrcidUrlProcess::class);
    if ($handle_multiples !== NULL) {
      $orcid_definition['handle_multiples'] = $handle_multiples;
    }
    $plugins = [
      new Get(['source' => 'orcid'], 'get', self::definitionFromAttribute(Get::class)),
      new OrcidUrlProcess([], 'sul_orcid_url', $orcid_definition),
    ];

    $migration = $this->createMock(MigrationInterface::class);
    $migration->method('getIdMap')->willReturn($this->createMock(MigrateIdMapInterface::class));
    $migration->method('getProcessPlugins')->willReturn([self::DESTINATION => $plugins]);

    $row = new Row($source + ['sunetid' => 'test'], ['sunetid' => ['type' => 'string']]);
    (new MigrateExecutable($migration))->processRow($row);
    return $row;
  }

  /**
   * Build a plugin definition from a class's #[MigrateProcess] attribute.
   *
   * @param class-string $class
   *   The process plugin class.
   *
   * @return array
   *   The plugin definition, as the plugin manager would discover it.
   */
  protected static function definitionFromAttribute(string $class): array {
    $attributes = (new \ReflectionClass($class))->getAttributes(MigrateProcess::class);
    /** @var \Drupal\migrate\Attribute\MigrateProcess $attribute */
    $attribute = $attributes[0]->newInstance();
    $attribute->setClass($class);
    return $attribute->get();
  }

}
