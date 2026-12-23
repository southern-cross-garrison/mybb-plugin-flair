<?php
/**
 * MyBB Flair Plugin - Core functions
 *
 * Reading the board's categories and flair types, reading members' awards, working out
 * the ID shown with them, and granting and removing flair.
 */

if(!defined("IN_MYBB"))
{
    die("Direct initialization of this file is not allowed.");
}

/** Up to this many awards are drawn as bars in full... */
define('FLAIR_MAX_BARS', 8);

/** ...and past that, this many bars and a "+N" for the rest. */
define('FLAIR_BARS_WHEN_CUT', 6);

/** The compact tag, a badge on a phone's avatar, fits fewer: up to six, or five and "+N". */
define('FLAIR_COMPACT_MAX_BARS', 6);
define('FLAIR_COMPACT_BARS_WHEN_CUT', 5);

/** The longest name, description and note, in characters, matching their columns. */
define('FLAIR_NAME_MAX', 50);
define('FLAIR_TEXT_MAX', 255);

/** The most letters a member's garrison can have, matching users.flair_garrison. */
define('FLAIR_GARRISON_MAX', 5);

/** The earliest year flair can be dated to: the year the 501st was founded. */
define('FLAIR_FIRST_YEAR', 1997);

/**
 * Rebuild MyBB's settings, and see that the next request reads the new ones.
 *
 * rebuild_settings() rewrites inc/settings.php, which every request loads with require.
 * Where opcache is on, PHP goes on running its cached copy of the file until it next
 * checks the timestamp - two seconds by default, and never on hosts that turn the check
 * off - so a setting cleared here would still read as set on the pages after it.
 */
function flair_rebuild_settings()
{
    rebuild_settings();

    if(function_exists('opcache_invalidate'))
    {
        // Hosts can disable the function or restrict opcache to some paths, and either way
        // the settings are saved: a stale page is all that is left.
        @opcache_invalidate(MYBB_ROOT . "inc/settings.php", true);
    }
}

/**
 * Rewrite the `flair` datacache row from the categories, types and group awards tables.
 *
 * Everything is cached, active or not, so a page view never queries those tables: the
 * Admin CP and the grant page need the inactive ones too. Called after every change to
 * any of them.
 *
 * Group awards are cached because every post needs them and there are few of them: a
 * board has a handful of groups, where it has thousands of members. Members' own awards
 * are not cached; they are loaded with the page's posts.
 */
function flair_rebuild_cache()
{
    global $db, $cache;

    $categories = array();
    $query = $db->simple_select("flair_categories", "*", "", array('order_by' => 'disporder ASC, cid', 'order_dir' => 'ASC'));
    while($category = $db->fetch_array($query))
    {
        $categories[(int)$category['cid']] = array(
            'cid'       => (int)$category['cid'],
            'name'      => $category['name'],
            'slug'      => $category['slug'],
            'colour'    => $category['colour'],
            'disporder' => (int)$category['disporder'],
            'active'    => (int)$category['active'],
        );
    }

    $types = array();
    $query = $db->simple_select("flair_types", "*", "", array('order_by' => 'disporder ASC, ftid', 'order_dir' => 'ASC'));
    while($type = $db->fetch_array($query))
    {
        $types[(int)$type['ftid']] = array(
            'ftid'        => (int)$type['ftid'],
            'cid'         => (int)$type['cid'],
            'name'        => $type['name'],
            'description' => $type['description'],
            'image'       => $type['image'],
            'disporder'   => (int)$type['disporder'],
            'active'      => (int)$type['active'],
            // Where its name links to. The page itself is not cached: it can be long, and
            // only its own page shows it.
            'link_type'   => isset($type['link_type']) ? $type['link_type'] : '',
            'link_url'    => isset($type['link_url']) ? $type['link_url'] : '',
        );
    }

    // gid => that group's awards. The table is checked for because a board activating an
    // older copy's upgrade has not got it yet.
    $groups = array();
    if($db->table_exists('flair_group_awards'))
    {
        $query = $db->simple_select("flair_group_awards", "gaid, ftid, gid, earned, note");
        while($award = $db->fetch_array($query))
        {
            $groups[(int)$award['gid']][] = array(
                'gaid'   => (int)$award['gaid'],
                'ftid'   => (int)$award['ftid'],
                'gid'    => (int)$award['gid'],
                'earned' => (int)$award['earned'],
                'note'   => $award['note'],
            );
        }
    }

    $cache->update('flair', array('categories' => $categories, 'types' => $types, 'groups' => $groups));

    // The Admin CP shows the list straight after saving, in the same request.
    global $flair_cache_data;
    $flair_cache_data = null;
}

