import fs from 'node:fs';
import path from 'node:path';
import type { Page } from '@playwright/test';
import { RowDataPacket } from 'mysql2/promise';
import { test, expect } from '../helpers/fixtures';
import { loginToAdminCp } from '../helpers/auth';
import { REPO_ROOT } from '../helpers/config';
import { runPhp } from '../helpers/container';
import { execute, getSetting, query, queryOne, T } from '../helpers/db';

const POSTBIT_EDIT = "<!--flair-->{$post['flair']}";
/** Where a theme leaves no slot: the avatar, wrapped with the dog tag at its foot. */
const AVATAR_EDIT = `<!--flair--><div class="flair-avatar">{$post['useravatar']}${POSTBIT_EDIT}</div><!--/flair-avatar-->`;
const COMPACT_EDIT = "<!--flair-->{$post['flair_compact']}";
const PROFILE_EDIT = "<!--flair-->{$memprofile['flair']}";

/** Where the SCG theme asks for the dog tag. */
const POST_SLOT = '<!--flair-slot:post-->';
const COMPACT_SLOT = '<!--flair-slot:post-compact-->';
const PROFILE_SLOT = '<!--flair-slot:profile-->';

/** Every template the plugin ships, as flair/templates/ has them. */
const SHIPPED_TEMPLATES = fs
	.readdirSync(path.join(REPO_ROOT, 'plugin/inc/plugins/flair/templates'))
	.filter((name) => name.endsWith('.html'))
	.map((name) => name.replace(/\.html$/, ''))
	.sort();

async function tableExists(name: string): Promise<boolean> {
	const rows = await query<RowDataPacket>(
		'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
		[T(name)]
	);
	return rows.length > 0;
}

async function columnExists(table: string, column: string): Promise<boolean> {
	const rows = await query<RowDataPacket>(
		`SELECT 1 FROM information_schema.columns
      WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?`,
		[T(table), column]
	);
	return rows.length > 0;
}

/** How many times a template, in one template set, contains a piece of text. */
async function occurrences(title: string, sid: number, text: string): Promise<number> {
	const row = await queryOne<RowDataPacket>(
		`SELECT template FROM ${T('templates')} WHERE title = ? AND sid = ?`,
		[title, sid]
	);
	return row ? String(row.template).split(text).length - 1 : -1;
}

/**
 * MyBB's own template set, which the Default theme uses. find_replace_templatesets()
 * edits each set's copy of a template (making one where a set has none) rather than the
 * master copy, so the edits are looked for here.
 */
async function defaultTemplateSet(): Promise<number> {
	const row = await queryOne<RowDataPacket>(
		`SELECT sid FROM ${T('templatesets')} WHERE title = 'Default Templates'`
	);
	return Number(row!.sid);
}

async function scgTemplateSet(): Promise<number> {
	const row = await queryOne<RowDataPacket>(
		`SELECT sid FROM ${T('templatesets')} WHERE title LIKE '%SCG%' ORDER BY sid DESC LIMIT 1`
	);
	return Number(row!.sid);
}

/** Click one of the Flair row's links on the Admin CP's Plugins page. */
async function pluginAction(
	page: Page,
	action: 'activate' | 'deactivate' | 'install' | 'uninstall'
) {
	await page.goto('/admin/index.php?module=config-plugins');
	const selector =
		action === 'uninstall'
			? 'a[href*="plugin=flair"][href*="uninstall=1"]'
			: `a[href*="plugin=flair"][href*="action=${action === 'install' ? 'activate' : action}"]:not([href*="uninstall"])`;
	await page.locator(selector).first().click();
	await expect(page.locator('#flash_message')).toBeVisible();
}

let idSettings: Record<string, string> = {};

test.beforeAll(async () => {
	idSettings = {
		flair_id_field: await getSetting('flair_id_field'),
		flair_prefix_field: await getSetting('flair_prefix_field'),
	};
});

/**
 * Put the plugin back installed and active, the way provisioning left it, whatever a
 * test did to it - so a test that fails half way does not leave the rest of the suite
 * running without the plugin.
 */
async function ensureInstalledAndActive(): Promise<void> {
	await runPhp(`
require_once MYBB_ROOT.'inc/plugins/flair.php';
if(!flair_is_installed()) { flair_install(); }
flair_activate();
$plugins_cache = $cache->read('plugins');
$active = isset($plugins_cache['active']) ? $plugins_cache['active'] : array();
$active['flair'] = 'flair';
$cache->update('plugins', array('active' => $active));
foreach(array(${Object.entries(idSettings)
		.map(([name, value]) => `'${name}' => '${value.replace(/\D/g, '')}'`)
		.join(', ')}) as $name => $value)
{
	$db->update_query('settings', array('value' => $value), "name = '".$db->escape_string($name)."'");
}
rebuild_settings();
echo "ok";
`);
}

