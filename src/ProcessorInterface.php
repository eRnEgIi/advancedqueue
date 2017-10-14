<?php

namespace Drupal\advancedqueue;

use Drupal\advancedqueue\Entity\QueueInterface;

/**
 * Provides the interface for queue processors.
 */
interface ProcessorInterface {

  /**
   * Processes the given queue.
   *
   * Jobs will be claimed and processed one by one until the configured
   * processing time ($queue->getProcessingTime()) passes.
   *
   * @param \Drupal\advancedqueue\Entity\QueueInterface $queue
   *   The queue.
   */
  public function processQueue(QueueInterface $queue);

  /**
   * Processes the given job.
   *
   * @param \Drupal\advancedqueue\Job $job
   *   The job.
   * @param \Drupal\advancedqueue\Entity\QueueInterface $queue
   *   The parent queue.
   */
  public function processJob(Job $job, QueueInterface $queue);

}
