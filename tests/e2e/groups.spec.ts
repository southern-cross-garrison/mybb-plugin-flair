import type { Page } from '@playwright/test';
import { test, expect } from '../helpers/fixtures';
import { gotoFlairAdmin, loginAs, loginToAdminCp } from '../helpers/auth';
import { runPhp } from '../helpers/container';
import {
	execute,
	fixtures,
	ftid,
	grantGroup,
	groupsHolding,
	moderatorLog,
	postOf,
	setUserColumn,
	T,
} from '../helpers/db';
import { chooseMembers, onDefaultTheme, openThread, postFlair } from '../helpers/flair';

/**
 * Flair held by a usergroup: everyone in the group shows it - as their primary group or
 * an additional one - for as long as they are in it.
 */

const REGISTERED = 2;
const gec = () => fixtures().groups.gec;

/** The flair type names on a member's post, in its dog tag's list. */
const namesOn = (page: Page, username: Parameters<typeof postOf>[0]) =>
	postFlair(page, postOf(username)).locator('.dogtag__name');

/** Run a block with a member in GEC as well, putting their groups back afterwards. */
async function inGec(username: string, block: () => Promise<void>): Promise<void> {
	await setUserColumn(username, 'additionalgroups', String(gec()));
	try {
		await block();
	} finally {
		await setUserColumn(username, 'additionalgroups', '');
	}
}

test.describe('showing a group\u2019s flair', () => {
	test('everyone in the group shows it, and leaving the group takes it away', async ({ page }) => {
		await grantGroup(gec(), 'Parade crew 2025', 202504);
		await loginAs(page, 'trooper1');

		await onDefaultTheme('trooper1', async () => {
			// plain has no ID and no flair of their own: GEC, as an additional group, is
			// what gives them some.
			await inGec('plain', async () => {
				await openThread(page);
				await expect(namesOn(page, 'plain')).toHaveText(['Parade crew 2025']);
				await expect(postFlair(page, postOf('plain'))).toContainText('Apr 2025');
				// Someone not in the group does not.
				await expect(namesOn(page, 'jo_scout')).not.toContainText(['Parade crew 2025']);
			});

			await openThread(page);
			await expect(postFlair(page, postOf('plain'))).toHaveCount(0);
		});
	});

	test('a primary group gives it to all its members, and one they hold themselves shows once, as theirs', async ({
		page,
	}) => {
		// sam_tk holds Centurion themselves, from Aug 2024.
		await grantGroup(REGISTERED, 'Centurion', 202001);
		await loginAs(page, 'trooper1');

		await onDefaultTheme('trooper1', async () => {
			await openThread(page);

			const jo = postFlair(page, postOf('jo_scout'));
			await expect(jo.locator('.flair__item').filter({ hasText: 'Centurion' })).toContainText(
				'Jan 2020'
			);

			const sam = postFlair(page, postOf('sam_tk'));
			const centurion = sam.locator('.flair__item').filter({ hasText: 'Centurion' });
			await expect(centurion).toHaveCount(1);
			await expect(centurion).toContainText('Aug 2024');
		});
	});
});

