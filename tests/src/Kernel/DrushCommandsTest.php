<?php

declare(strict_types=1);

namespace Drupal\Tests\filefield_paths\Kernel;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Group;
use Drupal\Core\Field\FieldStorageDefinitionInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\entity_test\Entity\EntityTest;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\file\Entity\File;
use Drupal\filefield_paths\Drush\Commands\Commands;
use Composer\Autoload\ClassLoader;
use Composer\InstalledVersions;
use Drush\Exceptions\UserAbortException;
use Drush\Style\DrushStyle;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Tests the Drush integration.
 *
 * @group filefield_paths
 * @covers \Drupal\filefield_paths\Drush\Commands\Commands
 */
#[Group('filefield_paths')]
#[RunTestsInSeparateProcesses]
class DrushCommandsTest extends KernelTestBase {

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
   * The Drush commands instance.
   */
  protected Commands $commands;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installEntitySchema('entity_test');
    $this->installSchema('file', ['file_usage']);
    $this->installConfig(['filefield_paths']);

    FieldStorageConfig::create([
      'field_name' => 'field_file',
      'entity_type' => 'entity_test',
      'type' => 'file',
      'cardinality' => FieldStorageDefinitionInterface::CARDINALITY_UNLIMITED,
    ])->save();
    FieldConfig::create([
      'entity_type' => 'entity_test',
      'field_name' => 'field_file',
      'bundle' => 'entity_test',
      'label' => 'Test File',
    ])->save();

    $this->container->get('entity_field.manager')->clearCachedFieldDefinitions();

