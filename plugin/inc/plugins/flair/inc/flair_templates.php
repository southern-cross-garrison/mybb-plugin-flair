<?php
/**
 * MyBB Flair Plugin - Templates
 *
 * The plugin's templates live as .html files under flair/templates/ so they can be
 * edited in the repo, but MyBB renders templates out of the `templates` table. These
 * helpers sync the files into the master template set (sid = -2), which is what
 * $templates->get() falls back to when a theme has no override.
 *
 * The one thing a template file cannot do is put the flair into MyBB's own pages: the post
 * and the profile. Those templates belong to MyBB and to every theme on the board, so
 * they are template edits, made on activation and undone on deactivation.
 */

if(!defined("IN_MYBB"))
{
    die("Direct initialization of this file is not allowed.");
}

define('FLAIR_TEMPLATE_PREFIX', 'flair_');

/**
 * What the template edits add. Each carries a marker so deactivating takes out only what
 * activating put in: a theme that places {$post['flair']} itself keeps it.
 */
define('FLAIR_POSTBIT_VARIABLE', "{\$post['flair']}");
define('FLAIR_POSTBIT_EDIT', "<!--flair-->{\$post['flair']}");
define('FLAIR_AVATAR_VARIABLE', "{\$post['useravatar']}");
define('FLAIR_AVATAR_OPEN', "<!--flair--><div class=\"flair-avatar\">");
// Marked at the end too: a theme's own </div> can follow the flair in its slot, and taking
// this edit out must never match that one.
define('FLAIR_AVATAR_CLOSE', FLAIR_POSTBIT_EDIT . "</div><!--/flair-avatar-->");
define('FLAIR_COMPACT_VARIABLE', "{\$post['flair_compact']}");
define('FLAIR_COMPACT_EDIT', "<!--flair-->{\$post['flair_compact']}");
define('FLAIR_PROFILE_VARIABLE', "{\$memprofile['flair']}");
define('FLAIR_PROFILE_EDIT', "<!--flair-->{\$memprofile['flair']}");

/**
 * Where a theme wants the flair. A theme leaves these comments in its templates, and the
 * plugin's edits go straight after them; without the plugin they are just comments, so
 * the theme needs nothing of the plugin's to render. A theme without them gets the flair
 * after MyBB's own anchors (see flair_apply_template_edits()).
 *
 * - FLAIR_SLOT_POST: the post's main placement, in postbit and postbit_classic.
 * - FLAIR_SLOT_COMPACT: a second, smaller placement in the same templates, for a theme
 *   that moves the author column on narrow screens (the garrison theme's post header).
 *   Only a theme with this slot gets it.
 * - FLAIR_SLOT_PROFILE: the profile, in member_profile_avatar or member_profile.
 */
define('FLAIR_SLOT_POST', '<!--flair-slot:post-->');
define('FLAIR_SLOT_COMPACT', '<!--flair-slot:post-compact-->');
define('FLAIR_SLOT_PROFILE', '<!--flair-slot:profile-->');

/** The templates the edits can land in, for reverting them. */
define('FLAIR_EDITED_TEMPLATES', 'postbit,postbit_classic,member_profile,member_profile_avatar');

/**
 * Read the plugin's template files from disk.
 *
 * @return array title => template body
 */
function flair_get_template_files()
{
    $templates = array();
    $dir = MYBB_ROOT . "inc/plugins/flair/templates/";

    foreach((array)glob($dir . "*.html") as $file)
    {
        $templates[basename($file, ".html")] = file_get_contents($file);
    }

    return $templates;
}

/**
 * Install (or refresh) the plugin's templates and their ACP template group.
 *
 * Safe to call repeatedly - existing master templates are replaced so that editing a
 * .html file and re-activating the plugin picks up the change. A theme's own copies of
 * them, made under Templates & Style, are left alone.
 */
