<?php
/**
 * MyBB Flair Plugin - Support tab in the Admin CP
 *
 * A short credit and where to get help, then the copyright and licence - the same things
 * the NOTICE file beside the plugin says, written for a page rather than for a text file
 * wrapped at 80 columns. Laid out as the Events plugin's Support tab is.
 */

if(!defined("IN_MYBB"))
{
    die("Direct initialization of this file is not allowed.");
}

/**
 * The tab, as MyCode. NOTICE stays plain text - it is the file a redistributed copy
 * carries, and has to read properly outside the board - so it is not parsed here.
 * plugin-setup.spec.ts checks the copyright line below still matches it.
 */
define('FLAIR_SUPPORT_MYCODE', <<<'MYCODE'
[size=large][b]Flair[/b][/size] {version}

Created by [url=https://www.501st.com/member/33151/][b]Kevin Brown (TK-33151)[/b][/url] of the [url=https://www.501scg.org/]Southern Cross Garrison[/url], 501st Legion.

[size=medium][b]Documentation:[/b] [url=https://github.com/southern-cross-garrison/mybb-plugin-flair/blob/main/PLUGIN.md]PLUGIN.md on GitHub[/url][/size]

[b]Found a bug or have an idea?[/b] [url=https://github.com/southern-cross-garrison/mybb-plugin-flair/issues]Open an issue on GitHub[/url].
[b]Source code:[/b] [url=https://github.com/southern-cross-garrison/mybb-plugin-flair]github.com/southern-cross-garrison/mybb-plugin-flair[/url]
MYCODE
);

define('FLAIR_LICENCE_MYCODE', <<<'MYCODE'
Copyright 2026 Kevin Brown (TK-33151)

Licensed under the [url=http://www.apache.org/licenses/LICENSE-2.0]Apache License, Version 2.0[/url]. A copy is in [b]inc/plugins/flair/LICENSE[/b], with the attribution notice in [b]inc/plugins/flair/NOTICE[/b]; a redistributed copy of the plugin has to keep both.

Unless required by applicable law or agreed to in writing, the plugin is distributed on an "AS IS" BASIS, WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
MYCODE
);

function flair_admin_support()
{
    global $lang;

    $info = function_exists('flair_info') ? flair_info() : array();
    $version = isset($info['version']) ? 'v' . $info['version'] : '';

    $table = new Table;
    $table->construct_cell('<div class="flair-admin-support">' . flair_support_mycode(str_replace('{version}', $version, FLAIR_SUPPORT_MYCODE)) . '</div>');
    $table->construct_row();
    $table->output($lang->flair_support);

    $table = new Table;
    $table->construct_cell('<div class="flair-admin-licence">' . flair_support_mycode(FLAIR_LICENCE_MYCODE) . '</div>');
    $table->construct_row();
    $table->output($lang->flair_licence);
}

/**
 * @param string $mycode
 * @return string HTML
 */
function flair_support_mycode($mycode)
{
    require_once MYBB_ROOT . "inc/class_parser.php";
    $parser = new postParser;

    return $parser->parse_message($mycode, array(
        // Passed as 0 rather than left out: parse_message() reads the key directly.
        'allow_html'    => 0,
        'allow_mycode'  => 1,
        'allow_smilies' => 0,
        'allow_imgcode' => 0,
        'nl2br'         => 1,
    ));
}