test.describe('activating', () => {
	test.afterEach(ensureInstalledAndActive);

	test("puts the variables into MyBB's own templates once", async () => {
		const sid = await defaultTemplateSet();
		expect(await occurrences('postbit', sid, POSTBIT_EDIT)).toBe(1);
		expect(await occurrences('postbit_classic', sid, POSTBIT_EDIT)).toBe(1);
		expect(await occurrences('postbit', sid, AVATAR_EDIT)).toBe(1);
		expect(await occurrences('postbit_classic', sid, AVATAR_EDIT)).toBe(1);
		expect(await occurrences('member_profile', sid, PROFILE_EDIT)).toBe(1);
		// MyBB's templates have no phone layout to fill.
		expect(await occurrences('postbit', sid, COMPACT_EDIT)).toBe(0);

		// Activating again adds nothing more.
		await runPhp(`require_once MYBB_ROOT.'inc/plugins/flair.php'; flair_activate(); echo "ok";`);
		expect(await occurrences('postbit', sid, POSTBIT_EDIT)).toBe(1);
		expect(await occurrences('postbit', sid, '<!--flair-->')).toBe(2);
		expect(await occurrences('member_profile', sid, PROFILE_EDIT)).toBe(1);
	});

	test('activating over a version that put it after the details moves it to the avatar', async () => {
		const sid = await defaultTemplateSet();
		const row = await queryOne<RowDataPacket>(
			`SELECT tid, template FROM ${T('templates')} WHERE title = 'postbit' AND sid = ?`,
			[sid]
		);
		const old = String(row!.template)
			.replace(AVATAR_EDIT, "{$post['useravatar']}")
			.replace("{$post['user_details']}", `{$post['user_details']}${POSTBIT_EDIT}`);
		await execute(`UPDATE ${T('templates')} SET template = ? WHERE tid = ?`, [old, row!.tid]);

		await runPhp(`require_once MYBB_ROOT.'inc/plugins/flair.php'; flair_activate(); echo "ok";`);
		expect(await occurrences('postbit', sid, AVATAR_EDIT)).toBe(1);
		expect(await occurrences('postbit', sid, POSTBIT_EDIT)).toBe(1);
	});

	test("fills the SCG theme's slots, once each", async () => {
		const scg = await scgTemplateSet();
		for (const title of ['postbit', 'postbit_classic']) {
			expect(await occurrences(title, scg, POST_SLOT + POSTBIT_EDIT), title).toBe(1);
			expect(await occurrences(title, scg, COMPACT_SLOT + COMPACT_EDIT), title).toBe(1);
			expect(await occurrences(title, scg, POSTBIT_EDIT), title).toBe(1);
		}
		expect(await occurrences('member_profile_avatar', scg, PROFILE_SLOT + PROFILE_EDIT)).toBe(1);
		// The profile is filled in one template, not both.
		expect(await occurrences('member_profile', scg, PROFILE_EDIT)).toBe(0);

		// The theme ships no flair templates of its own: the dog tag is the plugin's.
		expect(
			await query<RowDataPacket>(
				`SELECT title FROM ${T('templates')} WHERE title LIKE 'flair\\_%' AND sid = ?`,
				[scg]
			)
		).toEqual([]);

		await runPhp(`require_once MYBB_ROOT.'inc/plugins/flair.php'; flair_activate(); echo "ok";`);
		expect(await occurrences('postbit', scg, POSTBIT_EDIT)).toBe(1);
		expect(await occurrences('postbit', scg, COMPACT_EDIT)).toBe(1);
		expect(await occurrences('member_profile_avatar', scg, PROFILE_EDIT)).toBe(1);
	});

	test("activating again and deactivating leave a theme's own markup alone", async () => {
		// The SCG theme closes its author column straight after the slot, so its own </div>
		// follows the flair. Taking the edits out once took that </div> with them.
		const template = async (title: string, sid: number): Promise<string> => {
			const row = await queryOne<RowDataPacket>(
				`SELECT template FROM ${T('templates')} WHERE title = ? AND sid = ?`,
				[title, sid]
			);
			return String(row!.template);
		};
		const sets = [await defaultTemplateSet(), await scgTemplateSet()];
		const read = async () =>
			Object.fromEntries(
				await Promise.all(
					sets.flatMap((sid) =>
						['postbit', 'postbit_classic'].map(async (title) => [
							`${title} ${sid}`,
							await template(title, sid),
						])
					)
				)
			) as Record<string, string>;

		const before = await read();
		for (const [name, text] of Object.entries(before)) {
			expect(text.split('<div').length, name).toBe(text.split('</div>').length);
		}
		await runPhp(`require_once MYBB_ROOT.'inc/plugins/flair.php'; flair_activate(); echo "ok";`);
		expect(await read()).toEqual(before);

		await runPhp(`require_once MYBB_ROOT.'inc/plugins/flair.php'; flair_deactivate(); echo "ok";`);
		for (const [name, text] of Object.entries(await read())) {
			expect(text, name).not.toContain('<!--flair-->');
			expect(text.split('<div').length, name).toBe(text.split('</div>').length);
		}
		expect(await template('postbit', sets[1])).toContain(`${POST_SLOT}</div>`);
	});

	test('a theme that moves its compact slot takes the dog tag with it, once', async () => {
		// The garrison theme moved the compact slot from a column at the right of the post
		// header onto the avatar. A set edited before the move still has the plugin's edit in
		// the old column; re-applying the edits, as importing a theme does, leaves the
		// variable in one place: after the slot, where it is now.
		const scg = await scgTemplateSet();
		const before = await queryOne<RowDataPacket>(
			`SELECT tid, template FROM ${T('templates')} WHERE title = 'postbit' AND sid = ?`,
			[scg]
		);
		const original = String(before!.template);
		expect(original).toContain(`<div class="post-avatar-compact">`);

		const stale = original.replace(
			'<div  class="post_body',
			`<div class="post-dogtag">${COMPACT_EDIT}</div>\n<div  class="post_body`
		);
		expect(stale.split(COMPACT_EDIT).length - 1).toBe(2);
		await execute(`UPDATE ${T('templates')} SET template = ? WHERE tid = ?`, [stale, before!.tid]);
		try {
			await runPhp(`
require_once MYBB_ROOT.'inc/plugins/flair/inc/flair_hooks.php';
flair_admin_reapply_template_edits();
echo "ok";
`);
			expect(await occurrences('postbit', scg, "{$post['flair_compact']}")).toBe(1);
			expect(await occurrences('postbit', scg, COMPACT_SLOT + COMPACT_EDIT)).toBe(1);
		} finally {
			await execute(`UPDATE ${T('templates')} SET template = ? WHERE tid = ?`, [
				original,
				before!.tid,
			]);
		}
	});

	test('deactivating takes out only what it put in', async ({ page }) => {
		const sid = await defaultTemplateSet();
		const scg = await scgTemplateSet();
		await loginToAdminCp(page);
		await pluginAction(page, 'deactivate');

		expect(await occurrences('postbit', sid, POSTBIT_EDIT)).toBe(0);
		expect(await occurrences('postbit', sid, "{$post['flair']}")).toBe(0);
		expect(await occurrences('postbit', sid, 'flair-avatar')).toBe(0);
		expect(await occurrences('member_profile', sid, PROFILE_EDIT)).toBe(0);
		for (const title of ['postbit', 'postbit_classic', 'member_profile_avatar']) {
			expect(await occurrences(title, scg, '<!--flair-->'), title).toBe(0);
		}
		// The theme's slots stay: they are the theme's own.
		expect(await occurrences('postbit', scg, POST_SLOT)).toBe(1);
		expect(await occurrences('postbit', scg, COMPACT_SLOT)).toBe(1);
		expect(await occurrences('member_profile_avatar', scg, PROFILE_SLOT)).toBe(1);
		// The data stays too.
		expect(await tableExists('flair_awards')).toBe(true);

		await pluginAction(page, 'activate');
		expect(await occurrences('postbit', sid, POSTBIT_EDIT)).toBe(1);
		expect(await occurrences('postbit', scg, POST_SLOT + POSTBIT_EDIT)).toBe(1);
	});
});

