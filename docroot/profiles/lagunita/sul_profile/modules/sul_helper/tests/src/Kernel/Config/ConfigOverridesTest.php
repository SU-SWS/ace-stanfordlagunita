<?php

namespace Drupal\Tests\sul_helper\Kernel\Config;

use Drupal\filter\Entity\FilterFormat;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that the image credit filter override never reaches stored config.
 *
 * @see \Drupal\sul_helper\Config\ConfigOverrides
 * @see \Drupal\sul_helper\Hook\SulHooks::filterFormatPresave()
 */
#[Group('sul_helper')]
#[RunTestsInSeparateProcesses]
class ConfigOverridesTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'image',
    'media',
    'filter',
    'sul_helper',
    'jsonapi',
    'serialization',
    'next',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    FilterFormat::create([
      'format' => 'stanford_html',
      'name' => 'HTML',
      'filters' => [
        'filter_html' => [
          'status' => TRUE,
          'settings' => ['allowed_html' => '<p> <a href>'],
        ],
      ],
    ])->save();
    FilterFormat::create(['format' => 'other_html', 'name' => 'Other'])->save();
  }

  /**
   * The override adds the filter at runtime, without a stored dependency.
   */
  public function testOverrideIsApplied(): void {
    $format = FilterFormat::load('stanford_html');
    $this->assertArrayHasKey('sul_image_credit', $format->get('filters'));
    $this->assertArrayNotHasKey('sul_image_credit', FilterFormat::load('other_html')->get('filters'));
    $this->assertStoredWithoutImageCredit();
  }

  /**
   * Saving a format loaded with overrides doesn't store the override.
   *
   * This is what ConfigEntityUpdater does, for example in Drupal 11.5's
   * filter_post_update_sort_allowed_html().
   */
  public function testSavingOverriddenFormat(): void {
    $format = \Drupal::entityTypeManager()
      ->getStorage('filter_format')
      ->load('stanford_html');
    $this->assertArrayHasKey('sul_image_credit', $format->get('filters'));
    $format->save();

    $this->assertStoredWithoutImageCredit();
    // The override still applies after the save.
    $this->assertArrayHasKey('sul_image_credit', FilterFormat::load('stanford_html')->get('filters'));
  }

  /**
   * A format that already has the override stored is repaired on save.
   */
  public function testRepairsLeakedOverride(): void {
    $config = $this->config('filter.format.stanford_html');
    $config->set('filters.sul_image_credit', [
      'id' => 'sul_image_credit',
      'provider' => 'sul_helper',
      'status' => TRUE,
      'weight' => -48,
      'settings' => [],
    ])
      ->set('dependencies.module', ['sul_helper'])
      ->save();

    \Drupal::entityTypeManager()
      ->getStorage('filter_format')
      ->loadOverrideFree('stanford_html')
      ->save();

    $this->assertStoredWithoutImageCredit();
  }

  /**
   * Asserts the stored stanford_html format has no image credit filter.
   */
  protected function assertStoredWithoutImageCredit(): void {
    $stored = \Drupal::configFactory()
      ->getEditable('filter.format.stanford_html')
      ->getRawData();
    $this->assertArrayNotHasKey('sul_image_credit', $stored['filters']);
    $this->assertNotContains('sul_helper', $stored['dependencies']['module'] ?? []);
  }

}