/**
 * The cached categories, types and group awards.
 *
 * @return array 'categories' => cid => category, 'types' => ftid => type,
 *               'groups' => gid => that group's awards
 */
function flair_cache()
{
    global $cache, $flair_cache_data;

    // Read once a request: the postbit asks for it once a post.
    if(is_array($flair_cache_data))
    {
        return $flair_cache_data;
    }

    // A cache written before group awards existed has no 'groups', and is rebuilt.
    $data = $cache->read('flair');
    if(!is_array($data) || !isset($data['categories'], $data['types'], $data['groups']))
    {
        flair_rebuild_cache();
        $data = $cache->read('flair', true);
    }

    if(!is_array($data) || !isset($data['categories'], $data['types'], $data['groups']))
    {
        $data = array('categories' => array(), 'types' => array(), 'groups' => array());
    }

    $flair_cache_data = $data;

    return $flair_cache_data;
}

/**
 * Every category, in display order.
 *
 * @return array cid => category
 */
function flair_categories()
{
    $data = flair_cache();

    return $data['categories'];
}

/**
 * Every flair type, in display order within its category's display order.
 *
 * @return array ftid => type
 */
function flair_types()
{
    $data = flair_cache();
    $categories = $data['categories'];
    $types = $data['types'];

    uasort($types, function($a, $b) use ($categories)
    {
        $ca = isset($categories[$a['cid']]) ? $categories[$a['cid']]['disporder'] : PHP_INT_MAX;
        $cb = isset($categories[$b['cid']]) ? $categories[$b['cid']]['disporder'] : PHP_INT_MAX;
        if($ca != $cb)
        {
            return $ca < $cb ? -1 : 1;
        }
        if($a['cid'] != $b['cid'])
        {
            return $a['cid'] - $b['cid'];
        }
        if($a['disporder'] != $b['disporder'])
        {
            return $a['disporder'] - $b['disporder'];
        }
        return $a['ftid'] - $b['ftid'];
    });

    return $types;
}

/**
 * Whether a type is shown on members: it and its category are both active.
 *
 * @param array $type
 * @return bool
 */
function flair_type_is_shown(array $type)
{
    $categories = flair_categories();

    return $type['active'] && isset($categories[$type['cid']]) && $categories[$type['cid']]['active'];
}

/**
 * A category name turned into a slug: lower case letters, digits and hyphens.
 *
 * @param string $name
 * @return string
 */
function flair_slugify($name)
{
    $slug = strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', (string)$name));
    $slug = trim($slug, '-');

    return $slug !== '' ? my_substr($slug, 0, FLAIR_NAME_MAX) : 'category';
}

/**
 * Whether a colour is a six-digit hex colour, #d98c00.
 *
 * Checked strictly because it is printed into a style attribute: anything looser is a
 * way to write CSS into every post.
 *
 * @param string $colour
 * @return bool
 */
function flair_valid_colour($colour)
{
    return (bool)preg_match('/^#[0-9a-fA-F]{6}$/', (string)$colour);
}

/**
 * Whether an image is something a type may point at: a path inside the forum, or an
 * http(s) URL. Nothing with a scheme of its own (javascript:, data:), and nothing that
 * climbs out of the forum.
 *
 * @param string $image
 * @return bool
 */
