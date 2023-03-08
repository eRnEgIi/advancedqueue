<?php

namespace Drupal\advancedqueue_rabbitmq\Plugin\AdvancedQueue\Backend;

use Drupal\advancedqueue\Job;
use Drupal\advancedqueue\Plugin\AdvancedQueue\Backend\BackendBase;
use Drupal\advancedqueue\Plugin\AdvancedQueue\Backend\SupportsListingJobsInterface;
use Drupal\Core\Form\FormStateInterface;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Exception\AMQPIOWaitException;
use PhpAmqpLib\Exception\AMQPProtocolChannelException;
use PhpAmqpLib\Exception\AMQPTimeoutException;
use PhpAmqpLib\Message\AMQPMessage;
use PhpAmqpLib\Wire\AMQPTable;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides the rabbitmq queue backend.
 *
 * @AdvancedQueueBackend(
 *   id = "rabbitmq",
 *   label = @Translation("RabbitMQ"),
 * )
 */
class RabbitMQ extends BackendBase {

  /**
   * The AMQP or SSL connection.
   *
   * @var \PhpAmqpLib\Connection\AMQPSSLConnection|\PhpAmqpLib\Connection\AMQPStreamConnection
   */
  protected $connection;

  /**
   * Object that holds a channel to RabbitMQ.
   *
   * @var \PhpAmqpLib\Channel\AMQPChannel|null
   */
  protected $channel;

