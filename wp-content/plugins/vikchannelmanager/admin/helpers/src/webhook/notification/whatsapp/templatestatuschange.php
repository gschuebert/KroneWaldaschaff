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
 * Webhook notification for template status change.
 * 
 * @since 1.9.19
 */
class VCMWebhookNotificationWhatsappTemplatestatuschange extends VCMWebhookNotificationaware
{
    /**
     * @inheritDoc
     */
    public function process(VCMLogInterface $logger)
    {
        // convert payload data into an array for a better ease of use
        $data = (new JRegistry($this->payload->get('data', [])))->toArray();

        // gather WABA and Template IDs
        $wabaId  = $data['waba_id'] ?? null;
        $tplId   = $data['template'] ?? null;
        $tplLang = $data['language'] ?? null;

        // gather template status, category and event reason
        $tplStatus   = $data['event'] ?? '';
        $tplCategory = $data['category'] ?? '';
        $tplReason   = $data['reason'] ?? '';

        // access messaging accounts model
        $model = VCMMessagingAccountsModel::getInstance();

        // find account record
        $accountRecords = $model->getItems([
            'idchannel'  => VikChannelManagerConfig::WHATSAPP,
            'account_id' => $wabaId,
        ]);

        if (!$accountRecords) {
            throw new VCMWebhookExceptionPreventRetry('Missing WhatsApp account.', 404);
        }

        if (!$tplId || !$tplStatus || !$tplCategory) {
            throw new VCMWebhookExceptionPreventRetry('Missing required data.', 400);
        }

        // iterate all supported accounts as the same Waba ID may own multiple phone numbers
        foreach ($accountRecords as $accountRecord) {
            // scan all account configurations (templates)
            foreach ((array) ($accountRecord->settings['configurations'] ?? []) as $configId => $tplData) {
                $registry = VCMWhatsappTemplateParser::getInstance($tplData, $accountRecord, $configId);

                // search template by name and language
                if ($registry->getName() == $tplId && $registry->getLanguageCode() == $tplLang) {
                    // template found, build new meta values
                    $tplMetaValues = array_merge($tplData['meta'], [
                        // update only status and category
                        'status'   => $tplStatus,
                        'category' => $tplCategory,
                    ]);

                    // inject new value within the account record object
                    $accountRecord->settings['configurations'][$configId]['meta'] = $tplMetaValues;

                    // update account record with new details
                    if (!$model->update($accountRecord)) {
                        throw new Exception('Could not update account record with new template details.', 500);
                    }

                    // update successful
                    $logger->notice("Updated record:\n\n```\n{code}\n```", [
                        'code' => json_encode($tplMetaValues, JSON_PRETTY_PRINT),
                    ]);

                    // store an entry in the notifications center
                    try {
                        // build CTA URL
                        $gotoUrl = VCMFactory::getPlatform()->getUri()->admin('index.php?option=com_vikchannelmanager&view=messagingaccounts');
                        $ctaData = [
                            'option' => 'com_vikchannelmanager',
                            'task'   => 'setmodule',
                            'id'     => VikChannelManager::getChannel(VikChannelManagerConfig::WHATSAPP)['id'] ?? 0,
                            'goto'   => base64_encode(sprintf('%s?%s', parse_url($gotoUrl, PHP_URL_PATH), parse_url($gotoUrl, PHP_URL_QUERY))),
                        ];
                        $ctaUrl = VCMFactory::getPlatform()->getUri()->admin('index.php?' . http_build_query($ctaData));

                        // store notification
                        VBOFactory::getNotificationCenter()
                            ->store([
                                [
                                    'sender'  => 'webhook',
                                    'type'    => 'whatsapp.tpl.status.change',
                                    'title'   => 'WhatsApp Template Status Change',
                                    'summary' => trim(sprintf(
                                        'Template "%s" (%s) status changed to "%s". Category: %s. %s',
                                        $tplId,
                                        $tplLang,
                                        $tplStatus,
                                        $tplCategory,
                                        ($tplReason && $tplReason != 'NONE' ? 'Reason: ' . str_replace('_', ' ', strtolower($tplReason)) . '.' : '')
                                    )),
                                    'channel' => 'whatsapp',
                                    'url'     => $ctaUrl,
                                    'label'   => 'Messaging Account',
                                ],
                            ]);
                    } catch (Exception $e) {
                        // ignore errors at this point
                    }

                    // do not proceed
                    return;
                }
            }
        }

        // nothing found
        $logger->warning('Template **{id}** not found.', ['id' => $tplId]);
    }
}
