<?php
/**
 * MyBB Flair Plugin - Installation
 *
 * The schema, the schema upgrade runner, the settings and the categories a new board
 * starts with.
 */

if(!defined("IN_MYBB"))
{
    die("Direct initialization of this file is not allowed.");
}

require_once MYBB_ROOT . "inc/plugins/flair/inc/flair_functions.php";

/**
 * Every table the plugin owns, unprefixed. Uninstall walks this list, so a table added
 * here is dropped with the rest.
 */
function flair_plugin_tables()
{
    return array(
        'flair_categories',
        'flair_types',
        'flair_awards',
        'flair_group_awards',
        'flair_schema_upgrades'
    );
}

/**
 * The character set every plugin table is created with.
 *
 * utf8mb4 regardless of the board's own connection encoding: MySQL's `utf8` cannot hold
 * an emoji, and "Hosting supporter 2025–26 🎖" is exactly what an administrator will type.
 */
function flair_table_charset()
{
    return "DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";
}

/**
 * Create the baseline schema.
 *
 * Frozen once released. Do not edit these CREATE TABLEs to change the schema - add an
 * upgrade file instead (see flair_upgrade_database()), which flair_install() runs
 * straight after this, so a new board gets the change by the same step an existing one
 * does.
 */
function flair_install_database()
{
    global $db;

    $charset = flair_table_charset();

    // A colour family that groups flair types: Trooping, Supporter, Awards... The slug is
    // what a theme sees ({$flair_item['category']}), so it stays put when the name is
    // reworded.
    $db->write_query("CREATE TABLE IF NOT EXISTS `" . TABLE_PREFIX . "flair_categories` (
        `cid` int(10) unsigned NOT NULL AUTO_INCREMENT,
        `name` varchar(50) NOT NULL DEFAULT '',
        `slug` varchar(50) NOT NULL DEFAULT '',
        `colour` varchar(7) NOT NULL DEFAULT '',
        `disporder` smallint(5) unsigned NOT NULL DEFAULT 0,
        `active` tinyint(1) NOT NULL DEFAULT 1,
        PRIMARY KEY (`cid`)
    ) ENGINE=MyISAM {$charset};");

    // Something a member can hold: "100 troops", "Centurion", "Hosting supporter 2025-26".
    // `image` is optional, for a theme that pictures flair; it is a path relative to the
    // forum root or an absolute http(s) URL.
    $db->write_query("CREATE TABLE IF NOT EXISTS `" . TABLE_PREFIX . "flair_types` (
        `ftid` int(10) unsigned NOT NULL AUTO_INCREMENT,
        `cid` int(10) unsigned NOT NULL DEFAULT 0,
        `name` varchar(50) NOT NULL DEFAULT '',
        `description` varchar(255) NOT NULL DEFAULT '',
        `image` varchar(255) NOT NULL DEFAULT '',
        `disporder` smallint(5) unsigned NOT NULL DEFAULT 0,
        `active` tinyint(1) NOT NULL DEFAULT 1,
        PRIMARY KEY (`ftid`),
        KEY `cid` (`cid`)
    ) ENGINE=MyISAM {$charset};");

    // A member holding a type. `earned` is the month it was earned as YYYYMM, which sorts
    // as a number and needs no time zone. The unique key is what makes holding a type a
    // yes-or-no: granting it twice is refused by the key even if two grants race.
    $db->write_query("CREATE TABLE IF NOT EXISTS `" . TABLE_PREFIX . "flair_awards` (
        `aid` int(10) unsigned NOT NULL AUTO_INCREMENT,
        `ftid` int(10) unsigned NOT NULL DEFAULT 0,
        `uid` int(10) unsigned NOT NULL DEFAULT 0,
        `earned` mediumint(6) unsigned NOT NULL DEFAULT 0,
        `note` varchar(255) NOT NULL DEFAULT '',
        `granted_by` int(10) unsigned NOT NULL DEFAULT 0,
        `dateline` int(10) unsigned NOT NULL DEFAULT 0,
        PRIMARY KEY (`aid`),
        UNIQUE KEY `uid_ftid` (`uid`, `ftid`),
        KEY `ftid` (`ftid`)
    ) ENGINE=MyISAM {$charset};");

    // Which groups may grant and remove flair from the front end, as a usergroup
    // permission so it is set on the group's own Admin CP page with the rest.
    if(!$db->field_exists('canmanageflair', 'usergroups'))
    {
        $db->write_query("ALTER TABLE `" . TABLE_PREFIX . "usergroups` ADD `canmanageflair` tinyint(1) NOT NULL DEFAULT 0");

        // Administrators can already do it all from the Admin CP; the front-end page is
        // theirs too from the start.
        $db->update_query("usergroups", array('canmanageflair' => 1), "gid = 4");

        global $cache;
        $cache->update_usergroups();
    }

    flair_create_schema_upgrades_table();
}

