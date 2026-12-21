import { test, expect } from '../helpers/fixtures';
import { loginAs, loginToAdminCp } from '../helpers/auth';
import { ftid, uid } from '../helpers/db';
import { onDefaultTheme } from '../helpers/flair';

/**
 * The pages the plugin touches, opened once each, on both themes. The fixture fails any
 * of these that makes MyBB log a warning - an undefined variable in a template, say - and
 * each page must also show no MyBB error of its own.
 */
const MEMBER_PAGES = [
	'/index.php',
	'/showthread.php?tid=1',
	'/showthread.php?tid=1&mode=threaded',
	'/newreply.php?tid=1',
	'/usercp.php',
	...['sam_tk', 'jo_scout', 'new_trooper', 'max_ten', 'no_id', 'plain'].map(
		(name) => `/member.php?action=profile&uid=${uid(name)}`
	),
];

async function expectClean(page: import('@playwright/test').Page, url: string): Promise<void> {
	const response = await page.goto(url);
	expect(response?.status(), url).toBe(200);
	await expect(page.locator('body')).not.toContainText('MyBB has experienced an internal');
	await expect(page.locator('body')).not.toContainText('Warning [2]');
}

test('member pages on the SCG theme', async ({ page }) => {
	await loginAs(page, 'gec_member');
	for (const url of [
		...MEMBER_PAGES,
		'/misc.php?action=flair_manage',
		`/misc.php?action=flair_manage&ftid=${ftid('Centurion')}`,
	]) {
		await expectClean(page, url);
	}
});

test('member pages on the Default theme', async ({ page }) => {
	await loginAs(page, 'gec_member');
	await onDefaultTheme('gec_member', async () => {
		for (const url of [...MEMBER_PAGES, '/misc.php?action=flair_manage']) {
			await expectClean(page, url);
		}
	});
});

test('pages for a guest', async ({ page }) => {
	for (const url of [
		'/index.php',
		'/showthread.php?tid=1',
		`/member.php?action=profile&uid=${uid('sam_tk')}`,
	]) {
		await expectClean(page, url);
	}
});

test('Admin CP pages', async ({ page }) => {
	await loginToAdminCp(page);
	for (const query of [
		'',
		'&action=add_type',
		`&action=edit_type&ftid=${ftid('Centurion')}`,
		`&action=delete_type&ftid=${ftid('Centurion')}`,
		'&action=categories',
		'&action=add_category',
		'&action=grant',
		`&action=holders&ftid=${ftid('Centurion')}`,
		'&action=member',
		`&action=member&uid=${uid('sam_tk')}`,
	]) {
		await expectClean(page, `/admin/index.php?module=config-flair${query}`);
	}
	await expectClean(page, `/admin/index.php?module=user-users&action=edit&uid=${uid('sam_tk')}`);
	await expectClean(page, '/admin/index.php?module=user-groups&action=edit&gid=4');
	await expectClean(page, '/admin/index.php?module=config-settings&action=change&search=flair');
});
