<?php
/** 
 * @package     E4jConnect Trial - Libraries
 * @subpackage  activation
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2023 E4J s.r.l. All Rights Reserved.
 * @license     http://www.gnu.org/licenses/gpl-2.0.html GNU/GPL
 * @link        https://vikwp.com
 */

namespace E4JConnect\Trial\Activation\Provider;

// No direct access
defined('ABSPATH') or die('No script kiddies please!');

/**
 * Declares a common interface to be used by the providers to complete an handshake.
 * 
 * @since 1.0
 */
interface ProviderInterface
{
    /**
     * Returns a FontAwesome icon.
     * 
     * @return  string  The icon.
     */
    public function getIconBadge();

    /**
     * Checks whether a connection has been estabilished.
     * 
     * @return  bool  True on success, false otherwise.
     */
    public function isConnected();

    /**
     * Completes the connection.
     * 
     * @param   array  $args  The authentication data.
     * 
     * @return  self   This object to support chaining.
     */
    public function connect(array $args);

    /**
     * Requests a connection logout.
     * 
     * @return  self  This object to support chaining.
     */
    public function logout();

    /**
     * Renders the authentication form.
     * 
     * @return  string  The HTML form.
     */
    public function render(array $data);

    /**
     * Executes once the backup, generated through this provider, is properly
     * installed (restored) into this website.
     * 
     * In case the provider needs to run extra steps, it is appropriate to
     * launch them here.
     * 
     * The providers are allowed to enqueue system messages here.
     * 
     * @return  void
     */
    public function onComplete();
}