  /**
   * Continue listening ?
   *
   * @var bool
   */
  protected $continueListening = FALSE;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->connection = $container->get('rabbitmq.connection.factory')->getConnection();
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return parent::defaultConfiguration() + [
        'passive' => FALSE,
        'durable' => TRUE,
        'exclusive' => FALSE,
        'auto_delete' => FALSE,
        'nowait' => FALSE,
        'arguments' => [],
        'ticket' => NULL,
        'timeout' => 3,
      ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    $form = parent::buildConfigurationForm($form, $form_state);
    $settings = [
      'passive',
      'durable',
      'exclusive',
      'auto_delete',
      'nowait',
    ];
    foreach ($settings as $setting) {
      $label = ucwords($setting, '_');
      $form[$setting] = [
        '#type' => 'checkbox',
        '#return_value' => TRUE,
        '#default_value' => $this->configuration[$setting],
        '#title' => $this->t($label)
      ];
    }
    $form['timeout'] = [
      '#type' => 'number',
      '#default_value' => $this->configuration['timeout'],
      '#title' => $this->t('Timeout'),
      '#description' => $this->t('Timeout in seconds for waiting for a message from RabbitMQ server.'),
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state) {
    parent::submitConfigurationForm($form, $form_state);
    $settings = [
      'passive',
      'durable',
      'exclusive',
      'auto_delete',
      'nowait',
    ];
    foreach ($settings as $setting) {
      if ($form_state->hasValue($setting)) {
        $this->configuration[$setting] = $form_state->getValue($setting);
      }
    }
    if ($form_state->hasValue('timeout') && is_numeric($form_state->getValue('timeout'))) {
      $this->configuration['timeout'] = $form_state->getValue('timeout');
    }
  }

  /**
   * Mark listening as active.
   */
  public function startListening(): void {
    $this->continueListening = TRUE;
  }

  /**
   * Mark listening as inactive.
   */
  public function stopListening(): void {
    $this->continueListening = FALSE;
  }

  /**
   * Signal handler.
   *
   * On a timeout signal, the connections is already closed, so do not attempt
   * to shutdown the queue.
   */
  public function onTimeout(): void {
    $this->stopListening();
  }

  /**
   * Obtain an initialized channel to the queue.
   *
   * @return \PhpAmqpLib\Channel\AMQPChannel
   *   The queue channel.
   */
  public function getChannel(): AMQPChannel {
    if (FALSE === isset($this->channel)) {
      $this->channel = $this->connection
        ->getConnection()
        ->channel();

      // Initialize a queue on the channel.
      $this->getQueue($this->channel);
    }

    return $this->channel;
  }

  /**
   * Declare a queue and obtain information about the queue.
   *
   * @param \PhpAmqpLib\Channel\AMQPChannel $channel
   *   The queue channel.
   * @param array $optionsOverrides
   *   Options overriding the queue defaults.
   *
   * @return mixed|null
   *   Not strongly specified by php-amqplib. Expected to be a 3-item array:
   *   - ProtocolWriter
   *   - Number of items
   *   - Number of clients
   */
  protected function getQueue(AMQPChannel $channel, array $optionsOverrides = []) {
    // Declare the queue.
    $options = array_merge($this->configuration, $optionsOverrides);
    try {
      $queue = $channel->queue_declare(
        $this->queueId,
        $options['passive'] ?? FALSE,
        $options['durable'] ?? TRUE,
        $options['exclusive'] ?? FALSE,
        $options['auto_delete'] ?? TRUE,
        $options['nowait'] ?? FALSE,
        $options['arguments'] ?? NULL,
        $options['ticket'] ?? NULL
      );
    }
    catch (AMQPProtocolChannelException $e) {
      return NULL;
    }

    // Bind the queue to an exchange if defined.
    if ($queue && !empty($options['routing_keys'])) {
      foreach ($options['routing_keys'] as $routingKey) {
        [$exchange, $key] = explode('.', $routingKey, 2);
        $this->channel->queue_bind($this->queueId, $exchange, $key);
      }
    }

    return $queue;
  }

  /**
   * {@inheritdoc}
   */
  public function createQueue() {
    return $this->getQueue($this->getChannel());
  }

  /**
   * {@inheritdoc}
   */
  public function deleteQueue() {
    $channel = $this->getChannel();
    $channel->queue_purge($this->queueId);
    $channel->queue_delete($this->queueId);
  }

  /**
   * {@inheritdoc}
   */
  public function countJobs() {
    // Ensure each state gets a count, even if it's 0.
    $jobs = [
      Job::STATE_QUEUED => 0,
      Job::STATE_PROCESSING => 0,
      Job::STATE_SUCCESS => 0,
      Job::STATE_FAILURE => 0,
    ];
    // Retrieve information about the queue without modifying it.
    $queueOptions = ['passive' => TRUE];
    $queue = $this->getQueue($this->getChannel(), $queueOptions);
    $count = $queue ? array_slice($queue, 1, 1) : [];
    if (!empty($count)) {
      $jobs[Job::STATE_QUEUED] = $count[0];
    }
    return $jobs;
  }

  /**
   * {@inheritdoc}
   */
  public function enqueueJob(Job $job, $delay = 0) {
    $this->enqueueJobs([$job], $delay);
  }

  /**
   * {@inheritdoc}
   */
  public function enqueueJobs(array $jobs, $delay = 0) {
    $channel = $this->getChannel();
    foreach ($jobs as $job) {
      $job->setQueueId($this->queueId);
      $job->setState(Job::STATE_QUEUED);
      if (!$job->getAvailableTime()) {
        $job->setAvailableTime($this->time->getCurrentTime() + $delay);
      }
      // Data must be a string.
      $item = new AMQPMessage(json_encode($job->getPayload()), [
        'delivery_mode' => 2,
        'type' => $job->getType(),
        'timestamp' => $job->getAvailableTime(),
        'application_headers' => new AMQPTable([
          'x-num-retries' => $job->getNumRetries(),
        ]),
      ]);

      // Default exchange and routing keys.
      $exchange = '';
      $routingKey = $this->queueId;

      // Fetch exchange and routing key if defined,
      // only consider the first routing key for now.
      if (isset($this->options['routing_keys'][0])) {
        [$exchange, $routingKey] = explode('.', $this->options['routing_keys'][0], 2);
      }

      $channel->batch_basic_publish($item, $exchange, $routingKey);
    }
    $channel->publish_batch();
  }

  /**
   * {@inheritdoc}
   */
  public function retryJob(Job $job, $delay = 0) {
    if ($job->getState() != Job::STATE_FAILURE) {
      throw new \InvalidArgumentException('Only failed jobs can be retried.');
    }

    $job->setNumRetries($job->getNumRetries() + 1);
    $job->setAvailableTime($this->time->getCurrentTime() + $delay);
    $job->setState(Job::STATE_QUEUED);
    $this->enqueueJob($job, $delay);
  }

  /**
   * {@inheritdoc}
   */
  public function claimJob() {
    $this->startListening();
    $channel = $this->getChannel();
    $channel->basic_qos(0, 1, FALSE);
    // If there are no jobs, return NULL.
    if (!$channel->basic_get($this->queueId)) {
      return NULL;
    }
    $job = NULL;
    pcntl_signal(SIGALRM, [$this, 'onTimeout']);
    $callback = function (AMQPMessage $msg) use (&$job){
      $properties = $msg->get_properties();
      $num_retries = 0;
      if (!empty($properties['application_headers'])) {
        $data = $properties['application_headers']->getNativeData();
        if (!empty($data['x-num-retries'])) {
          $num_retries = $data['x-num-retries'];
        }
      }
      // Build the item to pass to the queue worker.
      $item = [
        'id' => $msg->getDeliveryTag(),
        'queue_id' => $this->queueId,
        'type' => $properties['type'],
        'available' => $properties['timestamp'],
        'payload' => json_decode($msg->body, TRUE),
        'state' => Job::STATE_QUEUED,
        'expires' => $this->time->getCurrentTime() + $this->configuration['lease_time'],
        'num_retries' => $num_retries,
      ];
      // Remove the item from the queue.
      $msg->getChannel()->basic_ack($item['id']);
      $job = new Job($item);
    };
    $timeout = $this->configuration['timeout'];
    if (!is_numeric($timeout) || $timeout <= 0) {
      $timeout = 0;
    }
    while ($this->continueListening) {
      try {
        $channel->basic_consume(
          $this->queueId,
          '',
          FALSE,
          FALSE,
          FALSE,
          FALSE,
          $callback
        );
        while (count($channel->callbacks) && $this->continueListening && !$job) {
          if ($timeout) {
            pcntl_alarm($timeout);
          }
          $channel->wait(NULL, FALSE, $timeout);
          if ($timeout) {
            pcntl_alarm(0);
          }
          $this->stopListening();
        }
      } catch (AMQPIOWaitException $e) {
        $this->stopListening();
        $channel->close();
      } catch (AMQPTimeoutException $e) {
        // If there are no more jobs available, stop listening.
        if (!$channel->basic_get($this->queueId)) {
          $this->stopListening();
        }
        else {
          $this->startListening();
        }
      }
    }
    return $job;
  }

  public function onSuccess(Job $job) {
    // TODO: Implement onSuccess() method.
  }

  public function onFailure(Job $job) {
    // TODO: Implement onFailure() method.
  }

}
