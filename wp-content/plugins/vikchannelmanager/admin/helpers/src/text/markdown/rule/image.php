<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2024 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

// Restricted access
defined('ABSPATH') or die('No script kiddies please!');

/**
 * Converts "![TITLE](IMAGE URI)"" Markdown syntax into <ims src="URI" alt="TITLE" /> HTML syntax.
 * 
 * @since 1.9.18
 */
class VCMTextMarkdownRuleImage extends VCMTextMarkdownRuleaware
{
    /** @var bool */
    protected $plain;

    /**
     * Class constructor.
     * 
     * @param  bool  $plain  Whether the resulting text should be plain rather than HTML.
     */
    public function __construct(bool $plain = false)
    {
        $this->plain = $plain;
    }

    /**
     * @inheritDoc
     */
    public function parse(string $markdown)
    {
        // fetch MD image syntax
        $markdown = preg_replace_callback("/\!\[([^\[]*)\]\((.+?)\)/", function($match) {
            if ($this->plain) {
                // return image URL only
                return $match[2];
            }

            if (!$match[1]) {
                // use image basename if ALT is missing
                $match[1] = substr($match[2], strrpos($match[2], '/') + 1);
            }
            
            return sprintf(
                '<img src="%s" alt="%s" />',
                htmlspecialchars($match[2], ENT_COMPAT, 'UTF-8'),
                htmlspecialchars($match[1], ENT_COMPAT, 'UTF-8')
            );
        }, $markdown);

        if (!$this->plain) {
            // fetch plain images URLs only
            $markdown = preg_replace_callback("/(?<![\"'=])(https?:\/\/)[a-z0-9\-+&@#\/%?=~_|!:,.;]+\.(png|jpe?g|gif)/i", function($match) {
                return sprintf(
                    '<img src="%s" alt="%s" />',
                    $match[0],
                    substr($match[0], strrpos($match[0], '/') + 1)
                );
            }, $markdown);
        }

        return $markdown;
    }
}
