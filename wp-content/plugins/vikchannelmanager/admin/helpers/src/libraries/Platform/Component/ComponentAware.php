<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2022 e4j - Extensionsforjoomla.com. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Platform\Component;

defined('ABSPATH') or die('No script kiddies please!');

/**
 * Platform component wrapper.
 * 
 * @since 1.9.27
 */
abstract class ComponentAware implements ComponentInterface
{
    /** @var string */
    private string $name;

    /**
     * Class constructor.
     * 
     * @param  string  $name  The component identifier.
     */
    public function __construct(string $name)
    {
        $this->name = $name;
    }

    /**
     * @inheritDoc
     */
    final public function getName()
    {
        return $this->name;
    }

    /**
     * @inheritDoc
     */
    final public function is(string $name)
    {
        return !strcasecmp($this->name, $name);
    }
}
