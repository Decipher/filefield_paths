<?php

/**
 * @file
 * Runs the Drush command batch in the test process.
 *
 * Drush's drush_backend_batch_process() starts a new Drush process to run the
 * batch, and a kernel test has no Drush site to start. The command class
 * calls the function without a leading backslash, so PHP looks in the
 * command's namespace first and finds this one. It hands the batch to core,
 * which runs a non-progressive batch in one pass in the same process.
 */

declare(strict_types=1);

namespace Drupal\filefield_paths\Drush\Commands;

/**
 * Runs the current batch with the core batch API.
 */
function drush_backend_batch_process(): void {
  batch_process();
}
