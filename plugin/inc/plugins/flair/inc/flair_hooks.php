<?php
/**
 * MyBB Flair Plugin - Hooks
 *
 * The only one of the plugin's files loaded on every request, so it holds the hook
 * functions themselves and pulls the rest in only when a hook actually needs it.
 */

if(!defined("IN_MYBB"))
{
    die("Direct initialization of this file is not allowed.");
}

/**
 * Register the front-end hooks, and fetch the plugin's templates with the page's own.
 */
function flair_register_hooks()
{
    global $plugins, $templatelist, $mybb;

    $plugins->add_hook("postbit", "flair_postbit");

    // Every other kind of postbit renders the same templates, and so the same
    // {$post['flair']} - which on PHP 8 is a logged warning wherever it is undefined.
    $plugins->add_hook("postbit_prev", "flair_postbit_empty");
    $plugins->add_hook("postbit_pm", "flair_postbit_empty");
    $plugins->add_hook("postbit_announcement", "flair_postbit_empty");

    $plugins->add_hook("member_profile_start", "flair_member_profile_start");
    $plugins->add_hook("showthread_start", "flair_add_script");

    $plugins->add_hook("usercp_menu", "flair_usercp_menu", 40);
    $plugins->add_hook("misc_start", "flair_misc_start");

    // Fetched in the same query as the page's own templates rather than one at a time.
    // Plugins are loaded before global.php caches the page's templates, so this is early
    // enough. newreply.php is there for quick reply, which answers with a postbit.
    if(!defined('THIS_SCRIPT'))
    {
        return;
    }

    $items = 'flair_item_bar,flair_item_bar_image,flair_item_row';
    $wanted = '';

    if(THIS_SCRIPT === 'showthread.php' || THIS_SCRIPT === 'newreply.php')
    {
        $wanted = "flair_postbit,flair_postbit_idonly,{$items}";
    }
    elseif(THIS_SCRIPT === 'member.php' && isset($mybb->input['action']) && $mybb->input['action'] === 'profile')
    {
        $wanted = "flair_profile,flair_profile_idonly,{$items}";
    }
    elseif(THIS_SCRIPT === 'misc.php' && isset($mybb->input['action']) && $mybb->input['action'] === 'flair_manage')
    {
        $wanted = 'flair_manage,flair_manage_result,flair_manage_holders,flair_manage_holder_row,flair_manage_holders_empty,flair_manage_group_holders,flair_manage_group_holder_row';
    }
    elseif(THIS_SCRIPT === 'misc.php' && isset($mybb->input['action']) && $mybb->input['action'] === 'flair')
    {
        $wanted = 'flair_page,flair_page_description';
    }

    if(THIS_SCRIPT === 'usercp.php' || THIS_SCRIPT === 'usercp2.php' || THIS_SCRIPT === 'private.php')
    {
        $wanted = 'flair_usercp_nav';
    }

    if($wanted !== '')
    {
        $templatelist .= ($templatelist ? ',' : '') . $wanted;
    }
}

// ---------------------------------------------------------------------------
// Posts
// ---------------------------------------------------------------------------

/**
 * Put the poster's flair on a post: {$post['flair']}, and {$post['flair_compact']} for a
 * theme that shows it a second time (the garrison theme shows it under the avatar on a
 * wide screen and in the post's header on a narrow one). Each copy has its own element
 * ids.
 *
 * The first post on a page loads the flair of everyone who posted on it: showthread.php
 * has worked out which posts those are by then, in $pids, so a page of posts costs one
 * query rather than one each. Where it has not - threaded mode, or the single post quick
 * reply sends back - each poster is loaded on their own.
 *
 * Hooks: postbit
 *
 * @param array $post
 * @return array
 */
function flair_postbit(&$post)
{
    global $pids, $flair_preloaded;

    require_once MYBB_ROOT . "inc/plugins/flair/inc/flair_render.php";

    if(empty($flair_preloaded) && THIS_SCRIPT === 'showthread.php' && is_string($pids)
        && preg_match_all('#\d+#', $pids, $matches))
    {
        flair_preload_posts($matches[0]);
        $flair_preloaded = true;
    }

    $pid = isset($post['pid']) ? (int)$post['pid'] : 0;
    $post['flair'] = flair_render($post, 'postbit', "flair-{$pid}", 'main');
    $post['flair_compact'] = $post['flair'] === '' ? '' : flair_render($post, 'postbit', "flair-{$pid}-compact", 'compact');

    return $post;
}

