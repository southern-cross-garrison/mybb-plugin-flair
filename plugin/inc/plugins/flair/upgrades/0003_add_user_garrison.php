<?php
/**
 * MyBB Flair Plugin - Upgrade 0003: a member's own garrison letters.
 *
 * The letters that stand in for the board's own at the start of the unit line on this
 * member's tag: RBG · 501ST where everyone else has SCG · 501ST. '' for the board's.
 *
 * On the users table rather than one of the plugin's, because every post and profile
 * already has the member's users row: it costs no query, and goes when the member does.
 */

if(!defined("IN_MYBB"))
{
    die("Direct initialization of this file is not allowed.");
}

return function($db)
{
    if(!$db->field_exists('flair_garrison', 'users'))
    {
        $db->write_query("ALTER TABLE `" . TABLE_PREFIX . "users` ADD `flair_garrison` varchar(5) NOT NULL DEFAULT ''");
    }
};
