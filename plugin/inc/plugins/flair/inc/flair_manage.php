<?php
/**
 * MyBB Flair Plugin - The front-end grant page, misc.php?action=flair_manage
 *
 * For the groups given "Can grant and remove flair" (the garrison's GEC, say), who may not
 * have the Admin CP. They grant and remove flair types; making and changing the types
 * themselves stays in the Admin CP.
 */

if(!defined("IN_MYBB"))
{
    die("Direct initialization of this file is not allowed.");
}

require_once MYBB_ROOT . "inc/plugins/flair/inc/flair_functions.php";

/**
 * The page: the grant form, what came of the last grant or removal, and who holds the
 * chosen type.
 */
function flair_manage_page()
{
    global $mybb, $lang, $templates, $headerinclude, $header, $footer, $theme;

    flair_load_language();

    if(!flair_viewer_can_manage())
    {
        error_no_permission();
    }

    $types = flair_types();
    $categories = flair_categories();

    $errors = array();
    $messages = array();

    $ftid = $mybb->get_input('ftid', MyBB::INPUT_INT);
    list($year, $month) = flair_this_month();
    $values = array('usernames' => '', 'gids' => array(), 'year' => $year, 'month' => $month, 'note' => '');

    $do = $mybb->get_input('do');
    if($mybb->request_method === 'post' && ($do === 'grant' || $do === 'remove'))
    {
        verify_post_check($mybb->get_input('my_post_key'));

        if(!isset($types[$ftid]))
        {
            $errors[] = $lang->flair_error_invalid_type;
        }
        elseif($do === 'grant')
        {
            $values = array(
                'usernames' => $mybb->get_input('usernames'),
                'gids'      => array_map('intval', $mybb->get_input('gids', MyBB::INPUT_ARRAY)),
                'year'      => $mybb->get_input('year', MyBB::INPUT_INT),
                'month'     => $mybb->get_input('month', MyBB::INPUT_INT),
                'note'      => trim($mybb->get_input('note')),
            );

            $result = flair_manage_grant($types[$ftid], $values, $errors);
            if($result !== null)
            {
                $messages = $result;
                // Granted: the form is ready for the next batch, of the same type.
                $values['usernames'] = '';
                $values['gids'] = array();
                $values['note'] = '';
            }
        }
        else
        {
            $aids = array_keys($mybb->get_input('remove', MyBB::INPUT_ARRAY));
            $gaids = array_keys($mybb->get_input('remove_groups', MyBB::INPUT_ARRAY));
            if(!$aids && !$gaids)
            {
                $errors[] = $lang->flair_error_nothing_selected;
            }
            else
            {
                if($aids)
                {
                    $removed = flair_revoke($aids, $ftid);
                    $messages[] = $removed === 1 ? $lang->flair_manage_removed_one : $lang->sprintf($lang->flair_manage_removed, my_number_format($removed));

                    if($removed > 0)
                    {
                        log_moderator_action(array(), $lang->sprintf($lang->flair_log_removed, $types[$ftid]['name'], $removed));
                    }
                }

                if($gaids)
                {
                    $removed = flair_revoke_groups($gaids, $ftid);
                    $messages[] = $removed === 1 ? $lang->flair_manage_removed_group_one : $lang->sprintf($lang->flair_manage_removed_groups, my_number_format($removed));

                    if($removed > 0)
                    {
                        log_moderator_action(array(), $lang->sprintf($lang->flair_log_removed_groups, $types[$ftid]['name'], $removed));
                    }
                }
            }
        }
    }

    $flair_errors = $errors ? inline_error($errors) : '';

    $flair_result = '';
    if($messages)
    {
        $flair_messages = '';
        foreach($messages as $message)
        {
            $flair_messages .= '<li>' . $message . '</li>';
        }
        eval("\$flair_result = \"" . $templates->get("flair_manage_result") . "\";");
    }

    // The form, as it was posted when it has to be put right, otherwise ready to fill.
    $type_options = flair_manage_type_options($types, $categories, $ftid);
    $month_options = '';
    for($m = 1; $m <= 12; $m++)
    {
        $key = 'flair_month_short_' . $m;
        $selected = $m === (int)$values['month'] ? ' selected="selected"' : '';
        $month_options .= "<option value=\"{$m}\"{$selected}>" . htmlspecialchars_uni($lang->$key) . "</option>";
    }
    $group_options = '';
    foreach(flair_grantable_groups() as $gid => $title)
    {
        $selected = in_array((int)$gid, $values['gids'], true) ? ' selected="selected"' : '';
        $group_options .= '<option value="' . (int)$gid . '"' . $selected . '>' . htmlspecialchars_uni($title) . '</option>';
    }

    $flair_values = array(
        'usernames' => htmlspecialchars_uni($values['usernames']),
        'year'      => (int)$values['year'] > 0 ? (int)$values['year'] : '',
        'year_min'  => FLAIR_FIRST_YEAR,
        'year_max'  => (int)gmdate('Y', TIME_NOW) + 1,
        'note'      => htmlspecialchars_uni($values['note']),
    );

    $flair_holders = isset($types[$ftid]) ? flair_manage_render_holders($types[$ftid]) : '';

    add_breadcrumb($lang->flair_manage_title, "misc.php?action=flair_manage");

    eval("\$page = \"" . $templates->get("flair_manage") . "\";");
    output_page($page);
    exit;
}

