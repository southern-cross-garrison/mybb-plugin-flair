<?php
/**
 * Provisions the MyBB test forum with everything the Flair plugin e2e suite needs: the
 * Legion ID and prefix profile fields, fixture members holding every mix of ID and flair
 * the brief names, a group allowed to grant flair, a thread they all post in, and the
 * plugin itself (installed and activated through MyBB's real plugin code path).
 *
 * Run inside the web container:  docker compose exec -T web php /dev/stdin < scripts/provision.php
 * Idempotent: safe to run repeatedly.
 */

define('IN_MYBB', 1);
define('MYBB_ROOT', '/var/www/html/');
define('THIS_SCRIPT', 'provision.php');
define('NO_ONLINE', 1);

require_once MYBB_ROOT . 'inc/init.php';

// Surface the failing query when something goes wrong during provisioning.
$mybb->dev_mode = 1;
// Loaded as global.php does. UserDataHandler's timezone check reads the timezone names
// from it, and on PHP 8 each one missing is a logged warning rather than a silent notice.
$lang->set_language($mybb->settings['bblanguage']);
$lang->load('global');
require_once MYBB_ROOT . 'inc/functions_user.php';
require_once MYBB_ROOT . 'inc/datahandlers/user.php';
require_once MYBB_ROOT . 'inc/datahandlers/post.php';

/** @var DB_MySQLi $db */
/** @var MyBB $mybb */
/** @var datacache $cache */
/** @var pluginSystem $plugins */

function out($msg) { echo "    " . $msg . "\n"; }
function fail($msg) { fwrite(STDERR, "PROVISION ERROR: " . $msg . "\n"); exit(1); }

// ---------------------------------------------------------------------------
// Board settings tuned for deterministic testing
// ---------------------------------------------------------------------------
$board_settings = array(
    'dateformat'         => 'Y-m-d',
    'timeformat'         => 'H:i',
    // Remove the anti-flood and anti-bot friction that makes UI tests flaky.
    'postfloodcheck'     => '0',
    'postfloodsecs'      => '0',
    'searchfloodtime'    => '0',
    'failedlogincount'   => '0',
    'captchaimage'       => '0',
    'regtype'            => 'instant',
    'verifyemail'        => '0',
    'securityquestion'   => '0',
    'usereferrals'       => '0',
    // MyBB folds a member's back-to-back posts into one, which would fold the fixture
    // thread's replies by its author into its opening post.
    'postmergemins'      => '0',
    'minmessagelength'   => '1',
    'maxmessagelength'   => '0',
    'dstcorrection'      => '0',
    'timezoneoffset'     => '0',
    'relativetime'       => '0',
    // Send PHP/SQL errors to a file the e2e suite can assert on.
    'errorlogmedium'     => 'log',
    'errorloglocation'   => './cache/mybb_errors.log',
);
foreach ($board_settings as $name => $value) {
    $db->update_query('settings', array('value' => $db->escape_string($value)), "name = '" . $db->escape_string($name) . "'");
}
rebuild_settings();
out('board settings applied');

// ---------------------------------------------------------------------------
// Usergroups (cloned from "Registered" so every column gets a sane value)
// ---------------------------------------------------------------------------
function provision_usergroup($title)
{
    global $db, $cache;

    $existing = $db->fetch_array($db->simple_select('usergroups', 'gid', "title = '" . $db->escape_string($title) . "'"));
    if ($existing) {
        return (int)$existing['gid'];
    }

    $template = $db->fetch_array($db->simple_select('usergroups', '*', 'gid = 2'));
    unset($template['gid']);
    $template['title'] = $title;
    $template['type'] = 2; // user-assignable additional group
    $template['namestyle'] = '{username}';
    $template['usertitle'] = '';
    $template['isbannedgroup'] = 0;
    $template['candisplaygroup'] = 1;

    foreach ($template as $k => $v) {
        $template[$k] = $db->escape_string((string)$v);
    }

    $gid = (int)$db->insert_query('usergroups', $template);
    $cache->update_usergroups();
    return $gid;
}

