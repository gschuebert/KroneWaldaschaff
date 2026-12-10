<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2023 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

defined('ABSPATH') or die('No script kiddies please!');

/**
 * This logger can be used to directly echo the logs.
 * 
 * @since 1.9.27
 */
class VCMLogDriverEcho extends VCMLogAbstract
{
    /**
     * @inheritDoc
     */
    public function log(string $level, string $message, array $context = [])
    {
        // apply context tags to message template
        $message = $this->interpolate($message, $context);

        echo '# ' . JHtml::_('date', 'now', 'Y-m-d H:i:s') . ' | ' . strtoupper($level) . "\n\n" . trim($message) . "\n\n---\n\n";
    }
}
