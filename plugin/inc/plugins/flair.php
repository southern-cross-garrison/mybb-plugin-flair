<?php
/**
 * MyBB Flair Plugin
 */

if(!defined("IN_MYBB"))
{
    die("Direct initialization of this file is not allowed.");
}

require_once MYBB_ROOT . "inc/plugins/flair/inc/flair_hooks.php";

global $plugins;

// A member deleted from the Admin CP, or by the user-pruning task from whatever page view
// runs it, takes their flair with them.
$plugins->add_hook("datahandler_user_delete_content", "flair_users_deleted");

if(defined('IN_ADMINCP'))
{
    // The Flair page lives under Configuration, beside Reactions. Like Reactions it
    // declares no admin permission: a declared permission starts out as "No" for every
    // administrator whose permissions were saved before the plugin arrived, which hides
    // the page from everyone but the super admins until someone grants it.
    $plugins->add_hook("admin_config_menu", "flair_admin_config_menu");
    $plugins->add_hook("admin_config_action_handler", "flair_admin_config_action_handler");
    $plugins->add_hook("admin_tools_get_admin_log_action", "flair_admin_log_action");

    // The usergroup permission that lets a group grant flair from the front end.
    $plugins->add_hook("admin_formcontainer_end", "flair_admin_group_permission_row");
    $plugins->add_hook("admin_user_groups_edit_commit", "flair_admin_group_permission_save");

    // A group's flair goes with the group.
    $plugins->add_hook("admin_user_groups_delete_commit", "flair_admin_group_deleted");

    // A link from a member's Admin CP page to their flair.
    $plugins->add_hook("admin_user_users_edit_graph_tabs", "flair_admin_user_tab");
    $plugins->add_hook("admin_user_users_edit_graph", "flair_admin_user_tab_content");

    // Their garrison letters are a field on that tab, saved with the rest of the member.
    $plugins->add_hook("datahandler_user_validate", "flair_admin_user_validate");
    $plugins->add_hook("admin_user_users_edit_commit_start", "flair_admin_user_save");

    // The ID settings choose from the board's profile fields, so their choices follow the
    // fields as they are added, renamed and deleted.
    $plugins->add_hook("admin_config_profile_fields_add_commit", "flair_refresh_field_settings");
    $plugins->add_hook("admin_config_profile_fields_edit_commit", "flair_refresh_field_settings");
    $plugins->add_hook("admin_config_profile_fields_delete_commit", "flair_refresh_field_settings");

    // Flair reaches the post and the profile through template edits made on activation, to
    // the template sets there were then. Importing or upgrading a theme, adding a template
    // set, or reverting or deleting a template all leave a set without it, so each puts
    // it back.
    $plugins->add_hook("admin_style_themes_import_commit", "flair_admin_reapply_template_edits");
    $plugins->add_hook("admin_style_templates_add_set_commit", "flair_admin_reapply_template_edits");
    $plugins->add_hook("admin_style_templates_revert_commit", "flair_admin_reapply_template_edits");
    $plugins->add_hook("admin_style_templates_delete_template_commit", "flair_admin_reapply_template_edits");
}
else
{
    // MyBB includes active plugin files on every request, so this is where front-end
    // hooks belong - registering them in flair_activate() would only run once.
    flair_register_hooks();
}

/**
 * Plugin information.
 *
 * @return array
 */
function flair_info()
{
    return array(
        "name"          => "Flair",
        "description"   => "Honours for members - trooping milestones, supporter badges, awards, years of service - shown with their ID on their posts and profile.",
        "website"       => "https://github.com/southern-cross-garrison/mybb-plugin-flair",
        "author"        => "Kevin Brown (TK-33151)",
        "authorsite"    => "https://www.501scg.org/",
        "version"       => "1.2.1",
        "guid"          => "b6d3f1c2-7e4a-4f5b-9a61-2c8d0e7f4a19",
        "codename"      => "flair",
        "compatibility" => "18*"
    );
}

/**
 * @return bool
 */
function flair_is_installed()
{
    global $db;

    return $db->table_exists('flair_types');
}

/**
 * Create the plugin's tables, settings, templates, stylesheet and starting categories.
 */
function flair_install()
{
    require_once MYBB_ROOT . "inc/plugins/flair/inc/flair_install.php";
    require_once MYBB_ROOT . "inc/plugins/flair/inc/flair_templates.php";
    require_once MYBB_ROOT . "inc/plugins/flair/inc/flair_stylesheets.php";

    // The baseline schema, then every upgrade since - the same steps an installed board
    // takes on activation.
    flair_install_database();
    flair_upgrade_database();
    flair_install_templates();
    flair_install_stylesheet();
    flair_install_settings();
    flair_install_default_categories();
}

/**
 * Activate: bring the schema, templates, stylesheet and settings up to date, and add the
 * flair to the post and profile templates.
 */
function flair_activate()
{
    require_once MYBB_ROOT . "inc/plugins/flair/inc/flair_install.php";
    require_once MYBB_ROOT . "inc/plugins/flair/inc/flair_templates.php";
    require_once MYBB_ROOT . "inc/plugins/flair/inc/flair_stylesheets.php";

    // MyBB has no upgrade hook, so schema changes land here - _install() only ever runs
    // once, on a board that has no tables yet.
    flair_upgrade_database();

    // Re-sync templates so editing a .html file and re-activating picks up the change.
    flair_install_templates();
    flair_install_stylesheet();
    flair_install_settings();
    flair_apply_template_edits();
    flair_rebuild_cache();
}

/**
 * Deactivate: take the flair back out of the post and profile templates. The categories,
 * types and every member's awards are kept.
 */
function flair_deactivate()
{
    require_once MYBB_ROOT . "inc/plugins/flair/inc/flair_templates.php";

    flair_revert_template_edits();
}

/**
 * Remove every trace of the plugin.
 */
function flair_uninstall()
{
    require_once MYBB_ROOT . "inc/plugins/flair/inc/flair_uninstall.php";
    require_once MYBB_ROOT . "inc/plugins/flair/inc/flair_templates.php";
    require_once MYBB_ROOT . "inc/plugins/flair/inc/flair_stylesheets.php";

    // Uninstalling an active plugin deactivates it first, but a board can also uninstall
    // one that is already inactive - and a template edit left behind would print an empty
    // variable into every post for good.
    flair_revert_template_edits();
    flair_uninstall_database();
    flair_uninstall_templates();
    flair_uninstall_stylesheet();

    rebuild_settings();
}
