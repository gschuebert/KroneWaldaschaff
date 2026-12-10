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

JLoader::import('adapter.mvc.controllers.admin');

/**
 * App Account MFA back-end controller.
 * 
 * @since   1.9.21
 */
class VikChannelManagerControllerAppaccountmfa extends JControllerAdmin
{
    /**
     * AJAX endpoint to fetch the details of an MFA record.
     */
    public function fetch()
    {
        $app = JFactory::getApplication();

        if (!JSession::checkToken()) {
            VBOHttpDocument::getInstance($app)->close(403, JText::_('JINVALID_TOKEN'));
        }

        $account = $app->input->getString('account', '');

        if (!$account) {
            VCMHttpDocument::getInstance($app)->close(400, 'Missing App account.');
        }

        $config = VCMFactory::getConfig();
        $accountsMfa = (array) $config->getArray('app_mfa', []);

        if (empty($accountsMfa[$account]['code'])) {
            VCMHttpDocument::getInstance($app)->close(404, 'No MFA records found for the given App account.');
        }

        $mfaRecord = $accountsMfa[$account];

        if (($accountsMfa[$account]['validity'] ?? 0) < time()) {
            // code is expired, generate a new one
            $mfaRecord = $this->_regenerateMfa($account);
        }

        // inject current server Unix timestamp in the response to facilitate JS
        $mfaRecord['server_now'] = time();

        VCMHttpDocument::getInstance($app)->json($mfaRecord);
    }

    /**
     * AJAX endpoint to (re-)generate the MFA data for an App account.
     */
    public function generate()
    {
        $app = JFactory::getApplication();

        if (!JSession::checkToken()) {
            VBOHttpDocument::getInstance($app)->close(403, JText::_('JINVALID_TOKEN'));
        }

        $account = $app->input->getString('account', '');

        if (!$account) {
            VCMHttpDocument::getInstance($app)->close(400, 'Missing App account.');
        }

        try {
            // generate a new code
            $mfaRecord = $this->_regenerateMfa($account);
        } catch (Exception $e) {
            VCMHttpDocument::getInstance($app)->close($e->getCode() ?: 500, $e->getMessage());
        }

        // inject current server Unix timestamp in the response to facilitate JS
        $mfaRecord['server_now'] = time();

        VCMHttpDocument::getInstance($app)->json($mfaRecord);
    }

    /**
     * AJAX endpoint to revoke the MFA record for an App account.
     */
    public function revoke()
    {
        $app = JFactory::getApplication();

        if (!JSession::checkToken()) {
            VBOHttpDocument::getInstance($app)->close(403, JText::_('JINVALID_TOKEN'));
        }

        $account = $app->input->getString('account', '');

        if (!$account) {
            VCMHttpDocument::getInstance($app)->close(400, 'Missing App account.');
        }

        $config = VCMFactory::getConfig();
        $accountsMfa = (array) $config->getArray('app_mfa', []);

        if (empty($accountsMfa[$account]['code'])) {
            VCMHttpDocument::getInstance($app)->close(404, 'No MFA records found for the given App account.');
        }

        // unset record
        unset($accountsMfa[$account]);

        // update MFA data
        $config->set('app_mfa', $accountsMfa);

        VCMHttpDocument::getInstance($app)->json([
            'success' => true,
        ]);
    }

    /**
     * AJAX endpoint to check if an MFA record exists for an App account.
     * 
     * @since   1.9.23
     */
    public function check()
    {
        $app = JFactory::getApplication();

        if (!JSession::checkToken()) {
            VBOHttpDocument::getInstance($app)->close(403, JText::_('JINVALID_TOKEN'));
        }

        $account = $app->input->getString('account', '');

        if (!$account) {
            VCMHttpDocument::getInstance($app)->close(400, 'Missing App account.');
        }

        $config = VCMFactory::getConfig();
        $accountsMfa = (array) $config->getArray('app_mfa', []);

        VCMHttpDocument::getInstance($app)->json([
            'exists' => isset($accountsMfa[$account]),
            'active' => ($accountsMfa[$account]['validity'] ?? 0) > time(),
        ]);
    }

    /**
     * (Re-)generates the MFA data for an App account and updates it internally.
     * 
     * @param   string  $account    The App account identifier.
     * 
     * @return  array   Associative list of MFA record data.
     * 
     * @throws  Exception
     */
    protected function _regenerateMfa(string $account)
    {
        $config = VCMFactory::getConfig();
        $accountsMfa = (array) $config->getArray('app_mfa', []);

        if (empty($accountsMfa[$account])) {
            throw new Exception('Provided App account is missing MFA data for generating a new code.', 400);
        }

        $accountsMfa[$account] = array_merge(
            // merge existing properties, if any, like "platform"
            $accountsMfa[$account] ?? [],
            [
                'code'     => VikBooking::getCPinInstance()->generateSerialCode(6, ['0123456789']),
                'validity' => strtotime('+15 minutes'),
                'failures' => 0,
            ]
        );

        // update MFA data
        $config->set('app_mfa', $accountsMfa);

        return $accountsMfa[$account];
    }
}
