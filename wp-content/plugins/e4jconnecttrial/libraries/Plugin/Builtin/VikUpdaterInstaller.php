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
 * Concrete class used to download and install the VikUpdater plugin.
 * 
 * @since 1.0
 */
final class VikUpdaterInstaller extends PluginInstallerAdapter
{
    /**
     * @inheritDoc
     */
    public function __construct()
    {
        // define default slug
        $slug = 'vikupdater';

        // define download URL
        $url = 'https://vikwp.com/api/?task=products.freedownload&sku=vup';

        // construct parent with generated slug and URL
        parent::__construct($slug, $url);
    }
}
