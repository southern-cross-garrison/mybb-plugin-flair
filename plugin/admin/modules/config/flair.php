<?php
/**
 * MyBB Flair Plugin - Admin CP: Configuration -> Flair
 *
 * Categories and flair types (add, edit, reorder, deactivate, delete), granting a type to
 * several members at once, a type's holders, and one member's flair. Laid out the way
 * MyBB's own Smilies and Post Icons pages are, as Reactions is.
 */

if(!defined("IN_MYBB"))
{
    die("Direct initialization of this file is not allowed.");
}

require_once MYBB_ROOT . "inc/plugins/flair/inc/flair_functions.php";

/** @var DefaultPage $page */

flair_load_language();

$page->add_breadcrumb_item($lang->flair, "index.php?module=config-flair");

// The Admin CP is served from its own directory, so the path climbs out of it.
$page->extra_header .= "<link rel=\"stylesheet\" href=\"../jscripts/flair/flair-admin.css\" type=\"text/css\" />\n";

$action = $mybb->get_input('action');
$base_url = "index.php?module=config-flair";

$sub_tabs = array(
    'types' => array(
        'title'       => $lang->flair_types,
        'link'        => $base_url,
        'description' => $lang->flair_types_desc
    ),
    'add_type' => array(
        'title'       => $lang->flair_type_add,
        'link'        => "{$base_url}&amp;action=add_type",
        'description' => $lang->flair_type_add_desc
    ),
    'categories' => array(
        'title'       => $lang->flair_categories,
        'link'        => "{$base_url}&amp;action=categories",
        'description' => $lang->flair_categories_desc
    ),
    'add_category' => array(
        'title'       => $lang->flair_category_add,
        'link'        => "{$base_url}&amp;action=add_category",
        'description' => $lang->flair_category_add_desc
    ),
    'grant' => array(
        'title'       => $lang->flair_grant,
        'link'        => "{$base_url}&amp;action=grant",
        'description' => $lang->flair_grant_desc
    ),
    'member' => array(
        'title'       => $lang->flair_member,
        'link'        => "{$base_url}&amp;action=member",
        'description' => $lang->flair_member_desc
    ),
    'support' => array(
        'title'       => $lang->flair_support,
        'link'        => "{$base_url}&amp;action=support",
        'description' => $lang->flair_support_desc
    ),
);

// ---------------------------------------------------------------------------
// Shared pieces
// ---------------------------------------------------------------------------

/**
 * Fetch the flair type named by ?ftid=, or go back to the list saying it does not exist.
 *
 * @return array
 */
function flair_admin_get_type()
{
    global $db, $mybb, $lang;

    $type = $db->fetch_array($db->simple_select("flair_types", "*", "ftid = " . $mybb->get_input('ftid', MyBB::INPUT_INT)));
    if(!$type)
    {
        flash_message($lang->flair_error_invalid_type, 'error');
        admin_redirect("index.php?module=config-flair");
    }

    return $type;
}

/**
 * Fetch the category named by ?cid=, or go back to the categories saying it does not
 * exist.
 *
 * @return array
 */
function flair_admin_get_category()
{
    global $db, $mybb, $lang;

    $category = $db->fetch_array($db->simple_select("flair_categories", "*", "cid = " . $mybb->get_input('cid', MyBB::INPUT_INT)));
    if(!$category)
    {
        flash_message($lang->flair_error_invalid_category, 'error');
        admin_redirect("index.php?module=config-flair&action=categories");
    }

    return $category;
}

/**
 * Stop unless the link carried the session's post key. Activate and deactivate are links
 * rather than forms, and MyBB only checks the key itself on a POST. In the Admin CP
 * verify_post_check() returns false rather than stopping the page, so act on it here.
 *
 * @param string $back Where to go when it did not.
 */
function flair_admin_check_link_key($back)
{
    global $mybb, $lang;

    if(!verify_post_check($mybb->get_input('my_post_key')))
    {
        flash_message($lang->invalid_post_verify_key2, 'error');
        admin_redirect($back);
    }
}

/**
 * The flair types as select options, labelled with their category, escaped.
 *
 * @param bool $with_blank Start with a "Choose a flair type" option.
 * @return array ftid => label
 */
function flair_admin_type_options($with_blank = true)
{
    global $lang;

    $categories = flair_categories();
    $options = $with_blank ? array('' => htmlspecialchars_uni($lang->flair_pick_type)) : array();
    foreach(flair_types() as $ftid => $type)
    {
        $category = isset($categories[$type['cid']]) ? $categories[$type['cid']]['name'] . ': ' : '';
        $label = $category . $type['name'];
        if(!flair_type_is_shown($type))
        {
            $label .= ' (' . $lang->flair_inactive . ')';
        }
        $options[$ftid] = htmlspecialchars_uni($label);
    }

    return $options;
}

/**
 * Month and year fields for the month a flair was earned.
 *
 * @param Form $form
 * @param string $group Field names are month and year, or $group[month] and $group[year]
 *                      when several sit in one form.
 * @param int $year
 * @param int $month
 * @return string
 */
function flair_admin_earned_fields($form, $group, $year, $month)
{
    global $lang;

    $months = array();
    for($m = 1; $m <= 12; $m++)
    {
        $key = 'flair_month_short_' . $m;
        $months[$m] = htmlspecialchars_uni($lang->$key);
    }

    $month_name = $group === '' ? 'month' : "{$group}[month]";
    $year_name = $group === '' ? 'year' : "{$group}[year]";
    $id = preg_replace('/[^a-z0-9]+/i', '_', $group);

    return "<label for=\"{$id}month\" class=\"flair-admin-muted\">{$lang->flair_month}</label> "
        . $form->generate_select_box($month_name, $months, (int)$month, array('id' => "{$id}month"))
        . " <label for=\"{$id}year\" class=\"flair-admin-muted\">{$lang->flair_year}</label> "
        . $form->generate_numeric_field($year_name, (int)$year, array('id' => "{$id}year", 'min' => FLAIR_FIRST_YEAR, 'max' => (int)gmdate('Y', TIME_NOW) + 1, 'style' => 'width: 6em;'));
}

/**
 * Names joined for a sentence, each escaped.
 *
 * @param array $names
 * @return string
 */
function flair_admin_name_list(array $names)
{
    return implode(', ', array_map('htmlspecialchars_uni', array_values($names)));
}

/**
 * A colour swatch, for a category's colour.
 *
 * @param string $colour
 * @return string
 */
function flair_admin_swatch($colour)
{
    $colour = flair_valid_colour($colour) ? $colour : '#8d959d';

    return "<span class=\"flair-admin-swatch\" style=\"background-color: {$colour}\"></span>";
}

// ---------------------------------------------------------------------------
// Flair types: add and edit
// ---------------------------------------------------------------------------

/**
 * Check a submitted flair type, returning the problems with it.
 *
 * @param array $values
 * @param int $ftid The type being edited, so it does not clash with itself; 0 when adding.
 * @return array
 */