test.describe('uninstalling', () => {
	test.afterEach(ensureInstalledAndActive);

	test('removes its tables, column, settings, templates, stylesheet and cache', async ({
		page,
	}) => {
		await loginToAdminCp(page);
		await pluginAction(page, 'uninstall');

		for (const table of [
			'flair_categories',
			'flair_types',
			'flair_awards',
			'flair_schema_upgrades',
		]) {
			expect(await tableExists(table), table).toBe(false);
		}
		expect(await columnExists('usergroups', 'canmanageflair')).toBe(false);
		expect(await columnExists('users', 'flair_garrison')).toBe(false);

		const settings = await query<RowDataPacket>(
			`SELECT name FROM ${T('settings')} WHERE name LIKE 'flair\\_%'`
		);
		expect(settings).toEqual([]);
		expect(
			await query<RowDataPacket>(`SELECT gid FROM ${T('settinggroups')} WHERE name = 'flair'`)
		).toEqual([]);

		const templates = await query<RowDataPacket>(
			`SELECT title FROM ${T('templates')} WHERE title LIKE 'flair\\_%'`
		);
		expect(templates).toEqual([]);
		expect(
			await query<RowDataPacket>(
				`SELECT sid FROM ${T('templates')} WHERE template LIKE '%<!--flair-->%'`
			)
		).toEqual([]);

		expect(
			await query<RowDataPacket>(
				`SELECT sid FROM ${T('themestylesheets')} WHERE name = 'flair.css'`
			)
		).toEqual([]);
		expect(
			await query<RowDataPacket>(`SELECT title FROM ${T('datacache')} WHERE title = 'flair'`)
		).toEqual([]);
	});

	test('installing again starts with the five categories, no types, and every template', async () => {
		await runPhp(`
require_once MYBB_ROOT.'inc/plugins/flair.php';
flair_deactivate();
flair_uninstall();
flair_install();
echo "ok";
`);
		const categories = await query<RowDataPacket>(
			`SELECT name, colour FROM ${T('flair_categories')} ORDER BY disporder`
		);
		expect(categories.map((row) => [row.name, row.colour])).toEqual([
			['Awards', '#f4f6f8'],
			['Trooping', '#d98c00'],
			['Supporter', '#d42a22'],
			['Service', '#2f74e0'],
			['Events', '#22a85e'],
		]);
		expect(await query<RowDataPacket>(`SELECT ftid FROM ${T('flair_types')}`)).toEqual([]);

		const titles = await query<RowDataPacket>(
			`SELECT title FROM ${T('templates')} WHERE sid = -2 AND title LIKE 'flair\\_%' ORDER BY title`
		);
		expect(titles.map((row) => String(row.title)).sort()).toEqual(SHIPPED_TEMPLATES);

		// Administrators may grant from the start.
		const admins = await queryOne<RowDataPacket>(
			`SELECT canmanageflair FROM ${T('usergroups')} WHERE gid = 4`
		);
		expect(Number(admins!.canmanageflair)).toBe(1);
	});
	test("installing and activating again puts the dog tag back in the SCG theme's slots", async () => {
		await runPhp(`
require_once MYBB_ROOT.'inc/plugins/flair.php';
flair_deactivate();
flair_uninstall();
flair_install();
flair_activate();
echo "ok";
`);
		const scg = await scgTemplateSet();
		expect(await occurrences('postbit', scg, POST_SLOT + POSTBIT_EDIT)).toBe(1);
		expect(await occurrences('postbit', scg, COMPACT_SLOT + COMPACT_EDIT)).toBe(1);
		expect(await occurrences('member_profile_avatar', scg, PROFILE_SLOT + PROFILE_EDIT)).toBe(1);
		const master = await queryOne<RowDataPacket>(
			`SELECT template FROM ${T('templates')} WHERE title = 'flair_postbit' AND sid = -2`
		);
		expect(String(master!.template)).toContain('data-dogtag');
	});
});