function flair_install_templates()
{
    global $db, $mybb;

    $group = $db->fetch_array($db->simple_select("templategroups", "gid", "prefix = '" . FLAIR_TEMPLATE_PREFIX . "'"));
    if(!$group)
    {
        $db->insert_query("templategroups", array(
            "prefix"    => FLAIR_TEMPLATE_PREFIX,
            "title"     => "Flair",
            "isdefault" => 0
        ));
    }

    foreach(flair_get_template_files() as $title => $template)
    {
        $row = array(
            "title"    => $db->escape_string($title),
            "template" => $db->escape_string($template),
            "sid"      => -2,
            "version"  => $db->escape_string($mybb->version_code),
            "status"   => "",
            "dateline" => TIME_NOW
        );

        $existing = $db->fetch_array($db->simple_select("templates", "tid", "title = '" . $db->escape_string($title) . "' AND sid = -2"));
        if($existing)
        {
            $db->update_query("templates", $row, "tid = " . (int)$existing['tid']);
        }
        else
        {
            $db->insert_query("templates", $row);
        }
    }
}

/**
 * Remove the plugin's templates, including any theme-level customisations of them.
 */
function flair_uninstall_templates()
{
    global $db;

    $titles = array_keys(flair_get_template_files());
    if(!empty($titles))
    {
        $escaped = array();
        foreach($titles as $title)
        {
            $escaped[] = "'" . $db->escape_string($title) . "'";
        }
        $db->delete_query("templates", "title IN (" . implode(",", $escaped) . ")");
    }

    // Catch templates from older versions of the plugin that no longer ship a file.
    $db->delete_query("templates", "title LIKE '" . $db->escape_string(FLAIR_TEMPLATE_PREFIX) . "%'");
    $db->delete_query("templategroups", "prefix = '" . FLAIR_TEMPLATE_PREFIX . "'");
}

/**
 * A template as a template set sees it: the set's own copy if it has one, otherwise the
 * master's.
 *
 * @param array $copies sid => template, as flair_template_copies() returns them
 * @param int $sid
 * @return string|null
 */
function flair_effective_template(array $copies, $sid)
{
    if(isset($copies[$sid]))
    {
        return $copies[$sid]['template'];
    }

    return isset($copies[-2]) ? $copies[-2]['template'] : null;
}

/**
 * Every copy of a template: the master's and each template set's.
 *
 * @param string $title
 * @return array sid => array(tid, template)
 */
function flair_template_copies($title)
{
    global $db;

    $copies = array();
    $query = $db->simple_select("templates", "tid, sid, template", "title = '" . $db->escape_string($title) . "' AND (sid = -2 OR sid > 0)");
    while($row = $db->fetch_array($query))
    {
        $copies[(int)$row['sid']] = array('tid' => (int)$row['tid'], 'template' => $row['template']);
    }

    return $copies;
}

/**
 * Insert a piece of template into every template set, at the first place it fits - except
 * in a set that already shows the variable itself, in any of the places' templates.
 *
 * Each place is a template and its anchors, most preferred first, and the places are
 * tried in order: a set gets the piece in the first template that has one of its anchors,
 * after the first such anchor. A theme's slot comment is listed first, so a theme that
 * says where the flair goes gets it there.
 *
 * MyBB's find_replace_templatesets() would edit every set alike. A theme that places the
 * variable itself would then show the flair twice, so each set is judged on its own.
 *
 * An anchor given as a key, with array(before, after) as its value, is wrapped in those
 * two pieces instead of being followed by $insert.
 *
 * @param array $places array(array(title, array(anchor, ... or anchor => array(before, after))), ...)
 * @param string $insert
 * @param string $variable What a set that places the flair itself contains.
 */
function flair_insert_into_template_sets(array $places, $insert, $variable)
{
    global $db, $mybb;

    $copies = array();
    foreach($places as $place)
    {
        $copies[$place[0]] = flair_template_copies($place[0]);
    }

    $query = $db->simple_select("templatesets", "sid");
    while($sid = $db->fetch_field($query, 'sid'))
    {
        $sid = (int)$sid;

        foreach($copies as $title_copies)
        {
            $template = flair_effective_template($title_copies, $sid);
            if($template !== null && strpos($template, $variable) !== false)
            {
                continue 2;
            }
        }

        foreach($places as $place)
        {
            list($title, $anchors) = $place;
            $template = flair_effective_template($copies[$title], $sid);
            if($template === null)
            {
                continue;
            }

            foreach($anchors as $key => $value)
            {
                list($anchor, $before, $after) = is_array($value) ? array($key, $value[0], $value[1]) : array($value, '', $insert);

                $at = strpos($template, $anchor);
                if($at === false)
                {
                    continue;
                }

                flair_save_template_copy($copies[$title], $title, $sid, substr_replace($template, $before . $anchor . $after, $at, strlen($anchor)));
                continue 3;
            }
        }
    }
}

