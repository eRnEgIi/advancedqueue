<?php

namespace Drupal\advancedqueue\Queue;

use Drupal\Core\Queue\QueueDatabaseFactory;

/**
 * Defines a factory for an AdvancedQueue database queue.
 */
class AdvancedQueueDatabaseFactory extends QueueDatabaseFactory {

  /**
   * Constructs a new queue object for a given name.
   *
   * @param string $name
   *   The name of the requested queue.
   *
   * @return \Drupal\Core\Queue\DatabaseQueue
   *   A queue class for the specified queue.
   */
  public function get($name) {
    return new AdvancedQueueDatabase($name, $this->connection);
  }

}
