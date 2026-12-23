# MyBB Flair Plugin

Honours for members, shown with every post and on their profile: awards, trooping
milestones, supporter years, years of service, event crews. Each member's flair sits under
their Legion ID, linked to their page on 501st.com.

## Concepts

- **Categories** group flair and give it its colour: Awards, Trooping, Supporter, Service
  and Events to start with. A category has a name, a colour, an order and can be made
  inactive.
- **Flair types** are the honours themselves: "Centurion", "100 troops", "Hosting supporter
  2026". A type has a name of up to 50 characters, a category, a description, an order, an
  optional image, an optional link, and can be made inactive.
- **Awards** are a type held by a member: the month and year they earned it, and an optional
  note ("112 troops logged so far") shown in place of the type's description for them. A
  member holds a type at most once.
- **Group awards** are a type held by a usergroup. Everyone in the group, as their primary
  group or an additional one, shows it for as long as they are in it: joining the group
  shows it, and leaving takes it away. A member who holds a type themselves and through a
  group shows it once, as their own, with their own month and note.

A member's flair is listed by category order, then by type order within a category, then
most recent first.

## Requirements

- MyBB 1.8 (tested on 1.8.41).
- PHP 7.4 or later.
- Custom profile fields for the Legion ID and the Legion prefix. The events plugin keeps
  the prefix up to date from the Legion's records.

## Installation

1. Upload the contents of the release zip to your forum's root directory. The zip's folders
   (`inc/`, `admin/`, `jscripts/`) line up with your forum's own.
2. In the Admin CP, go to Configuration -> Plugins and click **Install & Activate** beside
   Flair.
3. Under Configuration -> Settings -> Flair, check the two profile fields are the right ones.
   Installing picks fields named "TKID", "Legion ID" or "Legion ID (TKID)", and "Legion
   Prefix", if the board has them.

