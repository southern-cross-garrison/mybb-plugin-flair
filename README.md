# MyBB Flair plugin

Honours for members of a MyBB 1.8 forum (awards, trooping milestones, supporter years,
service, event crews), shown under their Legion ID with every post and on their profile.
Administrators define the flair and grant it in the Admin CP; the groups they choose (the
GEC) can also grant it from the front end. See [PLUGIN.md](PLUGIN.md) for what the plugin
does. This file covers the development environment and the test suite.

The plugin draws the flair as a dog tag: its templates, stylesheet, script and fonts are
all its own, so installing puts the dog tag on the board and uninstalling takes it all
away. The garrison's theme, `mybb-custom-theme`, only marks where it hangs.

## Quick start

Requires Docker and pnpm 12+, which fetches the Node version the project pins.

```bash
pnpm install
pnpm exec playwright install chromium
./scripts/bootstrap.sh     # ~2 minutes on a cold start
pnpm test
```

`bootstrap.sh` does all of this:

- downloads the pinned MyBB release into `test-forum/`;
- starts the containers and runs MyBB's installer non-interactively;
- deploys the plugin;
- imports the garrison's custom theme and the Smart Thread Link plugin it depends on;
- provisions the fixtures;
- takes a database snapshot the suite resets to.

When it finishes:

|            |                                                                                |
| ---------- | ------------------------------------------------------------------------------ |
| Forum      | <http://localhost:8100>                                                        |
| Admin CP   | <http://localhost:8100/admin/> - `admin` / `adminpass123`                      |
| Database   | `localhost:3327` - `mybb` / `mybbpassword`                                     |
| phpMyAdmin | `docker compose --profile tools up -d phpmyadmin` then <http://localhost:8101> |

These ports differ from the events plugin's (8080/3307/8081) and the reactions plugin's
(8090/3317/8091), so all three environments can run side by side. If they clash with
something else, change them in `.env` (copy `.env.example`).

## Development loop

```bash
./scripts/deploy.sh                  # copy plugin/ into test-forum/
pnpm test                            # whole suite, about two minutes
pnpm test theme-dogtag               # one spec
pnpm test:ui                         # interactive
pnpm exec playwright test --headed --debug -g "pixel match"
```

`plugin/` is the source of truth. Nothing is edited directly inside `test-forum/`.

Templates and CSS are files in the repo but live in the database at runtime, so a plain
`deploy.sh` isn't enough after changing:

- a template;
- the stylesheet;
- anything in `flair_install()` or `flair_activate()`.

The plugin needs re-activating and the baseline snapshot refreshing. Restore first, so the
snapshot doesn't pick up whatever the last test run left behind:

```bash
./scripts/db-restore.sh
./scripts/deploy.sh
docker compose exec -T web php /dev/stdin < scripts/provision.php
./scripts/db-snapshot.sh
```

If the environment gets into a strange state, `./scripts/bootstrap.sh --fresh` rebuilds it
from nothing.

## PHP versions

