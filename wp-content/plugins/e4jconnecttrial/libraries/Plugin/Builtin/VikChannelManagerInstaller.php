<?php
/** 
 * @package     E4jConnect Trial - Libraries
 * @subpackage  plugin
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2023 E4J s.r.l. All Rights Reserved.
 * @license     http://www.gnu.org/licenses/gpl-2.0.html GNU/GPL
 * @link        https://vikwp.com
 */

namespace E4JConnect\Trial\Plugin\Builtin;

// No direct access
defined('ABSPATH') or die('No script kiddies please!');

use E4JConnect\Trial\Plugin\PluginInstallerAdapter;

/**
 * Concrete class used to download and install the VikChannelManager plugin.
 * 
 * @since 1.0
 */
final class VikChannelManagerInstaller extends PluginInstallerAdapter
{
    /**
     * @inheritDoc
     */
    public function __construct(?string $apiKey = null, ?string $email = null)
    {
        // define default slug
        $slug = 'vikchannelmanager';

        // construct URL with the provided API key and e-mail address
        $url = sprintf(
            'https://e4jconnect.com/index.php?option=com_e4jconnect&task=trial.download&apikey=%s&email=%s',
            $apiKey,
            $email
        );

        // construct parent with default slug and URL
        parent::__construct($slug, $url);
    }
}
