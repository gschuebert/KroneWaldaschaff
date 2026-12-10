<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

defined('ABSPATH') or die('No script kiddies please!');

/**
 * Layout variables
 * -----------------
 * @var  object  $view     The view instance.
 * @var  object  $booking  The booking details.
 * @var  object  $room     The booked room.
 */
extract($displayData);

?>

<h3><?php echo JText::_('VCM_VAP_ROOM_BOOKING_COLUMN'); ?></h3>

<div class="order-fields">
    <div class="order-field">
        <?php echo $room->roomName; ?> (#<a 
            href="index.php?option=com_vikbooking&amp;task=editorder&amp;cid[]=<?php echo $room->idorder; ?>"
            target="_blank"
        ><?php echo $room->idorder; ?></a>)
    </div>
</div>