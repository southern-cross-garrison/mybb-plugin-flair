<?php
/**
 * MyBB Flair Plugin - front-end language strings
 */

// The flair on posts and profiles.
$l['flair_count_one'] = "1 HONOUR";
$l['flair_count_many'] = "{1} HONOURS";
$l['flair_label_one'] = "{1}, 1 honour";
$l['flair_label_many'] = "{1}, {2} honours";
$l['flair_show_honours'] = "Show honours";
$l['flair_hide_honours'] = "Hide honours";
$l['flair_more'] = "+{1}";
$l['flair_id_link_title'] = "Their 501st Legion page";

// "Nov 2026": the month earned, then the year.
$l['flair_date_format'] = "{1} {2}";
$l['flair_month_short_1'] = "Jan";
$l['flair_month_short_2'] = "Feb";
$l['flair_month_short_3'] = "Mar";
$l['flair_month_short_4'] = "Apr";
$l['flair_month_short_5'] = "May";
$l['flair_month_short_6'] = "Jun";
$l['flair_month_short_7'] = "Jul";
$l['flair_month_short_8'] = "Aug";
$l['flair_month_short_9'] = "Sep";
$l['flair_month_short_10'] = "Oct";
$l['flair_month_short_11'] = "Nov";
$l['flair_month_short_12'] = "Dec";

// The grant page.
$l['flair_manage'] = "Flair";
$l['flair_manage_title'] = "Grant Flair";
$l['flair_manage_desc'] = "Grant a flair type to members or whole groups, or take it away again.";
$l['flair_manage_type'] = "Flair type";
$l['flair_manage_type_pick'] = "Choose a flair type";
$l['flair_manage_usernames'] = "Members";
$l['flair_manage_usernames_desc'] = "Start typing a name and pick the member; add as many as you like.";
$l['flair_manage_usernames_placeholder'] = "Search for a member";
$l['flair_manage_groups'] = "Groups";
$l['flair_manage_groups_desc'] = "Everyone in a chosen group shows the flair for as long as they are in it. Hold Ctrl (Cmd on a Mac) to choose more than one.";
$l['flair_manage_group'] = "Group";
$l['flair_manage_group_holders'] = "Groups holding {1}";
$l['flair_manage_holders_none_but_groups'] = "No member holds this flair on their own; the groups above give it to their members.";
$l['flair_manage_earned'] = "Earned";
$l['flair_manage_earned_desc'] = "The month the members earned it.";
$l['flair_manage_month'] = "Month";
$l['flair_manage_year'] = "Year";
$l['flair_manage_note'] = "Note";
$l['flair_manage_note_desc'] = "Optional. Shown in place of the flair type's description for these members, for example \"112 troops logged so far\".";
$l['flair_manage_grant'] = "Grant Flair";
$l['flair_manage_holders'] = "Who holds {1}";
$l['flair_manage_holders_none'] = "Nobody holds this flair yet.";
$l['flair_manage_member'] = "Member";
$l['flair_manage_granted_by'] = "Granted by";
$l['flair_manage_remove'] = "Remove";
$l['flair_manage_remove_selected'] = "Remove Selected";
$l['flair_manage_show_holders'] = "Show holders";
$l['flair_manage_inactive'] = "(inactive)";

// Results.
$l['flair_manage_granted'] = "Granted to {1}.";
$l['flair_manage_already_held'] = "Already held by {1}, who were left as they were.";
$l['flair_manage_unknown_users'] = "There are no members called {1}.";
$l['flair_manage_removed'] = "Removed from {1} members.";
$l['flair_manage_removed_one'] = "Removed from 1 member.";
$l['flair_manage_granted_groups'] = "Granted to the groups {1}.";
$l['flair_manage_already_held_groups'] = "Already held by the groups {1}, which were left as they were.";
$l['flair_manage_removed_groups'] = "Removed from {1} groups.";
$l['flair_manage_removed_group_one'] = "Removed from 1 group.";

// Errors.
$l['flair_error_no_permission'] = "You do not have permission to grant flair.";
$l['flair_error_invalid_type'] = "Choose a flair type to grant.";
$l['flair_error_no_users'] = "Choose at least one member or group.";
$l['flair_error_invalid_date'] = "Choose the month and year the flair was earned.";
$l['flair_error_note_too_long'] = "A note can be at most 255 characters.";
$l['flair_error_nothing_selected'] = "Choose at least one member or group to remove the flair from.";

// A flair type's own page.
$l['flair_page_not_found'] = "That flair does not exist, or has no page.";

// The moderator log.
$l['flair_log_granted'] = "Granted flair \"{1}\" to {2}";
$l['flair_log_removed'] = "Removed flair \"{1}\" from {2} members";
$l['flair_log_granted_groups'] = "Granted flair \"{1}\" to the groups {2}";
$l['flair_log_removed_groups'] = "Removed flair \"{1}\" from {2} groups";
