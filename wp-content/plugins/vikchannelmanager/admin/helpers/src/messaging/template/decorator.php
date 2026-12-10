<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

// No direct access
defined('ABSPATH') or die('No script kiddies please!');

/**
 * Messaging template decorator interface.
 * 
 * @since 1.9.19
 */
interface VCMMessagingTemplateDecorator
{
    /**
     * Returns a list of template variables and related booking values or examples.
     * 
     * @return  array  An associative array with tag-value pairs.
     */
    public function getTags();

    /**
     * Returns an object holding the location details of the first listing.
     * 
     * @return  ?object  An object with name, address, latitude and longitude.
     */
    public function getLocation();

    /**
     * Constructs the CTA URL, either full or relative.
     * 
     * @param   string  $cta        Either a CTA type or a custom path.
     * @param   bool    $relative   True to get a relative URL.
     * 
     * @return  string  The CTA URL.
     */
    public function getURL(string $cta, bool $relative = false);

    /**
     * Returns the template preferred language.
     * 
     * @return  string  The language tag.
     */
    public function getPreferredLanguage();
}