$groups = array(
    // The garrison's committee: allowed to grant flair from the front end once the
    // plugin's permission column exists (set further down).
    'gec' => provision_usergroup('GEC'),
);
out('usergroups: ' . json_encode($groups));

// ---------------------------------------------------------------------------
// Forums
// ---------------------------------------------------------------------------
// MyBB's default install ships "My Category" (fid 1) and "My Forum" (fid 2).
$general_forum = $db->fetch_array($db->simple_select('forums', 'fid', "type = 'f'", array('order_by' => 'fid', 'limit' => 1)));
if (!$general_forum) {
    fail('the default install has no forum to post in');
}
$forums = array('general' => (int)$general_forum['fid']);
out('forums: ' . json_encode($forums));

// ---------------------------------------------------------------------------
// Profile fields: the Legion ID and the Legion prefix
// ---------------------------------------------------------------------------
/**
 * A plain text custom profile field, with its userfields column. Reused by name.
 *
 * @return int fid
 */
function provision_profile_field($name, $postbit)
{
    global $db, $cache;

    $existing = $db->fetch_array($db->simple_select('profilefields', 'fid', "name = '" . $db->escape_string($name) . "'"));
    if ($existing) {
        return (int)$existing['fid'];
    }

    $fid = (int)$db->insert_query('profilefields', array(
        'name' => $db->escape_string($name),
        'description' => $db->escape_string($name),
        'disporder' => 10,
        'type' => 'text',
        'regex' => '',
        'length' => 0,
        'maxlength' => 50,
        'required' => 0,
        'registration' => 0,
        'profile' => 1,
        'postbit' => (int)$postbit,
        'viewableby' => '-1',
        'editableby' => '-1',
        'postnum' => 0,
        'allowhtml' => 0,
        'allowmycode' => 0,
        'allowsmilies' => 0,
        'allowimgcode' => 0,
        'allowvideocode' => 0,
    ));
    $db->write_query("ALTER TABLE " . TABLE_PREFIX . "userfields ADD fid{$fid} TEXT");
    $cache->update_profilefields();

    return $fid;
}

$profile_fields = array(
    // Shown on the postbit, as on the garrison's board: the theme hides its chip, since the
    // ID is on the dog tag instead.
    'legion_id' => provision_profile_field('Legion ID', 1),
    // Kept up to date from the Legion's records by the events plugin on the real board.
    'legion_prefix' => provision_profile_field('Legion Prefix', 0),
);
out('profile fields: ' . json_encode($profile_fields));

// ---------------------------------------------------------------------------
// Fixture users
// ---------------------------------------------------------------------------
$FIXTURE_PASSWORD = 'testpass123';

// What each member has on their profile. The ID is typed several ways on purpose: the
// prefix field is what turns each into TK-nnnnn.
$users = array(
    // Eight honours, the reference's first post.
    'sam_tk' => array('usergroup' => 2, 'additionalgroups' => array(), 'legion_id' => 'TK41207', 'legion_prefix' => 'TK'),
    // Two honours.
    'jo_scout' => array('usergroup' => 2, 'additionalgroups' => array(), 'legion_id' => 'tk-66104', 'legion_prefix' => 'TK'),
    // Ten honours: six bars and +4.
    'max_ten' => array('usergroup' => 2, 'additionalgroups' => array(), 'legion_id' => '52310', 'legion_prefix' => 'TK'),
    // An ID and no honours: a plain linked tag.
    'new_trooper' => array('usergroup' => 2, 'additionalgroups' => array(), 'legion_id' => '90311', 'legion_prefix' => 'TK'),
    // Honours but no ID: named by username.
    'no_id' => array('usergroup' => 2, 'additionalgroups' => array(), 'legion_id' => '', 'legion_prefix' => ''),
    // Neither: nothing under the avatar.
    'plain' => array('usergroup' => 2, 'additionalgroups' => array(), 'legion_id' => '', 'legion_prefix' => ''),
    // In the GEC group, which may grant flair from the front end.
    'gec_member' => array('usergroup' => 2, 'additionalgroups' => array($groups['gec']), 'legion_id' => '', 'legion_prefix' => ''),
    // Members the grant tests grant to.
    'trooper1' => array('usergroup' => 2, 'additionalgroups' => array(), 'legion_id' => '', 'legion_prefix' => ''),
    'trooper2' => array('usergroup' => 2, 'additionalgroups' => array(), 'legion_id' => '', 'legion_prefix' => ''),
);

