<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Integrations\Extensions\VikRestaurants;

defined('ABSPATH') or die('No script kiddies please!');

use E4J\VCM\Integrations\IntegrationAddon;
use E4J\VikRestaurants\Platform\Dispatcher\DispatcherInterface as VikRestaurantsDispatcher;
use VBOPlatformDispatcherInterface as VikBookingDispatcher;

/**
 * VikRestaurants add-on (sub-integration) adapter.
 * 
 * An addon can subscribe itself to the provided dispatcher in order
 * to extend the default functionalities of VikRestaurants.
 * 
 * @since 1.9.27
 */
abstract class Addon implements IntegrationAddon, \VCMLogAwareInterface
{
    use \VCMLogAwareTrait;

    protected VikRestaurantsDispatcher $vreDispatcher;

    protected VikBookingDispatcher $vboDispatcher;

    /**
     * Class constructor.
     * 
     * @param  VikRestaurantsDispatcher  $vreDispatcher
     * @param  VikBookingDispatcher      $vboDispatcher
     */
    public function __construct(VikRestaurantsDispatcher $vreDispatcher, VikBookingDispatcher $vboDispatcher)
    {
        $this->vreDispatcher = $vreDispatcher;
        $this->vboDispatcher = $vboDispatcher;

        // initialize empty logger to implement null pointer design pattern
        $this->setLogger(new \VCMLogDriverNull);
    }

    /**
     * @inheritDoc
     */
    public function getId()
    {
        // extract last part from namespace and get rid of "Addon" suffix
        $chunks = preg_split("/\\\\/", get_class($this));
        $id = preg_replace("/Addon$/", '', array_pop($chunks));
        // place a dash between each camelCase intersection
        $id = strtolower(preg_replace("/([a-z])([A-Z])/", '$1-$2', $id));

        // always prepend with vikrestaurants
        return 'vikrestaurants.' . $id;
    }

    /**
     * @inheritDoc
     * 
     * Always enabled by default.
     */
    public function isEnabled()
    {
        return true;
    }
}