/**
 * Leave the flair empty on postbits that are not posts in a thread.
 *
 * Hooks: postbit_prev, postbit_pm, postbit_announcement
 *
 * @param array $post
 * @return array
 */
function flair_postbit_empty(&$post)
{
    $post['flair'] = '';
    $post['flair_compact'] = '';

    return $post;
}

// ---------------------------------------------------------------------------
// Profiles
// ---------------------------------------------------------------------------

/**
 * Put the member's flair on their profile: {$memprofile['flair']}.
 *
 * Early, at the start of the profile, because the profile's avatar template is drawn
 * before member_profile_end - and a theme that shows the flair with the avatar needs it
 * set by then.
 *
 * Hooks: member_profile_start
 */
function flair_member_profile_start()
{
    global $memprofile;

    if(!is_array($memprofile))
    {
        return;
    }

    require_once MYBB_ROOT . "inc/plugins/flair/inc/flair_render.php";

    $member = array_merge(flair_load_userfields($memprofile['uid']), $memprofile);
    $memprofile['flair'] = flair_render($member, 'profile', 'flair-profile-' . (int)$memprofile['uid'], 'main');

    flair_add_script();
}

/**
 * Add the dog tag's script, and the two typefaces it is drawn in, to the page's <head>:
 * on threads, and on profiles (from flair_member_profile_start()).
 *
 * Hooks: showthread_start
 */
function flair_add_script()
{
    global $headerinclude, $mybb;

    static $added = false;
    if($added)
    {
        return;
    }
    $added = true;

    $info = flair_info();
    $src = $mybb->get_asset_url('jscripts/flair/flair.js') . '?ver=' . urlencode($info['version']);

    $headerinclude .= "\n<link rel=\"preconnect\" href=\"https://fonts.googleapis.com\" />"
        . "\n<link rel=\"preconnect\" href=\"https://fonts.gstatic.com\" crossorigin=\"anonymous\" />"
        . "\n<link rel=\"stylesheet\" href=\"https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@700&amp;family=JetBrains+Mono:wght@500;800&amp;display=swap\" />"
        . "\n<script type=\"text/javascript\" src=\"" . htmlspecialchars_uni($src) . "\" defer></script>";
}

// ---------------------------------------------------------------------------
// Granting from the front end
// ---------------------------------------------------------------------------

/**
 * A "Flair" link in the User CP's menu, for the groups that may grant it.
 *
 * Hooks: usercp_menu
 */
function flair_usercp_menu()
{
    global $usercpmenu, $templates, $lang, $mybb, $theme;

    require_once MYBB_ROOT . "inc/plugins/flair/inc/flair_functions.php";

    if(!flair_viewer_can_manage())
    {
        return;
    }

    flair_load_language();

    eval("\$usercpmenu .= \"" . $templates->get("flair_usercp_nav") . "\";");
}

/**
 * Hooks: misc_start
 */
function flair_misc_start()
{
    global $mybb;

    if($mybb->get_input('action') === 'flair_manage')
    {
        require_once MYBB_ROOT . "inc/plugins/flair/inc/flair_manage.php";
        flair_manage_page();
    }

    if($mybb->get_input('action') === 'flair')
    {
        require_once MYBB_ROOT . "inc/plugins/flair/inc/flair_page.php";
        flair_type_page();
    }
}

// ---------------------------------------------------------------------------
// Content going away
// ---------------------------------------------------------------------------

/**
 * A deleted member's flair goes with them.
 *
 * Hooks: datahandler_user_delete_content
 *
 * @param UserDataHandler $handler
 */
function flair_users_deleted($handler)
{
    global $db;

    if(empty($handler->delete_uids))
    {
        return;
    }

    $uids = implode(',', array_filter(array_map('intval', explode(',', (string)$handler->delete_uids))));
    if($uids === '')
    {
        return;
    }

    $db->delete_query("flair_awards", "uid IN ({$uids})");
}

// ---------------------------------------------------------------------------
// Admin CP
// ---------------------------------------------------------------------------

/**
 * Bring the two profile-field settings' lists of fields up to date, and clear either
 * setting if the field it named has gone.
 *
 * Hooks: admin_config_profile_fields_add_commit, admin_config_profile_fields_edit_commit,
 * admin_config_profile_fields_delete_commit; and from flair_install_settings().
 */
