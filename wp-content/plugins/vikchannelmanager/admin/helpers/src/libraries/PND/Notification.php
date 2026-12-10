<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\PND;

defined('ABSPATH') or die('No script kiddies please!');

/**
 * Notification wrapper.
 * 
 * In case of empty recipients, the notification will be sent to all the devices under this account.
 * 
 * It is possible to use "admin" as device identifier to automatically involve all the devices
 * configured with Administrator/Super User permissions.
 * 
 * @since 1.9.27
 */
class Notification
{
    /**
     * An associative array holding the notification details.
     * 
     * @var array
     */
    protected array $data;

    /**
     * A list of recipients.
     * 
     * @var string[]
     */
    protected array $recipients = [];

    /**
     * Class constructor.
     * 
     * @param  array|object  $data
     */
    public function __construct($data, $recipients = [])
    {
        if (!is_array($data) && !is_object($data)) {
            throw new \InvalidArgumentException('Notification class accepts only arrays or objects, ' . gettype($data) . ' provided.', 400);
        }

        // convert notification data into an array
        $this->data = $this->asArray($data);

        // register provided recipients
        $this->recipients = (array) $recipients;
    }

    /**
     * Returns the internal notification details.
     *
     * @return  array
     */
    public function getData()
    {
        return $this->data;
    }

    /**
     * Extends the recipients of the notification.
     * 
     * @param   string|array  $recipients  Either a list of recipients or a single address.
     * 
     * @return  self
     */
    public function addRecipients($recipients)
    {
        $this->recipients = array_merge($this->recipients, (array) $recipients);

        return $this;
    }

    /**
     * Returns a list of recipients.
     * 
     * @return  string[]
     */
    public function getRecipients()
    {
        $emails = [];

        // resolve provided recipients
        foreach (array_unique($this->recipients) as $deviceId) {
            if ($deviceId === 'admin') {
                // admin received, fetch all email addresses of the registered administrators
                $emails = array_merge($emails, $this->getAdminEmails());
            } else {
                // device email address provided
                $emails[] = $deviceId;
            }
        }

        return array_values(array_unique($emails));
    }

    /**
     * Checks whether the current notification is equal to the provided one.
     * 
     * @param   Notification  $notification  The object to compare.
     * 
     * @return  bool
     */
    public function equalsTo(Notification $notification)
    {
        return $this->getData() === $notification->getData();
    }

    /**
     * Method to recursively convert an object of data to an array.
     *
     * @param   object|array  $data  An object of data to return as an array.
     *
     * @return  array  Array representation of the input object.
     */
    protected function asArray($data)
    {
        $array = [];

        if (is_object($data)) {
            $data = get_object_vars($data);
        }

        foreach ($data as $k => $v) {
            if (is_object($v) || is_array($v)) {
                $array[$k] = $this->asArray($v);

                continue;
            }

            $array[$k] = $v;
        }

        return $array;
    }

    /**
     * Returns a list of email addresses belonging to Administrator/Super User accounts.
     * 
     * @return  string[]
     */
    public function getAdminEmails()
    {
        // fetch email => role lookup from VCM config
        $acl = \VCMFactory::getConfig()->getArray('app_acl', []);

        // preserve only the email of administrators
        return array_keys(array_filter($acl, function($role) {
            // a user is considered an administrator when has the permissions to alter the ACL of VCM
            return \JAccess::checkGroup($role, 'core.admin', 'com_vikchannelmanager');
        }));
    }
}
