import { RowDataPacket } from 'mysql2/promise';
import { test, expect } from '../helpers/fixtures';
import { gotoFlairAdmin, loginToAdminCp } from '../helpers/auth';
import { adminLog, award, flairOf, ftid, grant, queryOne, T, uid } from '../helpers/db';
import { chooseMembers, chosenMembers, typeMembers } from '../helpers/flair';

test.beforeEach(async ({ page }) => {
	await loginToAdminCp(page);
});

test.describe('granting', () => {
	test('one type to several members at once, with the month and a note', async ({ page }) => {
		await gotoFlairAdmin(page, '&action=grant');
		await page.locator('#ftid').selectOption(String(ftid('Centurion')));
		await chooseMembers(page, 'usernames', ['trooper1', 'trooper2', 'plain']);
		await page.locator('#month').selectOption('3');
		await page.locator('#year').fill('2024');
		await page.locator('#note').fill('Approved at the March meeting.');
		await page.locator('input[type="submit"]').click();

		await expect(page.locator('#flash_message')).toContainText('Granted to');
		await expect(page.locator('#flash_message')).toContainText('trooper1');
		await expect(page.locator('#flash_message')).toContainText('plain');

		// On to who holds it: sam_tk and max_ten already did.
		await expect(page).toHaveURL(/action=holders/);
		await expect(page.locator('tr[id^="flair_holder_"]')).toHaveCount(5);

		for (const member of ['trooper1', 'trooper2', 'plain']) {
			expect(await award(member, 'Centurion')).toMatchObject({
				earned: 202403,
				note: 'Approved at the March meeting.',
				granted_by: uid('admin'),
			});
		}
		expect((await adminLog())[0]).toMatchObject({ module: 'config-flair', action: 'grant' });
	});

	test('one unknown name stops the whole batch', async ({ page }) => {
		await gotoFlairAdmin(page, '&action=grant');
		await page.locator('#ftid').selectOption(String(ftid('Centurion')));
		// Typed, as without JavaScript: the chooser only offers members who exist.
		await typeMembers(page, 'usernames', 'trooper1, TROOPER2,trooper_typo');
		await page.locator('input[type="submit"]').click();

		await expect(page.locator('.error')).toContainText('There are no members called trooper_typo');
		// The names come back in the chooser, to put right and send again.
		await expect(chosenMembers(page, 'usernames')).toHaveText([
			'trooper1',
			'TROOPER2',
			'trooper_typo',
		]);
		expect(await award('trooper1', 'Centurion')).toBeNull();
	});

	test('members who already hold it are left as they were', async ({ page }) => {
		const before = await award('sam_tk', 'Centurion');

		await gotoFlairAdmin(page, `&action=grant&ftid=${ftid('Centurion')}`);
		await expect(page.locator('#ftid')).toHaveValue(String(ftid('Centurion')));
		await chooseMembers(page, 'usernames', ['sam_tk', 'trooper1']);
		await page.locator('#note').fill('Overwritten?');
		await page.locator('input[type="submit"]').click();

		await expect(page.locator('#flash_message')).toContainText('Granted to trooper1');
		await expect(page.locator('#flash_message')).toContainText('Already held by sam_tk');
		expect(await award('sam_tk', 'Centurion')).toEqual(before);
	});

	test('nothing to grant, or no type, is refused', async ({ page }) => {
		await gotoFlairAdmin(page, '&action=grant');
		await page.locator('input[type="submit"]').click();
		await expect(page.locator('.error')).toContainText('Choose a flair type to grant');
		await expect(page.locator('.error')).toContainText('Choose at least one member or group');
	});
});