$user_ids = array();
foreach ($users as $username => $spec) {
    $existing = $db->fetch_array($db->simple_select('users', 'uid', "username = '" . $db->escape_string($username) . "'"));
    if ($existing) {
        $uid = (int)$existing['uid'];
    } else {
        $handler = new UserDataHandler('insert');
        $handler->set_data(array(
            'username' => $username,
            'password' => $FIXTURE_PASSWORD,
            'password2' => $FIXTURE_PASSWORD,
            'email' => $username . '@example.test',
            'email2' => $username . '@example.test',
            'usergroup' => 2,
            'regip' => '127.0.0.1',
            'lastip' => '127.0.0.1',
            'language' => '',
            'regdate' => TIME_NOW,
        ));
        if (!$handler->validate_user()) {
            fail("could not create user {$username}: " . implode('; ', $handler->get_friendly_errors()));
        }
        $info = $handler->insert_user();
        $uid = (int)$info['uid'];
    }

    $db->update_query('users', array(
        'usergroup' => (int)$spec['usergroup'],
        'additionalgroups' => implode(',', $spec['additionalgroups']),
    ), 'uid = ' . $uid);

    if (!$db->fetch_array($db->simple_select('userfields', 'ufid', 'ufid = ' . $uid))) {
        $db->insert_query('userfields', array('ufid' => $uid));
    }
    $db->update_query('userfields', array(
        'fid' . $profile_fields['legion_id'] => $db->escape_string($spec['legion_id']),
        'fid' . $profile_fields['legion_prefix'] => $db->escape_string($spec['legion_prefix']),
    ), 'ufid = ' . $uid);

    $user_ids[$username] = $uid;
}

// The administrator has an ID too, so the Admin CP and the grant page have one to show.
$admin = $db->fetch_array($db->simple_select('users', 'uid', "username = 'admin'"));
$user_ids['admin'] = (int)$admin['uid'];
out('users: ' . json_encode($user_ids));

// ---------------------------------------------------------------------------
// A thread they all post in
// ---------------------------------------------------------------------------

/**
 * A thread posted through MyBB's own post handler, so its forum, thread and user counts
 * are what posting it from the front end would have made them. Reused by subject.
 *
 * @return array tid, and pids in posting order
 */
function provision_thread($subject, $fid, $author, array $replies)
{
    global $db, $user_ids;

    $existing = $db->fetch_array($db->simple_select('threads', 'tid', "subject = '" . $db->escape_string($subject) . "'"));
    if ($existing) {
        $tid = (int)$existing['tid'];
    } else {
        $handler = new PostDataHandler('insert');
        $handler->action = 'thread';
        $handler->admin_override = true;
        $handler->set_data(array(
            'fid' => (int)$fid,
            'subject' => $subject,
            'uid' => $user_ids[$author],
            'username' => $author,
            'message' => "The opening post of {$subject}, by {$author}.",
            'ipaddress' => '127.0.0.1',
            'prefix' => 0,
            'icon' => 0,
            'savedraft' => 0,
            'options' => array('signature' => 0, 'subscriptionmethod' => '', 'disablesmilies' => 0),
        ));
        if (!$handler->validate_thread()) {
            fail("could not post thread {$subject}: " . implode('; ', $handler->get_friendly_errors()));
        }
        $info = $handler->insert_thread();
        $tid = (int)$info['tid'];

        foreach ($replies as $index => $replier) {
            $handler = new PostDataHandler('insert');
            $handler->admin_override = true;
            $handler->set_data(array(
                'tid' => $tid,
                'fid' => (int)$fid,
                'subject' => "RE: {$subject}",
                'uid' => $user_ids[$replier],
                'username' => $replier,
                'message' => 'Reply ' . ($index + 1) . " to {$subject}, by {$replier}. Great hospital visit today, thanks to everyone who came out. Photos are up in the gallery thread.",
                'ipaddress' => '127.0.0.1',
                'icon' => 0,
                'savedraft' => 0,
                'options' => array('signature' => 0, 'subscriptionmethod' => '', 'disablesmilies' => 0),
            ));
            if (!$handler->validate_post()) {
                fail("could not reply to {$subject}: " . implode('; ', $handler->get_friendly_errors()));
            }
            $handler->insert_post();
        }
    }

    $pids = array();
    $query = $db->simple_select('posts', 'pid', 'tid = ' . $tid, array('order_by' => 'dateline, pid'));
    while ($pid = $db->fetch_field($query, 'pid')) {
        $pids[] = (int)$pid;
    }

    return array('tid' => $tid, 'pids' => $pids);
}