/**
 * Which schema upgrades a board has had, one row per file in upgrades/.
 */
function flair_create_schema_upgrades_table()
{
    global $db;

    $charset = flair_table_charset();

    $db->write_query("CREATE TABLE IF NOT EXISTS `" . TABLE_PREFIX . "flair_schema_upgrades` (
        `name` varchar(191) NOT NULL,
        `applied_at` int(10) unsigned NOT NULL DEFAULT 0,
        PRIMARY KEY (`name`)
    ) ENGINE=MyISAM {$charset};");
}

/**
 * Every schema upgrade the plugin ships, in the order they run.
 *
 * One file each in upgrades/, named with a zero-padded sequence number first
 * (0001_add_type_url.php) so that sorting by name is sorting by age. A file returns a
 * closure that makes the change; it does not define a function, so two upgrades can
 * never collide over a name.
 *
 * @return array Upgrade name (the file name without .php) => path
 */
function flair_schema_upgrades()
{
    $upgrades = array();
    foreach((array)glob(MYBB_ROOT . "inc/plugins/flair/upgrades/*.php") as $path)
    {
        $upgrades[basename($path, '.php')] = $path;
    }

    ksort($upgrades, SORT_STRING);

    return $upgrades;
}

/**
 * Bring the board's schema up to date.
 *
 * MyBB gives plugins no upgrade hook and CREATE TABLE IF NOT EXISTS will not add a
 * column, so this runs on every activation as well as straight after install: each file
 * in upgrades/ the board has not had yet is run, oldest first, and recorded. Each upgrade
 * must be safe to run again, every step guarded on its own: MyISAM has no transactions,
 * and an upgrade is recorded only after it finishes, so one interrupted halfway runs
 * again from the top on the next activation.
 */
function flair_upgrade_database()
{
    global $db;

    flair_create_schema_upgrades_table();

    $applied = array();
    $query = $db->simple_select("flair_schema_upgrades", "name");
    while($row = $db->fetch_array($query))
    {
        $applied[$row['name']] = true;
    }

    foreach(flair_schema_upgrades() as $name => $path)
    {
        if(isset($applied[$name]))
        {
            continue;
        }

        $upgrade = require $path;
        if(!is_callable($upgrade))
        {
            // A file that forgot its return would otherwise be recorded as done without
            // having changed anything.
            trigger_error("Flair plugin upgrade {$name} does not return a closure.", E_USER_ERROR);
        }

        $upgrade($db);

        $db->replace_query("flair_schema_upgrades", array(
            'name'       => $db->escape_string($name),
            'applied_at' => TIME_NOW,
        ));
    }
}

/**
 * The profile fields an administrator can pick the ID from, as a select setting's
 * optionscode: "0=None" and then one line per field.
 *
 * @return string
 */
function flair_profile_field_optionscode()
{
    global $db;

    $lines = array("select", "0=" . "(None)");
    $query = $db->simple_select("profilefields", "fid, name", "", array('order_by' => 'disporder, fid'));
    while($field = $db->fetch_array($query))
    {
        // A select's options are one per line, "value=label": neither may break the line.
        $lines[] = (int)$field['fid'] . "=" . str_replace(array("\r", "\n"), ' ', $field['name']);
    }

    return implode("\n", $lines);
}

/**
 * The profile field whose name, ignoring case and spaces, is one of these; 0 for none.
 *
 * @param array $names Lower case, spaces removed.
 * @return int
 */
function flair_find_profile_field(array $names)
{
    global $db;

    $query = $db->simple_select("profilefields", "fid, name", "", array('order_by' => 'disporder, fid'));
    while($field = $db->fetch_array($query))
    {
        $name = strtolower(preg_replace('/\s+/', '', $field['name']));
        if(in_array($name, $names, true))
        {
            return (int)$field['fid'];
        }
    }

    return 0;
}

/**
 * Create any of the plugin's settings the board does not have yet.
 *
 * Called from both install and activate, so a setting added in a later version reaches a
 * board that already has the plugin. Existing settings keep their values; only the two
 * profile-field lists are brought up to date.
 */
