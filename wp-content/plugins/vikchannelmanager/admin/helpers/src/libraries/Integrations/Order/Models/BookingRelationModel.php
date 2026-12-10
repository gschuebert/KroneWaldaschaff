<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Integrations\Order\Models;

defined('ABSPATH') or die('No script kiddies please!');

use E4J\VCM\MVC\Models\DatabaseModel;

/**
 * Booking relation database model implementation.
 * 
 * @since 1.9.27
 */
class BookingRelationModel extends DatabaseModel
{   
    /**
     * @inheritDoc
     */
    public function __construct(array $options = [])
    {
        $options['table'] = '#__vikchannelmanager_booking_relations';
        $options['key'] = 'id';

        parent::__construct($options);
    }

    /**
     * @inheritDoc
     */
    protected function savePreflight(array &$data)
    {
        if (!empty($data['id'])) {
            return true;
        }

        // we are creating a new relation, assert all the required parameters are set
        if (empty($data['context']) || empty($data['id_foreign']) || empty($data['id_order'])) {
            throw new \InvalidArgumentException('Missing required data for booking relation.', 400);
        }

        // check whether the same item already exists
        $existing = $this->getItem([
            'context' => $data['context'],
            'id_foreign' => $data['id_foreign'],
        ]);

        if ($existing) {
            // perform an update instead
            $data['id'] = $existing->id;
        }
        
        return true;
    }
}
