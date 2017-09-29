<?php

namespace Drupal\advancedqueue\Queue;

use Drupal\Core\Database\Connection;
use Drupal\Core\Queue\DatabaseQueue;
use Drupal\Core\Database\Query\Merge;

/**
 * AdvancedQueue database implementation.
 *
 * @ingroup queue
 */
class AdvancedQueueDatabase extends DatabaseQueue {

  /**
   * Use our own storage table.
   */
  const TABLE_NAME = 'advancedqueue';

  /**
   * Status codes.
   */
  const STATUS_QUEUED = -1;
  const STATUS_PROCESSING = 0;
  const STATUS_SUCCESS = 1;
  const STATUS_FAILED = 2;
  const STATUS_RETRY = 3;

  protected $schema_columns = [];

  /**
   * {@inheritdoc}
   */
  public function __construct($name, Connection $connection) {
    parent::__construct($name, $connection);

    // @TODO: Load the schema for our table and set up our valid columns.
  }

  protected function doCreateItem($data, $meta) {
    $fields = array_intersect_key($meta, $this->schema_columns);

    $fields += [
      'item_key' => NULL,
      'queue_name' => $this->name,
      'uid' => 0, // @TODO: User
      'created' => time(),
      'status' => 0, // @TODO: Statuses...?
      'data' => serialize($data),
    ];

    if (!empty($meta['item_key'])) {
      // We allow replacing existing items based on their key. That means we
      // need a bunch of logic in this spot.
      $key = $fields['item_key'];
      unset($fields['item_key']);
      // Merge.
      $query = $this->connection->merge(static::TABLE_NAME)
        ->key(['item_key' => $key])
        ->insertFields($fields)
        ->updateFields($fields);
      $result = $query->execute();
      if (!is_null($result)) {
        // We have a winner. Get the ID.
        $id = $this->connection->select(static::TABLE_NAME)
          ->fields(['item_id'])
          ->condition('item_key', $key)
          ->execute()
          ->fetchField();

        return $id;
      }
      else {
        return FALSE;
      }
    }
    else {
      // Insert.
      $query = $this->connection->insert(static::TABLE_NAME)
        ->fields($fields);
      return $query->execute();
    }
  }

  /**
   * {@inheritdoc}
   */
  public function createItem($data) {
    $this->createAdvancedItem($data, []);
  }

  /**
   * {@inheritdoc}
   */
  public function releaseItem($item) {
    try {
      // This function allows the item's creation date and data package to
      // be modified and requeued for later.
      $update = $this->connection->update(static::TABLE_NAME)
        ->fields([
          'expire' => NULL,
          'status' => static::STATUS_QUEUED,
          'created' => $item->created,
          'data' => serialize($item->data),
        ])
        ->condition('item_id', $item->item_id);
      return $update->execute();
    }
    catch (\Exception $e) {
      $this->catchException($e);
      // If the table doesn't exist we should consider the item released.
      return TRUE;
    }
  }

  /**
   * {@inheritdoc}
   */
  public function deleteItem($item) {
    try {
      $update = $this->connection->update(static::TABLE_NAME)
        ->fields([
          'expire' => NULL,
          'status' => !empty($item->status) ? $item->status : static::STATUS_SUCCESS,
          'result' => serialize(isset($item->result) ? $item->result : array()),
          'processed' => time(),
        ])
        ->condition('item_id', $item->item_id);
      return $update->execute();
    }
    catch (\Exception $e) {
      $this->catchException($e);
      // If the table doesn't exist we should consider the item released.
      return TRUE;
    }
  }

