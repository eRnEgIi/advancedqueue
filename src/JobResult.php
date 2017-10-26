<?php

namespace Drupal\advancedqueue;

/**
 * Represents a job result.
 */
class JobResult {

  /**
   * The state.
   *
   * Job::STATE_SUCCESS or JOB::STATE_FAILURE.
   *
   * @var string
   */
  protected $state;

  /**
   * The message.
   *
   * @var string
   */
  protected $message;

  /**
   * Constructs a new JobResult object.
   *
   * @param string $state
   *   The state. Job::STATE_SUCCESS or JOB::STATE_FAILURE.
   * @param string $message
   *   The message. Optional.
   */
  public function __construct($state, $message = '') {
    $this->state = $state;
    $this->message = $message;
  }

  /**
   * Constructs a success result.
   *
   * @param string $message
   *   The message. Optional.
   *
   * @return static
   */
  public static function success($message = '') {
    return new static(Job::STATE_SUCCESS, $message);
  }

  /**
   * Constructs a failure result.
   *
   * @param string $message
   *   The message. Optional.
   *
   * @return static
   */
  public static function failure($message = '') {
    return new static(Job::STATE_FAILURE, $message);
  }

  /**
   * Gets the state.
   *
   * @return string
   *   The state. Job::STATE_SUCCESS or JOB::STATE_FAILURE.
   */
  public function getState() {
    return $this->state;
  }

  /**
   * Gets the message.
   *
   * @return string
   *   The message.
   */
  public function getMessage() {
    return $this->message;
  }

}
