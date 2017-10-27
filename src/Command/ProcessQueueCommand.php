<?php

namespace Drupal\advancedqueue\Command;

// @codingStandardsIgnoreStart
use Drupal\Console\Core\Command\Command;
use Drupal\Console\Core\Command\Shared\CommandTrait;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Drupal\Console\Annotations\DrupalCommand;
use Drupal\Console\Core\Style\DrupalStyle;
// @codingStandardsIgnoreEnd

/**
 * Class ProcessQueueCommand.
 *
 * @DrupalCommand (
 *   extension="advancedqueue",
 *   extensionType="module"
 * )
 */
class ProcessQueueCommand extends Command {

  use CommandTrait;

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * Constructs a new ProcessQueueCommand object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   */
  public function __construct(EntityTypeManagerInterface $entity_type_manager) {
    parent::__construct();

    $this->entityTypeManager = $entity_type_manager;
  }

  /**
   * {@inheritdoc}
   */
  protected function configure() {
    $this
      ->setName('advancedqueue:process:queue')
      ->addArgument('queue_id', InputArgument::REQUIRED, 'The queue ID')
      ->setDescription($this->trans('commands.advancedqueue.process.queue.description'));
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output) {
    $queue_id = $input->getArgument('queue_id');
    $queue_storage = $this->entityTypeManager->getStorage('advancedqueue_queue');
    /** @var \Drupal\advancedqueue\Entity\QueueInterface $queue */
    $queue = $queue_storage->load($queue_id);
    if (!$queue) {
      throw new \RuntimeException(sprintf('Could not find queue "%s".', $queue_id));
    }

    /** @var \Drupal\advancedqueue\ProcessorInterface $processor */
    $processor = \Drupal::service('advancedqueue.processor');
    //$io = new DrupalStyle($input, $output);
    //$processor->setIo($io);
    //$processor->setTranslator($this->translator);
    $processor->processQueue($queue);
  }

}
