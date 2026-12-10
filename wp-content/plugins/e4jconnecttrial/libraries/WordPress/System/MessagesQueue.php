<?php
/** 
 * @package     E4jConnect Trial - Libraries
 * @subpackage  wordpress
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2023 E4J s.r.l. All Rights Reserved.
 * @license     http://www.gnu.org/licenses/gpl-2.0.html GNU/GPL
 * @link        https://vikwp.com
 */

namespace E4JConnect\Trial\WordPress\System;

// No direct access
defined('ABSPATH') or die('No script kiddies please!');

/**
 * Helpers class used to collect messages and display them according to
 * the WordPress notices standards.
 * 
 * The messages are saved by using the following JSON structure:
 * 
 * {
 *     "success": [...],
 *     "info": [...],
 *     "warning": [...],
 *     "error": [...]
 * }
 * 
 * The system will register a transient for each session ID.
 * 
 * @see wp_get_session_token()
 * 
 * @since 1.0
 */
class MessagesQueue
{
    /**
     * Singleton design pattern.
     * 
     * @var MessagesQueue
     */
    protected static $instance = null;

    /**
     * The queue containing the messages to display, grouped per message type:
     * info, success, error, warning.
     * 
     * @var array
     */
    protected $queue = [];

    /**
     * The string used to identify the session of the user, needed to
     * make sure that the enqueued messages are properly displayed to
     * the correct user.
     * 
     * @var string
     */
    protected $sessionId;

    /**
     * Singleton access point.
     * @todo replace with dependency-injection pattern
     * 
     * @return  static
     */
    public static function getInstance()
    {
        if (static::$instance === null)
        {
            static::$instance = new static;
        }

        return static::$instance;
    }

    /**
     * Class contructor.
     */
    public function __construct()
    {
        // identify the user session through the cookie token
        $this->sessionId = wp_get_session_token();

        // get system messages saved within the transient
        $messages = get_transient('e4jconnect_system_messages_' . $this->sessionId, null);

        // init queue with the messages saved in the WP options
        $this->queue = $messages ? json_decode($messages, true) : [];
    }

    /**
     * Class destructor.
     */
    public function __destruct()
    {
        if ($this->queue)
        {
            // The system wasn't able to display the message, register it to be displayed at the next page loading.
            // The messages will be preserved only for 15 minutes.
            set_transient('e4jconnect_system_messages_' . $this->sessionId, json_encode($this->queue), 15 * MINUTE_IN_SECONDS);
        }
        else
        {
            // delete transient, if any
            delete_transient('e4jconnect_system_messages_' . $this->sessionId);
        }
    }

    /**
     * Registers an information message.
     * 
     * @see add()
     */
    public function info(string $message)
    {
        $this->add($message, 'info');
    }

    /**
     * Registers a successful message.
     * 
     * @see add()
     */
    public function success(string $message)
    {
        $this->add($message, 'success');
    }

    /**
     * Registers an error message.
     * 
     * @see add()
     */
    public function error(string $message)
    {
        $this->add($message, 'error');
    }

    /**
     * Registers a warning message.
     * 
     * @see add()
     */
    public function warning(string $message)
    {
        $this->add($message, 'warning');
    }

    /**
     * Register a message within the queue.
     * 
     * @param   string  $message  The message to enqueue.
     * @param   string  $type     The message type.
     * 
     * @return  bool    True if added, false if duplicate.
     */
    public function add(string $message, string $type)
    {
        if (!isset($this->queue[$type]))
        {
            // create category for the first time
            $this->queue[$type] = [];
        }

        // make sure the same message hasn't been registered yet
        if (in_array($message, $this->queue[$type]))
        {
            // duplicate message
            return false;
        }

        $this->queue[$type][] = $message;

        return true;
    }

    /**
     * Displays all the messages and flushes the queue.
     * 
     * @param   bool  $return  True to return the messages as a string,
     *                         false to directly echo them.
     * 
     * @return  string|void
     */
    public function display($return = false)
    {
        $html = '';

        // iterate the messages queue, per group
        foreach ($this->queue as $group => $messages)
        {
            foreach ($messages as $message)
            {
                // in case the message is plain text, wrap message in a paragraph
                if (strip_tags($message) === $message)
                {
                    $message = '<p>' . $message . '</p>';
                }

                // display message
                $html .= '<div class="notice notice-' . $group . ' is-dismissible">' . $message . '</div>';
            }
        }

        // clear the queue
        $this->queue = [];

        if ($return)
        {
            return $html;
        }

        echo $html;
    }
}