function flair_admin_validate_type(array $values, $ftid)
{
    global $db, $lang;

    $errors = array();
    $categories = flair_categories();

    if(!isset($categories[$values['cid']]))
    {
        $errors[] = $lang->flair_error_pick_category;
    }

    if($values['name'] === '')
    {
        $errors[] = $lang->flair_error_missing_name;
    }
    elseif(my_strlen($values['name']) > FLAIR_NAME_MAX)
    {
        $errors[] = $lang->flair_error_name_too_long;
    }
    // The table's collation is case-insensitive, so "centurion" clashes with "Centurion".
    elseif($db->num_rows($db->simple_select("flair_types", "ftid", "name = '" . $db->escape_string($values['name']) . "' AND cid = " . (int)$values['cid'] . " AND ftid != " . (int)$ftid)) > 0)
    {
        $errors[] = $lang->flair_error_duplicate_type;
    }

    if(my_strlen($values['description']) > FLAIR_TEXT_MAX)
    {
        $errors[] = $lang->flair_error_description_too_long;
    }

    if(!flair_valid_image($values['image']) || my_strlen($values['image']) > 255)
    {
        $errors[] = $lang->flair_error_bad_image;
    }

    if($values['link_type'] === 'url' && (!flair_valid_link_url($values['link_url']) || my_strlen($values['link_url']) > 255))
    {
        $errors[] = $lang->flair_error_bad_link_url;
    }

    if($values['link_type'] === 'page' && trim($values['page']) === '')
    {
        $errors[] = $lang->flair_error_missing_page;
    }

    return $errors;
}

/**
 * The flair type values posted with the add and edit form.
 *
 * @return array
 */
function flair_admin_posted_type()
{
    global $mybb;

    return array(
        'name'        => trim($mybb->get_input('name')),
        'cid'         => $mybb->get_input('cid', MyBB::INPUT_INT),
        // One line: it is shown as a sentence or two in a small space.
        'description' => trim(preg_replace('/\s+/', ' ', $mybb->get_input('description'))),
        'image'       => trim($mybb->get_input('image')),
        'disporder'   => max(0, $mybb->get_input('disporder', MyBB::INPUT_INT)),
        'active'      => $mybb->get_input('active', MyBB::INPUT_INT) ? 1 : 0,
        'link_type'   => in_array($mybb->get_input('link_type'), array('page', 'url'), true) ? $mybb->get_input('link_type') : '',
        'link_url'    => trim($mybb->get_input('link_url')),
        'page'        => $mybb->get_input('flair_page'),
    );
}

/**
 * The add and edit form for a flair type.
 *
 * @param string $url
 * @param array $values
 * @param bool $editing
 */
function flair_admin_output_type_form($url, array $values, $editing)
{
    global $lang;

    $categories = array('' => htmlspecialchars_uni($lang->flair_error_pick_category));
    foreach(flair_categories() as $cid => $category)
    {
        $categories[$cid] = htmlspecialchars_uni($category['name']) . ($category['active'] ? '' : ' (' . $lang->flair_inactive . ')');
    }

    $form = new Form($url, "post", "flair_type_form");
    $container = new FormContainer($editing ? $lang->flair_type_edit : $lang->flair_type_add);

    $container->output_row(
        $lang->flair_name . " <em>*</em>",
        $lang->flair_name_desc,
        $form->generate_text_box('name', $values['name'], array('id' => 'name', 'maxlength' => FLAIR_NAME_MAX)),
        'name'
    );
    $container->output_row(
        $lang->flair_category . " <em>*</em>",
        $lang->flair_category_desc,
        $form->generate_select_box('cid', $categories, $values['cid'] ? (int)$values['cid'] : '', array('id' => 'cid')),
        'cid'
    );
    $container->output_row(
        $lang->flair_description,
        $lang->flair_description_desc,
        $form->generate_text_area('description', $values['description'], array('id' => 'description', 'rows' => 3, 'maxlength' => FLAIR_TEXT_MAX)),
        'description'
    );
    $container->output_row(
        $lang->flair_image,
        $lang->flair_image_desc,
        $form->generate_text_box('image', $values['image'], array('id' => 'image', 'maxlength' => 255)),
        'image'
    );
    $link_type = isset($values['link_type']) ? $values['link_type'] : '';
    $link_choices = array('' => $lang->flair_link_none, 'page' => $lang->flair_link_page, 'url' => $lang->flair_link_url);
    $link_radios = array();
    foreach($link_choices as $value => $label)
    {
        $link_radios[] = $form->generate_radio_button('link_type', $value, $label, array(
            'id'      => 'link_type_' . ($value === '' ? 'none' : $value),
            'class'   => 'flair_link_type',
            'checked' => $link_type === $value ? 1 : 0,
        ));
    }
    $container->output_row(
        $lang->flair_link,
        $lang->flair_link_desc,
        implode('<br />', $link_radios)
    );
    $container->output_row(
        $lang->flair_link_url_label . " <em>*</em>",
        $lang->flair_link_url_desc,
        $form->generate_text_box('link_url', isset($values['link_url']) ? $values['link_url'] : '', array('id' => 'link_url', 'maxlength' => 255)),
        'link_url',
        array(),
        array('id' => 'row_link_url')
    );
    $container->output_row(
        $lang->flair_page_label . " <em>*</em>",
        $lang->flair_page_desc,
        // Not called "page", as a name or an id. MyBB cleans every input called page as its
        // page number, and on PHP 8 turns a page that starts with a space or "(" into 0;
        // and the Admin CP's own layout has an element with that id.
        $form->generate_text_area('flair_page', isset($values['page']) ? (string)$values['page'] : '', array('id' => 'flair_page', 'rows' => 14, 'style' => 'width: 100%;')),
        'flair_page',
        array(),
        array('id' => 'row_page')
    );
    $container->output_row(
        $lang->flair_order,
        $lang->flair_order_desc,
        $form->generate_numeric_field('disporder', $values['disporder'], array('id' => 'disporder', 'min' => 0)),
        'disporder'
    );
    $container->output_row(
        $lang->flair_active,
        $lang->flair_type_active_desc,
        $form->generate_yes_no_radio('active', $values['active'])
    );

    $container->end();
    $form->output_submit_wrapper(array($form->generate_submit_button($lang->flair_save_type)));
    $form->end();

    // The URL box only for an external link, the page only for a page of its own.
    echo '<script type="text/javascript" src="./jscripts/peeker.js?ver=1821"></script>
    <script type="text/javascript">
        $(function() {
            new Peeker($(".flair_link_type"), $("#row_link_url"), /^url$/, true);
            new Peeker($(".flair_link_type"), $("#row_page"), /^page$/, true);
        });
    </script>';
}

if($action == "add_type" || $action == "edit_type")
{
    $editing = $action == "edit_type";
    $type = $editing ? flair_admin_get_type() : null;
    $ftid = $editing ? (int)$type['ftid'] : 0;

    $errors = array();
    $values = $editing ? $type : array(
        'name' => '', 'cid' => $mybb->get_input('cid', MyBB::INPUT_INT), 'description' => '', 'image' => '', 'disporder' => 0, 'active' => 1,
        'link_type' => '', 'link_url' => '', 'page' => '',
    );

    if($mybb->request_method == "post")
    {
        $values = flair_admin_posted_type();
        $errors = flair_admin_validate_type($values, $ftid);

        if(!$errors)
        {
            // A new type with no order of its own goes after the others in its category.
            if(!$editing && $values['disporder'] === 0)
            {
                $max = $db->fetch_field($db->simple_select("flair_types", "MAX(disporder) AS max_order", "cid = " . (int)$values['cid']), "max_order");
                $values['disporder'] = (int)$max + 1;
            }

            $row = array(
                'name'        => $db->escape_string($values['name']),
                'cid'         => (int)$values['cid'],
                'description' => $db->escape_string($values['description']),
                'image'       => $db->escape_string($values['image']),
                'disporder'   => (int)$values['disporder'],
                'active'      => (int)$values['active'],
                'link_type'   => $db->escape_string($values['link_type']),
                // Kept when the link is changed to something else, so switching back to
                // the page does not lose what was written.
                'link_url'    => $db->escape_string($values['link_url']),
                'page'        => $db->escape_string($values['page']),
            );

            if($editing)
            {
                $db->update_query("flair_types", $row, "ftid = {$ftid}");
            }
            else
            {
                $ftid = (int)$db->insert_query("flair_types", $row);
            }

            flair_rebuild_cache();
            log_admin_action($ftid, $values['name']);

            flash_message($editing ? $lang->flair_success_type_edited : $lang->flair_success_type_added, 'success');
            admin_redirect($base_url);
        }
    }

    $title = $editing ? $lang->flair_type_edit : $lang->flair_type_add;
    $page->add_breadcrumb_item($title);
    $page->output_header($lang->flair . " - " . $title);

    if($editing)
    {
        $sub_tabs['edit_type'] = array(
            'title'       => $lang->flair_type_edit,
            'link'        => "{$base_url}&amp;action=edit_type&amp;ftid={$ftid}",
            'description' => $lang->flair_type_edit_desc
        );
    }
    $page->output_nav_tabs($sub_tabs, $action);

    if($errors)
    {
        $page->output_inline_error($errors);
    }

    flair_admin_output_type_form($editing ? "{$base_url}&amp;action=edit_type&amp;ftid={$ftid}" : "{$base_url}&amp;action=add_type", $values, $editing);

    $page->output_footer();
}

