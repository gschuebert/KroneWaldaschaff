<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

// No direct access
defined('ABSPATH') or die('No script kiddies please!');

/**
 * Messaging template decorator for quote instances.
 * 
 * @since 1.9.19
 */
class VCMMessagingTemplateDecoratorQuote extends VCMMessagingTemplateDecoratorBooking
{
    use VCMMessagingTemplateHelper;

    /** @var object */
    protected object $quote;

    /**
     * Class constructor.
     * 
     * @param  int|object  $quote  Either quote ID or quote-booking object.
     */
    public function __construct($quote)
    {
        if (!is_object($quote)) {
            $quote = VBOMvcModel::getInstance('quote')->loadBookingRecords(0, 0, [
                'filters' => [
                    'id' => (int) $quote,
                ],
            ])[0] ?? null;
        }

        if (!is_object($quote)) {
            throw new InvalidArgumentException('Invalid quote.', 400);
        }

        // bind quote-booking object
        $this->quote = $quote;

        // construct from parent
        parent::__construct(VBOBookingRegistry::getInstance(['id' => $quote->solutions[0]->id]));
    }

    /**
     * @inheritDoc
     */
    public function getTags()
    {
        $params = parent::getTags();

        // trigger event to allow third-party plugins to register custom template variables
        VCMFactory::getPlatform()->getDispatcher()->trigger('onBuildMessagingTemplateTagsQuote', [&$params, $this->quote]);

        return $params;
    }

    /**
     * @inheritDoc
     */
    public function getURL(string $cta, bool $relative = false)
    {
        // get booking language
        $lang = $this->booking->getProperty('lang');

        // route quote URL
        $quoteUrl = VikBooking::externalroute(
            "index.php?option=com_vikbooking&view=quote&ref={$this->quote->uuid}" . ($lang ? "&lang={$lang}" : ''),
            false
        );

        if ($relative) {
            // make the URL relative by cutting the leading home page URI value
            $quoteUrl = str_replace(JUri::root(), '', $quoteUrl);
        }

        return $quoteUrl;
    }
}