/**
 * Save a template set's copy of a template, making the copy if the set has none.
 *
 * @param array $copies sid => array(tid, template), as flair_template_copies() returns them
 * @param string $title
 * @param int $sid
 * @param string $template
 */
function flair_save_template_copy(array $copies, $title, $sid, $template)
{
    global $db, $mybb;

    if(isset($copies[$sid]))
    {
        $db->update_query("templates", array("template" => $db->escape_string($template)), "tid = " . (int)$copies[$sid]['tid']);
        return;
    }

    $db->insert_query("templates", array(
        "title"    => $db->escape_string($title),
        "template" => $db->escape_string($template),
        "sid"      => (int)$sid,
        "version"  => $db->escape_string($mybb->version_code),
        "status"   => "",
        "dateline" => TIME_NOW
    ));
}

/**
 * Put the flair into every theme's templates that does not place it itself.
 *
 * Where a theme has left a slot comment (FLAIR_SLOT_*), the flair goes there. Otherwise,
 * on posts it hangs under the avatar: {$post['useravatar']} is wrapped in a column of the
 * plugin's own (.flair-avatar, laid out in flair.css) with the flair at its foot. The
 * wrapper is needed because MyBB floats the avatar and the author's name side by side, and
 * a tag between the two would push the name down. A theme that doesn't show the avatar
 * gets the flair after {$post['user_details']}. On profiles it goes under the member's
 * stars, after {$userstars}, or else after the avatar.
 *
 * Not into postbit_avatar: MyBB draws that before the postbit hook runs, so the flair is
 * not set yet when it is drawn. A theme that wants it by the avatar leaves the slot beside
 * {$post['useravatar']} in the postbit itself, as the garrison theme does.
 *
 * Removed first, so activating twice never leaves a post with two.
 */
function flair_apply_template_edits()
{
    flair_revert_template_edits();

    foreach(array('postbit', 'postbit_classic') as $title)
    {
        flair_insert_into_template_sets(
            array(array($title, array(
                FLAIR_SLOT_POST,
                FLAIR_AVATAR_VARIABLE => array(FLAIR_AVATAR_OPEN, FLAIR_AVATAR_CLOSE),
                "{\$post['user_details']}",
            ))),
            FLAIR_POSTBIT_EDIT,
            FLAIR_POSTBIT_VARIABLE
        );

        flair_insert_into_template_sets(
            array(array($title, array(FLAIR_SLOT_COMPACT))),
            FLAIR_COMPACT_EDIT,
            FLAIR_COMPACT_VARIABLE
        );
    }

    flair_insert_into_template_sets(
        array(
            array('member_profile_avatar', array(FLAIR_SLOT_PROFILE)),
            array('member_profile', array(FLAIR_SLOT_PROFILE, "{\$userstars}", "{\$avatar}")),
        ),
        FLAIR_PROFILE_EDIT,
        FLAIR_PROFILE_VARIABLE
    );
}

/**
 * Take the plugin's edits back out of every theme's templates, wherever they went. A
 * theme's own placement of a variable, and its slot comments, carry no marker and stay.
 */
function flair_revert_template_edits()
{
    require_once MYBB_ROOT . "inc/adminfunctions_templates.php";

    // The avatar's wrapper before the bare edit, which its closing half contains.
    $edits = array(FLAIR_AVATAR_OPEN, FLAIR_AVATAR_CLOSE, FLAIR_POSTBIT_EDIT, FLAIR_COMPACT_EDIT, FLAIR_PROFILE_EDIT);
    foreach(explode(',', FLAIR_EDITED_TEMPLATES) as $title)
    {
        foreach($edits as $edit)
        {
            find_replace_templatesets($title, '#' . preg_quote($edit, '#') . '#', '', 0);
        }
    }
}