// ---------------------------------------------------------------------------
// Flair types: activate, deactivate, delete
// ---------------------------------------------------------------------------

if($action == "activate_type" || $action == "deactivate_type")
{
    flair_admin_check_link_key($base_url);

    $type = flair_admin_get_type();
    $active = $action == "activate_type" ? 1 : 0;

    $db->update_query("flair_types", array('active' => $active), "ftid = " . (int)$type['ftid']);
    flair_rebuild_cache();

    log_admin_action((int)$type['ftid'], $type['name']);

    flash_message($active ? $lang->flair_success_type_activated : $lang->flair_success_type_deactivated, 'success');
    admin_redirect($base_url);
}

if($action == "delete_type")
{
    $type = flair_admin_get_type();
    $ftid = (int)$type['ftid'];

    if($mybb->get_input('no'))
    {
        admin_redirect($base_url);
    }

    $held = (int)$db->fetch_field($db->simple_select("flair_awards", "COUNT(*) AS held", "ftid = {$ftid}"), "held");

    if($mybb->request_method == "post")
    {
        $db->delete_query("flair_awards", "ftid = {$ftid}");
        $db->delete_query("flair_group_awards", "ftid = {$ftid}");
        $db->delete_query("flair_types", "ftid = {$ftid}");
        flair_rebuild_cache();

        log_admin_action($ftid, $type['name'], $held);

        flash_message($lang->flair_success_type_deleted, 'success');
        admin_redirect($base_url);
    }

    $name = htmlspecialchars_uni($type['name']);
    if($held === 1)
    {
        $message = $lang->sprintf($lang->flair_confirm_delete_type_held_one, $name);
    }
    elseif($held > 1)
    {
        $message = $lang->sprintf($lang->flair_confirm_delete_type_held, $name, my_number_format($held));
    }
    else
    {
        $message = $lang->sprintf($lang->flair_confirm_delete_type, $name);
    }

    $page->output_confirm_action("{$base_url}&amp;action=delete_type&amp;ftid={$ftid}", $message);
}

// ---------------------------------------------------------------------------
// Flair types: order, and the list
// ---------------------------------------------------------------------------

if($action == "order" && $mybb->request_method == "post")
{
    foreach($mybb->get_input('disporder', MyBB::INPUT_ARRAY) as $ftid => $order)
    {
        $db->update_query("flair_types", array('disporder' => max(0, (int)$order)), "ftid = " . (int)$ftid);
    }
    flair_rebuild_cache();

    log_admin_action();

    flash_message($lang->flair_success_ordered, 'success');
    admin_redirect($base_url);
}

if(!$action || $action == "order")
{
    $page->output_header($lang->flair);
    $page->output_nav_tabs($sub_tabs, 'types');

    $counts = flair_holder_counts();
    $group_counts = flair_group_holder_counts();
    $categories = flair_categories();
    $by_category = array();
    foreach(flair_types() as $ftid => $type)
    {
        $by_category[$type['cid']][$ftid] = $type;
    }

    $form = new Form("{$base_url}&amp;action=order", "post");

    $table = new Table;
    $table->construct_header($lang->flair_name);
    $table->construct_header($lang->flair_status, array('class' => 'align_center', 'width' => '10%'));
    $table->construct_header($lang->flair_holders_count, array('class' => 'align_center', 'width' => '10%'));
    $table->construct_header($lang->flair_order, array('class' => 'align_center', 'width' => '10%'));
    $table->construct_header($lang->flair_controls, array('class' => 'align_center', 'width' => '1'));

    $has_types = false;
    foreach($categories as $cid => $category)
    {
        $table->construct_cell(
            flair_admin_swatch($category['colour']) . "<strong>" . htmlspecialchars_uni($category['name']) . "</strong>"
            . ($category['active'] ? '' : " <span class=\"flair-admin-muted\">(" . $lang->flair_inactive . ")</span>"),
            array('colspan' => 5)
        );
        $table->construct_row(array('class' => 'flair-admin-category', 'id' => "flair_category_row_{$cid}"));

        if(empty($by_category[$cid]))
        {
            $table->construct_cell("<span class=\"flair-admin-muted\">{$lang->flair_category_empty}</span> <a href=\"{$base_url}&amp;action=add_type&amp;cid={$cid}\">{$lang->flair_type_add}</a>", array('colspan' => 5));
            $table->construct_row();
            continue;
        }

        foreach($by_category[$cid] as $ftid => $type)
        {
            $has_types = true;
            $name = htmlspecialchars_uni($type['name']);
            $held = isset($counts[$ftid]) ? $counts[$ftid] : 0;

            $description = $type['description'] !== '' ? "<br /><span class=\"smalltext\">" . htmlspecialchars_uni($type['description']) . "</span>" : '';
            $image = $type['image'] !== '' ? "<img src=\"" . htmlspecialchars_uni(flair_image_url($type['image'])) . "\" alt=\"\" class=\"flair-admin-image\" /> " : '';
            $table->construct_cell("{$image}<a href=\"{$base_url}&amp;action=edit_type&amp;ftid={$ftid}\"><strong>{$name}</strong></a>{$description}");
            $table->construct_cell($type['active'] ? $lang->flair_active : $lang->flair_inactive, array('class' => 'align_center flair-admin-status'));
            $held_label = my_number_format($held);
            if(!empty($group_counts[$ftid]))
            {
                $held_label = $lang->sprintf($group_counts[$ftid] === 1 ? $lang->flair_holders_count_group : $lang->flair_holders_count_groups, $held_label, my_number_format($group_counts[$ftid]));
            }
            $table->construct_cell("<a href=\"{$base_url}&amp;action=holders&amp;ftid={$ftid}\">{$held_label}</a>", array('class' => 'align_center'));
            $table->construct_cell($form->generate_numeric_field("disporder[{$ftid}]", (int)$type['disporder'], array('min' => 0, 'style' => 'width: 4em;', 'id' => "disporder_{$ftid}")), array('class' => 'align_center'));

            $popup = new PopupMenu("flair_type_menu_{$ftid}", $lang->options);
            $popup->add_item($lang->flair_edit, "{$base_url}&amp;action=edit_type&amp;ftid={$ftid}");
            $popup->add_item($lang->flair_holders, "{$base_url}&amp;action=holders&amp;ftid={$ftid}");
            $popup->add_item($lang->flair_grant, "{$base_url}&amp;action=grant&amp;ftid={$ftid}");
            if($type['active'])
            {
                $popup->add_item($lang->flair_deactivate, "{$base_url}&amp;action=deactivate_type&amp;ftid={$ftid}&amp;my_post_key={$mybb->post_code}");
            }
            else
            {
                $popup->add_item($lang->flair_activate, "{$base_url}&amp;action=activate_type&amp;ftid={$ftid}&amp;my_post_key={$mybb->post_code}");
            }
            $popup->add_item($lang->flair_delete, "{$base_url}&amp;action=delete_type&amp;ftid={$ftid}");
            $table->construct_cell($popup->fetch(), array('class' => 'align_center'));

            $table->construct_row(array('id' => "flair_type_row_{$ftid}"));
        }
    }

    if(!$categories)
    {
        $table->construct_cell($lang->flair_categories_none, array('colspan' => 5));
        $table->construct_row();
    }

    $table->output($lang->flair_types);
    if($has_types)
    {
        $form->output_submit_wrapper(array($form->generate_submit_button($lang->flair_save_order)));
    }
    $form->end();

    $page->output_footer();
}

