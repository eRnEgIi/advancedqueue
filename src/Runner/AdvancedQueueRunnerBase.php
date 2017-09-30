<?php

namespace Drupal\advancedqueue\Runner;

use Drupal\Core\Queue\QueueFactory;
use Drupal\Core\Queue\QueueWorkerManagerInterface;

/**
 * @file Placeholder for eventual Drush command. Porting just the original
 * runner logic to here.
 */


abstract class AdvancedQueueRunnerBase implements AdvancedQueueRunnerInterface {

  /**
   * The queue factory used to get the actual queue to claim items from.
   * @var \Drupal\Core\Queue\QueueFactory
   */
  protected $queueFactory;

  /**
   * The queue worker manager, used to get workers and their definitions.
   * @var \Drupal\Core\Queue\QueueWorkerManagerInterface
   */
  protected $queueWorkerManager;

  /**
   * The queue worker objects.
   * @var \Drupal\advancedqueue\Queue\AdvancedQueueWorkerInterface[]
   */
  protected $queueWorkers = [];

  /**
   * The defined queue worker groups.
   * @var string[]
   */
  protected $queueWorkerGroups = [];

  /**
   * Constructs the queue runner.
   *
   * @param \Drupal\Core\Queue\QueueFactory $queueFactory
   *   The queue service.
   * @param \Drupal\Core\Queue\QueueWorkerManagerInterface $queueWorkerManager
   *   The queue plugin manager.
   */
  public function __construct(QueueFactory $queueFactory, QueueWorkerManagerInterface $queueWorkerManager) {
    $this->queueFactory = $queueFactory;
    $this->queueWorkerManager = $queueWorkerManager;
    $definitions = $this->queueWorkerManager->getDefinitions();

    // Go through our definitions to do some setup.
    foreach ($definitions as $name => $info) {
      $worker = $this->queueWorkerManager->createInstance($name);
      if ($worker instanceof AdvancedQueueWorkerInterface) {
        // Ensure the queue exists.
        $this->queueFactory->get($name)->createQueue();
        $this->queueWorkers[$name] = $this->queueWorkerManager->createInstance($name);
        // Set the group list.
        foreach ($worker->getGroups() as $group) {
          $this->queueWorkerGroups[] = $group;
        }
      }
    }
    // Make sure groups aren't duplicated.
    $this->queueWorkerGroups = array_unique($this->queueWorkerGroups);
  }

  /**
   * Set the runner to use a list of queue groups, throwing an exception if any
   * of the requested group names do not exist.
   *
   * @param string[] $groupNames
   *   The names of the groups being requested.
   */
  public function setGroups(array $groupNames) {
    $invalidGroups = array_diff($groupNames, $this->queueWorkerGroups);
    if (!empty($invalidGroups)) {
      $invalidGroupNames = implode(', ', $invalidGroups);
      throw new Exception('The following groups are invalid: ' . $invalidGroupNames);
    }
    else {
      // Set us up to process queue workers.
      $this->queueWorkerGroups = $groupNames;
      // All our groups are fine. Select only the queues that belong to any of
      // the requested groups.
      foreach ($this->queueWorkers as $name => $worker) {
        if (!array_intersect($this->queueWorkerGroups, $worker->getGroups())) {
          // Workers which don't belong to any group are excluded.
          unset($this->queueWorkers[$name]);
        }
      }
    }
  }

  /**
   * Set the runner to use a list of queues, throwing an exception if any of
   * the requested queues do not exist.
   *
   * @param string[] $queueNames
   *   The names of the queues being requested.
   */
  public function setQueues(array $queueNames) {
    $invalidQueues = array_diff($queueNames, array_keys($this->queueWorkers));
    if (!empty($invalidQueues)) {
      $invalidQueueNames = implode(', ', $invalidQueues);
      throw new Exception('The following queues are invalid: ' . $invalidQueueNames);
    }
    else {
      foreach ($this->queueWorkers as $name => $worker) {
        if (!in_array($name, $queueNames)) {
          unset($this->queueWorkers[$name]);
        }
      }
    }
  }

  /**
   * Processes AdvancedQueue worker queues.
   *
   * @param int $timeLimit
   *   A time limit in seconds.
   *   @TODO: Figure out the best way to allow going infinite.
   */
  protected function processQueues($timeLimit) {
    // Grab the defined cron queues.
    $end = time() + $timeLimit;
    while (time() < $end) {
      foreach ($this->queueWorkers as $name => $worker) {
        $leaseTime = $worker->getLeaseTime();
        $queue = $this->queueFactory->get($name);
        if ($item = $queue->claimItem($leaseTime)) {
          // This is the part which e.g. a FastCGI runner will reimplement.
          // The default process function simply phones the worker, but
          // FCGI will need to do more magical things.
          try {
            $result = $this->process($worker, $item);
            // @TODO: Assuming a result, handle it here.
          }
          catch (\Exception $e) {
            // @TODO: Exception logic goes here. See commented code below.
            // @TODO: Also, we probably need to generate correct $result sets
            // for known exceptions and handle the result later? TBD.

                // try {
                //   $queue_worker->processItem($item->data);
                //   $queue->deleteItem($item);
                // }
                // catch (RequeueException $e) {
                //   // The worker requested the task be immediately requeued.
                //   $queue->releaseItem($item);
                // }
                // catch (SuspendQueueException $e) {
                //   // If the worker indicates there is a problem with the whole queue,
                //   // release the item and skip to the next queue.
                //   $queue->releaseItem($item);

                //   watchdog_exception('cron', $e);

                //   // Skip to the next queue.
                //   continue 2;
                // }
                // catch (\Exception $e) {
                //   // In case of any other kind of exception, log it and leave the item
                //   // in the queue to be processed again later.
                //   watchdog_exception('cron', $e);
                // }
          }

          // If we make it all the way to here, it means nothing really bad was
          // thrown and we can go back to the beginning.
          continue 2;
        }
        // If the conditional above fails, then no item was claimed and we can
        // allow the foreach to take us to the next queue.
      }
    }
  }
}
