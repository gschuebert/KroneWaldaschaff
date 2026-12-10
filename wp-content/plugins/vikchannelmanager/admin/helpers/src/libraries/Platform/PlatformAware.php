<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2022 e4j - Extensionsforjoomla.com. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Platform;

defined('ABSPATH') or die('No script kiddies please!');

use E4J\VCM\Platform\Uri\UriInterface;
use E4J\VCM\Platform\Dispatcher\DispatcherInterface;
use E4J\VCM\Platform\PageRouter\PageRouterInterface;
use E4J\VCM\Platform\CronEnvironment\CronEnvironmentInterface;
use E4J\VCM\Platform\Component\ComponentFactoryInterface;

/**
 * Declares all the helper methods that may differ between every supported platform.
 * 
 * @since 1.8.11
 * @since 1.9.27  Moved from VCMPlatformAware.
 */
abstract class PlatformAware implements PlatformInterface
{
    /**
     * The platform URI handler.
     * 
     * @var UriInterface
     */
    private ?UriInterface $uri = null;

    /**
     * The event dispatcher handler.
     * 
     * @var DispatcherInterface
     */
    private ?DispatcherInterface $dispatcher = null;

    /**
     * The platform page router handler.
     * 
     * @var PageRouterInterface
     */
    private ?PageRouterInterface $pagerouter = null;

    /**
     * The platform cron environment handler.
     * 
     * @var CronEnvironmentInterface
     * @since 1.9.16
     */
    private ?CronEnvironmentInterface $cronEnv = null;

    /**
     * The platform component factory handler.
     * 
     * @var ComponentFactoryInterface
     * @since 1.9.27
     */
    private ?ComponentFactoryInterface $componentFactory = null;

    /**
     * @inheritDoc
     */
    public function getUri()
    {
        if (is_null($this->uri))
        {
            // lazy creation
            $this->uri = $this->createUri();
        }

        // make sure we have a valid instance
        if (!$this->uri instanceof UriInterface)
        {
            if (is_object($this->uri))
            {
                // extract class name from object
                $t = get_class($this->uri);
            }
            else
            {
                // fetch the type of the property
                $t = gettype($this->uri);
            }

            // nope, throw a "Not acceptable" 406 error
            throw new \UnexpectedValueException(sprintf('The [%s] object is not a valid URI instance', $t), 406);
        }

        return $this->uri;
    }

    /**
     * @inheritDoc
     */
    public function getDispatcher()
    {
        if (is_null($this->dispatcher))
        {
            // lazy creation
            $this->dispatcher = $this->createDispatcher();
        }

        // make sure we have a valid instance
        if (!$this->dispatcher instanceof DispatcherInterface)
        {
            if (is_object($this->dispatcher))
            {
                // extract class name from object
                $t = get_class($this->dispatcher);
            }
            else
            {
                // fetch the type of the property
                $t = gettype($this->dispatcher);
            }

            // nope, throw a "Not acceptable" 406 error
            throw new \UnexpectedValueException(sprintf('The [%s] object is not a valid dispatcher instance', $t), 406);
        }

        return $this->dispatcher;
    }

    /**
     * @inheritDoc
     */
    public function getPageRouter()
    {
        if (is_null($this->pagerouter))
        {
            // lazy creation
            $this->pagerouter = $this->createPageRouter();
        }

        // make sure we have a valid instance
        if (!$this->pagerouter instanceof PageRouterInterface)
        {
            if (is_object($this->pagerouter))
            {
                // extract class name from object
                $t = get_class($this->pagerouter);
            }
            else
            {
                // fetch the type of the property
                $t = gettype($this->pagerouter);
            }

            // nope, throw a "Not acceptable" 406 error
            throw new \UnexpectedValueException(sprintf('The [%s] object is not a valid page router instance', $t), 406);
        }

        return $this->pagerouter;
    }

    /**
     * @inheritDoc
     * 
     * @since 1.9.16
     */
    public function getCronEnvironment()
    {
        if (is_null($this->cronEnv))
        {
            // lazy creation
            $this->cronEnv = $this->createCronEnvironment();
        }

        // make sure we have a valid instance
        if (!$this->cronEnv instanceof CronEnvironmentInterface)
        {
            if (is_object($this->cronEnv))
            {
                // extract class name from object
                $t = get_class($this->cronEnv);
            }
            else
            {
                // fetch the type of the property
                $t = gettype($this->cronEnv);
            }

            // nope, throw a "Not acceptable" 406 error
            throw new \UnexpectedValueException(sprintf('The [%s] object is not a valid cron environment instance', $t), 406);
        }

        return $this->cronEnv;
    }

    /**
     * @inheritDoc
     * 
     * @since 1.9.27
     */
    public function getComponentFactory()
    {
        if (is_null($this->componentFactory))
        {
            // lazy creation
            $this->componentFactory = $this->createComponentFactory();
        }

        // make sure we have a valid instance
        if (!$this->componentFactory instanceof ComponentFactoryInterface)
        {
            if (is_object($this->componentFactory))
            {
                // extract class name from object
                $t = get_class($this->componentFactory);
            }
            else
            {
                // fetch the type of the property
                $t = gettype($this->componentFactory);
            }

            // nope, throw a "Not acceptable" 406 error
            throw new \UnexpectedValueException(sprintf('The [%s] object is not a valid cron environment instance', $t), 406);
        }

        return $this->componentFactory;
    }

    /**
     * Creates a new URI helper instance.
     *
     * @return  UriInterface
     */
    abstract protected function createUri();

    /**
     * Creates a new event dispatcher instance.
     * 
     * @return  DispatcherInterface
     */
    abstract protected function createDispatcher();

    /**
     * Creates a new page router instance.
     * 
     * @return  PageRouterInterface
     */
    abstract protected function createPageRouter();

    /**
     * Creates a new cron environment instance.
     * 
     * @return  CronEnvironmentInterface
     * 
     * @since   1.9.16
     */
    abstract protected function createCronEnvironment();

    /**
     * Creates a new component factory instance.
     * 
     * @return  ComponentFactoryInterface
     * 
     * @since   1.9.27
     */
    abstract protected function createComponentFactory();
}