The plugin supports PHP 7.4 (what the garrison's host runs) through the latest 8.x. The web
container runs 7.4 unless `PHP_VERSION` says otherwise, in `.env` or on the command line:

```bash
PHP_VERSION=8.5 ./scripts/bootstrap.sh
pnpm test
```

Each version builds its own image (`mybb-flair-web:php<version>`). Run the suite on 8.x
before calling a change done. MyBB ignores notices, so on 7.4 an undefined variable in a
template is silent. On 8 it is a logged warning, and every test fails on a logged warning.

## The custom theme

The test forum runs the garrison's live theme rather than MyBB's default, so the suite
tests the dog tag in the layout it actually hangs in. `output.spec.ts` switches members to
MyBB's default theme, to test the dog tag where a theme has made no room for it.

The theme comes from [southern-cross-garrison/mybb-custom-theme][theme], pinned to a commit
by `THEME_REF` in [scripts/env.sh](scripts/env.sh). It is imported through MyBB's own ACP
import code path.

**To work on the theme's side of it** (the slots and the post layout), point
`THEME_LOCAL_DIR` (in `.env`) at a checkout of the theme and re-import. That imports the
checkout as it stands, uncommitted changes included:

```bash
echo 'THEME_LOCAL_DIR=../mybb-custom-theme' >> .env
./scripts/db-restore.sh && ./scripts/install-theme.sh && ./scripts/db-snapshot.sh
```

**Until the theme's slots are pushed to the theme repo and `THEME_REF` bumped to that
commit**, `theme-dogtag.spec.ts` only passes with `THEME_LOCAL_DIR` set, and CI can't run
it.

The theme links threads with `{$thread['smartlink']}`, a variable from the [Smart Thread
Link][smartlink] plugin, so `scripts/install-smartlink.sh` installs that too, pinned by
`SMARTLINK_REF`.

[theme]: https://github.com/southern-cross-garrison/mybb-custom-theme
[smartlink]: https://github.com/southern-cross-garrison/mybb-plugin-smartlink

## How the plugin gets into a post

The flair is `{$post['flair']}`. On activation (and reversed on deactivation), a template
edit adds it to `postbit` and `postbit_classic`, and `{$memprofile['flair']}` to the
profile. Where a theme has left a slot comment the edit goes straight after it:

| Slot                             | Template                     | Gets                       |
| -------------------------------- | ---------------------------- | -------------------------- |
| `<!--flair-slot:post-->`         | `postbit`, `postbit_classic` | `{$post['flair']}`         |
| `<!--flair-slot:post-compact-->` | `postbit`, `postbit_classic` | `{$post['flair_compact']}` |
| `<!--flair-slot:profile-->`      | `member_profile_avatar`      | `{$memprofile['flair']}`   |

Without a slot it goes after `{$post['user_details']}` (or the avatar), and after
`{$userstars}` on the profile. The compact copy is only placed at its slot.

The SCG theme's post slot is beside the avatar in `postbit` rather than in
`postbit_avatar`. MyBB evaluates `postbit_avatar` before the `postbit` hook runs, so the
variable doesn't exist there yet. Its compact slot is in the post's header, for phones.

The dog tag's script (`jscripts/flair/flair.js`) and its fonts are added to the page's
`headerinclude` on threads and profiles only.

All posters' flair is read in one query per page (`flair_preload_posts()`): the posters
come from the posts table in a subquery, joined to their awards.

## How the suite works

`tests/e2e/` drives a real browser against a real MyBB install. There is no mocking.

**Isolation.** The suite runs single-worker against one MyBB instance. Global setup restores
the provisioned database snapshot and caches a login for each fixture user. Before each test
the flair tables, members' profile fields, the groups' grant permission and the flair cache
are put back as provisioned, and the admin and moderator logs are emptied.

**Warnings fail tests.** The board logs PHP warnings and SQL errors rather than showing
them, and every test fails if anything was logged while it ran (`tests/helpers/fixtures.ts`).
A page can look right and still have raised one.

**Fixtures.** `scripts/provision.php` creates the users, the Legion ID and Legion Prefix
profile fields, a GEC group, twelve flair types and "Flair Test Thread". It writes
`test-forum/flair-fixtures.json` with their ids:

| User                   | Legion ID / prefix | Flair                                          |
| ---------------------- | ------------------ | ---------------------------------------------- |
| `admin`                |                    | Admin CP access                                |
| `sam_tk`               | `TK41207` / `TK`   | 8 honours: the reference dog tag               |
| `jo_scout`             | `tk-66104` / `TK`  | 2                                              |
| `max_ten`              | `52310` / `TK`     | 10: six bars and `+4`                          |
| `new_trooper`          | `90311` / `TK`     | None: the ID alone                             |
| `no_id`                |                    | 1: shown by username                           |
| `plain`                |                    | None: nothing at all                           |
| `gec_member`           |                    | In the GEC, which can grant from the front end |
| `trooper1`, `trooper2` |                    | None: members to grant to                      |

The thread's posts are, in order, by `sam_tk`, `jo_scout`, `new_trooper`, `max_ten`,
`no_id`, `plain` and `sam_tk` again. All users share the password `testpass123`.

## What is covered

| Spec             | Covers                                                                                                                                          |
| ---------------- | ----------------------------------------------------------------------------------------------------------------------------------------------- |
| `plugin-setup`   | Template edits applied once at the theme's slots, deactivating, uninstall leaving nothing, reinstalling, the licence and the Support tab        |
| `admin-flair`    | Categories and types in the Admin CP: adding, the checks, editing, deactivating, ordering, deleting (with its holder count), the admin log      |
| `admin-grant`    | Granting to several members, unknown names stopping the batch, already-held, holders and removal, the member page, the user edit tab            |
| `frontend-grant` | Who has the grant page and its User CP link, the group permission in the Admin CP, granting, removing, the moderator log, the post key          |
| `output`         | The dog tag on MyBB's default theme: order, notes, 8 bars or 6 and a count, the three cases, the ID settings, profiles, a theme's own templates |
| `escaping`       | Markup in names, descriptions, notes, category names, the ID field and unit line, everywhere they appear; bad colours, images and links         |
| `preload`        | One query for every poster's flair on a thread, and on a profile                                                                                |
| `theme-dogtag`   | The brief's acceptance checks 1-8 for the dog tag, at 1200px and 390px, and on a touch screen                                                   |
| `health`         | Every page the plugin touches, front end and Admin CP, on both themes, renders without a logged warning                                         |

## Continuous integration

`.github/workflows/e2e.yml` runs the suite on every push and pull request, once on PHP 7.4
and once on 8.5, after linting every PHP file in `plugin/` and `scripts/`. It needs a
`THEME_TOKEN` secret: a fine-grained PAT with read-only Contents access to
`mybb-custom-theme` and `mybb-plugin-smartlink`, which are private.

Once both versions pass, the _Package the plugin_ job uploads the contents of `plugin/` as
the run's `mybb-plugin-flair-<sha>` artifact. It's a zip that expands straight over a
forum root.

### Releasing

Bump `"version"` in `plugin/inc/plugins/flair.php`, commit, then tag that commit to match:

```bash
git tag v1.0.0
git push origin v1.0.0
```

Once both PHP versions pass, the _Publish the release_ job attaches
`mybb-plugin-flair-<tag>.zip` to a GitHub Release. It refuses if the tag and the plugin's
version disagree.

## License

Apache License 2.0 - see [LICENSE](LICENSE) and [NOTICE](NOTICE).
