<?php

namespace Drupal\advancedqueue_test\Plugin\AdvancedQueue\JobType;

use Drupal\advancedqueue\Job;
use Drupal\advancedqueue\JobResult;
use Drupal\advancedqueue\Plugin\AdvancedQueue\JobType\JobTypeBase;

/**
 * Throw an exception on duplicate job.
 * 
 * Relies on the parent implementation of handleDuplicateJobs().
 *
 * @AdvancedQueueJobType(
 *   id = "reject_duplicates",
 *   label = @Translation("Reject duplicates"),
 *   allow_duplicates = false,
 * )
 */
class RejectDuplicates extends JobTypeBase {

  /**
   * {@inheritdoc}
   */
  public function process(Job $job) {
    return JobResult::success();
  }

}