function flair_refresh_field_settings()
{
    global $db;

    require_once MYBB_ROOT . "inc/plugins/flair/inc/flair_install.php";

    $optionscode = flair_profile_field_optionscode();

    $fields = array();
    $query = $db->simple_select("profilefields", "fid");
    while($fid = $db->fetch_field($query, 'fid'))
    {
        $fields[(int)$fid] = true;
    }

    foreach(array('flair_id_field', 'flair_prefix_field') as $name)
    {
        $update = array('optionscode' => $db->escape_string($optionscode));

        $value = (int)$db->fetch_field($db->simple_select("settings", "value", "name = '{$name}'"), 'value');
        if($value > 0 && !isset($fields[$value]))
        {
            $update['value'] = '0';
        }

        $db->update_query("settings", $update, "name = '{$name}'");
    }

    flair_rebuild_settings();
}

/**
 * Hooks: admin_config_menu
 *
 * @param array $sub_menu
 * @return array
 */
function flair_admin_config_menu(&$sub_menu)
{
    global $lang;

    $lang->load('config_flair', false, true);

    $sub_menu[] = array(
        'id'    => 'flair',
        'title' => $lang->flair,
        'link'  => 'index.php?module=config-flair'
    );

    return $sub_menu;
}

/**
 * Hooks: admin_config_action_handler
 *
 * @param array $actions
 * @return array
 */
function flair_admin_config_action_handler(&$actions)
{
    $actions['flair'] = array('active' => 'flair', 'file' => 'flair.php');

    return $actions;
}

/**
 * Word the plugin's entries in the administrator log. MyBB looks the wording up as
 * admin_log_<module>_<action>, which is in the plugin's own Admin CP language file.
 *
 * Hooks: admin_tools_get_admin_log_action
 *
 * @param array $args
 */
function flair_admin_log_action(&$args)
{
    global $lang;

    if($args['logitem']['module'] === 'config-flair')
    {
        $lang->load('config_flair', false, true);

        // Taking a type from groups is logged as taking it from members is, marked with a
        // fourth "groups" so it reads as groups.
        if($args['logitem']['action'] === 'holders' && isset($args['logitem']['data'][3]) && $args['logitem']['data'][3] === 'groups')
        {
            $args['lang_string'] = 'admin_log_config_flair_holders_groups';
        }
    }
}

/**
 * Put the plugin back into templates that MyBB has just created or replaced.
 *
 * Activation edits every template set the board has at the time. A theme imported later
 * brings a template set of its own, whose postbit and profile the edit never reached, and
 * flair went missing there until the plugin was deactivated and activated again. Adding
 * a template set, and reverting or deleting a set's postbit or profile, lose the edit the
 * same way. A set that places the flair itself, as the garrison theme does, is still left
 * as it is.
 *
 * Re-applying is safe whenever it runs: the edits are taken out before they are put in.
 *
 * Hooks: admin_style_themes_import_commit, admin_style_templates_add_set_commit,
 * admin_style_templates_revert_commit, admin_style_templates_delete_template_commit
 */
function flair_admin_reapply_template_edits()
{
    require_once MYBB_ROOT . "inc/plugins/flair/inc/flair_templates.php";

    flair_apply_template_edits();
}

/**
 * A deleted group's flair goes with it. Its members, now in other groups, show whatever
 * those groups hold.
 *
 * Hooks: admin_user_groups_delete_commit
 */
function flair_admin_group_deleted()
{
    global $db, $usergroup;

    if(empty($usergroup['gid']))
    {
        return;
    }

    require_once MYBB_ROOT . "inc/plugins/flair/inc/flair_functions.php";

    $db->delete_query("flair_group_awards", "gid = " . (int)$usergroup['gid']);
    if($db->affected_rows() > 0)
    {
        flair_rebuild_cache();
    }
}

/**
 * The "can grant flair" permission, on a usergroup's Admin CP page with the group's other
 * miscellaneous permissions.
 *
 * Hooks: admin_formcontainer_end
 *
 * @param array $hook 'this' => the FormContainer being ended
 */
function flair_admin_group_permission_row(&$hook)
{
    global $run_module, $page, $lang, $form, $mybb;

    if($run_module !== 'user' || !isset($page->active_action) || $page->active_action !== 'groups'
        || $mybb->get_input('action') !== 'edit' || !isset($hook['this']->_title) || $hook['this']->_title !== $lang->misc)
    {
        return;
    }

    $lang->load('config_flair', false, true);

    $hook['this']->output_row(
        $lang->flair,
        '',
        "<div class=\"group_settings_bit\">" . $form->generate_check_box("canmanageflair", 1, $lang->flair_can_manage, array("checked" => $mybb->get_input('canmanageflair', MyBB::INPUT_INT))) . "</div>"
    );
}

