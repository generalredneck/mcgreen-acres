<?php

declare(strict_types=1);

namespace Drupal\advancedqueue\Drush\Commands;

use Drupal\advancedqueue\Command\QueueProcessCommand as BaseCommand;

/**
 * Exposes the console command to Drush 13, which discovers src/Drush/Commands.
 *
 * Core's CLI (vendor/bin/dr) and Drush 15+ load the parent class directly.
 */
final class QueueProcessCommand extends BaseCommand {}
