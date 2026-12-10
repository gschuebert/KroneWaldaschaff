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
 * @var  object  $row   The table row. 
 * @var  object  $view  The view instance.
 */
extract($displayData);

?>

<?php if ($row->vbo_id_order): ?>

    <a href="index.php?option=com_vikbooking&amp;task=editorder&amp;cid[]=<?php echo $row->vbo_id_order; ?>" target="_blank">
        <span class="badge badge-info"><?php echo $row->vbo_id_order; ?></span>
    </a>
    
<?php endif; ?>
