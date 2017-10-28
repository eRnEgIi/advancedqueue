<?php

namespace Drupal\advancedqueue;

use Drupal\advancedqueue\Entity\QueueInterface;
use Drupal\Component\Datetime\TimeInterface;

/**
 * Provides the default queue processor.
 *
 * @todo Throw events.
 */
class Processor implements ProcessorInterface {

  /**
   * The current time.
   *
   * @var \Drupal\Component\Datetime\TimeInterface
   */
  protected $time;

  /**
   * The job type manager.
   *
   * @var \Drupal\advancedqueue\JobTypeManager
   */
  protected $jobTypeManager;

  /**
   * Constructs a new Processor object.
   *
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The current time.
   * @param \Drupal\advancedqueue\JobTypeManager $job_type_manager
   *   The queue job type manager.
   */
  public function __construct(TimeInterface $time, JobTypeManager $job_type_manager) {
    $this->time = $time;
    $this->jobTypeManager = $job_type_manager;
  }

  /**
   * {@inheritdoc}
   */
  public function processQueue(QueueInterface $queue) {
    // Start from a clean slate.
    $queue->getBackend()->cleanupQueue();
    // Allow unlimited processing time only on the CLI.
    $processing_time = $queue->getProcessingTime();
    if ($processing_time == 0 && PHP_SAPI != 'cli') {
      $processing_time = 90;
    }
    $expected_end = $this->time->getCurrentTime() + $processing_time;
    $num_processed = 0;

    while (TRUE) {
      $job = $queue->getBackend()->claimJob();
      if (!$job) {
        // The queue is empty. Stop here.
        break;
      }
      $this->processJob($job, $queue);
      $num_processed++;

      if ($processing_time && $this->time->getCurrentTime() >= $expected_end) {
        // Time limit reached. Stop here.
        break;
      }
    }

    return $num_processed;
  }

  /**
   * {@inheritdoc}
   */
  public function processJob(Job $job, QueueInterface $queue) {
    $this->onBeforeProcessing($job);

    try {
      $job_type = $this->jobTypeManager->createInstance($job->getType());
      $result = $job_type->process($job);
    }
    catch (\Exception $e) {
      $job_type = NULL;
      $result = JobResult::failure($e->getMessage());
      $this->onException($e, $job);
    }

    // Update the job with the result.
    $job->setState($result->getState());
    $job->setMessage($result->getMessage());

    // Pass the job back to the backend.
    $queue_backend = $queue->getBackend();
    if ($job->getState() == Job::STATE_SUCCESS) {
      $queue_backend->onSuccess($job);
    }
    elseif ($job->getState() == Job::STATE_FAILURE) {
      // The job will be retried if the job type allows it, as long as
      // the reason for the failure is not an exception.
      if ($job_type && $job_type->getMaxRetries() && FALSE) {
        $queue_backend->retryJob($job, $job_type->getRetryDelay());
      }
      else {
        $queue_backend->onFailure($job);
      }
    }

    return $result;
  }

  /**
   * Called before a job is processed.
   *
   * @param \Drupal\advancedqueue\Job $job
   *   The job.
   */
  protected function onBeforeProcessing(Job $job) {}

  /**
   * Called when an exception is thrown while processing a job.
   *
   * @param \Exception $exception
   *   The thrown exception.
   * @param \Drupal\advancedqueue\Job $job
   *   The job.
   */
  protected function onException(\Exception $exception, Job $job) {
    watchdog_exception('cron', $exception);
  }

}