// ---------------------------------------------------------------------------
// Categories
// ---------------------------------------------------------------------------

/**
 * Check a submitted category, returning the problems with it.
 *
 * @param array $values
 * @param int $cid The category being edited; 0 when adding.
 * @return array
 */
function flair_admin_validate_category(array &$values, $cid)
{
    global $db, $lang;

    $errors = array();

    if($values['name'] === '')
    {
        $errors[] = $lang->flair_error_missing_name;
    }
    elseif(my_strlen($values['name']) > FLAIR_NAME_MAX)
    {
        $errors[] = $lang->flair_error_name_too_long;
    }
    elseif($db->num_rows($db->simple_select("flair_categories", "cid", "name = '" . $db->escape_string($values['name']) . "' AND cid != " . (int)$cid)) > 0)
    {
        $errors[] = $lang->flair_error_duplicate_category;
    }

    if($values['slug'] === '' && $values['name'] !== '')
    {
        $values['slug'] = flair_slugify($values['name']);
    }

    if(!preg_match('/^[a-z0-9-]{1,50}$/', $values['slug']))
    {
        $errors[] = $lang->flair_error_bad_slug;
    }
    elseif($db->num_rows($db->simple_select("flair_categories", "cid", "slug = '" . $db->escape_string($values['slug']) . "' AND cid != " . (int)$cid)) > 0)
    {
        $errors[] = $lang->flair_error_duplicate_slug;
    }

    if(!flair_valid_colour($values['colour']))
    {
        $errors[] = $lang->flair_error_bad_colour;
    }

    return $errors;
}

if($action == "add_category" || $action == "edit_category")
{
    $editing = $action == "edit_category";
    $category = $editing ? flair_admin_get_category() : null;
    $cid = $editing ? (int)$category['cid'] : 0;

    $errors = array();
    $values = $editing ? $category : array('name' => '', 'slug' => '', 'colour' => '#8d959d', 'disporder' => 0, 'active' => 1);

    if($mybb->request_method == "post")
    {
        $values = array(
            'name'      => trim($mybb->get_input('name')),
            'slug'      => strtolower(trim($mybb->get_input('slug'))),
            'colour'    => strtolower(trim($mybb->get_input('colour'))),
            'disporder' => max(0, $mybb->get_input('disporder', MyBB::INPUT_INT)),
            'active'    => $mybb->get_input('active', MyBB::INPUT_INT) ? 1 : 0,
        );

        $errors = flair_admin_validate_category($values, $cid);

        if(!$errors)
        {
            if(!$editing && $values['disporder'] === 0)
            {
                $max = $db->fetch_field($db->simple_select("flair_categories", "MAX(disporder) AS max_order"), "max_order");
                $values['disporder'] = (int)$max + 1;
            }

            $row = array(
                'name'      => $db->escape_string($values['name']),
                'slug'      => $db->escape_string($values['slug']),
                'colour'    => $db->escape_string($values['colour']),
                'disporder' => (int)$values['disporder'],
                'active'    => (int)$values['active'],
            );

            if($editing)
            {
                $db->update_query("flair_categories", $row, "cid = {$cid}");
            }
            else
            {
                $cid = (int)$db->insert_query("flair_categories", $row);
            }

            flair_rebuild_cache();
            log_admin_action($cid, $values['name']);

            flash_message($editing ? $lang->flair_success_category_edited : $lang->flair_success_category_added, 'success');
            admin_redirect("{$base_url}&action=categories");
        }
    }

    $title = $editing ? $lang->flair_category_edit : $lang->flair_category_add;
    $page->add_breadcrumb_item($lang->flair_categories, "{$base_url}&amp;action=categories");
    $page->add_breadcrumb_item($title);
    $page->output_header($lang->flair . " - " . $title);

    if($editing)
    {
        $sub_tabs['edit_category'] = array(
            'title'       => $lang->flair_category_edit,
            'link'        => "{$base_url}&amp;action=edit_category&amp;cid={$cid}",
            'description' => $lang->flair_category_edit_desc
        );
    }
    $page->output_nav_tabs($sub_tabs, $action);

    if($errors)
    {
        $page->output_inline_error($errors);
    }

    $form = new Form($editing ? "{$base_url}&amp;action=edit_category&amp;cid={$cid}" : "{$base_url}&amp;action=add_category", "post", "flair_category_form");
    $container = new FormContainer($title);
    $container->output_row(
        $lang->flair_name . " <em>*</em>",
        $lang->flair_category_name_desc,
        $form->generate_text_box('name', $values['name'], array('id' => 'name', 'maxlength' => FLAIR_NAME_MAX)),
        'name'
    );
    $container->output_row(
        $lang->flair_slug,
        $lang->flair_slug_desc,
        $form->generate_text_box('slug', $values['slug'], array('id' => 'slug', 'maxlength' => FLAIR_NAME_MAX)),
        'slug'
    );
    $container->output_row(
        $lang->flair_colour . " <em>*</em>",
        $lang->flair_colour_desc,
        $form->generate_text_box('colour', $values['colour'], array('id' => 'colour', 'maxlength' => 7, 'style' => 'width: 7em;'))
            . ' ' . flair_admin_swatch($values['colour']),
        'colour'
    );
    $link_type = isset($values['link_type']) ? $values['link_type'] : '';
    $link_choices = array('' => $lang->flair_link_none, 'page' => $lang->flair_link_page, 'url' => $lang->flair_link_url);
    $link_radios = array();
    foreach($link_choices as $value => $label)
    {
        $link_radios[] = $form->generate_radio_button('link_type', $value, $label, array(
            'id'      => 'link_type_' . ($value === '' ? 'none' : $value),
            'class'   => 'flair_link_type',
            'checked' => $link_type === $value ? 1 : 0,
        ));
    }
    $container->output_row(
        $lang->flair_link,
        $lang->flair_link_desc,
        implode('<br />', $link_radios)
    );
    $container->output_row(
        $lang->flair_link_url_label . " <em>*</em>",
        $lang->flair_link_url_desc,
        $form->generate_text_box('link_url', isset($values['link_url']) ? $values['link_url'] : '', array('id' => 'link_url', 'maxlength' => 255)),
        'link_url',
        array(),
        array('id' => 'row_link_url')
    );
    $container->output_row(
        $lang->flair_page_label . " <em>*</em>",
        $lang->flair_page_desc,
        // Not called "page", as a name or an id. MyBB cleans every input called page as its
        // page number, and on PHP 8 turns a page that starts with a space or "(" into 0;
        // and the Admin CP's own layout has an element with that id.
        $form->generate_text_area('flair_page', isset($values['page']) ? (string)$values['page'] : '', array('id' => 'flair_page', 'rows' => 14, 'style' => 'width: 100%;')),
        'flair_page',
        array(),
        array('id' => 'row_page')
    );
    $container->output_row(
        $lang->flair_order,
        $lang->flair_order_desc,
        $form->generate_numeric_field('disporder', $values['disporder'], array('id' => 'disporder', 'min' => 0)),
        'disporder'
    );
    $container->output_row(
        $lang->flair_active,
        $lang->flair_category_active_desc,
        $form->generate_yes_no_radio('active', $values['active'])
    );
    $container->end();
    $form->output_submit_wrapper(array($form->generate_submit_button($lang->flair_save_category)));
    $form->end();

    $page->output_footer();
}

