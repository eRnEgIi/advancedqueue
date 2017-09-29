<?php

namespace Drupal\advancedqueue\Queue;

use Drupal\Core\Queue\ReliableQueueInterface;

/**
 * An AdvancedQueue interface as a guide to later possible non-database
 * implementations.
 */
interface AdvancedQueueInterface extends ReliableQueueInterface {

  /**
   * Create an item with metadata for the item itself, allowing the caller to
   * manipulate the later queue behavior. This function replaces the default
   * implementation of createItem to order to pass along this metadata and
   * give our interface a method which identifies it.
   *
   * @param $data
   *   Arbitrary data to be associated with the new task in the queue.
   *
   * @param array $meta
   *   Metadata which is applied directly to the queue item, such as creation time, status, title, retries, unique key, etc.
   *
   * @return
   *   A unique ID if the item was successfully created and was added to the
   *   queue, otherwise FALSE.
   */
  public function createAdvancedItem($data, $meta);
}
