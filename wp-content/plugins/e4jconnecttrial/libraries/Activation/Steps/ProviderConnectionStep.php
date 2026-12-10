<?php
/** 
 * @package     E4jConnect Trial - Libraries
 * @subpackage  activation
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2023 E4J s.r.l. All Rights Reserved.
 * @license     http://www.gnu.org/licenses/gpl-2.0.html GNU/GPL
 * @link        https://vikwp.com
 */

namespace E4JConnect\Trial\Activation\Steps;

// No direct access
defined('ABSPATH') or die('No script kiddies please!');

use E4JConnect\Trial\Activation\ProcessStepAware;

/**
 * This step is used to complete an handshake with the chosen provider.
 * 
 * @since 1.0
 */
class ProviderConnectionStep extends ProcessStepAware
{
    /** @var APIKeyStep */
    protected $apiKeyStep;

    /**
     * Class constructor.
     * 
     * @param  APIKeyStep  $apiKeyStep  Used to easily access any API Key-related information.
     */
    public function __construct(APIKeyStep $apiKeyStep)
    {
        $this->apiKeyStep = $apiKeyStep;
    }

    /**
     * @inheritDoc
     */
    public function getIcon()
    {
        // obtain the badge of the selected provider
        $icon = $this->getProvider()->getIconBadge();

        return '<i class="' . htmlspecialchars(\VikBookingIcons::i($icon)) . '"></i>';
    }

    /**
     * @inheritDoc
     */
    public function getName()
    {
        return __('Channel Activation', 'e4jconnecttrial');
    }

    /**
     * @inheritDoc
     */
    public function getHelp()
    {
        return __('<p>This step will authorize the Channel Manager to read the information from your host account. You can only enable the Trial service by connecting a valid OTA account.</p>', 'e4jconnecttrial');
    }

    /**
     * @inheritDoc
     */
    public function getSummary()
    {
        return __('Your host account is connected.', 'e4jconnecttrial');
    }

    /**
     * @inheritDoc
     */
    public function prompt()
    {
        // let the specific layout of this step renders the contents for not completed tasks
        $prompt = $this->getProvider()->render(
            array_merge(
                (array) $this->apiKeyStep->getData(),
                [
                    'step' => $this,
                ]
            )
        );

        // render the prompt steps always in the same way
        return \JLayoutHelper::render('steps.prompt', [
            'id'          => $this->getID(),
            'name'        => $this->getName(),
            'icon'        => $this->getIcon(),
            'description' => $this->getDescription(),
            'summary'     => $this->getSummary(),
            'prompt'      => $prompt,
        ]);
    }

    /**
     * @inheritDoc
     */
    public function isCompleted()
    {
        // check whether the connection with the provider has been completed
        return $this->getProvider()->isConnected();
    }

    /**
     * @inheritDoc
     */
    public function process(array $args = [])
    {
        // attempt to perform a connection
        return $this->getProvider()->connect($args)->isConnected();
    }

    /**
     * @inheritDoc
     */
    public function undo()
    {
        // attempt to perform a connection logout
        return $this->getProvider()->logout();
    }

    /**
     * Returns the provider instance that will be used to completed the handshake.
     * 
     * @return  \E4JConnect\Trial\Activation\Provider\ProviderInterface
     * 
     * @throws  \DomainException
     */
    public function getProvider()
    {
        // fetch saved data
        $data = $this->apiKeyStep->getData();

        // create lookup of supported providers
        $lookup = [
             4 => '\\E4JConnect\\Trial\\Activation\\Provider\\Channels\\BookingcomProvider',
            25 => '\\E4JConnect\\Trial\\Activation\\Provider\\Channels\\AirbnbProvider',
        ];

        // scan all the available channels, if any
        foreach (($data->channels ?? []) as $key => $name)
        {
            if (isset($lookup[$key]))
            {
                return new $lookup[$key]($data);
            }
        }

        // no available provider, use Null Pointer design pattern to preserve the same behavior
        return new \E4JConnect\Trial\Activation\Provider\Channels\NullProvider;
    }
}