  /**
   * {@inheritdoc}
   */
  public function claimItem($lease_time = 30) {
    // Claim an item by updating its expire fields. If claim is not successful
    // another thread may have claimed the item in the meantime. Therefore loop
    // until an item is successfully claimed or we are reasonably sure there
    // are no unclaimed items left.
    while (TRUE) {
      try {
        $params = [
          ':name' => $this->name,
          ':status' => static::STATUS_QUEUED,
          ':created' => time(),
        ];
        $item = $this->connection->queryRange('SELECT * FROM {' . static::TABLE_NAME . '} q WHERE status = :status AND expire IS NULL AND created <= :created AND queue_name = :name ORDER BY created, item_id ASC', 0, 1, $params)->fetchObject();
      }
      catch (\Exception $e) {
        $this->catchException($e);
        // If the table does not exist there are no items currently available to
        // claim.
        return FALSE;
      }
      if ($item) {
        // Try to update the item. Only one thread can succeed in UPDATEing the
        // same row. We cannot rely on REQUEST_TIME because items might be
        // claimed by a single consumer which runs longer than 1 second. If we
        // continue to use REQUEST_TIME instead of the current time(), we steal
        // time from the lease, and will tend to reset items before the lease
        // should really expire.
        $update = $this->connection->update(static::TABLE_NAME)
          ->fields([
            'expire' => time() + $lease_time,
          ])
          ->condition('item_id', $item->item_id)
          ->isNull('expire');
        // If there are affected rows, this update succeeded.
        if ($update->execute()) {
          $item->data = unserialize($item->data);
          return $item;
        }
      }
      else {
        // No items currently available to claim.
        return FALSE;
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function createAdvancedItem($data, $meta) {
    // @TODO: Isn't there a less-weird way to structure this function??
    $try_again = FALSE;
    try {
      $id = $this->doCreateItem($data, $meta);
    }
    catch (\Exception $e) {
      // If there was an exception, try to create the table.
      if (!$try_again = $this->ensureTableExists()) {
        // If the exception happened for other reason than the missing table,
        // propagate the exception.
        throw $e;
      }
    }
    // Now that the table has been created, try again if necessary.
    if ($try_again) {
      $id = $this->doCreateItem($data);
    }

    return $id;
  }

  /**
   * {@inheritdoc}
   */
  public function garbageCollection() {
    try {
      // Clean up batches, they are special.
      $this->connection->delete(static::TABLE_NAME)
        ->condition('created', REQUEST_TIME - 864000, '<')
        ->condition('queue_name', 'drupal_batch:%', 'LIKE')
        ->execute();

      // We deliberately don't reset expired items until Christian figures out
      // what the right thing to do here is. @TODO.
    }
    catch (\Exception $e) {
      $this->catchException($e);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function numberOfItems() {
    try {
      return $this->connection->query('SELECT COUNT(item_id) FROM {' . static::TABLE_NAME . '} WHERE queue_name = :name AND status = ' . static::STATUS_QUEUED, [':name' => $this->name])
        ->fetchField();
    }
    catch (\Exception $e) {
      $this->catchException($e);
      // If there is no table there cannot be any items.
      return 0;
    }
  }

  /**
   * Defines the schema for the advancedqueue table.
   */
  public function schemaDefinition() {
    $schema = parent::schemaDefinition();

    // Slightly more clear naming for the queue name column.
    $schema['fields']['queue_name'] = $schema['fields']['name'];
    unset($schema['fields']['name']);

    // Use a null for the default of expire.
    $schema['fields']['expire']['not null'] = FALSE;
    unset($schema['fields']['expire']['default']);

    $schema['fields'] += [
      'item_key' => [
        'type' => 'varchar_ascii',
        'length' => 255,
        'not null' => FALSE,
        'description' => 'The unique key of the queue item, if any.',
      ],
      'uid' => [
        'type' => 'int',
        'type' => 'int',
        'unsigned' => TRUE,
        'not null' => TRUE,
        'description' => 'The user to which the item belongs.',
      ],
      'label' => [
        'type' => 'varchar',
        'length' => 400,
        'not null' => TRUE,
        'description' => 'The title of this item.',
      ],
      'processed' => [
        'type' => 'int',
        'not null' => TRUE,
        'default' => 0,
        'description' => 'Timestamp when the item was processed.',
      ],
      'status' => [
        'type' => 'int',
        'not null' => TRUE,
        'default' => -1,
        'size' => 'tiny',
        'description' => 'Indicates whether the item has been processed (-1 = queue, 0 = processing, 1 = successfully processed, 2 = failed).',
      ],
      'result' => [
        'type' => 'blob',
        'not null' => FALSE,
        'size' => 'big',
        'serialize' => TRUE,
        'description' => 'The arbitrary result for the item, only significant if {advancedqueue}.status <> 0',
      ],
    ];

    $schema['unique keys']['item_key'] = ['item_key'];

    return $schema;
  }

  /**
   * {@inheritdoc}
   */
  public function deleteQueue() {
    try {
      $this->connection->delete(static::TABLE_NAME)
        ->condition('queue_name', $this->name)
        ->execute();
    }
    catch (\Exception $e) {
      $this->catchException($e);
    }
  }
}