/**
 * Hooks: admin_user_groups_edit_commit
 */
function flair_admin_group_permission_save()
{
    global $updated_group, $mybb;

    $updated_group['canmanageflair'] = $mybb->get_input('canmanageflair', MyBB::INPUT_INT) ? 1 : 0;
}

/**
 * A Flair tab on a member's Admin CP page.
 *
 * Hooks: admin_user_users_edit_graph_tabs
 *
 * @param array $tabs
 * @return array
 */
function flair_admin_user_tab(&$tabs)
{
    global $lang;

    $lang->load('config_flair', false, true);
    $tabs['flair'] = $lang->flair;

    return $tabs;
}

/**
 * Whether this request is a member's Admin CP page being saved with the garrison field on
 * it.
 *
 * @return bool
 */
function flair_admin_user_garrison_posted()
{
    global $mybb;

    return $mybb->request_method === 'post' && $mybb->get_input('module') === 'user-users'
        && $mybb->get_input('action') === 'edit' && isset($mybb->input['flair_garrison']);
}

/**
 * Refuse garrison letters a tag can't carry, with the form's other errors.
 *
 * Hooks: datahandler_user_validate
 *
 * @param UserDataHandler $handler
 */
function flair_admin_user_validate(&$handler)
{
    global $mybb, $lang;

    if(!flair_admin_user_garrison_posted())
    {
        return;
    }

    require_once MYBB_ROOT . "inc/plugins/flair/inc/flair_functions.php";

    if(flair_clean_garrison($mybb->get_input('flair_garrison')) === null)
    {
        $lang->load('config_flair', false, true);

        // An error code the handler has no wording for is shown as it is.
        $handler->set_error($lang->flair_error_bad_garrison);
    }
}

/**
 * Save the garrison letters with the rest of the member.
 *
 * Hooks: admin_user_users_edit_commit_start
 */
function flair_admin_user_save()
{
    global $mybb, $user;

    if(!flair_admin_user_garrison_posted())
    {
        return;
    }

    require_once MYBB_ROOT . "inc/plugins/flair/inc/flair_functions.php";

    flair_save_garrison($user['uid'], (string)flair_clean_garrison($mybb->get_input('flair_garrison')));
}

/**
 * The Flair tab's contents: the member's garrison letters, what they hold, and a link to
 * change it.
 *
 * It sits inside the member's edit form. The letters are a field of that form, saved with
 * it; what they hold is a read-only list and a link, as a form of its own here would be a
 * form inside a form.
 *
 * Hooks: admin_user_users_edit_graph
 */
function flair_admin_user_tab_content()
{
    global $lang, $user, $form, $mybb;

    require_once MYBB_ROOT . "inc/plugins/flair/inc/flair_functions.php";

    $lang->load('config_flair', false, true);
    $uid = (int)$user['uid'];

    echo "<div id=\"tab_flair\">\n";

    // Missing until the plugin has been activated again after an upgrade.
    if(isset($user['flair_garrison']))
    {
        // MyBB fills the input from the member's row, or leaves it as posted when
        // something on the form was refused.
        $container = new FormContainer($lang->flair_garrison);
        $container->output_row(
            $lang->flair_garrison,
            $lang->flair_garrison_desc,
            $form->generate_text_box('flair_garrison', $mybb->get_input('flair_garrison'), array('id' => 'flair_garrison', 'maxlength' => FLAIR_GARRISON_MAX)),
            'flair_garrison'
        );
        $container->end();
    }

    $table = new Table;
    $table->construct_header($lang->flair_type);
    $table->construct_header($lang->flair_category, array('width' => '20%'));
    $table->construct_header($lang->flair_earned, array('width' => '15%', 'class' => 'align_center'));

    foreach(flair_member_awards($uid) as $award)
    {
        $table->construct_cell(htmlspecialchars_uni($award['type']['name']));
        $table->construct_cell(htmlspecialchars_uni($award['category']['name']));
        $table->construct_cell(htmlspecialchars_uni(flair_format_earned($award['earned'])), array('class' => 'align_center'));
        $table->construct_row();
    }

    if($table->num_rows() == 0)
    {
        $table->construct_cell($lang->flair_member_none, array('colspan' => 3));
        $table->construct_row();
    }

    $table->output($lang->flair . " - <a href=\"index.php?module=config-flair&amp;action=member&amp;uid={$uid}\">" . $lang->flair_member_manage . "</a>");

    echo "</div>\n";
}
