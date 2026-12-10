<?php
/** 
 * @package     E4jConnect Trial - admin
 * @subpackage  layouts
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2023 E4J s.r.l. All Rights Reserved.
 * @license     http://www.gnu.org/licenses/gpl-2.0.html GNU/GPL
 * @link        https://vikwp.com
 */

// No direct access to this file
defined('ABSPATH') or die('No script kiddies please!');

/**
 * Obtain vars from arguments received in the layout file.
 * 
 * @var  string  $clientid  The Airbnb client ID.
 * @var  string  $state     The information to preserve after the connection.
 */
extract($displayData);

?>

<div class="e4jct-step-description">
    <?php _e('Your next step is to enable the connection between <strong>E4jConnect</strong> and <strong>Airbnb</strong>. Complete the activation with your Hotel/Host account to proceed.', 'e4jconnecttrial'); ?>
</div>

<div class="e4jct-step-content">

    <span class="airbnb-connect"
        data-client-id="<?php echo $this->escape($clientid); ?>"
        data-scope="property_management,messages_write,messages_read"
        data-redirect-uri="https://e4jconnect.com/airbnb_api/connect.php"
        data-state="<?php echo $this->escape($state); ?>">
    </span>

    <script src="https://www.airbnb.com/platform_js" async defer></script>

</div>