/**
 * Grant a type to the members and groups chosen in the form.
 *
 * @param array $type
 * @param array $values usernames, gids, year, month, note
 * @param array $errors Added to when the form needs putting right.
 * @return array|null What happened, as escaped sentences; null if nothing was granted.
 */
function flair_manage_grant(array $type, array $values, array &$errors)
{
    global $mybb, $lang;

    $earned = flair_earned_value($values['year'], $values['month']);
    if($earned === 0)
    {
        $errors[] = $lang->flair_error_invalid_date;
    }

    if(my_strlen($values['note']) > FLAIR_TEXT_MAX)
    {
        $errors[] = $lang->flair_error_note_too_long;
    }

    $members = flair_resolve_usernames($values['usernames']);
    $groups = flair_resolve_groups($values['gids']);
    if(!$members['found'] && !$members['missing'] && !$groups)
    {
        $errors[] = $lang->flair_error_no_users;
    }

    if($members['missing'])
    {
        $errors[] = $lang->sprintf($lang->flair_manage_unknown_users, flair_manage_name_list($members['missing']));
    }

    if($errors)
    {
        return null;
    }

    $result = flair_grant((int)$type['ftid'], $members['found'], $earned, $values['note'], (int)$mybb->user['uid']);
    $group_result = flair_grant_groups((int)$type['ftid'], $groups, $earned, $values['note'], (int)$mybb->user['uid']);

    $messages = array();
    if($result['granted'])
    {
        $messages[] = $lang->sprintf($lang->flair_manage_granted, flair_manage_name_list($result['granted']));
        log_moderator_action(array(), $lang->sprintf($lang->flair_log_granted, $type['name'], implode(', ', $result['granted'])));
    }
    if($result['held'])
    {
        $messages[] = $lang->sprintf($lang->flair_manage_already_held, flair_manage_name_list($result['held']));
    }
    if($group_result['granted'])
    {
        $messages[] = $lang->sprintf($lang->flair_manage_granted_groups, flair_manage_name_list($group_result['granted']));
        log_moderator_action(array(), $lang->sprintf($lang->flair_log_granted_groups, $type['name'], implode(', ', $group_result['granted'])));
    }
    if($group_result['held'])
    {
        $messages[] = $lang->sprintf($lang->flair_manage_already_held_groups, flair_manage_name_list($group_result['held']));
    }

    return $messages;
}

/**
 * Names joined for a sentence, each escaped.
 *
 * @param array $names
 * @return string
 */
