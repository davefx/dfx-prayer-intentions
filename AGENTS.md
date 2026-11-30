# Working on DFX Prayer Intentions

Guide for anyone (person or coding agent) changing this plugin. `README.md`
has the layout and commands; this file is about how work is done here and
what must not break.

## Ground rules

1. **All code in English**: identifiers, comments, docblocks and source
   strings. Spanish is the users' language and ships as a complete
   translation (`languages/…-es_ES.po`), never as source strings.
2. **Object-oriented, one singleton per class.** Every class under
   `includes/`, `includes/channels/` and `admin/` uses the
   `DFXPRAY_Singleton` trait and is reached through `::get_instance()`.
   `tests/unit/SingletonTest.php` discovers the class files and fails if a
   new one is not a singleton. The autoloader is the only exception.
3. **Test first, at every layer, E2E included.** Write the failing test, run
   it and see it fail for the right reason, then write the code. A feature
   that a user can see gets an E2E test in `tests/e2e/specs/` as well as its
   PHPUnit tests. A bug fix starts with a test that reproduces the bug.
4. **Everything green before you stop**: PHPUnit, PHPCS, Playwright, and
   PHP 8.1 through `tests/bin/php-matrix.sh` when you touched PHP syntax or
   library calls.
5. **Commits** carry no trailer or header saying they were written with AI
   or by an assistant. Plain, descriptive messages.

## The loop

```sh
tests/bin/start-db.sh                       # once per boot: MySQL in Docker, port 3310
vendor/bin/phpunit --filter SomethingTest   # red, then green
composer test                               # all PHPUnit
composer lint                               # PHPCS (WordPress + PHPCompatibility 8.1)
npx playwright test tests/e2e/specs/x.spec.js
npx playwright test                         # full E2E, rebuilds the site (~10 min)
DFXPRAY_E2E_SKIP_SETUP=1 npx playwright test …   # reuse the built site
tests/bin/php-matrix.sh 8.1                 # the declared PHP floor
```

The database runs in Docker because AppArmor stops MariaDB from using a data
directory inside the project. The E2E site lives in `tests/.wp/e2e-site`,
served by `php -S 127.0.0.1:8890`, with the plugin symlinked in.

## Where things go

