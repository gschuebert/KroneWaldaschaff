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
 * Whatsapp message template renderer implementation.
 * 
 * @since 1.9.19
 */
final class VCMWhatsappTemplateRenderer
{
    /**
     * Converts the WhatsApp template markup into standard HTML.
     * 
     * @param   string  $tmpl  The template to render.
     * 
     * @return  string  The rendered HTML.
     */
    public static function renderMarkup(string $tmpl)
    {
        // Code block ```code```
        $tmpl = preg_replace_callback("/```(.*?)```/s", function($match) {
            return "<pre><code>{$match[1]}</code></pre>";
        }, $tmpl);

        // Inline code `code`
        $tmpl = preg_replace_callback("/`([^`\n]+)`/", function($match) {
            return "<code>{$match[1]}</code>";
        }, $tmpl);

        // Bold *text*
        $tmpl = preg_replace_callback("/\*([^*\n]+)\*/", function($match) {
            return "<strong>{$match[1]}</strong>";
        }, $tmpl);

        // Italic _text_
        $tmpl = preg_replace_callback("/_([^_\n]+)_/", function($match) {
            return "<em>{$match[1]}</em>";
        }, $tmpl);

        // Strikethrough ~text~
        $tmpl = preg_replace_callback("/~([^~\n]+)~/", function($match) {
            return "<del>{$match[1]}</del>";
        }, $tmpl);

        // Blockquote > quote
        $tmpl = preg_replace_callback("/(^|\R)>\s(.*(?:\R>\s?.*)*)\R?/u", function($match) {
            $content = trim(preg_replace("/(^|\R)>\s?/", "\n", $match[0]));
            return "\n<blockquote>$content</blockquote>";
        }, $tmpl);

        // Bullet list
        $tmpl = preg_replace_callback("/(?:\R|^)(?:- (.*?)(?:\R|$))+/u", function($match) {
            $lis = array_map(function($li) {
                return '<li>' . preg_replace("/^- /", '', $li) . '</li>';
            }, array_filter(preg_split("/\R/u", trim($match[0]))));

            return "\n<ul>" . implode('', $lis) . '</ul>';
        }, $tmpl);

        // add break lines
        $tmpl = preg_replace("/\R/u", '<br>', $tmpl);

        return $tmpl;
    }

    /**
     * Converts the provided HTML into WhatsApp markup.
     * 
     * @param   string  $html  The HTML to convert.
     * 
     * @return  string  The converted markup.
     */
    public static function convertHtml(string $html)
    {
        // add break lines
        $html = preg_replace("/<br\s*\/?\s*>\R/", "\n", $html);

        // <pre><code> to code block ```code```
        $html = preg_replace_callback("/<pre><code>(.*?)<\/code><\/pre>/s", function($match) {
            return "```{$match[1]}```";
        }, $html);

        // <code> to inline code `code`
        $html = preg_replace_callback("/<code>(.*?)<\/code>/", function($match) {
            return "`{$match[1]}`";
        }, $html);

        // <strong> to bold *text*
        $html = preg_replace_callback("/<strong>(.*?)<\/strong>/", function($match) {
            return "*{$match[1]}*";
        }, $html);

        // <em> to italic _text_
        $html = preg_replace_callback("/<em>(.*?)<\/em>/", function($match) {
            return "_{$match[1]}_";
        }, $html);

        // <del> to strikethrough ~text~
        $html = preg_replace_callback("/<del>(.*?)<\/del>/", function($match) {
            return "~{$match[1]}~";
        }, $html);

        // <blockquote> to blockquote > quote
        $html = preg_replace_callback("/<blockquote>(.*?)<\/blockquote>/s", function($match) {
            $content = trim(preg_replace("/\R/u", "\n> ", $match[0]));
            return "> $content\n";
        }, $html);

        // <ul><li> to bullet list
        $html = preg_replace_callback("/<ul>(.*?)<\/ul>/s", function($match) {
            $lis = preg_replace("/<li>/", "- ", $match[0]);
            $lis = trim(preg_replace("/<\/li>/", "\n", $lis));

            return $lis;
        }, $html);

        // <a> to plain links
        $html = preg_replace_callback("/<a +href=\"(.*?)\"[^>]+>(.+?)<\/a>/s", function($match) {
            return sprintf("%s (%s)", $match[2], $match[1]);
        }, $html);

        return strip_tags($html);
    }
}
