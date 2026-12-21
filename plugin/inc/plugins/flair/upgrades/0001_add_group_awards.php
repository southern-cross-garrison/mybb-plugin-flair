<?php
/**
 * MyBB Flair Plugin - Upgrade 0001: flair held by usergroups.
 *
 * A group holding a type gives it to everyone in the group - primary or additional - for
 * as long as they are in it. The row is the group's, not its members': joining the group
 * shows the flair and leaving it takes it away, with nothing to keep in step.
 *
 * Shaped like flair_awards, with the group in place of the member. The unique key makes
 * holding a type a yes-or-no for a group as it is for a member.
 */

if(!defined("IN_MYBB"))
{
    die("Direct initialization of this file is not allowed.");
}

return function($db)
{
    if($db->table_exists('flair_group_awards'))
    {
        return;
    }

    $db->write_query("CREATE TABLE `" . TABLE_PREFIX . "flair_group_awards` (
        `gaid` int(10) unsigned NOT NULL AUTO_INCREMENT,
        `ftid` int(10) unsigned NOT NULL DEFAULT 0,
        `gid` smallint(5) unsigned NOT NULL DEFAULT 0,
        `earned` mediumint(6) unsigned NOT NULL DEFAULT 0,
        `note` varchar(255) NOT NULL DEFAULT '',
        `granted_by` int(10) unsigned NOT NULL DEFAULT 0,
        `dateline` int(10) unsigned NOT NULL DEFAULT 0,
        PRIMARY KEY (`gaid`),
        UNIQUE KEY `gid_ftid` (`gid`, `ftid`),
        KEY `ftid` (`ftid`)
    ) ENGINE=MyISAM " . flair_table_charset() . ";");
};
