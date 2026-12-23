# Working on this repo

## Layout

- `plugin/` is the source of truth for the plugin. Nothing is edited inside `test-forum/`.
  It mirrors a MyBB forum root, which is how MyBB expects a plugin package to be laid out.
  Deploying to real hosting is copying the contents of `plugin/` over the forum's root
  directory, and `scripts/deploy.sh` does exactly that. Anything that must not be uploaded
  to a web root (docs, tooling) stays out of `plugin/`.
  - `plugin/inc/plugins/flair.php` - plugin metadata, file-level hook registration,
    install/activate/deactivate/uninstall.
  - `plugin/inc/plugins/flair/inc/`:
    - `flair_hooks.php` - the only file loaded on every request;
    - `flair_functions.php` - core functions: the cache, awards, IDs, granting;
    - `flair_render.php` - builds the template variables;
    - `flair_manage.php` - the front-end grant page;
    - `flair_page.php` - a flair type's own page;
    - `flair_support.php` - the Admin CP's Support tab (credit, copyright, licence);
    - `flair_templates.php` - the templates and the template edits;
    - `flair_stylesheets.php`, `flair_install.php`, `flair_uninstall.php`.
  - `plugin/inc/plugins/flair/templates/` - templates as `.html` files, synced into the
    master template set on install/activate.
  - `plugin/inc/plugins/flair/stylesheets/flair.css` - the dog tag's CSS, synced into the
    master theme.
  - `plugin/inc/plugins/flair/upgrades/` - schema upgrades (see below).
  - `plugin/admin/modules/config/flair.php` - the Admin CP page, Configuration -> Flair.
  - `plugin/inc/languages/english/` - front-end and Admin CP language strings.
  - `plugin/jscripts/flair/flair.js` - the dog tag's script (opening it, the swing, the
    descriptions); `flair-members.js` - the member chooser; `flair-admin.css` - the Admin
    CP's CSS.
- `test-forum/` is a disposable MyBB tree (gitignored), built by `scripts/bootstrap.sh`.
- `tests/` is the Playwright end-to-end suite. `scripts/` holds the environment tooling.
- `BRIEF.md` and `reference/`, where a checkout has them (they are gitignored), are the
  original brief and the dog tag reference; `BRIEF-MOBILE.md` and `reference-mobile/` are
  the phone layout's (the compact badge on the avatar).
- The dog tag is the plugin's own: the theme repo, `../mybb-custom-theme`, only leaves
  slot comments where it hangs (`<!--flair-slot:post-->`, `<!--flair-slot:post-compact-->`,
  `<!--flair-slot:profile-->`) and lays out the post around it.

## Everyday commands

```bash
./scripts/bootstrap.sh          # bring the environment up (first run, or after a wipe)
./scripts/bootstrap.sh --fresh  # wipe test-forum/ and the database and rebuild
./scripts/deploy.sh             # push plugin/ changes into test-forum/
pnpm test                       # run the suite
pnpm test:ui                    # run it interactively
```

After changing anything under `plugin/`, run `./scripts/deploy.sh`. Some changes also need
the plugin re-activated and the baseline re-taken:

- a template;
- the stylesheet;
- anything in `flair_install()` or `flair_activate()`.

Re-take it from a restored database, so the last test run's leftovers aren't baked in:

```bash
./scripts/db-restore.sh && ./scripts/deploy.sh \
  && docker compose exec -T web php /dev/stdin < scripts/provision.php \
  && ./scripts/db-snapshot.sh
```

After changing the theme with `THEME_LOCAL_DIR` set, re-import it the same way:
`./scripts/db-restore.sh && ./scripts/install-theme.sh && ./scripts/db-snapshot.sh`.

## Things worth knowing

