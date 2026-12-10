<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

// Restricted access
defined('ABSPATH') or die('No script kiddies please!');

/**
 * App Framework helper class.
 * 
 * @since   1.9.27
 */
final class VCMAppFramework
{
    /** Holds the currently authenticated App user data, if any. */
    private static array $appUser = [
        'id'    => null,
        'name'  => '',
        'admin' => false,
    ];

    /**
     * Returns the currently authenticated App user data, if any.
     * 
     * @return  ?array
     */
    public static function getUser()
    {
        return self::$appUser['id'] ? self::$appUser : null;
    }

    /**
     * Registers a pre-authenticated App user data.
     * 
     * @param   int     $userId     The pre-authenticated user ID (either operator or CMS user ID).
     * @param   string  $name       The user account nominative.
     * @param   bool    $isAdmin    Whether the pre-authenticated user has administrative privileges.
     * 
     * @return  void
     */
    public static function setUser(int $userId, string $name = '', bool $isAdmin = false)
    {
        // set app user data
        self::$appUser = array_merge(
            self::$appUser,
            [
                'id'    => $userId,
                'name'  => $name,
                'admin' => $isAdmin,
            ]
        );
    }
}
