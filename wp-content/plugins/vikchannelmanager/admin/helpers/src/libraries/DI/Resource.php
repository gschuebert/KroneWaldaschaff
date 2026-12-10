<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\DI;

defined('ABSPATH') or die('No script kiddies please!');

use E4J\VCM\DI\Exception\ContainerProviderOverwriteAttemptException;

/**
 * Holds the provider information to put within a DI container.
 * 
 * @since 1.9.27
 */
class Resource
{
    /** @var string */
    protected string $id;

    /** @var callable */
    protected $provider;

    /** @var mixed */
    protected $instance;

    /**
     * Shared resources cannot be instantiated more than once.
     * 
     * @var bool
     */
    protected bool $isShared = false;

    /**
     * Protected resources cannot be overwritten.
     * 
     * @var bool
     */
    protected bool $isProtected = false;

    /**
     * Class constructor.
     * 
     * @param  string  $id        The resource identifier.
     * @param  mixed   $provider  The resource provider callback/instance.
     */
    public function __construct(string $id, $provider = null)
    {
        $this->id = $id;

        if ($provider)
        {
            $this->setProvider($provider);
        }
    }

    /**
     * Registers (or updates) the given provider.
     * 
     * @param   mixed  $provider  The resource provider callback/instance.
     * 
     * @return  self   This object to support chaining.
     * 
     * @throws  ContainerProviderOverwriteAttemptException
     */
    public function setProvider($provider)
    {
        // do not update in case a protected provider was already specified
        if ($this->provider && $this->isProtected)
        {
            throw new ContainerProviderOverwriteAttemptException('Cannot overwrite protected [' . $this->id . '] provider');
        }

        // in case the specified $provider is not a closure, make it one now for easy resolution
        if (!is_callable($provider))
        {
            $provider = function() use ($provider) {
                return $provider;
            };
        }

        $this->provider = $provider;

        return $this;
    }

    /**
     * Shared resources cannot be instantiated more than once.
     * 
     * @param   bool  $isShared  True to share a resource, false to unshare it.
     * 
     * @return  self  This object to support chaining.
     */
    public function share(bool $isShared = true)
    {
        $this->isShared = $isShared;

        return $this;
    }

    /**
     * Protected resources cannot be overwritten after the first registration.
     * 
     * @param   bool  $isProtected  True to protect a resource, false to unprotect it.
     * 
     * @return  self  This object to support chaining.
     */
    public function protect(bool $isProtected = true)
    {
        $this->isProtected = $isProtected;

        return $this;
    }

    /**
     * Creates the instance.
     * 
     * @param   array  $args  Additional arguments to be injected within the provider callback.
     * 
     * @return  mixed  The created value.
     */
    public function provide(array $args)
    {
        if ($this->instance && $this->isShared)
        {
            // shared resource, do not instantiate again
            return $this->instance;
        }

        // construct requested object by injecting the specified arguments
        $this->instance = call_user_func_array($this->provider, $args);

        return $this->instance;
    }
}
