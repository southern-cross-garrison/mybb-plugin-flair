<?php
/**
 * MyBB Flair Plugin - Rendering
 *
 * Templates are eval'd strings with no logic of their own, so everything conditional or
 * repeated - which wrapper to use, how many bars, the "+3", the count's wording - is
 * decided here and handed to them as plain, already escaped variables.
 */

if(!defined("IN_MYBB"))
{
    die("Direct initialization of this file is not allowed.");
}

require_once MYBB_ROOT . "inc/plugins/flair/inc/flair_functions.php";

/**
 * A member's flair, drawn with one of the wrapper templates.
 *
 * | Member has                | Template                                   |
 * | ------------------------- | ------------------------------------------ |
 * | Flair, with or without ID | flair_{context}                            |
 * | An ID, no flair           | flair_{context}_idonly                     |
 * | Neither                   | nothing: ''                                |
 *
 * A member with flair but no ID is shown by their username, linked to their profile.
 *
 * @param array $member uid, username, usergroup, additionalgroups, and their userfields
 *                      columns (fidN).
 * @param string $context 'postbit' or 'profile'.
 * @param string $uid_key Unique on the page, for the wrapper's element ids.
 * @param string $layout Which copy this is, for a theme that shows it more than once.
 * @return string
 */
function flair_render(array $member, $context, $uid_key, $layout)
{
    global $templates, $lang, $mybb;

    flair_load_language();

    $uid = isset($member['uid']) ? (int)$member['uid'] : 0;
    if($uid <= 0)
    {
        return '';
    }

    $id = flair_member_id($member);
    $awards = flair_member_awards($uid, flair_member_groups($member));

    if($id['id'] === '' && !$awards)
    {
        return '';
    }

    $flair = array(
        'uid'         => $uid,
        'id'          => '',
        'id_url'      => '',
        'id_kind'     => 'id',
        'unit'        => htmlspecialchars_uni(isset($mybb->settings['flair_unit']) ? $mybb->settings['flair_unit'] : ''),
        'count'       => count($awards),
        'count_label' => '',
        'label'       => '',
        'bars'        => '',
        'more'        => '',
        'rows'        => '',
        'uid_key'     => htmlspecialchars_uni($uid_key),
        'layout'      => htmlspecialchars_uni($layout),
    );

    if($id['id'] !== '')
    {
        $flair['id'] = htmlspecialchars_uni($id['id']);
        $flair['id_url'] = htmlspecialchars_uni(flair_id_url($id['link_id']));
        $label_name = $id['id'];
    }
    else
    {
        // A member with flair but no ID on record is named by their username, linked to
        // their profile rather than to a Legion page.
        $username = isset($member['username']) ? $member['username'] : '';
        $flair['id'] = htmlspecialchars_uni($username);
        // get_profile_link() returns HTML already (its & is &amp;), so it is not escaped
        // again; the uid in it is an integer.
        $flair['id_url'] = $mybb->settings['bburl'] . '/' . get_profile_link($uid);
        $flair['id_kind'] = 'name';
        $label_name = $username;
    }

    $count = count($awards);
    $flair['count_label'] = $count === 1
        ? $lang->flair_count_one
        : $lang->sprintf($lang->flair_count_many, my_number_format($count));
    $flair['label'] = htmlspecialchars_uni($count === 1
        ? $lang->sprintf($lang->flair_label_one, $label_name)
        : $lang->sprintf($lang->flair_label_many, $label_name, my_number_format($count)));

    if(!$awards)
    {
        eval("\$out = \"" . $templates->get("flair_{$context}_idonly") . "\";");

        return $out;
    }

    // Every award is a row; only the first few are bars, so the small tag stays one line.
    // The compact tag is a narrower badge and fits fewer.
    if($layout === 'compact')
    {
        $shown_bars = $count > FLAIR_COMPACT_MAX_BARS ? FLAIR_COMPACT_BARS_WHEN_CUT : $count;
    }
    else
    {
        $shown_bars = $count > FLAIR_MAX_BARS ? FLAIR_BARS_WHEN_CUT : $count;
    }
    if($count > $shown_bars)
    {
        $flair['more'] = $lang->sprintf($lang->flair_more, my_number_format($count - $shown_bars));
    }

    foreach($awards as $index => $award)
    {
        $flair_item = flair_template_item($award);

        if($index < $shown_bars)
        {
            $bar_template = $flair_item['image'] !== '' ? 'flair_item_bar_image' : 'flair_item_bar';
            eval("\$flair['bars'] .= \"" . $templates->get($bar_template, 1, 0) . "\";");
        }

        eval("\$flair['rows'] .= \"" . $templates->get("flair_item_row", 1, 0) . "\";");
    }

    eval("\$out = \"" . $templates->get("flair_{$context}") . "\";");

    return $out;
}

/**
 * An award made safe to drop into an item template.
 *
 * @param array $award As flair_member_awards() returns it.
 * @return array
 */
function flair_template_item(array $award)
{
    $description = trim((string)$award['note']) !== '' ? $award['note'] : $award['type']['description'];

    // The name's link, as an opening and closing tag a template puts around whatever it
    // likes - both empty when the type links nowhere, so the same template serves both.
    // Another site's page opens in a new tab, as the member's ID does.
    $link = flair_type_link($award['type']);
    $link_open = '';
    $link_close = '';
    if($link !== null)
    {
        $link_open = '<a class="flair__link" href="' . htmlspecialchars_uni($link['url']) . '"'
            . ($link['external'] ? ' target="_blank" rel="noopener"' : '') . '>';
        $link_close = '</a>';
    }

    return array(
        'aid'         => (int)$award['aid'],
        'name'        => htmlspecialchars_uni($award['type']['name']),
        'category'    => htmlspecialchars_uni($award['category']['slug']),
        // Checked as a hex colour when saved; checked again here because it goes into a
        // style attribute, and a row edited by hand should not be a way into one.
        'colour'      => flair_valid_colour($award['category']['colour']) ? $award['category']['colour'] : '#8d959d',
        'date'        => htmlspecialchars_uni(flair_format_earned($award['earned'])),
        'description' => htmlspecialchars_uni($description),
        'image'       => htmlspecialchars_uni(flair_image_url($award['type']['image'])),
        'url'         => $link !== null ? htmlspecialchars_uni($link['url']) : '',
        'link_open'   => $link_open,
        'link_close'  => $link_close,
    );
}
