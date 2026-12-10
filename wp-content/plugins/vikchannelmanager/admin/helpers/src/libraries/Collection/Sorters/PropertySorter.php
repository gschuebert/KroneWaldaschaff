<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Collection\Sorters;

defined('ABSPATH') or die('No script kiddies please!');

/**
 * Generic class to sort 2 items according to the comparison of the specified property.
 * 
 * @since 1.9.27
 */
abstract class PropertySorter extends Reversable
{
    /** @var string */
    protected $name;

    /**
     * Class constructor.
     * 
     * @param  string  $name       The name of the property to compare.
     * @param  string  $direction  ASC or DESC (case-insensitive).
     */
    public function __construct(string $name, string $direction = 'ASC')
    {
        $this->name = $name;

        parent::__construct($direction);
    }
}