- The plugin has to run on PHP 7.4 (the garrison's host) and the latest 8.x, and CI runs
  the suite on both:
  - Write for 7.4: no `str_contains()`, `match`, `?->`, named arguments or other 8.x
    additions.
  - Write for 8's strictness. An undefined index or variable is a notice on 7.4, which
    MyBB ignores; on 8 it is a logged warning, and every test fails on a logged warning.
  - Run the suite on `PHP_VERSION=8.5` before calling a change done.
- **MyBB evaluates `postbit_avatar` before the `postbit` hook runs.** `{$post['flair']}`
  can't be shown there. It goes in `postbit`/`postbit_classic`. The profile
  is fine: `member_profile_start` runs before `member_profile_avatar` is evaluated.
- Every postbit renders `{$post['flair']}` once the template edit is in, including the ones
  the `postbit` hook doesn't run for (previews, PMs, announcements). Those get `''` from
  `flair_postbit_empty()`; a new kind of postbit needs the same. The same goes for
  `flair_compact`.
- Every poster's flair on a page comes from one query (`flair_preload_posts()`). Never add
  a query per post. `preload.spec.ts` counts them on MyBB's debug page.
- The template edits mark what they add with `<!--flair-->` and revert by removing exactly
  that. They go after a theme's slot comment where there is one, and a template set that
  already has the variable is skipped (`flair_insert_into_template_sets()`). Never revert
  by removing the bare variable: that would strip a theme's own placement. Without a slot,
  a post's avatar is wrapped in `.flair-avatar`, an edit in two halves
  (`FLAIR_AVATAR_OPEN`, `FLAIR_AVATAR_CLOSE`), each reverted on its own. Importing or
  upgrading a theme re-applies them (`flair_admin_reapply_template_edits()`).
- `insert_query()`/`update_query()` quote values but don't escape them. Every string from
  input or from board data goes through `$db->escape_string()`.
- Templates are eval'd strings with no logic:
  - Anything conditional or repeated is built in PHP (`flair_render.php`) and handed over
    as a variable.
  - Every such variable is already escaped with `htmlspecialchars_uni()`.
  - Colours and images are checked again on output, not only when saved.
  - Scripts go in `jscripts/flair/`, never in a template: a template is a PHP
    double-quoted string. `flair_add_script()` adds the dog tag's script and fonts to
    `headerinclude` on threads and profiles.
- `get_profile_link()` returns HTML (`&amp;`): don't escape it again.
- Front-end CSS goes in `flair.css`, never in a `<style>` block in a template, so a theme
  can override it. Every rule is scoped to `.flair`. Admin CP CSS goes in
  `jscripts/flair/flair-admin.css`, linked through `$page->extra_header`.
- Hooks are registered at file level in `flair.php` (and `flair_register_hooks()`), never
  in `flair_activate()`, which runs once.
- In the Admin CP, `verify_post_check()` returns false rather than stopping the page, so an
  action link (activate, deactivate) must act on its result. Tests follow action links with
  `followAdminActionLink()`, because a typed `goto()` sends the wrong `Sec-Fetch-Site` and
  would be refused whatever its key.
- The flair datacache holds categories, types (without their `page`) and group awards, not
  members' awards. Rebuild it (`flair_rebuild_cache()`) after changing any of them;
  `flair_grant_groups()` and `flair_revoke_groups()` do. Tests that change the tables
  directly call `rebuildFlairCache()` (`grantGroup()` does).
- A member's garrison letters are `users.flair_garrison`, which every post and profile row
  already carries. `flair_unit_line()` puts them in the unit line. The per-test reset
  doesn't cover the column.
- A member's group flair comes from their `usergroup` and `additionalgroups`, which every
  post and profile row already carries (`flair_member_groups()`). It costs no query.
- Never name a form field `page` (or any other name in `MyBB::$clean_variables`). MyBB
  cleans it as a page number, and on PHP 8 a string starting with a space or `(` becomes
  `0`. The type form's page is `flair_page` for that reason.
- Schema changes go in a new file in `upgrades/` (`0001_something.php`, returning a
  closure that takes `$db`). Once released, never edit the `CREATE TABLE`s in
  `flair_install.php`. Guard every step in an upgrade so it can run twice. Add a table an
  upgrade creates to `flair_plugin_tables()`, so uninstall drops it.
- The suite has two Playwright projects: `chromium` (desktop) and `phone` (390 by 844, touch),
  which runs only `*.phone.spec.ts`. `pnpm test` runs both; `--project=phone` runs one.
- The suite holds a lock (`.devenv/suite.lock`) while it runs. Never delete it. Never run
  `db-restore.sh`, `db-snapshot.sh` or `provision.php` while a run holds it: each one pulls
  the database out from under the run.
- A test that changes something the per-test reset doesn't cover (a users row, a setting,
  a template) puts it back in a `finally`, or with `withSettings()`.
- Uninstalling deletes every copy of the flair templates, a theme's own included, and its
  edits; the slot comments stay, since they are the theme's. Installing and activating
  again brings the dog tag back with nothing to re-import.
- `plugin/inc/plugins/flair/LICENSE` and `NOTICE` are copies of the root ones, shipped with
  the plugin. `plugin-setup.spec.ts` fails if they drift, or if the Support tab's copyright
  line (`FLAIR_LICENCE_MYCODE`) stops matching NOTICE.

## Code style

PHP follows the surrounding code:

- four-space indents, and braces on their own lines;
- `if(`/`foreach(` with no space;
- `array()` rather than `[]`;
- double-quoted SQL with `TABLE_PREFIX`;
- the `IN_MYBB` guard at the top of every file;
- a docblock on every function naming the hook it is for.

Comments say why, in sentences. TypeScript is formatted by Prettier (`pnpm format`).