if($action == "activate_category" || $action == "deactivate_category")
{
    flair_admin_check_link_key("{$base_url}&action=categories");

    $category = flair_admin_get_category();
    $active = $action == "activate_category" ? 1 : 0;

    $db->update_query("flair_categories", array('active' => $active), "cid = " . (int)$category['cid']);
    flair_rebuild_cache();

    log_admin_action((int)$category['cid'], $category['name']);

    flash_message($active ? $lang->flair_success_category_activated : $lang->flair_success_category_deactivated, 'success');
    admin_redirect("{$base_url}&action=categories");
}

if($action == "delete_category")
{
    $category = flair_admin_get_category();
    $cid = (int)$category['cid'];

    if($mybb->get_input('no'))
    {
        admin_redirect("{$base_url}&action=categories");
    }

    // A category is only deleted empty: deleting one with types in it would take every
    // award of every type with it, which is too much for one click to do.
    if($db->num_rows($db->simple_select("flair_types", "ftid", "cid = {$cid}", array('limit' => 1))) > 0)
    {
        flash_message($lang->sprintf($lang->flair_error_category_has_types, htmlspecialchars_uni($category['name'])), 'error');
        admin_redirect("{$base_url}&action=categories");
    }

    if($mybb->request_method == "post")
    {
        $db->delete_query("flair_categories", "cid = {$cid}");
        flair_rebuild_cache();

        log_admin_action($cid, $category['name']);

        flash_message($lang->flair_success_category_deleted, 'success');
        admin_redirect("{$base_url}&action=categories");
    }

    $page->output_confirm_action("{$base_url}&amp;action=delete_category&amp;cid={$cid}", $lang->sprintf($lang->flair_confirm_delete_category, htmlspecialchars_uni($category['name'])));
}

if($action == "order_categories" && $mybb->request_method == "post")
{
    foreach($mybb->get_input('disporder', MyBB::INPUT_ARRAY) as $cid => $order)
    {
        $db->update_query("flair_categories", array('disporder' => max(0, (int)$order)), "cid = " . (int)$cid);
    }
    flair_rebuild_cache();

    log_admin_action();

    flash_message($lang->flair_success_ordered, 'success');
    admin_redirect("{$base_url}&action=categories");
}

if($action == "categories" || $action == "order_categories")
{
    $page->add_breadcrumb_item($lang->flair_categories);
    $page->output_header($lang->flair . " - " . $lang->flair_categories);
    $page->output_nav_tabs($sub_tabs, 'categories');

    $type_counts = array();
    foreach(flair_types() as $type)
    {
        $type_counts[$type['cid']] = isset($type_counts[$type['cid']]) ? $type_counts[$type['cid']] + 1 : 1;
    }

    $form = new Form("{$base_url}&amp;action=order_categories", "post");

    $table = new Table;
    $table->construct_header($lang->flair_name);
    $table->construct_header($lang->flair_slug, array('width' => '15%'));
    $table->construct_header($lang->flair_colour, array('width' => '12%'));
    $table->construct_header($lang->flair_status, array('class' => 'align_center', 'width' => '10%'));
    $table->construct_header($lang->flair_types_count, array('class' => 'align_center', 'width' => '8%'));
    $table->construct_header($lang->flair_order, array('class' => 'align_center', 'width' => '10%'));
    $table->construct_header($lang->flair_controls, array('class' => 'align_center', 'width' => '1'));

    foreach(flair_categories() as $cid => $category)
    {
        $table->construct_cell("<a href=\"{$base_url}&amp;action=edit_category&amp;cid={$cid}\"><strong>" . htmlspecialchars_uni($category['name']) . "</strong></a>");
        $table->construct_cell("<code>" . htmlspecialchars_uni($category['slug']) . "</code>");
        $table->construct_cell(flair_admin_swatch($category['colour']) . "<code>" . htmlspecialchars_uni($category['colour']) . "</code>");
        $table->construct_cell($category['active'] ? $lang->flair_active : $lang->flair_inactive, array('class' => 'align_center flair-admin-status'));
        $table->construct_cell(my_number_format(isset($type_counts[$cid]) ? $type_counts[$cid] : 0), array('class' => 'align_center'));
        $table->construct_cell($form->generate_numeric_field("disporder[{$cid}]", (int)$category['disporder'], array('min' => 0, 'style' => 'width: 4em;', 'id' => "category_disporder_{$cid}")), array('class' => 'align_center'));

        $popup = new PopupMenu("flair_category_menu_{$cid}", $lang->options);
        $popup->add_item($lang->flair_edit, "{$base_url}&amp;action=edit_category&amp;cid={$cid}");
        $popup->add_item($lang->flair_type_add, "{$base_url}&amp;action=add_type&amp;cid={$cid}");
        if($category['active'])
        {
            $popup->add_item($lang->flair_deactivate, "{$base_url}&amp;action=deactivate_category&amp;cid={$cid}&amp;my_post_key={$mybb->post_code}");
        }
        else
        {
            $popup->add_item($lang->flair_activate, "{$base_url}&amp;action=activate_category&amp;cid={$cid}&amp;my_post_key={$mybb->post_code}");
        }
        $popup->add_item($lang->flair_delete, "{$base_url}&amp;action=delete_category&amp;cid={$cid}");
        $table->construct_cell($popup->fetch(), array('class' => 'align_center'));

        $table->construct_row(array('id' => "flair_category_{$cid}"));
    }

    if($table->num_rows() == 0)
    {
        $table->construct_cell($lang->flair_categories_none, array('colspan' => 7));
        $table->construct_row();
        $table->output($lang->flair_categories);
    }
    else
    {
        $table->output($lang->flair_categories);
        $form->output_submit_wrapper(array($form->generate_submit_button($lang->flair_save_order)));
    }
    $form->end();

    $page->output_footer();
}

// ---------------------------------------------------------------------------
// Granting to several members at once
// ---------------------------------------------------------------------------

