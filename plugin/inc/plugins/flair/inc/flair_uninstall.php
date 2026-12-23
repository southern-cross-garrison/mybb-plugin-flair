<?php
/**
 * MyBB Flair Plugin - Uninstallation
 */

if(!defined("IN_MYBB"))
{
    die("Direct initialization of this file is not allowed.");
}

require_once MYBB_ROOT . "inc/plugins/flair/inc/flair_install.php";

/**
 * Drop the plugin's tables, usergroup permission, members' garrison letters, settings and cache.
 */
function flair_uninstall_database()
{
    global $db, $cache;

    foreach(flair_plugin_tables() as $table)
    {
        $db->write_query("DROP TABLE IF EXISTS `" . TABLE_PREFIX . $table . "`");
    }

    if($db->field_exists('canmanageflair', 'usergroups'))
    {
        $db->drop_column('usergroups', 'canmanageflair');
        $cache->update_usergroups();
    }

    if($db->field_exists('flair_garrison', 'users'))
    {
        $db->drop_column('users', 'flair_garrison');
    }

    $db->delete_query("settings", "name LIKE 'flair\\_%'");
    $db->delete_query("settinggroups", "name = 'flair'");

    $cache->delete('flair');
}
