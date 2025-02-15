<?php

namespace Drupal\advancedqueue_test\Plugin\AdvancedQueue\JobType;

use Drupal\advancedqueue\Plugin\AdvancedQueue\Backend\BackendInterface;
use Drupal\advancedqueue\Job;
use Drupal\advancedqueue\JobResult;
use Drupal\advancedqueue\Plugin\AdvancedQueue\JobType\JobTypeBase;

/**
 * Skip duplicate job.
 *
 * @AdvancedQueueJobType(
 *   id = "skip_duplicates",
 *   label = @Translation("Skip duplicates"),
 *   allow_duplicates = false,
 * )
 */
class SkipDuplicates extends JobTypeBase {

  /**
   * {@inheritdoc}
   */
  public function process(Job $job) {
    return JobResult::success();
  }

  /**
   * {@inheritdoc}
   */
  public function handleDuplicateJobs(Job $job, array $duplicates, BackendInterface $backend): ?Job {
    // Return a null to cancel enqueuing of the new job.
    return NULL;
  }
  
}
