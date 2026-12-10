<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2022 e4j - Extensionsforjoomla.com. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Platform\CMS\Joomla;

defined('ABSPATH') or die('No script kiddies please!');

use E4J\VCM\Platform\Uri\UriAware;

/**
 * Implements the URI interface for the Joomla platform.
 * 
 * @since 1.8.11
 * @since 1.9.27  Moved from VCMPlatformOrgJoomlaUri
 */
class Uri extends UriAware
{
    /**
     * @inheritDoc
     */
    public function route($query = '', bool $xhtml = true, $itemid = null)
    {
        $app = \JFactory::getApplication();

        if (is_array($query))
        {
            // make sure the array is not empty
            if ($query)
            {
                $query = '?' . http_build_query($query);
            }
            else
            {
                $query = '';
            }

            // the query is an array, build the query string
            $query = 'index.php' . $query;
        }

        if (is_null($itemid) && $app->isClient('site'))
        {
            // no item id, get it from the request
            $itemid = $app->input->getInt('Itemid', 0);
        }

        if ($itemid)
        {
            if ($query)
            {
                // check if the query string contains a '?'
                if (strpos($query, '?') !== false)
                {
                    // the query already starts with 'index.php?' or '?'
                    $query .= '&';
                }
                else
                {
                    // the query string is probably equals to 'index.php'
                    $query .= '?';
                }
            }
            else
            {
                // empty query, create the default string
                $query = 'index.php?';
            }

            // the item id is set, append it at the end of the query string
            $query .= 'Itemid=' . $itemid;
        }

        // get base path
        $uri  = \JUri::getInstance();
        $base = $uri->toString(['scheme', 'user', 'pass', 'host', 'port']);

        if (method_exists('JRoute', 'link') && $app->isClient('administrator'))
        {
            /**
             * Rewrite site URL also from the back-end.
             * Available starting from Joomla! 3.9.0.
             */
            $uri = $base . \JRoute::link('site', $query, $xhtml);
        }
        else
        {
            // route the query string and append it to the base path to create the final URI
            $uri = $base . \JRoute::_($query, $xhtml);
        }

        // remove administrator/ from URL in case this method is called from admin
        if ($app->isClient('administrator') && preg_match("/\/administrator\//i", $uri))
        {
            $adminPos = strrpos($uri, 'administrator/');
            $uri      = substr_replace($uri, '', $adminPos, 14);
        }

        return $uri;
    }

    /**
     * @inheritDoc
     */
    public function admin($query = '', bool $xhtml = true)
    {
        $app = \JFactory::getApplication();

        if (is_array($query))
        {
            // make sure the array is not empty
            if ($query)
            {
                $query = '?' . http_build_query($query);
            }
            else
            {
                $query = '';
            }

            // the query is an array, build the query string
            $query = 'index.php' . $query;
        }

        // finalise admin URI
        $uri = \JUri::root() . 'administrator/' . $query;

        if ($xhtml)
        {
            // try to make "&" XML safe
            $uri = preg_replace("/&(?!amp;)/", '&amp;', $uri);
        }

        return $uri;
    }

    /**
     * @inheritDoc
     */
    public function ajax($query = '', bool $xhtml = false)
    {
        if (preg_match("/^index\.php/", $query) && \JFactory::getApplication()->isClient('site'))
        {
            // rewrite plain URL
            $uri = \JRoute::_($query, $xhtml);
        }
        else
        {
            // routed URL given, use it directly
            $uri = $query;

            if ($xhtml)
            {
                // try to make "&" XML safe
                $uri = preg_replace("/&(?!amp;)/", '&amp;', $uri);
            }
        }

        return $uri;
    }

    /**
     * @inheritDoc
     */
    public function addCSRF($query = '', bool $xhtml = false)
    {
        // safely append the CSRF token within the query string
        $uri = \JUri::getInstance($query);
        $uri->setVar(\JSession::getFormToken(), 1);

        if ($xhtml)
        {
            // try to make "&" XML safe
            $uri = str_replace('&', '&amp;', (string) $uri);
        }

        return (string) $uri;
    }

    /**
     * @inheritDoc
     */
    protected function getAbsolutePath()
    {
        return JPATH_SITE;
    }
}