function flair_install_settings()
{
    global $db;

    $query = $db->simple_select("settinggroups", "gid", "name = 'flair'");
    $group = $db->fetch_array($query);
    if($group)
    {
        $gid = (int)$group['gid'];
    }
    else
    {
        $db->insert_query("settinggroups", array(
            "name"        => "flair",
            "title"       => $db->escape_string("Flair"),
            "description" => $db->escape_string("The member ID shown with flair, and where it links. The flair itself is managed under Configuration -> Flair."),
            "disporder"   => 51,
            "isdefault"   => 0
        ));
        $gid = (int)$db->insert_id();
    }

    $settings = array(
        array(
            "name"        => "flair_id_field",
            "title"       => "ID profile field",
            "description" => "The custom profile field that holds a member's Legion ID (TK-41207 or 41207). It is shown with their flair and links to their Legion page.",
            "optionscode" => flair_profile_field_optionscode(),
            // The field the garrison theme used to read the ID from, by name.
            "value"       => (string)flair_find_profile_field(array('tkid', 'legionid', 'legionid(tkid)')),
            "disporder"   => 1,
        ),
        array(
            "name"        => "flair_prefix_field",
            "title"       => "Legion prefix profile field",
            "description" => "The custom profile field that holds a member's Legion prefix (TK, DZ, SL...), as the 501st Legion's records give it. When a member has one, their ID is shown as the prefix and the number from the ID field: TK-41207. Without one, the ID field is shown as they typed it.",
            "optionscode" => flair_profile_field_optionscode(),
            "value"       => (string)flair_find_profile_field(array('legionprefix', 'prefix')),
            "disporder"   => 2,
        ),
        array(
            "name"        => "flair_id_url",
            "title"       => "ID link",
            "description" => "Where a member's ID links to. {id} is replaced with the number from their ID (41207), or with the ID as typed if it has no number in it.",
            "optionscode" => "text",
            "value"       => "https://www.501st.com/member/{id}/",
            "disporder"   => 3,
        ),
        array(
            "name"        => "flair_unit",
            "title"       => "Unit line",
            "description" => "The line under the ID, naming the unit the board belongs to. A member can be given their own letters in place of the ones before the · under Configuration -> Flair -> Member's Flair.",
            "optionscode" => "text",
            "value"       => "SCG · 501ST",
            "disporder"   => 4,
        ),
    );

    foreach($settings as $setting)
    {
        if($db->num_rows($db->simple_select("settings", "sid", "name = '" . $db->escape_string($setting['name']) . "'")) > 0)
        {
            continue;
        }

        // insert_query() quotes values but does not escape them.
        $db->insert_query("settings", array(
            'name'        => $db->escape_string($setting['name']),
            'title'       => $db->escape_string($setting['title']),
            'description' => $db->escape_string($setting['description']),
            'optionscode' => $db->escape_string($setting['optionscode']),
            'value'       => $db->escape_string($setting['value']),
            'disporder'   => (int)$setting['disporder'],
            'gid'         => $gid,
        ));
    }

    flair_refresh_field_settings();
}

/**
 * The categories a new board starts with, coloured as the garrison's rank bars are. Only
 * categories: the flair types themselves are the board's to add.
 *
 * @return array
 */
function flair_default_categories()
{
    return array(
        array('name' => 'Awards',    'slug' => 'awards',    'colour' => '#f4f6f8'),
        array('name' => 'Trooping',  'slug' => 'trooping',  'colour' => '#d98c00'),
        array('name' => 'Supporter', 'slug' => 'supporter', 'colour' => '#d42a22'),
        array('name' => 'Service',   'slug' => 'service',   'colour' => '#2f74e0'),
        array('name' => 'Events',    'slug' => 'events',    'colour' => '#22a85e'),
    );
}

/**
 * Seed the default categories, unless the board already has some.
 */
function flair_install_default_categories()
{
    global $db;

    if($db->num_rows($db->simple_select("flair_categories", "cid", "", array('limit' => 1))) > 0)
    {
        return;
    }

    $disporder = 1;
    foreach(flair_default_categories() as $category)
    {
        $db->insert_query("flair_categories", array(
            'name'      => $db->escape_string($category['name']),
            'slug'      => $db->escape_string($category['slug']),
            'colour'    => $db->escape_string($category['colour']),
            'disporder' => $disporder++,
            'active'    => 1,
        ));
    }

    flair_rebuild_cache();
}