$threads = array(
    // One post each, in this order, so each spec can find a member's post by index.
    'main' => provision_thread('Flair Test Thread', $forums['general'], 'sam_tk', array('jo_scout', 'new_trooper', 'max_ten', 'no_id', 'plain', 'sam_tk')),
);
out('threads: ' . json_encode($threads));

// ---------------------------------------------------------------------------
// Install + activate plugins through MyBB's real plugin code path
// ---------------------------------------------------------------------------
/**
 * @param string $codename  the plugin's file/function prefix
 * @param string $missing   what to tell the operator when the file isn't there
 */
function provision_activate_plugin($codename, $missing)
{
    // A plugin file's top level is where MyBB plugins register their hooks, and it runs in
    // whatever scope requires it - here, this function's. Smart Thread Link calls
    // $plugins->add_hook() straight out of file scope, so without these the include fatals
    // on a null $plugins.
    global $plugins, $mybb, $db, $cache, $lang;

    $plugin_file = MYBB_ROOT . "inc/plugins/{$codename}.php";
    if (!file_exists($plugin_file)) {
        fail("{$codename} plugin file missing at {$plugin_file} - {$missing}");
    }
    require_once $plugin_file;

    if (function_exists($codename . '_install') && !(function_exists($codename . '_is_installed') && call_user_func($codename . '_is_installed'))) {
        call_user_func($codename . '_install');
        out("{$codename} plugin installed");
    }
    if (function_exists($codename . '_activate')) {
        call_user_func($codename . '_activate');
        out("{$codename} plugin activated");
    }

    $plugin_cache = $cache->read('plugins');
    $active = isset($plugin_cache['active']) ? $plugin_cache['active'] : array();
    $active[$codename] = $codename;
    $cache->update('plugins', array('active' => $active));
}

// Smart Thread Link supplies {$thread['smartlink']}, which is what the garrison theme's
// thread listings link with. Without it every thread subject in a forum renders as
// <a href="">, and the suite cannot reach a thread from its forum.
provision_activate_plugin('smartlink', 'run scripts/install-smartlink.sh');

provision_activate_plugin('flair', 'run scripts/deploy.sh');

// The settings were filled in on install by matching the field names; make sure.
$db->update_query('settings', array('value' => (string)$profile_fields['legion_id']), "name = 'flair_id_field'");
$db->update_query('settings', array('value' => (string)$profile_fields['legion_prefix']), "name = 'flair_prefix_field'");
rebuild_settings();

// The GEC may grant flair; the permission column only exists once the plugin does.
$db->update_query('usergroups', array('canmanageflair' => 1), 'gid = ' . (int)$groups['gec']);
$cache->update_usergroups();

// ---------------------------------------------------------------------------
// Flair types and awards: the reference's honours
// ---------------------------------------------------------------------------
require_once MYBB_ROOT . 'inc/plugins/flair/inc/flair_functions.php';

$categories = array();
$query = $db->simple_select('flair_categories', 'cid, slug');
while ($row = $db->fetch_array($query)) {
    $categories[$row['slug']] = (int)$row['cid'];
}