test('the licence and notice ship with the plugin', () => {
	for (const file of ['LICENSE', 'NOTICE']) {
		const shipped = path.join(REPO_ROOT, 'plugin/inc/plugins/flair', file);
		expect(fs.existsSync(shipped), file).toBe(true);
		expect(fs.readFileSync(shipped, 'utf8')).toBe(
			fs.readFileSync(path.join(REPO_ROOT, file), 'utf8')
		);
	}
});

test('the Support tab credits the plugin and gives its copyright and licence', async ({ page }) => {
	await loginToAdminCp(page);
	await page.goto('/admin/index.php?module=config-flair');
	await page.locator('.nav_tabs a[href*="action=support"]').click();
	await page.waitForLoadState('domcontentloaded');

	const support = page.locator('.flair-admin-support');
	await expect(support.locator('a[href="https://www.501st.com/member/33151/"]')).toHaveText(
		'Kevin Brown (TK-33151)'
	);
	await expect(support.locator('a[href="https://www.501scg.org/"]')).toHaveText(
		'Southern Cross Garrison'
	);
	await expect(
		support.locator('a[href="https://github.com/southern-cross-garrison/mybb-plugin-flair/issues"]')
	).toBeVisible();
	await expect(
		support.locator('a[href="https://github.com/southern-cross-garrison/mybb-plugin-flair"]')
	).toBeVisible();
	// Rendered, not shown as typed.
	await expect(support).not.toContainText('[b]');
	await expect(support).toContainText(/Flair v\d+\.\d+\.\d+/);

	// The tab says in MyCode what NOTICE says in plain text; the copyright line is the
	// part that changes, so it is the one held to the file.
	const copyright = fs
		.readFileSync(path.join(REPO_ROOT, 'NOTICE'), 'utf8')
		.split('\n')
		.find((line) => line.startsWith('Copyright'));
	expect(copyright).toBeTruthy();
	const licence = page.locator('.flair-admin-licence');
	await expect(licence).toContainText(copyright!);
	await expect(licence.locator('a[href="http://www.apache.org/licenses/LICENSE-2.0"]')).toHaveText(
		'Apache License, Version 2.0'
	);
});