    $this->commands = new Commands(
      $this->container->get('filefield_paths.batch.updater'),
      $this->container->get('entity_field.manager'),
      $this->container->get('entity_type.manager'),
      $this->container->get('entity_type.bundle.info'),
    );
  }

  /**
   * Tests that buildInfo() discovers file fields with correct structure.
   */
  public function testBuildInfoDiscoversFileFields(): void {
    $info = $this->callProtected('buildInfo');

    $this->assertArrayHasKey('entity_test', $info);
    $this->assertStringEndsWith('(entity_test)', $info['entity_test']['#label']);
    $this->assertArrayHasKey('entity_test', $info['entity_test']);
    $this->assertStringEndsWith('(entity_test)', $info['entity_test']['entity_test']['#label']);
    $this->assertSame('Test File (field_file)', $info['entity_test']['entity_test']['field_file']);
  }

  /**
   * Tests that non-file fields are excluded from buildInfo().
   */
  public function testBuildInfoExcludesNonFileFields(): void {
    FieldStorageConfig::create([
      'field_name' => 'field_label',
      'entity_type' => 'entity_test',
      'type' => 'string',
    ])->save();
    FieldConfig::create([
      'entity_type' => 'entity_test',
      'field_name' => 'field_label',
      'bundle' => 'entity_test',
    ])->save();
    $this->container->get('entity_field.manager')->clearCachedFieldDefinitions();

    $info = $this->callProtected('buildInfo');

    $this->assertArrayNotHasKey('field_label', $info['entity_test']['entity_test']);
    $this->assertArrayHasKey('field_file', $info['entity_test']['entity_test']);
  }

  /**
   * Tests the --all path processes all entity types without error.
   *
   * No entities with files exist, so batchUpdate() returns FALSE and the
   * Drush-specific batch processing is never invoked.
   */
  public function testUpdateAllEntityTypesWithNoEntities(): void {
    $this->commands->updateFileFieldPaths(NULL, NULL, NULL, ['all' => TRUE]);
    $this->addToAssertionCount(1);
  }

  /**
   * Tests the direct field path with specific arguments.
   */
  public function testProcessSpecificFieldWithNoEntities(): void {
    $this->commands->updateFileFieldPaths('entity_test', 'entity_test', 'field_file');
    $this->addToAssertionCount(1);
  }

  /**
   * Tests a field with a file runs the batch and reports the update.
   */
  public function testProcessFieldWithEntityReportsUpdate(): void {
    // Save the entity with File (Field) Paths off, so the batch has a file
    // to move.
    $field_config = FieldConfig::load('entity_test.entity_test.field_file');
    $field_config->setThirdPartySetting('filefield_paths', 'enabled', FALSE)->save();
    $file_system = $this->container->get('file_system');
    $directory = 'public://drush';
    $file_system->prepareDirectory($directory, $file_system::CREATE_DIRECTORY);
    file_put_contents('public://drush/example.txt', 'contents');
    $file = File::create(['uri' => 'public://drush/example.txt']);
    $file->setPermanent();
    $file->save();
    EntityTest::create(['field_file' => [['target_id' => $file->id()]]])->save();

    $field_config->setThirdPartySetting('filefield_paths', 'enabled', TRUE);
    $field_config->setThirdPartySetting('filefield_paths', 'file_path', [
      'value' => 'processed',
      'options' => ['transliterate' => FALSE],
    ]);
    $field_config->setThirdPartySetting('filefield_paths', 'file_name', [
      'value' => '',
      'options' => ['transliterate' => FALSE],
    ]);
    $field_config->save();
    $this->assertSame('public://drush/example.txt', File::load($file->id())?->getFileUri());

    $output = new BufferedOutput();
    $this->commands->setInput(new ArrayInput([]));
    $this->commands->setOutput($output);
    $this->loadDrushTranslation();
    $this->loadDrushStyle();
    require_once __DIR__ . '/../../fixtures/drush_backend_batch_process.php';

    $this->commands->updateFileFieldPaths('entity_test', 'entity_test', 'field_file');

    $this->assertSame('public://processed/example.txt', File::load($file->id())->getFileUri());
    // The console style wraps long lines, so compare without line breaks.
    $printed = preg_replace('/\s+/', ' ', $output->fetch());
    $this->assertStringContainsString('[OK] "Test File (entity_test-entity_test-field_file)" File (Field) Paths updated.', $printed);
  }

  /**
   * Tests processAllEntityBundles iterates bundles without error.
   */
  public function testProcessAllEntityBundlesWithNoEntities(): void {
    $info = $this->callProtected('buildInfo');
    $this->callProtected('processAllEntityBundles', [$info, 'entity_test']);
    $this->addToAssertionCount(1);
  }

  /**
   * Tests processAllBundleFields iterates fields without error.
   */
  public function testProcessAllBundleFieldsWithNoEntities(): void {
    $info = $this->callProtected('buildInfo');
    $this->callProtected('processAllBundleFields', [$info, 'entity_test', 'entity_test']);
    $this->addToAssertionCount(1);
  }

  /**
   * Tests processField skips a non-existent field gracefully.
   */
  public function testProcessFieldWithNonExistentField(): void {
    $this->callProtected('processField', ['entity_test', 'entity_test', 'non_existent_field']);
    $this->addToAssertionCount(1);
  }

  /**
   * Tests the entity type prompt stops when there is nothing to choose.
   */
  public function testAskEntityTypeWithNoEntityTypes(): void {
    $this->expectException(UserAbortException::class);
    $this->expectExceptionMessage('No entity types found for user selection.');
    $this->loadDrushTranslation();
    $this->callProtected('askEntityType', [[]]);
  }

  /**
   * Tests the bundle prompt stops when the entity type has only its label.
   */
  public function testAskBundleWithNoBundles(): void {
    $this->expectException(UserAbortException::class);
    $this->expectExceptionMessage('No bundles found for user selection.');
    $this->loadDrushTranslation();
    $this->callProtected('askBundle', [['node' => ['#label' => 'Content']], 'node']);
  }

  /**
   * Tests the field prompt stops when the bundle has only its label.
   */
  public function testAskFieldWithNoFields(): void {
    $this->expectException(UserAbortException::class);
    $this->expectExceptionMessage('No fields found for user selection.');
    $this->loadDrushTranslation();
    $this->callProtected('askField', [['node' => ['article' => ['#label' => 'Article']]], 'node', 'article']);
  }

  /**
   * Loads Drush's dt() function, which only Drush's own bootstrap loads.
   */
  protected function loadDrushTranslation(): void {
    if (!function_exists('dt')) {
      require_once InstalledVersions::getInstallPath('drush/drush') . '/includes/output.inc';
    }
  }

  /**
   * Loads Drush's console style class.
   *
   * Drush 12 and early Drush 13 releases keep the class outside their
   * Composer autoload paths and register it in their own bootstrap. This
   * registers the same path.
   */
  protected function loadDrushStyle(): void {
    if (!class_exists(DrushStyle::class)) {
      $loader = new ClassLoader();
      $loader->addPsr4('Drush\\', InstalledVersions::getInstallPath('drush/drush') . '/src-symfony-compatibility/v6');
      $loader->register();
    }
  }

  /**
   * Calls a protected method on the Commands instance via reflection.
   */
  protected function callProtected(string $method, array $args = []): mixed {
    $ref = new \ReflectionMethod($this->commands, $method);
    return $ref->invokeArgs($this->commands, $args);
  }

}
