<?php

namespace Drupal\advancedqueue;

use Drupal\Core\Config\Entity\ConfigEntityListBuilder;
use Drupal\Core\Entity\EntityInterface;

/**
 * Defines the list builder for queues.
 */
class QueueListBuilder extends ConfigEntityListBuilder {

  /**
   * {@inheritdoc}
   */
  public function buildHeader() {
    $header['label'] = $this->t('Queue');
    $header['jobs'] = $this->t('Jobs');
    return $header + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity) {
    /** @var \Drupal\advancedqueue\Entity\QueueInterface $entity */
    $count_labels = [
      Job::STATE_QUEUED => $this->t('Queued'),
      Job::STATE_PROCESSING => $this->t('Processing'),
      Job::STATE_SUCCESS => $this->t('Success'),
      Job::STATE_FAILURE => $this->t('Failure'),
    ];
    $jobs = [];
    foreach ($entity->getBackend()->countJobs() as $state => $count) {
      $jobs[] = sprintf('%s: %s', $count_labels[$state], $count);
    }
    $row['label'] = $entity->label();
    $row['jobs'] = implode(' | ', $jobs);

    return $row + parent::buildRow($entity);
  }

}