if($action == "grant")
{
    $types = flair_types();
    list($year, $month) = flair_this_month();
    $values = array(
        'ftid'      => $mybb->get_input('ftid', MyBB::INPUT_INT),
        'usernames' => '',
        'gids'      => array(),
        'year'      => $year,
        'month'     => $month,
        'note'      => '',
    );
    $errors = array();

    if($mybb->request_method == "post")
    {
        $values = array(
            'ftid'      => $mybb->get_input('ftid', MyBB::INPUT_INT),
            'usernames' => $mybb->get_input('usernames'),
            'gids'      => array_map('intval', $mybb->get_input('gids', MyBB::INPUT_ARRAY)),
            'year'      => $mybb->get_input('year', MyBB::INPUT_INT),
            'month'     => $mybb->get_input('month', MyBB::INPUT_INT),
            'note'      => trim($mybb->get_input('note')),
        );

        if(!isset($types[$values['ftid']]))
        {
            $errors[] = $lang->flair_error_pick_type;
        }

        $earned = flair_earned_value($values['year'], $values['month']);
        if($earned === 0)
        {
            $errors[] = $lang->flair_error_invalid_date;
        }

        if(my_strlen($values['note']) > FLAIR_TEXT_MAX)
        {
            $errors[] = $lang->flair_error_note_too_long;
        }

        // Every name has to be a member before anyone is granted anything, so a typo is
        // put right and the batch sent again, rather than half of it going through.
        $members = flair_resolve_usernames($values['usernames']);
        $groups = flair_resolve_groups($values['gids']);
        if(!$members['found'] && !$members['missing'] && !$groups)
        {
            $errors[] = $lang->flair_error_no_users;
        }
        if($members['missing'])
        {
            $errors[] = $lang->sprintf($lang->flair_error_unknown_users, flair_admin_name_list($members['missing']));
        }

        if(!$errors)
        {
            $type = $types[$values['ftid']];
            $result = flair_grant((int)$type['ftid'], $members['found'], $earned, $values['note'], (int)$mybb->user['uid']);
            $group_result = flair_grant_groups((int)$type['ftid'], $groups, $earned, $values['note'], (int)$mybb->user['uid']);

            $messages = array();
            $logged = array();
            if($result['granted'])
            {
                $messages[] = $lang->sprintf($lang->flair_success_granted, flair_admin_name_list($result['granted']));
                $logged = array_values($result['granted']);
            }
            if($result['held'])
            {
                $messages[] = $lang->sprintf($lang->flair_success_already_held, flair_admin_name_list($result['held']));
            }
            if($group_result['granted'])
            {
                $messages[] = $lang->sprintf($lang->flair_success_granted_groups, flair_admin_name_list($group_result['granted']));
                foreach($group_result['granted'] as $title)
                {
                    $logged[] = $lang->sprintf($lang->flair_log_group, $title);
                }
            }
            if($group_result['held'])
            {
                $messages[] = $lang->sprintf($lang->flair_success_already_held_groups, flair_admin_name_list($group_result['held']));
            }

            if($logged)
            {
                log_admin_action((int)$type['ftid'], $type['name'], implode(', ', $logged));
            }

            flash_message(implode(' ', $messages), 'success');
            admin_redirect("{$base_url}&action=holders&ftid=" . (int)$type['ftid']);
        }
    }

    // MyBB's own member chooser, as on the Admin CP's Merge Users page.
    $page->extra_header .= "<link rel=\"stylesheet\" href=\"../jscripts/select2/select2.css\" type=\"text/css\" />\n"
        . "<script type=\"text/javascript\" src=\"../jscripts/select2/select2.min.js?ver=1804\"></script>\n"
        . "<script type=\"text/javascript\" src=\"../jscripts/flair/flair-members.js\"></script>\n";

    $page->add_breadcrumb_item($lang->flair_grant);
    $page->output_header($lang->flair . " - " . $lang->flair_grant);
    $page->output_nav_tabs($sub_tabs, 'grant');

    if($errors)
    {
        $page->output_inline_error($errors);
    }

    $group_options = array();
    foreach(flair_grantable_groups() as $gid => $title)
    {
        $group_options[$gid] = htmlspecialchars_uni($title);
    }

    $form = new Form("{$base_url}&amp;action=grant", "post", "flair_grant_form");
    $container = new FormContainer($lang->flair_grant);
    $container->output_row(
        $lang->flair_type . " <em>*</em>",
        $lang->flair_grant_type_desc,
        $form->generate_select_box('ftid', flair_admin_type_options(), $values['ftid'] ? (int)$values['ftid'] : '', array('id' => 'ftid')),
        'ftid'
    );
    $container->output_row(
        $lang->flair_grant_usernames,
        $lang->flair_grant_usernames_desc,
        "<input type=\"text\" name=\"usernames\" id=\"usernames\" class=\"text_input\" style=\"width: 100%;\""
            . " value=\"" . htmlspecialchars_uni($values['usernames']) . "\""
            . " data-flair-members=\"../xmlhttp.php?action=get_users\""
            . " data-placeholder=\"" . htmlspecialchars_uni($lang->flair_grant_usernames_placeholder) . "\" />",
        'usernames'
    );
    $container->output_row(
        $lang->flair_grant_groups,
        $lang->flair_grant_groups_desc,
        $form->generate_select_box('gids[]', $group_options, $values['gids'], array('id' => 'gids', 'multiple' => true, 'size' => 6)),
        'gids'
    );
    $container->output_row(
        $lang->flair_earned . " <em>*</em>",
        $lang->flair_grant_earned_desc,
        flair_admin_earned_fields($form, '', $values['year'], $values['month'])
    );
    $container->output_row(
        $lang->flair_note,
        $lang->flair_grant_note_desc,
        $form->generate_text_box('note', $values['note'], array('id' => 'note', 'maxlength' => FLAIR_TEXT_MAX)),
        'note'
    );
    $container->end();
    $form->output_submit_wrapper(array($form->generate_submit_button($lang->flair_grant_submit)));
    $form->end();

    $page->output_footer();
}

// ---------------------------------------------------------------------------
// A type's holders
// ---------------------------------------------------------------------------

if($action == "holders")
{
    $type = flair_admin_get_type();
    $ftid = (int)$type['ftid'];

    if($mybb->request_method == "post")
    {
        $aids = array_keys($mybb->get_input('remove', MyBB::INPUT_ARRAY));
        $gaids = array_keys($mybb->get_input('remove_groups', MyBB::INPUT_ARRAY));
        if(!$aids && !$gaids)
        {
            flash_message($lang->flair_error_nothing_selected, 'error');
            admin_redirect("{$base_url}&action=holders&ftid={$ftid}");
        }

        $messages = array();
        if($aids)
        {
            $removed = flair_revoke($aids, $ftid);
            log_admin_action($ftid, $type['name'], $removed);
            $messages[] = $removed === 1 ? $lang->flair_success_removed_one : $lang->sprintf($lang->flair_success_removed, my_number_format($removed));
        }
        if($gaids)
        {
            $removed = flair_revoke_groups($gaids, $ftid);
            log_admin_action($ftid, $type['name'], $removed, 'groups');
            $messages[] = $removed === 1 ? $lang->flair_success_removed_group_one : $lang->sprintf($lang->flair_success_removed_groups, my_number_format($removed));
        }

        flash_message(implode(' ', $messages), 'success');
        admin_redirect("{$base_url}&action=holders&ftid={$ftid}");
    }

    $name = htmlspecialchars_uni($type['name']);
    $page->add_breadcrumb_item($name);
    $page->output_header($lang->flair . " - " . $lang->flair_holders);

    $sub_tabs['holders'] = array(
        'title'       => $lang->flair_holders,
        'link'        => "{$base_url}&amp;action=holders&amp;ftid={$ftid}",
        'description' => $lang->flair_holders_desc
    );
    $sub_tabs['grant']['link'] .= "&amp;ftid={$ftid}";
    $page->output_nav_tabs($sub_tabs, 'holders');

    $form = new Form("{$base_url}&amp;action=holders&amp;ftid={$ftid}", "post", "flair_holders_form");

    // The groups that hold it, and so everyone in them.
    $group_holders = flair_type_group_holders($ftid);
    if($group_holders)
    {
        $table = new Table;
        $table->construct_header($lang->flair_remove, array('class' => 'align_center', 'width' => '1'));
        $table->construct_header($lang->flair_group);
        $table->construct_header($lang->flair_earned, array('width' => '12%'));
        $table->construct_header($lang->flair_note);
        $table->construct_header($lang->flair_granted_by, array('width' => '15%'));
        $table->construct_header($lang->flair_granted_on, array('width' => '15%'));

        foreach($group_holders as $holder)
        {
            $gaid = (int)$holder['gaid'];
            $gid = (int)$holder['gid'];
            $title = $holder['title'] !== null
                ? "<a href=\"index.php?module=user-groups&amp;action=edit&amp;gid={$gid}\">" . htmlspecialchars_uni($holder['title']) . "</a>"
                : '#' . $gid;
            $table->construct_cell($form->generate_check_box("remove_groups[{$gaid}]", 1, '', array('id' => "remove_group_{$gaid}")), array('class' => 'align_center'));
            $table->construct_cell($title);
            $table->construct_cell(htmlspecialchars_uni(flair_format_earned($holder['earned'])));
            $table->construct_cell(htmlspecialchars_uni($holder['note']));
            $table->construct_cell($holder['granted_by_name'] !== null ? htmlspecialchars_uni($holder['granted_by_name']) : '');
            $table->construct_cell($holder['dateline'] ? my_date('relative', (int)$holder['dateline']) : '');
            $table->construct_row(array('id' => "flair_group_holder_{$gaid}"));
        }

        $table->output($lang->sprintf($lang->flair_holders_groups_title, $name));
    }

    $table = new Table;
    $table->construct_header($lang->flair_remove, array('class' => 'align_center', 'width' => '1'));
    $table->construct_header($lang->flair_member_username);
    $table->construct_header($lang->flair_earned, array('width' => '12%'));
    $table->construct_header($lang->flair_note);
    $table->construct_header($lang->flair_granted_by, array('width' => '15%'));
    $table->construct_header($lang->flair_granted_on, array('width' => '15%'));

    foreach(flair_type_holders($ftid) as $holder)
    {
        $aid = (int)$holder['aid'];
        $username = $holder['username'] !== null ? htmlspecialchars_uni($holder['username']) : '#' . (int)$holder['uid'];
        $table->construct_cell($form->generate_check_box("remove[{$aid}]", 1, '', array('id' => "remove_{$aid}")), array('class' => 'align_center'));
        $table->construct_cell("<a href=\"{$base_url}&amp;action=member&amp;uid=" . (int)$holder['uid'] . "\">{$username}</a>");
        $table->construct_cell(htmlspecialchars_uni(flair_format_earned($holder['earned'])));
        $table->construct_cell(htmlspecialchars_uni($holder['note']));
        $table->construct_cell($holder['granted_by_name'] !== null ? htmlspecialchars_uni($holder['granted_by_name']) : '');
        $table->construct_cell($holder['dateline'] ? my_date('relative', (int)$holder['dateline']) : '');
        $table->construct_row(array('id' => "flair_holder_{$aid}"));
    }

    $has_members = $table->num_rows() > 0;
    if(!$has_members)
    {
        $table->construct_cell($group_holders ? $lang->flair_holders_none_but_groups : $lang->flair_holders_none, array('colspan' => 6));
        $table->construct_row();
    }
    $table->output($lang->sprintf($lang->flair_manage_holders, $name));

    if($has_members || $group_holders)
    {
        $form->output_submit_wrapper(array($form->generate_submit_button($lang->flair_remove_selected)));
    }
    $form->end();

    $page->output_footer();
}

