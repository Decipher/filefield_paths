<?php

declare(strict_types=1);

namespace Drupal\Tests\filefield_paths\Kernel;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\entity_test\Entity\EntityTest;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\filefield_paths\Hook\FieldWidgetSingleElementForm;

/**
 * Tests tokens in the staging location of an upload.
 *
 * @group filefield_paths
 * @covers \Drupal\filefield_paths\Hook\FieldWidgetSingleElementForm
 * @see https://www.drupal.org/i/3187675
 */
#[Group('filefield_paths')]
#[RunTestsInSeparateProcesses]
class StagingLocationTokensTest extends KernelTestBase {

  /**
   * Modules to enable.
   *
   * @var array<string>
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'entity_test',
    'filefield_paths',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installEntitySchema('entity_test');
    $this->installConfig(['filefield_paths']);
    $this->config('system.site')->set('name', 'Example site')->save();

    FieldStorageConfig::create([
      'field_name' => 'field_file',
      'entity_type' => 'entity_test',
      'type' => 'file',
    ])->save();
    $field = FieldConfig::create([
      'field_name' => 'field_file',
      'entity_type' => 'entity_test',
      'bundle' => 'entity_test',
    ]);
    $field->setThirdPartySetting('filefield_paths', 'enabled', TRUE);
    $field->save();
  }

  /**
   * Global tokens in the location are replaced for each upload.
   */
  public function testTokensAreReplaced(): void {
    $this->config('filefield_paths.settings')
      ->set('temp_location', 'temporary://filefield_paths/[date:custom:Y]')
      ->save();

    // Format the year as the token does, in the site's time zone.
    $year = $this->container->get('date.formatter')->format($this->container->get('datetime.time')->getRequestTime(), 'custom', 'Y');
    $this->assertMatchesRegularExpression('#^temporary://filefield_paths/' . $year . '/ffp-[A-Za-z0-9_-]+$#', $this->uploadLocation());
  }

  /**
   * A token value is used as plain text, not as escaped markup.
   */
  public function testTokenValueIsNotEscaped(): void {
    $this->config('system.site')->set('name', 'Tom & Jerry')->save();
    $this->config('filefield_paths.settings')
      ->set('temp_location', 'temporary://filefield_paths/[site:name]')
      ->save();

    $this->assertMatchesRegularExpression('#^temporary://filefield_paths/Tom & Jerry/ffp-[A-Za-z0-9_-]+$#', $this->uploadLocation());
  }

  /**
   * A token with no value leaves no empty directory in the path.
   */
  public function testEmptyTokenIsRemoved(): void {
    $this->config('filefield_paths.settings')
      ->set('temp_location', 'temporary://filefield_paths/[site:slogan]/uploads')
      ->save();

    $this->assertMatchesRegularExpression('#^temporary://filefield_paths/uploads/ffp-[A-Za-z0-9_-]+$#', $this->uploadLocation());
  }

  /**
   * A field level location takes tokens too.
   */
  public function testFieldLevelTokensAreReplaced(): void {
    $field = FieldConfig::loadByName('entity_test', 'entity_test', 'field_file');
    \assert($field instanceof FieldConfig);
    $field->setThirdPartySetting('filefield_paths', 'temp_location', 'private://staging/[site:name]');
    $field->save();
    $this->container->get('entity_field.manager')->clearCachedFieldDefinitions();

    $this->assertMatchesRegularExpression('#^private://staging/Example site/ffp-[A-Za-z0-9_-]+$#', $this->uploadLocation());
  }

  /**
   * Runs the widget hook on a file field element and returns its location.
   */
  private function uploadLocation(): string {
    $entity = EntityTest::create(['name' => 'test']);
    $element = ['#type' => 'managed_file'];
    $this->container->get(FieldWidgetSingleElementForm::class)
      ->formAlter($element, new FormState(), ['items' => $entity->get('field_file')]);
    return $element['#upload_location'];
  }

}
