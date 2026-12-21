# MyBB Flair plugin

Honours for members of a MyBB 1.8 forum (awards, trooping milestones, supporter years,
service, event crews), shown under their Legion ID.

Administrators define the flair and grant it in the Admin CP or can allow other groups to
grant flair as well.

See [PLUGIN.md](PLUGIN.md) for what the plugin does. This file covers the development
environment and the test suite.

The plugin draws the flair as a dog tag.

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

The test forum runs the garrison's live theme rather than MyBB's default.
`output.spec.ts` switches members to MyBB's default theme, to test the dog tag where a
theme has made no room for it.

The theme comes from [southern-cross-garrison/mybb-custom-theme][theme], pinned to a commit
by `THEME_REF` in [scripts/env.sh](scripts/env.sh). It is imported through MyBB's own ACP
import code path.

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
