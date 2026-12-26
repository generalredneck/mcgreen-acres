<?php

declare(strict_types=1);

namespace Drupal\advancedqueue\Command;

use Drupal\advancedqueue\ProcessorInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Processes a queue.
 *
 * Runs through core's CLI (vendor/bin/dr) and Drush 15+, and through Drush 13
 * via \Drupal\advancedqueue\Drush\Commands.
 */
#[AsCommand(
  name: self::NAME,
  description: self::DESCRIPTION,
)]
class QueueProcessCommand extends Command {

  public const string NAME = 'advancedqueue:queue:process';

  public const string DESCRIPTION = 'Process a queue.';

  use StringTranslationTrait;

  /**
   * Constructs a new QueueProcessCommand object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\advancedqueue\ProcessorInterface $processor
   *   The queue processor.
   */
  final public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected ProcessorInterface $processor,
  ) {
    parent::__construct();
  }

  /**
   * Instantiates the command for Drush 13, which doesn't autowire.
   *
   * @param \Psr\Container\ContainerInterface $container
   *   The container.
   *
   * @return static
   *   The command.
   *
   * @see \Drupal\advancedqueue\Drush\Commands
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('entity_type.manager'),
      $container->get('advancedqueue.processor'),
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    // Set explicitly: subclasses don't inherit the #[AsCommand] attribute.
    $this
      ->setName(self::NAME)
      ->setDescription(self::DESCRIPTION)
      ->addArgument('queue_id', InputArgument::REQUIRED, 'The queue ID.')
      ->addOption('timeout', NULL, InputOption::VALUE_REQUIRED, 'The maximum execution time of the script. Be warned that this is a rough estimate as the time is only checked between two items.', 90)
      ->addUsage('queuename --timeout=60');
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $queue_id = $input->getArgument('queue_id');
    /** @var \Drupal\advancedqueue\Entity\QueueInterface|null $queue */
    $queue = $this->entityTypeManager->getStorage('advancedqueue_queue')->load($queue_id);
    if (!$queue) {
      throw new \InvalidArgumentException(sprintf('Could not find queue "%s".', $queue_id));
    }

    if (extension_loaded('pcntl')) {
      pcntl_async_signals(TRUE);
      pcntl_signal(SIGTERM, fn () => $this->processor->stop());
      pcntl_signal(SIGINT, fn () => $this->processor->stop());
    }

    // It is up to Processor implementations to respect the processing time,
    // see \Drupal\advancedqueue\Processor.
    $queue->setProcessingTime((int) $input->getOption('timeout'));

    $start = microtime(TRUE);
    $num_processed = $this->processor->processQueue($queue);
    $elapsed = microtime(TRUE) - $start;

    (new SymfonyStyle($input, $output))->success((string) $this->t('Processed @count jobs from the @queue queue in @elapsed seconds.', [
      '@count' => $num_processed,
      '@queue' => $queue->label(),
      '@elapsed' => round($elapsed, 2),
    ]));
    return Command::SUCCESS;
  }

}
