<?php
/**
 * MyBB Flair Plugin - A flair type's own page, misc.php?action=flair&ftid=N
 *
 * What an administrator wrote about a type in the Admin CP - how it is earned, a picture of
 * the certificate - for a type set to link to its page. Its name links here wherever it is
 * shown.
 */

if(!defined("IN_MYBB"))
{
    die("Direct initialization of this file is not allowed.");
}

require_once MYBB_ROOT . "inc/plugins/flair/inc/flair_functions.php";

/**
 * The page. A type that does not exist, is not shown, or does not link here is "not
 * found": an inactive type's page goes with its flair.
 */
function flair_type_page()
{
    global $db, $mybb, $lang, $templates, $headerinclude, $header, $footer, $theme;

    flair_load_language();

    $ftid = $mybb->get_input('ftid', MyBB::INPUT_INT);
    $types = flair_types();
    $type = isset($types[$ftid]) ? $types[$ftid] : null;

    if($type === null || !flair_type_is_shown($type) || $type['link_type'] !== 'page')
    {
        error($lang->flair_page_not_found);
    }

    // The page itself is not in the cache.
    $page_text = (string)$db->fetch_field($db->simple_select("flair_types", "page", "ftid = {$ftid}"), "page");

    require_once MYBB_ROOT . "inc/class_parser.php";
    $parser = new postParser;

    // MyCode as a post has it, images and video included, and never HTML: the Admin CP
    // is not the only place an administrator's words come from.
    $body = $parser->parse_message($page_text, array(
        'allow_html'      => 0,
        'allow_mycode'    => 1,
        'allow_smilies'   => 1,
        'allow_imgcode'   => 1,
        'allow_videocode' => 1,
        'filter_badwords' => 1,
        'nl2br'           => 1,
    ));

    $categories = flair_categories();
    $category = $categories[$type['cid']];

    $flair_page = array(
        'name'        => htmlspecialchars_uni($type['name']),
        'category'    => htmlspecialchars_uni($category['name']),
        'colour'      => flair_valid_colour($category['colour']) ? $category['colour'] : '#8d959d',
        'description' => htmlspecialchars_uni($type['description']),
        'body'        => $body,
    );

    $flair_page_description = '';
    if($type['description'] !== '')
    {
        eval("\$flair_page_description = \"" . $templates->get("flair_page_description") . "\";");
    }

    add_breadcrumb($type['name'], flair_type_page_url($ftid));

    eval("\$page = \"" . $templates->get("flair_page") . "\";");
    output_page($page);
    exit;
}
