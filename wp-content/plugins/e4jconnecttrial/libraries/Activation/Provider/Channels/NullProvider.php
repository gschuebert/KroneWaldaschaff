<?php
/** 
 * @package     E4jConnect Trial - Libraries
 * @subpackage  activation
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2023 E4J s.r.l. All Rights Reserved.
 * @license     http://www.gnu.org/licenses/gpl-2.0.html GNU/GPL
 * @link        https://vikwp.com
 */

namespace E4JConnect\Trial\Activation\Provider\Channels;

// No direct access
defined('ABSPATH') or die('No script kiddies please!');

use E4JConnect\Trial\Activation\Provider\ProviderInterface;

/**
 * Use a placeholder to support the NULL POINTER design pattern.
 * 
 * @since 1.0
 */
class NullProvider implements ProviderInterface
{
    /**
     * @inheritDoc
     */
    public function getIconBadge()
    {
        return 'handshake';
    }

    /**
     * @inheritDoc
     */
    public function isConnected()
    {
        return false;
    }

    /**
     * @inheritDoc
     */
    public function connect(array $args)
    {
        return $this;
    }

    /**
     * @inheritDoc
     */
    public function logout()
    {
        return $this;
    }

    /**
     * @inheritDoc
     */
    public function render(array $data)
    {
        return \JLayoutHelper::render('steps.providerconnection.null', $data);
    }

    /**
     * @inheritDoc
     */
    public function onComplete()
    {
        // do nothing here
    }
}