function flair_valid_image($image)
{
    $image = (string)$image;
    if($image === '')
    {
        return true;
    }

    if(preg_match('#^https?://[^\s"\'<>]+$#i', $image))
    {
        return true;
    }

    return (bool)preg_match('#^[A-Za-z0-9_\-./]+$#', $image)
        && strpos($image, '..') === false
        && substr($image, 0, 1) !== '/'
        && strpos($image, '//') === false;
}

/**
 * The URL of a type's image, for a theme that pictures flair.
 *
 * @param string $image
 * @return string
 */
function flair_image_url($image)
{
    global $mybb;

    // Checked again here, not only when the type is saved: a value that reached the table
    // some other way is still never printed.
    if($image === '' || !flair_valid_image($image))
    {
        return '';
    }

    if(preg_match('#^https?://#i', $image))
    {
        return $image;
    }

    return $mybb->get_asset_url($image);
}

/**
 * Whether a type's external link is one it may have: an absolute http(s) URL with nothing
 * in it that could close the attribute it is printed in.
 *
 * @param string $url
 * @return bool
 */
function flair_valid_link_url($url)
{
    return (bool)preg_match('#^https?://[^\s"\'<>]+$#i', (string)$url);
}

/**
 * The address of a type's own page on the board.
 *
 * @param int $ftid
 * @return string Not escaped.
 */
function flair_type_page_url($ftid)
{
    global $mybb;

    return $mybb->settings['bburl'] . '/misc.php?action=flair&ftid=' . (int)$ftid;
}

/**
 * Where a type's name links to, if anywhere.
 *
 * @param array $type As flair_types() has it.
 * @return array|null 'url' (not escaped) and 'external'; null for no link.
 */
function flair_type_link(array $type)
{
    $link_type = isset($type['link_type']) ? $type['link_type'] : '';

    if($link_type === 'page')
    {
        return array('url' => flair_type_page_url($type['ftid']), 'external' => false);
    }

    // Checked again here, as the image is: a value that reached the table some other way
    // is still never printed.
    if($link_type === 'url' && isset($type['link_url']) && flair_valid_link_url($type['link_url']))
    {
        return array('url' => $type['link_url'], 'external' => true);
    }

    return null;
}

// ---------------------------------------------------------------------------
// Dates
// ---------------------------------------------------------------------------

/**
 * A year and month as the YYYYMM the awards table stores, or 0 if they are not a month
 * flair could have been earned in: from the 501st's founding to the end of next year.
 *
 * @param int $year
 * @param int $month
 * @return int
 */
function flair_earned_value($year, $month)
{
    $year = (int)$year;
    $month = (int)$month;
    $last = (int)gmdate('Y', TIME_NOW) + 1;

    if($month < 1 || $month > 12 || $year < FLAIR_FIRST_YEAR || $year > $last)
    {
        return 0;
    }

    return $year * 100 + $month;
}

/**
 * A stored YYYYMM as the month and year a member sees: "Nov 2026".
 *
 * @param int $earned
 * @return string
 */
function flair_format_earned($earned)
{
    global $lang;

    $earned = (int)$earned;
    $year = (int)floor($earned / 100);
    $month = $earned % 100;
    if($month < 1 || $month > 12)
    {
        return '';
    }

    flair_load_language();
    $key = 'flair_month_short_' . $month;

    return $lang->sprintf($lang->flair_date_format, $lang->$key, $year);
}

/**
 * The current month as YYYYMM, for a form's default.
 *
 * @return array year, month
 */
function flair_this_month()
{
    return array((int)gmdate('Y', TIME_NOW), (int)gmdate('n', TIME_NOW));
}

// ---------------------------------------------------------------------------
// Members' awards
// ---------------------------------------------------------------------------

/**
 * Awards loaded so far in this request, by member. A member with none has an empty array,
 * so they are not looked up twice.
 *
 * @return array uid => array of award rows
 */
function &flair_award_store()
{
    static $store = array();

    return $store;
}

/**
 * Load the awards of these members, in one query, unless they are loaded already.
 *
 * Every award is loaded, whatever its type's state; flair_member_awards() decides what is
 * shown.
 *
 * @param array $uids
 */
