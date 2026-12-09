<?php

declare(strict_types=1);

namespace Drupal\Tests\filefield_paths\Kernel;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Group;
use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\filefield_paths\Form\SettingsForm;

/**
 * Tests the settings form.
 *
 * @group filefield_paths
 * @covers \Drupal\filefield_paths\Form\SettingsForm
 */
#[Group('filefield_paths')]
#[RunTestsInSeparateProcesses]
class SettingsFormTest extends KernelTestBase {

  /**
   * Modules to enable.
   *
   * @var array<string>
   */
  protected static $modules = [
    'system',
    'user',
    'file',
    'field',
    'filefield_paths',
  ];

  /**
   * The form under test.
   */
  protected SettingsForm $form;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['filefield_paths']);
    $this->form = SettingsForm::create($this->container);
  }

  /**
   * Tests the form ID.
   */
  public function testGetFormId(): void {
    $this->assertSame('filefield_paths_settings_form', $this->form->getFormId());
  }

  /**
   * Tests that buildForm sets the default temp_location value.
   */
  public function testBuildFormSetsDefaultTempLocation(): void {
    $form = $this->form->buildForm([], new FormState());
    $this->assertArrayHasKey('temp_location', $form);
    $this->assertNotEmpty($form['temp_location']['#default_value']);
    $this->assertStringContainsString('://', $form['temp_location']['#default_value']);
  }

  /**
   * Tests that buildForm uses the stored config value when set.
   */
  public function testBuildFormUsesStoredConfig(): void {
    $this->config('filefield_paths.settings')
      ->set('temp_location', 'private://custom')
      ->save();

    $form = $this->form->buildForm([], new FormState());
    $this->assertSame('private://custom', $form['temp_location']['#default_value']);
  }

  /**
   * The token list link is left out when the Token module is not installed.
   */
  public function testBuildFormHasNoTokenLinkWithoutToken(): void {
    $form = $this->form->buildForm([], new FormState());
    $this->assertArrayNotHasKey('token_tree', $form);
  }

  /**
   * The token list link shows global tokens when the Token module is installed.
   */
  public function testBuildFormLinksToTokensWithToken(): void {
    $this->enableModules(['token']);
    $form = SettingsForm::create($this->container)->buildForm([], new FormState());
    $this->assertSame('token_tree_link', $form['token_tree']['#theme']);
    $this->assertSame([], $form['token_tree']['#token_types']);
  }

  /**
   * Tests that submitForm persists the value.
   */
  public function testSubmitFormSavesValue(): void {
    $form_state = new FormState();
    $form_state->setValues(['temp_location' => 'temporary://my-path']);

    $form = [];
    $this->form->submitForm($form, $form_state);

    $this->assertSame('temporary://my-path', $this->config('filefield_paths.settings')->get('temp_location'));
  }

  /**
   * Tests that validateForm rejects a missing scheme.
   */
  public function testValidateRejectsMissingScheme(): void {
    $form_state = new FormState();
    $form_state->setValues(['temp_location' => 'no-scheme-here']);

    $form = [];
    $this->form->validateForm($form, $form_state);
    $this->assertTrue($form_state->hasAnyErrors());
  }

  /**
   * Tests that validateForm accepts a valid scheme.
   */
  public function testValidateAcceptsValidScheme(): void {
    $form_state = new FormState();
    $form_state->setValues(['temp_location' => 'temporary://filefield_paths']);

    $form = [];
    $this->form->validateForm($form, $form_state);
    $this->assertFalse($form_state->hasAnyErrors());
  }

  /**
   * Tests that validateForm rejects an unregistered scheme.
   */
  public function testValidateRejectsInvalidScheme(): void {
    $form_state = new FormState();
    $form_state->setValues(['temp_location' => 'unknown://path']);

    $form = [];
    $this->form->validateForm($form, $form_state);
    $this->assertTrue($form_state->hasAnyErrors());
  }

  /**
   * A token location validates, and only its fixed part is created.
   *
   * @see https://www.drupal.org/i/3187675
   */
  public function testValidateAcceptsTokenLocation(): void {
    $form_state = new FormState();
    $form_state->setValues(['temp_location' => 'public://ffp-tokens/[date:custom:Y]']);

    $form = [];
    $this->form->validateForm($form, $form_state);
    $this->assertFalse($form_state->hasAnyErrors());
    $this->assertDirectoryExists('public://ffp-tokens');
    $this->assertDirectoryDoesNotExist('public://ffp-tokens/[date:custom:Y]');
  }

  /**
   * A token location needs a fixed directory before its first token.
   *
   * Previews and redirects only know the part before the first token, and
   * they ignore a location whose fixed part is the scheme root.
   *
   * @see https://www.drupal.org/i/3187675
   */
  public function testValidateRejectsTokenLocationAtTheSchemeRoot(): void {
    $form_state = new FormState();
    $form_state->setValues(['temp_location' => 'temporary://[date:custom:Y]']);

    $form = [];
    $this->form->validateForm($form, $form_state);
    $this->assertArrayHasKey('temp_location', $form_state->getErrors());
  }

}
