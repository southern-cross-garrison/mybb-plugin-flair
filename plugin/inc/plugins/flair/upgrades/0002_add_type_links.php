<?php
/**
 * MyBB Flair Plugin - Upgrade 0002: where a flair type links to.
 *
 * Wherever it is shown, a type's name can link to a page of its own on the board - how it
 * is earned, a picture of the certificate - or to a page somewhere else.
 *
 * - `link_type`: '' for no link, 'page' for its page, 'url' for an external one.
 * - `link_url`: the external page, http(s) only.
 * - `page`: the page, in MyCode. NULL rather than '' by default, because MySQL gives a
 *   TEXT column no default and a strict server would refuse a row added without one.
 */

if(!defined("IN_MYBB"))
{
    die("Direct initialization of this file is not allowed.");
}

return function($db)
{
    if(!$db->field_exists('link_type', 'flair_types'))
    {
        $db->write_query("ALTER TABLE `" . TABLE_PREFIX . "flair_types` ADD `link_type` varchar(4) NOT NULL DEFAULT ''");
    }

    if(!$db->field_exists('link_url', 'flair_types'))
    {
        $db->write_query("ALTER TABLE `" . TABLE_PREFIX . "flair_types` ADD `link_url` varchar(255) NOT NULL DEFAULT ''");
    }

    if(!$db->field_exists('page', 'flair_types'))
    {
        $db->write_query("ALTER TABLE `" . TABLE_PREFIX . "flair_types` ADD `page` mediumtext NULL");
    }
};