test.describe('in the Admin CP', () => {
	test.beforeEach(async ({ page }) => {
		await loginToAdminCp(page);
	});

	test('grants a type to members and a group at once, lists the group, and takes it away again', async ({
		page,
	}) => {
		await gotoFlairAdmin(page, '&action=grant');
		await page.locator('#ftid').selectOption(String(ftid('Parade crew 2025')));
		await chooseMembers(page, 'usernames', ['trooper1']);
		await page.locator('#gids').selectOption(String(gec()));
		await page.locator('input[type="submit"]').click();

		await expect(page.locator('#flash_message')).toContainText('Granted to trooper1');
		await expect(page.locator('#flash_message')).toContainText('Granted to the groups GEC');
		expect(await groupsHolding('Parade crew 2025')).toEqual([gec()]);

		// On the holders page, the group above the members.
		const groupRows = page.locator('tr[id^="flair_group_holder_"]');
		await expect(groupRows).toHaveCount(1);
		await expect(groupRows).toContainText('GEC');

		// Counted on the list of types.
		await gotoFlairAdmin(page);
		await expect(page.locator(`#flair_type_row_${ftid('Parade crew 2025')}`)).toContainText(
			// max_ten already held it.
			'2 + 1 group'
		);

		// Taken away again, and logged as groups.
		await gotoFlairAdmin(page, `&action=holders&ftid=${ftid('Parade crew 2025')}`);
		await groupRows.locator('input[type="checkbox"]').check();
		await page.locator('input[type="submit"][value="Remove Selected"]').click();
		await expect(page.locator('#flash_message')).toContainText('Removed from 1 group.');
		expect(await groupsHolding('Parade crew 2025')).toEqual([]);

		await page.goto('/admin/index.php?module=tools-adminlog');
		await expect(page.locator('#content')).toContainText(
			`Removed flair type #${ftid('Parade crew 2025')} (Parade crew 2025) from 1 groups`
		);
	});

	test('a member\u2019s page shows the flair their groups give them', async ({ page }) => {
		await grantGroup(gec(), 'Parade crew 2025', 202504);
		await gotoFlairAdmin(page, `&action=member&uid=${fixtures().users.gec_member}`);

		const row = page.locator('tr[id^="flair_member_group_award_"]');
		await expect(row).toHaveCount(1);
		await expect(row).toContainText('Parade crew 2025');
		await expect(row).toContainText('GEC');
		await expect(row).toContainText('Apr 2025');
	});

	test('deleting a group takes its flair with it', async ({ page }) => {
		// A group of its own, so deleting it touches nothing a fixture needs.
		const gid = Number(
			await runPhp(`
$group = $db->fetch_array($db->simple_select('usergroups', '*', 'gid = 2'));
unset($group['gid']);
$group['title'] = 'Flair test group';
$group['type'] = 2;
foreach($group as $key => $value) { $group[$key] = $db->escape_string($value); }
echo (int)$db->insert_query('usergroups', $group);
$cache->update_usergroups();
`)
		);

		try {
			await grantGroup(gid, 'Parade crew 2025');
			expect(await groupsHolding('Parade crew 2025')).toEqual([gid]);

			await page.goto(`/admin/index.php?module=user-groups&action=delete&gid=${gid}`);
			await page.locator('.confirm_action .button_yes').click();
			await expect(page.locator('#flash_message')).toBeVisible();

			expect(await groupsHolding('Parade crew 2025')).toEqual([]);
			// And from the cache posts read it from.
			const cached = await runPhp(`
$flair = $cache->read('flair');
echo json_encode(array_keys($flair['groups']));
`);
			expect(JSON.parse(cached)).not.toContain(gid);
		} finally {
			await execute(`DELETE FROM ${T('usergroups')} WHERE gid = ?`, [gid]);
			await runPhp(`$cache->update_usergroups(); echo "ok";`);
		}
	});
});

test.describe('on the front-end grant page', () => {
	test.beforeEach(async ({ page }) => {
		await loginAs(page, 'gec_member');
		await page.goto('/misc.php?action=flair_manage');
	});

	test('grants a type to a group, lists it, and takes it away again', async ({ page }) => {
		await page.locator('#flair_ftid').selectOption(String(ftid('Parade crew 2025')));
		await page.locator('#flair_gids').selectOption(String(gec()));
		await page.locator('button[name="do"][value="grant"]').click();

		const result = page.locator('.flair-manage__result');
		await expect(result).toContainText('Granted to the groups GEC');
		expect(await groupsHolding('Parade crew 2025')).toEqual([gec()]);
		expect(String((await moderatorLog())[0].action)).toContain('to the groups GEC');

		const holders = page.locator('.flair-manage__holders');
		await expect(holders).toContainText('Groups holding Parade crew 2025');
		await expect(holders.locator('label[for^="flair_remove_group_"]')).toHaveText('GEC');

		await holders.locator('input[name^="remove_groups"]').check();
		await page.locator('.flair-manage__holders input[type="submit"]').click();
		await expect(result).toContainText('Removed from 1 group.');
		expect(await groupsHolding('Parade crew 2025')).toEqual([]);
	});

	test('Guests are not offered, and cannot be sent', async ({ page }) => {
		await expect(page.locator('#flair_gids option[value="1"]')).toHaveCount(0);
		await expect(page.locator(`#flair_gids option[value="${gec()}"]`)).toHaveText('GEC');

		// Added to the list by hand, as a forged form would send it.
		await page.locator('#flair_ftid').selectOption(String(ftid('Parade crew 2025')));
		await page
			.locator('#flair_gids')
			.evaluate((select) =>
				(select as HTMLSelectElement).add(new Option('Guests', '1', true, true))
			);
		await page.locator('button[name="do"][value="grant"]').click();

		await expect(page.locator('body')).toContainText('Choose at least one member or group');
		expect(await groupsHolding('Parade crew 2025')).toEqual([]);
	});
});