$type_specs = array(
    // name => category, description
    'Trooper of the Year 2025' => array('awards', 'Voted by garrison members as their trooper of the year.'),
    'Centurion' => array('awards', 'The top costume accuracy award for their stormtrooper armour.'),
    'Expert Infantry' => array('awards', 'The second-level costume accuracy award for their stormtrooper armour.'),
    '100 troops' => array('trooping', 'Reached 100 troops with the garrison.'),
    '10 troops' => array('trooping', 'Reached 10 troops with the garrison.'),
    'Hosting supporter 2025–26' => array('supporter', 'Donated to keep the forum and website online in 2025 and 2026.'),
    'Hosting supporter 2026' => array('supporter', 'Donated to keep the forum and website online in 2026.'),
    '10 years of service' => array('service', 'A member of the 501st Legion for ten years, since 2016.'),
    'Charity troop 2025' => array('events', "Trooped at the garrison's 2025 charity fundraiser."),
    'Convention crew 2026' => array('events', "Helped run the garrison's convention stand in 2026."),
    'Convention crew 2025' => array('events', "Helped run the garrison's convention stand in 2025."),
    'Parade crew 2025' => array('events', 'Marched with the garrison in the 2025 parade.'),
);

$types = array();
$order = 1;
foreach ($type_specs as $name => $spec) {
    $existing = $db->fetch_array($db->simple_select('flair_types', 'ftid', "name = '" . $db->escape_string($name) . "'"));
    if ($existing) {
        $types[$name] = (int)$existing['ftid'];
        continue;
    }
    $types[$name] = (int)$db->insert_query('flair_types', array(
        'cid' => $categories[$spec[0]],
        'name' => $db->escape_string($name),
        'description' => $db->escape_string($spec[1]),
        'image' => '',
        'disporder' => $order++,
        'active' => 1,
    ));
}
flair_rebuild_cache();

$award_specs = array(
    'sam_tk' => array(
        'Trooper of the Year 2025' => 202512, 'Centurion' => 202408, 'Expert Infantry' => 202305,
        '100 troops' => 202611, 'Hosting supporter 2025–26' => 202601, '10 years of service' => 202610,
        'Charity troop 2025' => 202509, 'Convention crew 2026' => 202606,
    ),
    'jo_scout' => array('10 troops' => 202602, 'Hosting supporter 2026' => 202601),
    'max_ten' => array(
        'Trooper of the Year 2025' => 202512, 'Centurion' => 202408, 'Expert Infantry' => 202305,
        '100 troops' => 202611, '10 troops' => 202302, 'Hosting supporter 2026' => 202601,
        '10 years of service' => 202610, 'Charity troop 2025' => 202509, 'Convention crew 2025' => 202506,
        'Parade crew 2025' => 202504,
    ),
    'no_id' => array('10 troops' => 202603),
);

$admin_uid = $user_ids['admin'];
foreach ($award_specs as $username => $awards) {
    foreach ($awards as $type_name => $earned) {
        $db->write_query("INSERT IGNORE INTO " . TABLE_PREFIX . "flair_awards (ftid, uid, earned, note, granted_by, dateline)
            VALUES (" . (int)$types[$type_name] . ", " . (int)$user_ids[$username] . ", " . (int)$earned . ", '', {$admin_uid}, " . TIME_NOW . ")");
    }
}
// One award with a note of its own, which replaces the type's description for its holder.
$db->update_query('flair_awards', array('note' => $db->escape_string('112 troops logged so far.')),
    'uid = ' . (int)$user_ids['sam_tk'] . ' AND ftid = ' . (int)$types['100 troops']);
out('flair types: ' . count($types));

// ---------------------------------------------------------------------------
// Emit the fixture map for the e2e suite
// ---------------------------------------------------------------------------
$fixtures = array(
    'password' => $FIXTURE_PASSWORD,
    'groups' => $groups,
    'forums' => $forums,
    'users' => $user_ids,
    'threads' => $threads,
    'profileFields' => $profile_fields,
    'categories' => $categories,
    'types' => $types,
);
file_put_contents(MYBB_ROOT . 'flair-fixtures.json', json_encode($fixtures, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
out('fixtures written to flair-fixtures.json');

echo "PROVISION OK\n";
