<?php

declare(strict_types=1);

namespace Drupal\advancedqueue\Command;

use Drupal\advancedqueue\Job;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Component\Serialization\Yaml;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Lists the queues and their job counts.
 *
 * Runs through core's CLI (vendor/bin/dr) and Drush 15+, and through Drush 13
 * via \Drupal\advancedqueue\Drush\Commands.
 */
#[AsCommand(
  name: self::NAME,
  description: self::DESCRIPTION,
)]
class QueueListCommand extends Command {

  public const string NAME = 'advancedqueue:queue:list';

  public const string DESCRIPTION = 'List queues.';

  use StringTranslationTrait;

  /**
   * Constructs a new QueueListCommand object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   */
  final public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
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
      ->addOption('format', NULL, InputOption::VALUE_REQUIRED, 'The output format: table, json or yaml.', 'table');
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $count_labels = [
      Job::STATE_QUEUED => $this->t('Queued'),
      Job::STATE_PROCESSING => $this->t('Processing'),
      Job::STATE_SUCCESS => $this->t('Success'),
      Job::STATE_FAILURE => $this->t('Failure'),
    ];

    $rows = [];
    /** @var \Drupal\advancedqueue\Entity\QueueInterface $queue */
    foreach ($this->entityTypeManager->getStorage('advancedqueue_queue')->loadMultiple() as $queue) {
      $jobs = [];
      foreach ($queue->getBackend()->countJobs() as $state => $count) {
        $jobs[] = sprintf('%s: %s', $count_labels[$state], $count);
      }
      $rows[] = [
        'id' => $queue->id(),
        'label' => (string) $queue->label(),
        'jobs' => implode(' | ', $jobs),
      ];
    }

    $format = $input->getOption('format');
    if ($format === 'json') {
      $output->writeln(json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }
    elseif ($format === 'yaml') {
      $output->write(Yaml::encode($rows));
    }
    elseif ($format === 'table') {
      (new SymfonyStyle($input, $output))->table([
        (string) $this->t('ID'),
        (string) $this->t('Label'),
        (string) $this->t('Jobs'),
      ], $rows);
    }
    else {
      throw new \InvalidArgumentException(sprintf('Unknown format "%s", use table, json or yaml.', $format));
    }
    return Command::SUCCESS;
  }

}