| Change | Place |
| --- | --- |
| Business rule (lifecycle, discretion, validation) | the service in `includes/` (`DFXPRAY_Intentions`, `DFXPRAY_Lifecycle`, `DFXPRAY_Discretion`…) |
| Anything a leader does in the panel | a `do_<action>()` in `admin/class-admin-actions.php`, registered in `ACTIONS` with its permission scope; the view only renders a form through `DFXPRAY_Admin::form_open()` |
| A task on a group (moderation, digests…) | a tab: `admin/views/<name>.php`, registered in `DFXPRAY_Admin::TABS` and `tab_titles()`; link to it with `DFXPRAY_Admin::group_url( $group_id, $tab )` |
| A site-wide screen | `DFXPRAY_Admin::render_page()` and `register_menu()`; the menu only holds "Groups", "Global settings" and one entry per group |
| Something a routine does (scripts with an application password) | an `op` in `DFXPRAY_App_API` (it reaches `DFXPRAY_REST` as well); add it to `RestApiTest` |
| Anything a leader does in the app | the screen in `assets/js/app.js`; a write is a panel action (add it to `DFXPRAY_App_API::WRITES`), a read an `op` in `DFXPRAY_App_API::respond()`, scoped with `DFXPRAY_Permissions`; add it to the IDOR provider in `AppApiTest` |
| Text shared with the group (index, digest, alerts) | `DFXPRAY_Formatter`, `DFXPRAY_Index_Composer`, `DFXPRAY_Digest_Composer`, templates in `templates/` |
| A setting | default and type in `DFXPRAY_Settings::defaults()`; add to `GLOBAL_ONLY` if leaders must not override it; field in `DFXPRAY_Admin::setting_fields()` and `setting_sections()` |
| A delivery channel | a class implementing `DFXPRAY_Channel`, added in `DFXPRAY_Channels::all()` (third parties use the `dfxpray_channels` filter) |
| The members of a group (how they are called, phone, birthday) | `DFXPRAY_Members`; the "Members" tab (`admin/views/members.php`) with the `save_member`/`delete_member` actions (scope `member_or_group`); their birthdays open "Especially" in `DFXPRAY_Index_Composer` |
| One intention standing in for another while it lasts (`replaces_id`) | `DFXPRAY_Intentions::listable()` leaves the replaced one out of every message; `replace_candidates()` feeds the search of the panel (`assets/js/admin.js`) and of the app (`replace_candidates` op); `check_replaces()` keeps it within the group |
| An intention's priority raised for some days (`raised_priority`, `raised_from`, `raised_until`) | `DFXPRAY_Intentions::listable()` gives it through `with_raised_priority()`, so every message uses it those days and the stored priority stays as it is; `check_raised()` validates it |
| When each daily message was shared with the group | `DFXPRAY_Shares` (one moment a day, marked by a leader with `mark_shared` in the "Daily digest" tab or the app's "Today"); `DFXPRAY_Index_Composer` counts the thanksgivings' messages from it, never from the digest's schedule |
| Figures of all groups for administrators | `DFXPRAY_Statistics::for_all_groups()` (counts only, never names or text), shown at the top of "Groups" by `admin/views/partials/statistics.php` |
| Who leads a group | administrators set leaders in "Manage groups" (`save_group`); leaders invite by email through `DFXPRAY_Invitations` (`invite_leader`/`withdraw_invitation`, scopes `group`/`invitation`; the accept page is `wp-login.php?action=dfxpray_invitation`) |
| The user manual | `docs/manual/<lang>/README.md`, with its screenshots as WebP in `docs/manual/<lang>/img/`; it ships in the zip and the panel's "Manual" screen renders it with `DFXPRAY_Manual`, which understands only the Markdown subset the manual uses (add to the renderer, with a test in `ManualTest`, before using anything new) |
| Scheduled work | `DFXPRAY_Scheduler::tick()` (every five minutes) or `daily()` |
| Schema change | `DFXPRAY_Installer::get_schema()`, and bump `DB_VERSION` so `maybe_upgrade()` runs |

## Invariants the tests guard

- **No data crosses groups, and the group is always explicit.** A group's
  work lives on its own page (`page=dfxpray-group-<id>&tab=…`); there is no
  implicit "current group". Every panel query is scoped to a group the
  current user leads (`DFXPRAY_Permissions`). **Administrators manage
  groups but only see the data of the groups they lead**: "Manage groups"
  (name, leaders, data protection, archive, delete), the statistics of all
  groups (figures only) and "Global settings"
  (including requests about personal data) are theirs across all groups;
  menu entries, group cards, tabs, panel actions, the app and the REST
  route treat them exactly like any leader. A leader never sees other
  users of the site: the group's settings show its leaders by name only
  (emails for administrators), and inviting answers the same whether or
  not the email has an account. Every action checks the
  group of its target, including second targets (merge, transfer). Add the
  new action to the IDOR data provider in `AdminActionsTest`.
- **The full text of a request is never published.** Only the summary a
  leader wrote reaches the index, the shareable digest and non-private
  channels. New-request notices carry the text by email only.
- **Discretion only hardens.** Leaders may make it stricter, never more open;
  visible names may not reveal more than the level allows.
- **Intentions stay out of WordPress' public surfaces**: custom tables only,
  no posts, and one REST route only (`DFXPRAY_REST`, `dfxpray/v1/<op>`) for
  routines: it answers only to application passwords (never anonymously,
  never to a browser session), runs the app's operations through
  `DFXPRAY_App_API::dispatch()` with the same per-group permissions, and is
  covered by the IDOR tests in `RestApiTest`. Service accounts
  (`DFXPRAY_Service_Accounts`, marked by administrators in the user's
  profile) get no email, and their application passwords open nothing else
  in WordPress (no other REST route, no XML-RPC). The form page sends `noindex`, `nofollow` and
  no-cache headers and defines `DONOTCACHEPAGE`; it is never added to
  `robots.txt`. The leaders' app (`DFXPRAY_App`) talks only to
  `DFXPRAY_App_API` through admin-ajax, for logged-in users (no `nopriv`
  handler), with its own nonce; reads are scoped to the user's groups and
  every write goes through `DFXPRAY_Admin_Actions::run()`, so the panel's
  permission checks apply. Its service worker caches the app's own files,
  never data; the app keeps on the device only the message and the lists
  (summaries), never the full text of a request.
- **No timed event is left without notice.** Alerts are never sent in quiet
  hours; the leaders' version of the previous digest lists them in "Without
  an hour alert", and if no digest did, an early alert goes out just before
  quiet hours.
- **Data protection by design.** No request is stored without the three
  boxes of the form (explicit consent for health and belief data, the
  statement about the person prayed for, the minimum age). Whatever the
  plugin keeps about a person, as requester or as member, can be found by
  their email or phone in any format, exported and erased
  (`DFXPRAY_Privacy`); a new personal field goes into the export too. The
  suggested privacy policy (`DFXPRAY_Privacy::policy_text()`) must describe
  every new use, recipient or service. Each group has its own controller
  (set by administrators only, `save_group_privacy()`); the site's provider
  is a processor for each of them, with a processing agreement per group.
- **The shareable digest is the app's message.** The daily and monthly
  digests share exactly what the leaders' app shows
  (`DFXPRAY_Index_Composer::compose()`); anything only for the leaders (who
  asks, phones, the panel, today's appointments, news) goes in the leaders'
  version, built from the same text.
- **Time comes from `DFXPRAY_Clock`**, in the site timezone. Never call
  `time()`, `date()` or `current_time()` for anything the plugin reasons
  about (the only exception is handing WP-Cron its real timestamps); tests
  freeze the clock (`freeze_time()` in PHPUnit, `freeze()` in E2E).
- **No PHP notices.** The E2E setup fails if the plugin raises any while the
  site is built, and every E2E test fails if the plugin logs one.

## Code conventions

- WordPress Coding Standards; the `DFXPRAY_`/`dfxpray_` prefix everywhere
  (classes, options, hooks, capabilities, tables, shortcodes).
- SQL through `$wpdb->prepare()` with `%i` for table names (WordPress 6.5+).
- Escape on output, sanitise on input, nonce on every form.
- Hooks are registered in each class's `register_hooks()`, called from
  `DFXPRAY_Plugin::run()`; constructors do not add hooks.
- Strings: text domain `dfx-prayer-intentions`, translator comments for every
  placeholder, `_x()` when the same English string needs two meanings.

## Translations

After adding or changing strings:

```sh
wp i18n make-pot . languages/dfx-prayer-intentions.pot --exclude=tests,vendor,node_modules,dist
# add the Spanish for each new string to bin/es_ES.py
python3 bin/build-translations.py
wp i18n make-mo languages && wp i18n make-json languages --no-purge
```

`TranslationTest` fails while any string is untranslated, and checks the
specification's own index example, character for character, in Spanish.

## Releasing

1. Bump the version in `dfx-prayer-intentions.php` (header and
   `DFXPRAY_VERSION`), `blocks/form/block.json`, `blocks/form/editor.asset.php`
   and `readme.txt` (Stable tag and changelog). Versions are
   `MAJOR.MINOR.YYMMDDN`: SemVer, where MAJOR changes when something breaks
   compatibility, MINOR with new features, and the patch is the release date
   plus the number of the release that day (0–9): `1.0.2611170`,
   `1.0.2611171`, then `1.0.2611180` the next day. `bin/build-zip.sh` and
   `ReleasePackageTest` check the format.
2. Everything green (see ground rule 4).
3. `bin/build-zip.sh`, then run Plugin Check on the unpacked zip in the E2E
   site (`wp plugin install plugin-check`, `wp plugin check dfx-prayer-intentions`).
   It must report no errors.