function flair_preload_members(array $uids)
{
    global $db;

    $store = &flair_award_store();

    $wanted = array();
    foreach($uids as $uid)
    {
        $uid = (int)$uid;
        if($uid > 0 && !isset($store[$uid]))
        {
            $wanted[$uid] = $uid;
            $store[$uid] = array();
        }
    }

    if(!$wanted)
    {
        return;
    }

    $query = $db->simple_select("flair_awards", "aid, ftid, uid, earned, note", "uid IN (" . implode(',', $wanted) . ")");
    while($award = $db->fetch_array($query))
    {
        $store[(int)$award['uid']][] = $award;
    }
}

/**
 * Load the awards of everyone who wrote one of these posts, in one query.
 *
 * The posters are found by a subquery rather than a query of their own, so a page of
 * posts costs exactly one query however many posters it has.
 *
 * @param array $pids
 */
function flair_preload_posts(array $pids)
{
    global $db;

    $pids = array_filter(array_map('intval', $pids));
    if(!$pids)
    {
        return;
    }

    $store = &flair_award_store();

    $query = $db->query("
        SELECT p.uid AS poster, a.aid, a.ftid, a.uid, a.earned, a.note
        FROM (SELECT DISTINCT uid FROM " . TABLE_PREFIX . "posts WHERE pid IN (" . implode(',', $pids) . ")) p
        LEFT JOIN " . TABLE_PREFIX . "flair_awards a ON (a.uid = p.uid)
    ");
    while($row = $db->fetch_array($query))
    {
        $poster = (int)$row['poster'];
        if(!isset($store[$poster]))
        {
            $store[$poster] = array();
        }
        if($row['aid'] !== null)
        {
            unset($row['poster']);
            $store[$poster][] = $row;
        }
    }
}

/**
 * The groups a member is in: their primary group and their additional ones.
 *
 * @param array $member A users row, or anything carrying its usergroup and
 *                      additionalgroups (a post, a profile).
 * @return array gid => gid
 */
function flair_member_groups(array $member)
{
    $gids = array();

    $listed = array();
    if(isset($member['usergroup']))
    {
        $listed[] = $member['usergroup'];
    }
    if(!empty($member['additionalgroups']))
    {
        $listed = array_merge($listed, explode(',', (string)$member['additionalgroups']));
    }

    foreach($listed as $gid)
    {
        $gid = (int)$gid;
        if($gid > 0)
        {
            $gids[$gid] = $gid;
        }
    }

    return $gids;
}

/**
 * The awards a member's groups give them, one per type.
 *
 * A member in two groups that hold the same type shows it once, as the group that was
 * given it first has it.
 *
 * @param array $gids As flair_member_groups() returns them.
 * @return array ftid => award row, with 'gaid' and 'gid' and an 'aid' of 0
 */
function flair_group_awards_for(array $gids)
{
    $data = flair_cache();

    $awards = array();
    foreach($gids as $gid)
    {
        if(empty($data['groups'][$gid]))
        {
            continue;
        }

        foreach($data['groups'][$gid] as $award)
        {
            $ftid = (int)$award['ftid'];
            if(!isset($awards[$ftid]) || $award['gaid'] < $awards[$ftid]['gaid'])
            {
                $award['aid'] = 0;
                $awards[$ftid] = $award;
            }
        }
    }

    return $awards;
}

/**
 * The awards a member shows, in the order they are shown: by category, then by type,
 * then most recent first. Awards of an inactive type or category are left out.
 *
 * Their own awards and their groups' together. A type they hold themselves and through a
 * group shows once, as their own: it carries their month and note, where the group's
 * is the group's.
 *
 * @param int $uid
 * @param array $gids The member's groups, as flair_member_groups() returns them.
 * @return array Each: the award row plus 'type' and 'category'
 */
function flair_member_awards($uid, array $gids = array())
{
    $uid = (int)$uid;
    $store = &flair_award_store();
    if(!isset($store[$uid]))
    {
        flair_preload_members(array($uid));
    }

    $data = flair_cache();
    $categories = $data['categories'];
    $types = $data['types'];

    $held = $store[$uid];
    $own = array();
    foreach($held as $award)
    {
        $own[(int)$award['ftid']] = true;
    }
    foreach(flair_group_awards_for($gids) as $ftid => $award)
    {
        if(!isset($own[$ftid]))
        {
            $held[] = $award;
        }
    }

    $awards = array();
    foreach($held as $award)
    {
        $ftid = (int)$award['ftid'];
        if(!isset($types[$ftid]) || !flair_type_is_shown($types[$ftid]))
        {
            continue;
        }

        $award['type'] = $types[$ftid];
        $award['category'] = $categories[$types[$ftid]['cid']];
        $awards[] = $award;
    }

    usort($awards, function($a, $b)
    {
        if($a['category']['disporder'] != $b['category']['disporder'])
        {
            return $a['category']['disporder'] - $b['category']['disporder'];
        }
        if($a['category']['cid'] != $b['category']['cid'])
        {
            return $a['category']['cid'] - $b['category']['cid'];
        }
        if($a['type']['disporder'] != $b['type']['disporder'])
        {
            return $a['type']['disporder'] - $b['type']['disporder'];
        }
        if($a['type']['ftid'] != $b['type']['ftid'])
        {
            return $a['type']['ftid'] - $b['type']['ftid'];
        }
        return (int)$b['earned'] - (int)$a['earned'];
    });

    return $awards;
}

// ---------------------------------------------------------------------------
// The member's ID
// ---------------------------------------------------------------------------

/**
 * The profile field columns the ID is read from: 'id' and 'prefix', each "fidN" or ''.
 *
 * @return array
 */
function flair_id_columns()
{
    global $mybb;

    $columns = array();
    foreach(array('id' => 'flair_id_field', 'prefix' => 'flair_prefix_field') as $key => $setting)
    {
        $fid = isset($mybb->settings[$setting]) ? (int)$mybb->settings[$setting] : 0;
        $columns[$key] = $fid > 0 ? 'fid' . $fid : '';
    }

    return $columns;
}

/**
 * A member's ID as it is shown and linked, from their profile fields.
 *
 * With a Legion prefix on record (the events plugin keeps it from the Legion's own
 * records), the ID is the prefix and the number from the ID field: "TK-41207" whether
 * the member typed "TK41207", "tk-41207" or "41207". Without one, it is shown as typed.
 * The link takes just the number, which is what the Legion's member pages are keyed by.
 *
 * @param array $fields A row with the member's userfields columns (fidN).
 * @return array 'id' and 'link_id', both raw; 'id' is '' when the member has none.
 */
function flair_member_id(array $fields)
{
    $columns = flair_id_columns();

    $raw = '';
    if($columns['id'] !== '' && isset($fields[$columns['id']]))
    {
        $raw = trim((string)$fields[$columns['id']]);
    }

    if($raw === '')
    {
        return array('id' => '', 'link_id' => '');
    }

    $number = ltrim(preg_replace('/\D/', '', $raw), '0');

    $prefix = '';
    if($columns['prefix'] !== '' && isset($fields[$columns['prefix']]))
    {
        $prefix = trim((string)$fields[$columns['prefix']]);
    }

    $id = $raw;
    if($prefix !== '' && $number !== '')
    {
        $id = $prefix . '-' . $number;
    }

    return array('id' => $id, 'link_id' => $number !== '' ? $number : $raw);
}

/**
 * The ID link setting with a member's ID filled in.
 *
 * @param string $link_id
 * @return string Raw; escape it for an attribute.
 */
function flair_id_url($link_id)
{
    global $mybb;

    $pattern = isset($mybb->settings['flair_id_url']) ? trim($mybb->settings['flair_id_url']) : '';
    if($pattern === '' || $link_id === '')
    {
        return '';
    }

    $url = str_replace('{id}', rawurlencode($link_id), $pattern);

    // Printed as an href: nothing but a web link, whatever the setting was set to.
    return preg_match('#^https?://#i', $url) ? $url : '';
}

/**
 * A member's garrison letters as they are stored: upper case, 2 to 5 letters or digits, or
 * '' for the board's own.
 *
 * @param string $letters As typed.
 * @return string|null Null if they are not letters a tag can carry.
 */
function flair_clean_garrison($letters)
{
    $letters = strtoupper(trim((string)$letters));
    if($letters === '')
    {
        return '';
    }

    return preg_match('/^[A-Z0-9]{2,' . FLAIR_GARRISON_MAX . '}$/D', $letters) ? $letters : null;
}

/**
 * The line under a member's ID: the unit line setting, with the member's own garrison
 * letters, if they have any, in place of the board's.
 *
 * The board's letters are what the setting has before its first "·" (SCG · 501ST), or its
 * first word if it has none.
 *
 * @param array $member Their users row.
 * @return string Not escaped.
 */
function flair_unit_line(array $member)
{
    global $mybb;

    $unit = isset($mybb->settings['flair_unit']) ? trim($mybb->settings['flair_unit']) : '';

    // Not set at all until the upgrade that adds the column has run.
    $garrison = isset($member['flair_garrison']) ? (string)$member['flair_garrison'] : '';
    if($garrison === '')
    {
        return $unit;
    }

    $end = strpos($unit, '·');
    if($end === false)
    {
        $end = strcspn($unit, ' ');
    }

    return $garrison . substr($unit, strlen(rtrim(substr($unit, 0, $end))));
}

/**
 * Save a member's garrison letters.
 *
 * @param int $uid
 * @param string $garrison As flair_clean_garrison() returns them.
 */
function flair_save_garrison($uid, $garrison)
{
    global $db;

    $db->update_query("users", array('flair_garrison' => $db->escape_string($garrison)), "uid = " . (int)$uid);
}

/**
 * Read the ID profile fields of members the page has no userfields row for.
 *
 * @param int $uid
 * @return array The userfields row, or an empty array.
 */
function flair_load_userfields($uid)
{
    global $db;

    $columns = array_filter(flair_id_columns());
    if(!$columns || (int)$uid <= 0)
    {
        return array();
    }

    // A field deleted since it was chosen has no column any more.
    foreach($columns as $key => $column)
    {
        if(!$db->field_exists($column, 'userfields'))
        {
            unset($columns[$key]);
        }
    }
    if(!$columns)
    {
        return array();
    }

    $row = $db->fetch_array($db->simple_select("userfields", implode(',', $columns), "ufid = " . (int)$uid));

    return $row ? $row : array();
}

// ---------------------------------------------------------------------------
// Granting and removing
// ---------------------------------------------------------------------------

/**
 * Who may grant and remove flair from the front end: a member of a group with the
 * permission, in any of their groups.
 *
 * @return bool
 */
function flair_viewer_can_manage()
{
    global $mybb;

    return $mybb->user['uid'] > 0 && !empty($mybb->usergroup['canmanageflair']);
}

/**
 * Split a list of usernames, one per line or separated by commas, and look them up.
 *
 * The grant forms' member chooser posts the members it has picked comma-separated - MyBB
 * refuses a comma in a username - and without JavaScript the same box takes them typed.
 *
 * @param string $text
 * @return array 'found' => uid => username (as the board has it), 'missing' => usernames
 */
function flair_resolve_usernames($text)
{
    global $db;

    $names = array();
    foreach(preg_split('/[\r\n,]+/', (string)$text) as $name)
    {
        $name = trim($name);
        if($name !== '')
        {
            $names[my_strtolower($name)] = $name;
        }
    }

    $found = array();
    $missing = array();
    if(!$names)
    {
        return array('found' => $found, 'missing' => $missing);
    }

    $escaped = array();
    foreach($names as $name)
    {
        $escaped[] = "'" . $db->escape_string($name) . "'";
    }

    $matched = array();
    $query = $db->simple_select("users", "uid, username", "username IN (" . implode(',', $escaped) . ")");
    while($user = $db->fetch_array($query))
    {
        $found[(int)$user['uid']] = $user['username'];
        $matched[my_strtolower($user['username'])] = true;
    }

    foreach($names as $lower => $name)
    {
        if(!isset($matched[$lower]))
        {
            $missing[] = $name;
        }
    }

    return array('found' => $found, 'missing' => $missing);
}

/**
 * Grant a flair type to members.
 *
 * A member who already holds it is left as they are: the unique key on (uid, ftid)
 * refuses the second row, so two grants at once cannot give anyone it twice either.
 *
 * @param int $ftid
 * @param array $members uid => username
 * @param int $earned YYYYMM
 * @param string $note
 * @param int $granted_by
 * @return array 'granted' => uid => username, 'held' => uid => username
 */
function flair_grant($ftid, array $members, $earned, $note, $granted_by)
{
    global $db;

    $granted = array();
    $held = array();

    foreach($members as $uid => $username)
    {
        $db->write_query("INSERT IGNORE INTO " . TABLE_PREFIX . "flair_awards
            (ftid, uid, earned, note, granted_by, dateline)
            VALUES (" . (int)$ftid . ", " . (int)$uid . ", " . (int)$earned . ", '" . $db->escape_string($note) . "', " . (int)$granted_by . ", " . TIME_NOW . ")");

        if($db->affected_rows() > 0)
        {
            $granted[$uid] = $username;
        }
        else
        {
            $held[$uid] = $username;
        }
    }

    return array('granted' => $granted, 'held' => $held);
}

/**
 * Remove awards by id, only ever of one type when a type is given.
 *
 * @param array $aids
 * @param int $ftid 0 for any type.
 * @return int How many were removed.
 */
function flair_revoke(array $aids, $ftid = 0)
{
    global $db;

    $aids = array_filter(array_map('intval', $aids));
    if(!$aids)
    {
        return 0;
    }

    $where = "aid IN (" . implode(',', $aids) . ")";
    if((int)$ftid > 0)
    {
        $where .= " AND ftid = " . (int)$ftid;
    }

    $db->delete_query("flair_awards", $where);

    return (int)$db->affected_rows();
}

/**
 * The groups flair can be given to, by name: every usergroup but Guests, who have no
 * posts or profile to show it on.
 *
 * @return array gid => title, as the board has it (not escaped)
 */
function flair_grantable_groups()
{
    global $cache;

    $groups = array();
    foreach((array)$cache->read('usergroups') as $group)
    {
        $gid = (int)$group['gid'];
        if($gid > 1)
        {
            $groups[$gid] = $group['title'];
        }
    }

    return $groups;
}

/**
 * The groups chosen on a grant form, checked against the board's.
 *
 * @param array $gids As posted.
 * @return array gid => title
 */
function flair_resolve_groups(array $gids)
{
    $groups = flair_grantable_groups();

    $found = array();
    foreach($gids as $gid)
    {
        $gid = (int)$gid;
        if(isset($groups[$gid]))
        {
            $found[$gid] = $groups[$gid];
        }
    }

    return $found;
}

/**
 * Grant a flair type to groups, and so to everyone in them while they are.
 *
 * A group that already holds it is left as it is, as a member is by flair_grant().
 *
 * @param int $ftid
 * @param array $groups gid => title
 * @param int $earned YYYYMM
 * @param string $note
 * @param int $granted_by
 * @return array 'granted' => gid => title, 'held' => gid => title
 */
function flair_grant_groups($ftid, array $groups, $earned, $note, $granted_by)
{
    global $db;

    $granted = array();
    $held = array();

    foreach($groups as $gid => $title)
    {
        $db->write_query("INSERT IGNORE INTO " . TABLE_PREFIX . "flair_group_awards
            (ftid, gid, earned, note, granted_by, dateline)
            VALUES (" . (int)$ftid . ", " . (int)$gid . ", " . (int)$earned . ", '" . $db->escape_string($note) . "', " . (int)$granted_by . ", " . TIME_NOW . ")");

        if($db->affected_rows() > 0)
        {
            $granted[$gid] = $title;
        }
        else
        {
            $held[$gid] = $title;
        }
    }

    if($granted)
    {
        flair_rebuild_cache();
    }

    return array('granted' => $granted, 'held' => $held);
}

/**
 * Take flair from groups by group award id, only ever of one type when a type is given.
 *
 * @param array $gaids
 * @param int $ftid 0 for any type.
 * @return int How many were removed.
 */
function flair_revoke_groups(array $gaids, $ftid = 0)
{
    global $db;

    $gaids = array_filter(array_map('intval', $gaids));
    if(!$gaids)
    {
        return 0;
    }

    $where = "gaid IN (" . implode(',', $gaids) . ")";
    if((int)$ftid > 0)
    {
        $where .= " AND ftid = " . (int)$ftid;
    }

    $db->delete_query("flair_group_awards", $where);
    $removed = (int)$db->affected_rows();

    if($removed > 0)
    {
        flair_rebuild_cache();
    }

    return $removed;
}

/**
 * How many groups hold each type.
 *
 * @return array ftid => count
 */
function flair_group_holder_counts()
{
    $counts = array();
    $data = flair_cache();
    foreach($data['groups'] as $awards)
    {
        foreach($awards as $award)
        {
            $ftid = (int)$award['ftid'];
            $counts[$ftid] = isset($counts[$ftid]) ? $counts[$ftid] + 1 : 1;
        }
    }

    return $counts;
}

/**
 * The groups that hold a type, by name.
 *
 * @param int $ftid
 * @return array Group award rows with title (null for a group since deleted) and
 *               granted_by_name
 */
function flair_type_group_holders($ftid)
{
    global $db;

    $groups = flair_grantable_groups();

    $holders = array();
    $query = $db->query("
        SELECT a.gaid, a.gid, a.earned, a.note, a.granted_by, a.dateline, g.username AS granted_by_name
        FROM " . TABLE_PREFIX . "flair_group_awards a
        LEFT JOIN " . TABLE_PREFIX . "users g ON (g.uid = a.granted_by)
        WHERE a.ftid = " . (int)$ftid . "
        ORDER BY a.gaid ASC
    ");
    while($row = $db->fetch_array($query))
    {
        $row['title'] = isset($groups[(int)$row['gid']]) ? $groups[(int)$row['gid']] : null;
        $holders[] = $row;
    }

    usort($holders, function($a, $b)
    {
        return strcasecmp((string)$a['title'], (string)$b['title']);
    });

    return $holders;
}

/**
 * How many members hold each type.
 *
 * @return array ftid => count
 */
function flair_holder_counts()
{
    global $db;

    $counts = array();
    $query = $db->simple_select("flair_awards", "ftid, COUNT(*) AS holders", "", array('group_by' => 'ftid'));
    while($row = $db->fetch_array($query))
    {
        $counts[(int)$row['ftid']] = (int)$row['holders'];
    }

    return $counts;
}

/**
 * The members who hold a type, most recently earned first.
 *
 * @param int $ftid
 * @return array Award rows with username and granted_by_name
 */
function flair_type_holders($ftid)
{
    global $db;

    $holders = array();
    $query = $db->query("
        SELECT a.aid, a.uid, a.earned, a.note, a.granted_by, a.dateline,
               u.username, g.username AS granted_by_name
        FROM " . TABLE_PREFIX . "flair_awards a
        LEFT JOIN " . TABLE_PREFIX . "users u ON (u.uid = a.uid)
        LEFT JOIN " . TABLE_PREFIX . "users g ON (g.uid = a.granted_by)
        WHERE a.ftid = " . (int)$ftid . "
        ORDER BY a.earned DESC, u.username ASC
    ");
    while($row = $db->fetch_array($query))
    {
        $holders[] = $row;
    }

    return $holders;
}

/**
 * Load the plugin's front-end language strings, once.
 */
function flair_load_language()
{
    global $lang;

    if(!isset($lang->flair_date_format))
    {
        // Forced to the front end's file: from the Admin CP, load() looks in admin/.
        $lang->load('flair', true);
    }
}
