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
 * Webhook notification for account connected.
 * 
 * @since 1.9.19
 */
class VCMWebhookNotificationWhatsappAccountconnected extends VCMWebhookNotificationaware
{
    /**
     * @inheritDoc
     */
    public function process(VCMLogInterface $logger)
    {
        // convert payload data into an array for a better ease of use
        $data = new JRegistry($this->payload->get('data', []));

        // access messaging accounts model
        $model = VCMMessagingAccountsModel::getInstance();

        // gather expected payload data values
        $businessId   = $data->get('business_id', null);
        $businessName = $data->get('business_name', null);
        $accountId    = $data->get('account_id', null);
        $accountName  = $data->get('account_name', null);
        $phoneId      = $data->get('phone_id', null);
        $phoneNumber  = $data->get('phone_number', null);
        $phoneName    = $data->get('phone_name', null);

        if (empty($accountId) || empty($phoneId)) {
            throw new VCMWebhookExceptionPreventRetry('Missing required data.', 400);
        }

        // check if the account exists
        $accountRecord = $model->getItem([
            'idchannel'  => VikChannelManagerConfig::WHATSAPP,
            'account_id' => $accountId,
            'phone_id'   => $phoneId,
        ]);

        if ($accountRecord) {
            // build account information to update
            $accountData = [
                'id'            => $accountRecord->id,
                'business_id'   => $businessId,
                'business_name' => $businessName ?: $accountRecord->business_name,
                'account_name'  => $accountName ?: $accountRecord->account_name,
                'phone_number'  => $phoneNumber ?: $accountRecord->phone_number,
                'phone_name'    => $phoneName ?: $accountRecord->phone_name,
            ];

            // update the existing account information
            if (!$model->update($accountData)) {
                throw new VCMWebhookExceptionPreventRetry('Could not update existing account.', 500);
            }

            // update successful
            $logger->notice("Updated record:\n\n```\n{code}\n```", [
                'code' => json_encode($accountData, JSON_PRETTY_PRINT),
            ]);

            // do not proceed
            return;
        }

        // build account information to save
        $accountData = [
            'idchannel'     => VikChannelManagerConfig::WHATSAPP,
            'business_id'   => $businessId,
            'business_name' => $businessName,
            'account_id'    => $accountId,
            'account_name'  => $accountName,
            'phone_id'      => $phoneId,
            'phone_number'  => $phoneNumber,
            'phone_name'    => $phoneName,
        ];

        // add new messaging account
        if (!$model->save($accountData)) {
            throw new VCMWebhookExceptionPreventRetry('Could not save new messaging account.', 500);
        }

        // process completed
        return;
    }
}