test.describe('holders', () => {
	test('lists who holds a type, and removes the ones ticked', async ({ page }) => {
		await gotoFlairAdmin(page, `&action=holders&ftid=${ftid('Centurion')}`);
		const rows = page.locator('tr[id^="flair_holder_"]');
		await expect(rows).toHaveCount(2);
		await expect(rows.filter({ hasText: 'sam_tk' })).toContainText('Aug 2024');

		const aid = (await award('sam_tk', 'Centurion'))!.aid;
		await page.locator(`#remove_${aid}`).check();
		await page.locator('input[type="submit"][value="Remove Selected"]').click();

		await expect(page.locator('#flash_message')).toContainText('Removed from 1 member');
		await expect(rows).toHaveCount(1);
		expect(await flairOf('sam_tk')).not.toContain('Centurion');
		expect(await flairOf('max_ten')).toContain('Centurion');
		expect((await adminLog())[0]).toMatchObject({ action: 'holders' });
	});

	test('removing with nothing ticked says so', async ({ page }) => {
		await gotoFlairAdmin(page, `&action=holders&ftid=${ftid('Centurion')}`);
		await page.locator('input[type="submit"][value="Remove Selected"]').click();
		await expect(page.locator('#flash_message')).toContainText('Choose at least one member');
		expect(await flairOf('sam_tk')).toContain('Centurion');
	});
});

test.describe("a member's flair", () => {
	test('is found by username, and each award can be changed or removed', async ({ page }) => {
		await gotoFlairAdmin(page, '&action=member');
		await page.locator('#username').fill('jo_scout');
		await page.locator('input[type="submit"][value="Show Their Flair"]').click();
		await expect(page).toHaveURL(new RegExp(`uid=${uid('jo_scout')}`));

		const awards = page.locator('tr[id^="flair_award_"]');
		await expect(awards).toHaveCount(2);

		const [first, second] = (
			await awards.evaluateAll((rows) => rows.map((row) => row.id.replace('flair_award_', '')))
		).map(Number);
		await page.locator(`#awards_${first}_month`).selectOption('11');
		await page.locator(`#awards_${first}_year`).fill('2019');
		await page.locator(`#note_${first}`).fill('Back-dated.');
		await page.locator(`#remove_${second}`).check();
		await page.locator('input[type="submit"][value="Save Changes"]').click();

		await expect(page.locator('#flash_message')).toContainText('Their flair has been saved');
		await expect(awards).toHaveCount(1);
		const changed = await queryOne<RowDataPacket>(
			`SELECT earned, note FROM ${T('flair_awards')} WHERE aid = ?`,
			[first]
		);
		expect(changed).toMatchObject({ earned: 201911, note: 'Back-dated.' });
		expect((await adminLog())[0]).toMatchObject({ action: 'member' });
	});

	test('can be added to, but not twice', async ({ page }) => {
		await gotoFlairAdmin(page, `&action=member&uid=${uid('trooper1')}`);
		await expect(page.locator('#content')).toContainText('This member holds no flair');

		await page.locator('#add_ftid').selectOption(String(ftid('Expert Infantry')));
		await page.locator('#month').selectOption('6');
		await page.locator('#year').fill('2025');
		await page.locator('input[type="submit"][value="Add Flair"]').click();
		await expect(page.locator('#flash_message')).toContainText('Their flair has been saved');
		expect(await award('trooper1', 'Expert Infantry')).toMatchObject({ earned: 202506 });

		await page.locator('#add_ftid').selectOption(String(ftid('Expert Infantry')));
		await page.locator('input[type="submit"][value="Add Flair"]').click();
		await expect(page.locator('.error')).toContainText('They already hold that flair');
	});

	test('an unknown username is refused', async ({ page }) => {
		await gotoFlairAdmin(page, '&action=member&username=nobody_here');
		await expect(page.locator('#flash_message')).toContainText(
			'There is no member with that username'
		);
	});

	test("shows on the member's Admin CP page, with a link to change it", async ({ page }) => {
		await grant('trooper1', 'Centurion', 202405);
		await page.goto(`/admin/index.php?module=user-users&action=edit&uid=${uid('trooper1')}`);
		await page.locator('#tab_flair_tab, a[href="#tab_flair"]').first().click();

		const tab = page.locator('#tab_flair');
		await expect(tab).toBeVisible();
		await expect(tab).toContainText('Centurion');
		await expect(tab).toContainText('May 2024');
		await tab.locator('a', { hasText: 'Manage' }).click();
		await expect(page).toHaveURL(
			new RegExp(`module=config-flair&action=member&uid=${uid('trooper1')}`)
		);
	});
});