// ---------------------------------------------------------------------------
// One member's flair
// ---------------------------------------------------------------------------

if($action == "member")
{
    $uid = $mybb->get_input('uid', MyBB::INPUT_INT);
    $username = trim($mybb->get_input('username'));
    if(!$uid && $username !== '')
    {
        $found = get_user_by_username($username);
        if(!$found)
        {
            flash_message($lang->flair_error_invalid_user, 'error');
            admin_redirect("{$base_url}&action=member");
        }
        admin_redirect("{$base_url}&action=member&uid=" . (int)$found['uid']);
    }

    $member = $uid ? get_user($uid) : null;
    if($uid && !$member)
    {
        flash_message($lang->flair_error_invalid_user, 'error');
        admin_redirect("{$base_url}&action=member");
    }

    $errors = array();

    if($member && $mybb->request_method == "post")
    {
        $member_url = "{$base_url}&action=member&uid={$uid}";

        if($mybb->get_input('do') === 'add')
        {
            $types = flair_types();
            $ftid = $mybb->get_input('ftid', MyBB::INPUT_INT);
            $earned = flair_earned_value($mybb->get_input('year', MyBB::INPUT_INT), $mybb->get_input('month', MyBB::INPUT_INT));
            $note = trim($mybb->get_input('note'));

            if(!isset($types[$ftid]))
            {
                $errors[] = $lang->flair_error_pick_type;
            }
            if($earned === 0)
            {
                $errors[] = $lang->flair_error_invalid_date;
            }
            if(my_strlen($note) > FLAIR_TEXT_MAX)
            {
                $errors[] = $lang->flair_error_note_too_long;
            }

            if(!$errors)
            {
                $result = flair_grant($ftid, array($uid => $member['username']), $earned, $note, (int)$mybb->user['uid']);
                if(!$result['granted'])
                {
                    $errors[] = $lang->flair_error_already_held;
                }
                else
                {
                    log_admin_action($uid, $member['username']);
                    flash_message($lang->flair_success_member_saved, 'success');
                    admin_redirect($member_url);
                }
            }
        }
        elseif($mybb->get_input('do') === 'garrison' && isset($member['flair_garrison']))
        {
            $garrison = flair_clean_garrison($mybb->get_input('flair_garrison'));
            if($garrison === null)
            {
                $errors[] = $lang->flair_error_bad_garrison;
            }
            else
            {
                flair_save_garrison($uid, $garrison);
                log_admin_action($uid, $member['username']);
                flash_message($lang->flair_success_garrison_saved, 'success');
                admin_redirect($member_url);
            }
        }
        else
        {
            // Every award on the page at once: its month, its note, or its removal.
            $awards = $mybb->get_input('awards', MyBB::INPUT_ARRAY);
            $remove = $mybb->get_input('remove', MyBB::INPUT_ARRAY);

            $updates = array();
            foreach($awards as $aid => $fields)
            {
                $aid = (int)$aid;
                if(isset($remove[$aid]) || !is_array($fields))
                {
                    continue;
                }

                $earned = flair_earned_value(isset($fields['year']) ? $fields['year'] : 0, isset($fields['month']) ? $fields['month'] : 0);
                $note = isset($fields['note']) ? trim((string)$fields['note']) : '';
                if($earned === 0)
                {
                    $errors[$lang->flair_error_invalid_date] = $lang->flair_error_invalid_date;
                }
                elseif(my_strlen($note) > FLAIR_TEXT_MAX)
                {
                    $errors[$lang->flair_error_note_too_long] = $lang->flair_error_note_too_long;
                }
                else
                {
                    $updates[$aid] = array('earned' => $earned, 'note' => $db->escape_string($note));
                }
            }

            if(!$errors)
            {
                foreach($updates as $aid => $update)
                {
                    $db->update_query("flair_awards", $update, "aid = {$aid} AND uid = {$uid}");
                }

                $aids = array_map('intval', array_keys($remove));
                if($aids)
                {
                    $db->delete_query("flair_awards", "aid IN (" . implode(',', $aids) . ") AND uid = {$uid}");
                }

                log_admin_action($uid, $member['username']);
                flash_message($lang->flair_success_member_saved, 'success');
                admin_redirect($member_url);
            }

            $errors = array_values($errors);
        }
    }

    $page->add_breadcrumb_item($lang->flair_member);
    $page->output_header($lang->flair . " - " . $lang->flair_member);
    $page->output_nav_tabs($sub_tabs, 'member');

    if($errors)
    {
        $page->output_inline_error($errors);
    }

    // Look a member up by name.
    $form = new Form($base_url, "get", "flair_member_lookup");
    echo $form->generate_hidden_field('module', 'config-flair');
    echo $form->generate_hidden_field('action', 'member');
    $container = new FormContainer($lang->flair_member_lookup);
    $container->output_row(
        $lang->flair_member_username,
        '',
        $form->generate_text_box('username', $member ? $member['username'] : '', array('id' => 'username')) . ' ' . $form->generate_submit_button($lang->flair_member_find),
        'username'
    );
    $container->end();
    $form->end();

    if($member)
    {
        $name = htmlspecialchars_uni($member['username']);
        $categories = flair_categories();
        $types = flair_types();

        // Every award they have, shown or not: an inactive type's awards are kept, and an
        // administrator should see them.
        $rows = array();
        $query = $db->simple_select("flair_awards", "*", "uid = {$uid}", array('order_by' => 'earned', 'order_dir' => 'DESC'));
        while($award = $db->fetch_array($query))
        {
            $rows[] = $award;
        }

        $form = new Form("{$base_url}&amp;action=member&amp;uid={$uid}", "post", "flair_member_form");

        $table = new Table;
        $table->construct_header($lang->flair_remove, array('class' => 'align_center', 'width' => '1'));
        $table->construct_header($lang->flair_type);
        $table->construct_header($lang->flair_earned, array('width' => '25%'));
        $table->construct_header($lang->flair_note, array('width' => '35%'));

        foreach($rows as $award)
        {
            $aid = (int)$award['aid'];
            $type = isset($types[$award['ftid']]) ? $types[$award['ftid']] : null;
            $type_name = $type ? htmlspecialchars_uni($type['name']) : '#' . (int)$award['ftid'];
            $swatch = $type && isset($categories[$type['cid']]) ? flair_admin_swatch($categories[$type['cid']]['colour']) : '';
            $state = $type && !flair_type_is_shown($type) ? " <span class=\"flair-admin-muted\">(" . $lang->flair_inactive . ")</span>" : '';
            $earned = (int)$award['earned'];

            $table->construct_cell($form->generate_check_box("remove[{$aid}]", 1, '', array('id' => "remove_{$aid}")), array('class' => 'align_center'));
            $table->construct_cell("{$swatch}{$type_name}{$state}");
            $table->construct_cell(flair_admin_earned_fields($form, "awards[{$aid}]", (int)floor($earned / 100), $earned % 100));
            $table->construct_cell($form->generate_text_box("awards[{$aid}][note]", $award['note'], array('id' => "note_{$aid}", 'maxlength' => FLAIR_TEXT_MAX, 'style' => 'width: 95%;')));
            $table->construct_row(array('id' => "flair_award_{$aid}"));
        }

        if($table->num_rows() == 0)
        {
            $table->construct_cell($lang->flair_member_none, array('colspan' => 4));
            $table->construct_row();
            $table->output($lang->sprintf($lang->flair_member_title, $name) . " - <a href=\"index.php?module=user-users&amp;action=edit&amp;uid={$uid}\">" . $lang->sprintf($lang->flair_member_edit_profile, $name) . "</a>");
        }
        else
        {
            $table->output($lang->sprintf($lang->flair_member_title, $name) . " - <a href=\"index.php?module=user-users&amp;action=edit&amp;uid={$uid}\">" . $lang->sprintf($lang->flair_member_edit_profile, $name) . "</a>");
            $form->output_submit_wrapper(array($form->generate_submit_button($lang->flair_member_save)));
        }
        $form->end();

        // Their own garrison letters, in place of the board's. The column is missing until
        // the plugin has been activated again after an upgrade.
        if(isset($member['flair_garrison']))
        {
            $form = new Form("{$base_url}&amp;action=member&amp;uid={$uid}", "post", "flair_member_garrison_form");
            echo $form->generate_hidden_field('do', 'garrison');
            $container = new FormContainer($lang->flair_garrison);
            $container->output_row(
                $lang->flair_garrison,
                $lang->flair_garrison_desc,
                $form->generate_text_box('flair_garrison', isset($mybb->input['flair_garrison']) ? $mybb->get_input('flair_garrison') : $member['flair_garrison'], array('id' => 'flair_garrison', 'maxlength' => FLAIR_GARRISON_MAX)),
                'flair_garrison'
            );
            $container->end();
            $form->output_submit_wrapper(array($form->generate_submit_button($lang->flair_garrison_save)));
            $form->end();
        }

        // What their groups give them: shown here, changed on the type's holders page.
        $group_titles = flair_grantable_groups();
        $group_awards = flair_group_awards_for(flair_member_groups($member));
        if($group_awards)
        {
            $own = array();
            foreach($rows as $award)
            {
                $own[(int)$award['ftid']] = true;
            }

            $table = new Table;
            $table->construct_header($lang->flair_type);
            $table->construct_header($lang->flair_group, array('width' => '25%'));
            $table->construct_header($lang->flair_earned, array('width' => '25%'));
            $table->construct_header($lang->flair_controls, array('class' => 'align_center', 'width' => '1'));

            foreach($group_awards as $ftid => $award)
            {
                $type = isset($types[$ftid]) ? $types[$ftid] : null;
                $type_name = $type ? htmlspecialchars_uni($type['name']) : '#' . (int)$ftid;
                $swatch = $type && isset($categories[$type['cid']]) ? flair_admin_swatch($categories[$type['cid']]['colour']) : '';
                $state = $type && !flair_type_is_shown($type) ? " <span class=\"flair-admin-muted\">(" . $lang->flair_inactive . ")</span>" : '';
                if(isset($own[$ftid]))
                {
                    $state .= " <span class=\"flair-admin-muted\">(" . $lang->flair_member_group_also_own . ")</span>";
                }
                $gid = (int)$award['gid'];
                $group = isset($group_titles[$gid]) ? htmlspecialchars_uni($group_titles[$gid]) : '#' . $gid;

                $table->construct_cell("{$swatch}{$type_name}{$state}");
                $table->construct_cell($group);
                $table->construct_cell(htmlspecialchars_uni(flair_format_earned($award['earned'])));
                $table->construct_cell("<a href=\"{$base_url}&amp;action=holders&amp;ftid=" . (int)$ftid . "\">{$lang->flair_member_manage}</a>", array('class' => 'align_center'));
                $table->construct_row(array('id' => "flair_member_group_award_{$award['gaid']}"));
            }

            $table->output($lang->sprintf($lang->flair_member_groups_title, $name));
        }

        // Grant them one more.
        list($year, $month) = flair_this_month();
        $form = new Form("{$base_url}&amp;action=member&amp;uid={$uid}", "post", "flair_member_add_form");
        echo $form->generate_hidden_field('do', 'add');
        $container = new FormContainer($lang->sprintf($lang->flair_member_add_title, $name));
        $container->output_row(
            $lang->flair_type . " <em>*</em>",
            '',
            $form->generate_select_box('ftid', flair_admin_type_options(), $mybb->get_input('ftid', MyBB::INPUT_INT) ?: '', array('id' => 'add_ftid')),
            'add_ftid'
        );
        $container->output_row(
            $lang->flair_earned . " <em>*</em>",
            '',
            flair_admin_earned_fields($form, '', $year, $month)
        );
        $container->output_row(
            $lang->flair_note,
            $lang->flair_grant_note_desc,
            $form->generate_text_box('note', '', array('id' => 'add_note', 'maxlength' => FLAIR_TEXT_MAX)),
            'add_note'
        );
        $container->end();
        $form->output_submit_wrapper(array($form->generate_submit_button($lang->flair_member_add)));
        $form->end();
    }

    $page->output_footer();
}

// ---------------------------------------------------------------------------
// Support: who made the plugin, and its copyright and licence
// ---------------------------------------------------------------------------

if($action == "support")
{
    require_once MYBB_ROOT . "inc/plugins/flair/inc/flair_support.php";

    $page->add_breadcrumb_item($lang->flair_support);
    $page->output_header($lang->flair . " - " . $lang->flair_support);
    $page->output_nav_tabs($sub_tabs, 'support');
    flair_admin_support();
    $page->output_footer();
}
