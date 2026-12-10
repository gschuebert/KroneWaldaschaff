<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2022 e4j - Extensionsforjoomla.com. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Platform\CMS\WordPress;

defined('ABSPATH') or die('No script kiddies please!');

use E4J\VCM\Platform\Uri\UriAware;

/**
 * Implements the URI interface for the WordPress platform.
 * 
 * @since 1.8.11
 * @since 1.9.27  Moved from VCMPlatformOrgWordpressUri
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

        // check if the query already specifies the Itemid
        if (!preg_match("/&Itemid=[\d]*/", $query))
        {
            // try to extract view from query
            if (preg_match("/&view=([a-z0-9_]+)(?:&|$)/", $query, $match))
            {
                $view = end($match);
            }
            else
            {
                $view = null;
            }

            // import shortcodes model
            $model  = \JModel::getInstance('vikbooking', 'shortcodes', 'admin');
            $itemid = $model->best($view);

            if ($itemid)
            {
                // update query with Itemid found
                $query .= (strpos($query, '?') === false ? '?' : '&') . 'Itemid=' . $itemid;
            }
        }

        // route URL
        return \JRoute::_($query, false);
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

        // replace initial index.php with admin.php
        $query = preg_replace("/^index\.php/", 'admin.php', $query);
        // replace option=com_vikbooking with page=vikbooking
        $query = preg_replace("/(&|\?)option=com_vikbooking/", '$1page=vikbooking', $query);
        // replace option=com_vikchannelmanager with page=vikchannelmanager
        $query = preg_replace("/(&|\?)option=com_vikchannelmanager/", '$1page=vikchannelmanager', $query);

        // finalise admin URI
        $uri = admin_url($query);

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
        // instantiate path based on specified query
        $path = new \JUri($query);

        // delete option var from query
        $path->delVar('option');

        // force action in query
        $plugin_action = strpos($query, 'vikchannelmanager') !== false ? 'vikchannelmanager' : 'vikbooking';
        $path->setVar('action', $plugin_action);

        // force application client in case of front-end
        if (\JFactory::getApplication()->isClient('site'))
        {
            $path->setVar('vik_ajax_client', 'site');
        }

        // create AJAX URI
        $uri = admin_url('admin-ajax.php') . '?' . $path->getQuery();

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
    public function addCSRF($query = '', bool $xhtml = false)
    {
        \JLoader::import('adapter.session.session');

        // safely append the CSRF token within the query string
        $uri = \JUri::getInstance($query);
        $uri->setVar(\JSession::getFormTokenName(), \JSession::getFormToken());

        if ($xhtml)
        {
            // try to make "&" XML safe
            $uri = preg_replace("/&(?!amp;)/", '&amp;', (string) $uri);
        }

        return (string) $uri;
    }

    /**
     * @inheritDoc
     */
    protected function getAbsolutePath()
    {
        return ABSPATH;
    }
}