Installing creates the plugin's tables, settings, templates and stylesheet, and the five
starting categories, with no flair types. It also lets Administrators grant flair from the
front end (see [Who can grant](#who-can-grant)). Activating adds the flair, drawn as a dog
tag, to your themes' post and profile templates.

## Upgrading

Upload the new release over the old one, then deactivate and activate the plugin in
Configuration -> Plugins. Activating brings the database, templates, stylesheet and settings
up to date. Your categories, types and every member's flair are kept.

## Uninstalling

Deactivating takes the flair out of MyBB's templates and keeps everything else, so
activating again brings it all back.

Uninstalling removes everything:

- the tables, and so every award ever granted;
- the settings, the group permission and members' garrison letters;
- the templates, including any copy a theme has made of them, and the flair it added to
  your themes' templates;
- the stylesheet.

A theme's slot comments (see [For theme authors](#for-theme-authors)) stay, so installing
and activating again puts the dog tag straight back where it was.

## Managing flair

Everything is under Configuration -> Flair in the Admin CP.

- **Flair Types** lists every type, grouped by category, with how many members hold each,
  and how many groups (`3 + 1 group`).
  Change the order in the list and save it.
- **Adding or editing a type.** Give it a name, a category and, optionally, a description
  shown when a member's flair is opened. The image is optional: the SCG dog tag doesn't use
  it, but a theme that pictures flair can. It must be a path inside the forum
  (`images/flair/centurion.png`) or an http(s) URL.
- **Link.** A type's name can link somewhere wherever it is shown:
  - **Nowhere**, the default.
  - **Its own page on the forum**, at `misc.php?action=flair&ftid=N`. Write the page on
    the type's form in MyCode, as in a post: how it is earned, who gives it, a picture of
    the certificate with `[img]`. HTML is never allowed. The page shows the type's name,
    category and description above it. An inactive type's page isn't shown.
  - **A page on another site**, an http(s) URL, opened in a new tab.
- **Deactivating** a type, or its whole category, hides it on every member who holds it,
  and takes it off the grant pages. They keep it, and it comes back when you activate it
  again.
- **Deleting** a type deletes every award of it, members' and groups', too. The confirmation says how many
  members hold it. Deactivate it instead if you might want it back.
- **Categories** have a name, a short slug used in the HTML (`flair__item--trooping`), a
  colour in `#rrggbb` form, and an order. A category is deleted only once it has no types.

### Granting

**Grant Flair** grants one type to members, groups or both at once:

- **Members**: start typing a name and pick the member from MyBB's member chooser, as on
  the Send PM page. Add as many as you like. Without JavaScript the box takes usernames
  separated by commas.
- **Groups**: choose one or more usergroups. Everyone in them shows the flair while they
  are in them. Guests can't be chosen.
- choose the month and year it was earned;
- add a note if you want one.

If any username isn't a member, nothing is granted and the form comes back to be put
right. Members and groups who already hold the type are left as they are, with their date
and note unchanged.

The holders page (the count in the list, or **Holders** in a type's menu) lists the groups
holding a type, then the members, with when it was earned, the note, and who granted it.
Tick groups or members and **Remove Selected** to take it away.

### One member's flair

**Member's Flair** looks a member up by username and lists everything they hold. Change
any award's month, year or note, tick awards to remove them, or grant them another type.
Below it are the flair their groups give them, each linked to the holders page where it is
changed.
The same list is on the member's own page in the Admin CP (Users & Groups -> Users ->
edit), on the Flair tab, with a link here.

### A member's garrison letters

A tag's unit line starts with the board's own garrison (`SCG · 501ST`). To give a member of
another garrison their own letters (`RBG · 501ST`), fill in **Garrison letters** in either
place:

- **Member's Flair**, under Configuration -> Flair;
- the **Flair** tab of the member's own page (Users & Groups -> Users -> edit), saved with
  the rest of the page.

They are 2 to 5 letters or digits, saved in upper case. Leave the box empty to go back to
the board's. They replace what the **Unit line** setting has before its first `·`, or its
first word if it has no `·`; the rest of the line stays.

Everything done in the Admin CP is in the administrator log.

## Who can grant

Usergroups with **Can grant and remove flair** can grant and remove flair from the front
end, at `misc.php?action=flair_manage`, without the Admin CP. The page is linked from their
User CP menu, as **Flair**. Turn it on for a group under Users & Groups -> Groups -> edit ->
Miscellaneous. Installing turns it on for Administrators. The garrison gives it to the GEC.

The page grants and removes in the same way as the Admin CP, to members and to groups. It
can't create or change types or categories. Every grant and removal goes in the moderator
log.

## Settings

Under Configuration -> Settings -> Flair:

| Setting                     | Default                              | What it does                                                                                |
| --------------------------- | ------------------------------------ | ------------------------------------------------------------------------------------------- |
| ID profile field            | Found by name on install             | The profile field holding a member's Legion ID                                              |
| Legion prefix profile field | Found by name on install             | The profile field holding their Legion prefix (TK, DZ, SL...)                               |
| ID link                     | `https://www.501st.com/member/{id}/` | Where the ID links. `{id}` is the number from their ID. Only http(s) links are ever printed |
| Unit line                   | `SCG · 501ST`                        | The line under the ID                                                                       |

### How the ID is shown

| Prefix field | ID field             | Shown as             | Links with |
| ------------ | -------------------- | -------------------- | ---------- |
| `TK`         | `TK41207` or `41207` | `TK-41207`           | `41207`    |
| `TK`         | `0041207`            | `TK-41207`           | `41207`    |
| empty        | `tk-66104`           | `tk-66104`, as typed | `66104`    |
| empty        | `Sam`                | `Sam`, as typed      | `Sam`      |

A member with flair and no ID is shown by their username, linked to their profile. A member
with an ID and no flair gets the ID alone. A member with neither gets nothing.

## Styling and theming

The plugin draws flair as a dog tag: the ID and unit on a small tag with coloured bars,
which opens into the full list. Its templates, stylesheet (`flair.css`), script
(`jscripts/flair/flair.js`) and fonts all come with the plugin, so any theme gets it.

Activating adds the flair to every template set:

- `{$post['flair']}` to `postbit` and `postbit_classic`, after the theme's
  `<!--flair-slot:post-->` comment. A theme without one gets it under the avatar:
  `{$post['useravatar']}` is wrapped in a `<div class="flair-avatar">` with the flair at its
  foot. A theme that shows no avatar gets it after `{$post['user_details']}`;
- `{$post['flair_compact']}` after `<!--flair-slot:post-compact-->`, only where a theme has
  that slot;
- `{$memprofile['flair']}` after `<!--flair-slot:profile-->` in `member_profile_avatar` or
  `member_profile`, or else after `{$userstars}` in `member_profile`.

Importing a theme, adding a template set, and reverting or deleting one of those templates
all put the flair back straight away, so a theme upgrade needs nothing from you.

Restyle the dog tag by overriding `flair.css` under Templates & Style -> Themes, or change a
theme's copy of a template (in the Flair group under Templates & Style -> Templates). A
theme's copy is used in place of the plugin's.

### For theme authors

To say where the dog tag hangs, leave a slot comment and the plugin fills it on
activation:

| Slot                             | Put it in                    | Gets                       |
| -------------------------------- | ---------------------------- | -------------------------- |
| `<!--flair-slot:post-->`         | `postbit`, `postbit_classic` | `{$post['flair']}`         |
| `<!--flair-slot:post-compact-->` | `postbit`, `postbit_classic` | `{$post['flair_compact']}` |
| `<!--flair-slot:profile-->`      | `member_profile_avatar`      | `{$memprofile['flair']}`   |

A slot is an HTML comment, so a theme with slots works the same with the plugin
deactivated or never installed: nothing shows. The SCG theme puts its post slot beside the
avatar, its compact slot on the post header's avatar for phones, and hides the member's ID
profile field on a post that has a dog tag, since the tag shows it.

The compact tag is a small badge that follows the avatar in the flow and is drawn up 13px
over its bottom edge; a tap grows it into the same open tag. The SCG theme wraps the avatar
and the slot in one box, sized to the badge, and scales the avatar to the badge's width:

```html
<div class="post-avatar-compact">{$post['useravatar']}<!--flair-slot:post-compact--></div>
```

```css
.post-avatar-compact:has(.flair) {
	display: flex;
	flex-direction: column;
	width: max-content;
}
.post-avatar-compact:has(.flair) > div:not(.flair) {
	contain: inline-size;
}
.post-avatar-compact:has(.flair) .author_avatar img {
	width: 100%;
	height: auto;
	aspect-ratio: 1;
}
```

The variables, for a theme that places them itself:

| Variable                   | Where                                                                                 |
| -------------------------- | ------------------------------------------------------------------------------------- |
| `{$post['flair']}`         | Any postbit template evaluated after the `postbit` hook                               |
| `{$post['flair_compact']}` | The same flair a second time, as a badge on the avatar (the SCG theme's phone layout) |
| `{$memprofile['flair']}`   | `member_profile` and the templates it includes                                        |

**`postbit_avatar` can't show flair.** MyBB evaluates `postbit_avatar` before the
`postbit` hook runs, so `{$post['flair']}` is still empty there, and on PHP 8 it logs a
warning. Place it in `postbit` or `postbit_classic` beside `{$post['useravatar']}`
instead, as the SCG theme's slot is. The profile has no such problem: `member_profile_avatar`
is evaluated after the plugin has run.

**A theme that places the variables itself**, rather than leaving slots, gets PHP 8
warnings ("undefined array key") while the plugin is deactivated, because nothing sets
them. Use slots instead.

Previews, PMs and announcements are postbits too. They get the variables set to empty and
show no flair.

The templates are:

| Template                 | Used for                                       |
| ------------------------ | ---------------------------------------------- |
| `flair_postbit`          | A member with flair, on a post                 |
| `flair_postbit_idonly`   | A member with an ID and no flair, on a post    |
| `flair_profile`          | A member with flair, on their profile          |
| `flair_profile_idonly`   | A member with an ID and no flair, on a profile |
| `flair_item_bar`         | One bar, for the closed view                   |
| `flair_item_bar_image`   | One bar, for a type with an image              |
| `flair_item_row`         | One row of the list                            |
| `flair_page`             | A flair type's own page                        |
| `flair_page_description` | The type's description, on its page            |

The wrapper templates get `$flair`:

| Key           | Holds                                                                                                   |
| ------------- | ------------------------------------------------------------------------------------------------------- |
| `id`          | The ID as shown (`TK-41207`), or the username                                                           |
| `id_url`      | Where it links                                                                                          |
| `id_kind`     | `id` or `name`                                                                                          |
| `unit`        | The unit line                                                                                           |
| `count`       | How many honours                                                                                        |
| `count_label` | `8 honours`                                                                                             |
| `label`       | `TK-41207, 8 honours`, for an `aria-label`                                                              |
| `bars`        | Up to 8 bars; with 9 or more, 6 bars and `more` (`compact`: up to 6; with 7 or more, 5 bars and `more`) |
| `more`        | `+4`, or empty                                                                                          |
| `rows`        | Every honour, as `flair_item_row`s                                                                      |
| `uid_key`     | A unique id for the element (`flair-12`, `flair-12-compact`)                                            |
| `layout`      | `main` or `compact`                                                                                     |

The item templates get `$flair_item`:

| Key           | Holds                                            |
| ------------- | ------------------------------------------------ |
| `name`        | The type's name                                  |
| `category`    | The category's slug                              |
| `colour`      | The category's colour                            |
| `date`        | `Dec 2025`                                       |
| `description` | The award's note, or else the type's description |
| `image`       | The image's URL, or empty                        |
| `url`         | Where the type links, or empty                   |
| `link_open`   | `<a class="flair__link" href="...">`, or empty   |
| `link_close`  | `</a>`, or empty                                 |

Put `{$flair_item['link_open']}` and `{$flair_item['link_close']}` around whatever should
link, usually the name. Both are empty for a type that links nowhere, so one template
serves both. An external link carries `target="_blank" rel="noopener"`.

Every value is already escaped for HTML.

## Removing content

Deleting a member deletes their flair. Deleting a usergroup deletes the flair it held.

## Database tables

| Table                   | Holds                                    |
| ----------------------- | ---------------------------------------- |
| `flair_categories`      | The categories                           |
| `flair_types`           | The flair types                          |
| `flair_awards`          | Which member holds which type, and since |
| `flair_group_awards`    | Which group holds which type, and since  |
| `flair_schema_upgrades` | Which schema upgrades the board has had  |

The plugin also adds a `canmanageflair` column to `usergroups`. A type's link and page are
the `link_type`, `link_url` and `page` columns of `flair_types`.

## License

Apache License 2.0 - see LICENSE and NOTICE, both in `inc/plugins/flair/`. Configuration
-> Flair -> Support in the Admin CP says who made the plugin, where to report a problem,
and its copyright and licence.