function flair_manage_name_list(array $names)
{
    return implode(', ', array_map('htmlspecialchars_uni', array_values($names)));
}

/**
 * The flair type choices, grouped by category.
 *
 * @param array $types
 * @param array $categories
 * @param int $selected
 * @return string
 */
function flair_manage_type_options(array $types, array $categories, $selected)
{
    global $lang;

    $options = '';
    $open = null;
    foreach($types as $ftid => $type)
    {
        if($open !== $type['cid'])
        {
            if($open !== null)
            {
                $options .= '</optgroup>';
            }
            $label = isset($categories[$type['cid']]) ? $categories[$type['cid']]['name'] : '';
            $options .= '<optgroup label="' . htmlspecialchars_uni($label) . '">';
            $open = $type['cid'];
        }

        $name = htmlspecialchars_uni($type['name']);
        if(!flair_type_is_shown($type))
        {
            $name .= ' ' . $lang->flair_manage_inactive;
        }
        $is_selected = (int)$ftid === (int)$selected ? ' selected="selected"' : '';
        $options .= '<option value="' . (int)$ftid . '"' . $is_selected . '>' . $name . '</option>';
    }
    if($open !== null)
    {
        $options .= '</optgroup>';
    }

    return $options;
}

/**
 * Who holds a type - the groups that do, then the members - with a box to tick beside
 * each to remove it.
 *
 * @param array $type
 * @return string
 */
function flair_manage_render_holders(array $type)
{
    global $mybb, $lang, $templates, $theme;

    $holder_type = array(
        'ftid' => (int)$type['ftid'],
        'name' => htmlspecialchars_uni($type['name']),
    );
    $holders_title = $lang->sprintf($lang->flair_manage_holders, $holder_type['name']);

    $holder_rows = '';
    foreach(flair_type_holders($type['ftid']) as $row)
    {
        $holder = array(
            'aid'        => (int)$row['aid'],
            'profile'    => build_profile_link(htmlspecialchars_uni((string)$row['username']), (int)$row['uid']),
            'date'       => htmlspecialchars_uni(flair_format_earned($row['earned'])),
            'note'       => htmlspecialchars_uni($row['note']),
            'granted_by' => $row['granted_by_name'] !== null ? htmlspecialchars_uni($row['granted_by_name']) : '',
        );
        $alt_bg = alt_trow();
        eval("\$holder_rows .= \"" . $templates->get("flair_manage_holder_row") . "\";");
    }

    $group_holders = '';
    $group_holder_rows = '';
    foreach(flair_type_group_holders($type['ftid']) as $row)
    {
        $group_holder = array(
            'gaid'       => (int)$row['gaid'],
            'title'      => $row['title'] !== null ? htmlspecialchars_uni($row['title']) : '#' . (int)$row['gid'],
            'date'       => htmlspecialchars_uni(flair_format_earned($row['earned'])),
            'note'       => htmlspecialchars_uni($row['note']),
            'granted_by' => $row['granted_by_name'] !== null ? htmlspecialchars_uni($row['granted_by_name']) : '',
        );
        $alt_bg = alt_trow();
        eval("\$group_holder_rows .= \"" . $templates->get("flair_manage_group_holder_row") . "\";");
    }
    if($group_holder_rows !== '')
    {
        $group_holders_title = $lang->sprintf($lang->flair_manage_group_holders, $holder_type['name']);
        eval("\$group_holders = \"" . $templates->get("flair_manage_group_holders") . "\";");
    }

    if($holder_rows === '')
    {
        $holders_none = $group_holders !== '' ? $lang->flair_manage_holders_none_but_groups : $lang->flair_manage_holders_none;
        eval("\$holder_rows = \"" . $templates->get("flair_manage_holders_empty") . "\";");
    }

    eval("\$holders = \"" . $templates->get("flair_manage_holders") . "\";");

    return $holders;
}
