import { RowDataPacket } from 'mysql2/promise';
import { test, expect, expectMyBBError } from '../helpers/fixtures';
import { loginAs, loginToAdminCp } from '../helpers/auth';
import { award, fixtures, flairOf, ftid, moderatorLog, queryOne, T, uid } from '../helpers/db';
import { chooseMembers, chosenMembers, typeMembers } from '../helpers/flair';

/**
 * misc.php?action=flair_manage: granting and removing flair for the groups given "Can
 * grant and remove flair" - the GEC, in the test forum - without the Admin CP.
 */
const PAGE = '/misc.php?action=flair_manage';

async function canManage(gid: number): Promise<number> {
	const row = await queryOne<RowDataPacket>(
		`SELECT canmanageflair FROM ${T('usergroups')} WHERE gid = ?`,
		[gid]
	);
	return Number(row?.canmanageflair);
}

test.describe('who may', () => {
	test('a GEC member has the page, linked from the User CP menu', async ({ page }) => {
		await loginAs(page, 'gec_member');
		await page.goto('/usercp.php');
		await page.locator(`a[href="misc.php?action=flair_manage"]`).first().click();
		await expect(page.locator('form.flair-manage')).toBeVisible();
		await expect(page.locator('#flair_ftid optgroup')).toHaveCount(5);
	});

	test('a plain member has neither the link nor the page', async ({ page }) => {
		await loginAs(page, 'trooper1');
		await page.goto('/usercp.php');
		await expect(page.locator(`a[href="misc.php?action=flair_manage"]`)).toHaveCount(0);

		await page.goto(PAGE);
		await expect(page.locator('form.flair-manage')).toHaveCount(0);
		await expectMyBBError(page, /not have permission|not authorized|no permission/i);
	});

	test('a guest is asked to log in', async ({ page }) => {
		await page.goto(PAGE);
		await expect(page.locator('form.flair-manage')).toHaveCount(0);
	});

	test("administrators have it from installing, and it is set on the group's Admin CP page", async ({
		page,
	}) => {
		expect(await canManage(4)).toBe(1);

		const gec = fixtures().groups.gec;
		await loginToAdminCp(page);
		await page.goto(`/admin/index.php?module=user-groups&action=edit&gid=${gec}`);
		await page.locator('a[href="#tab_misc"]').click();
		const box = page.locator('input[name="canmanageflair"]');
		await expect(box).toBeChecked();
		await box.uncheck();
		await page.locator('input[type="submit"][value="Save User Group"]').click();
		await expect(page.locator('#flash_message')).toBeVisible();
		expect(await canManage(gec)).toBe(0);

		await loginAs(page, 'gec_member');
		await page.goto(PAGE);
		await expect(page.locator('form.flair-manage')).toHaveCount(0);
	});
});

test.describe('granting and removing', () => {
	test.beforeEach(async ({ page }) => {
		await loginAs(page, 'gec_member');
		await page.goto(PAGE);
	});

	test('grants one type to several members, and logs it', async ({ page }) => {
		await page.locator('#flair_ftid').selectOption(String(ftid('Parade crew 2025')));
		await chooseMembers(page, 'flair_usernames', ['trooper1', 'trooper2', 'sam_tk']);
		await page.locator('#flair_month').selectOption('4');
		await page.locator('#flair_year').fill('2025');
		await page.locator('#flair_note').fill('Anzac Day.');
		await page.locator('button[name="do"][value="grant"]').click();

		const result = page.locator('.flair-manage__result');
		await expect(result).toContainText('Granted to');
		for (const member of ['trooper1', 'trooper2', 'sam_tk']) {
			await expect(result).toContainText(member);
		}
		for (const member of ['trooper1', 'trooper2', 'sam_tk']) {
			expect(await award(member, 'Parade crew 2025')).toMatchObject({
				earned: 202504,
				note: 'Anzac Day.',
				granted_by: uid('gec_member'),
			});
		}

		// The form is ready for the next batch of the same type, and shows who holds it.
		await expect(page.locator('#flair_ftid')).toHaveValue(String(ftid('Parade crew 2025')));
		await expect(chosenMembers(page, 'flair_usernames')).toHaveCount(0);
		const holders = page.locator('.flair-manage__holders');
		for (const member of ['trooper1', 'trooper2', 'sam_tk']) {
			await expect(holders).toContainText(member);
		}

		const log = await moderatorLog();
		expect(log).toHaveLength(1);
		expect(log[0]).toMatchObject({ uid: uid('gec_member') });
		expect(String(log[0].action)).toContain('Parade crew 2025');
	});

	test('an unknown name stops the batch and keeps the form', async ({ page }) => {
		await page.locator('#flair_ftid').selectOption(String(ftid('Parade crew 2025')));
		await typeMembers(page, 'flair_usernames', 'trooper1, ghost_trooper');
		await page.locator('button[name="do"][value="grant"]').click();

		await expect(page.locator('body')).toContainText('There are no members called ghost_trooper');
		await expect(chosenMembers(page, 'flair_usernames')).toHaveText(['trooper1', 'ghost_trooper']);
		expect(await award('trooper1', 'Parade crew 2025')).toBeNull();
		expect(await moderatorLog()).toHaveLength(0);
	});

	test('shows who holds a type, and removes the ones ticked', async ({ page }) => {
		await page.locator('#flair_ftid').selectOption(String(ftid('Centurion')));
		await page.locator('button[name="do"][value="show"]').click();

		const holders = page.locator('.flair-manage__holders');
		await expect(holders).toContainText('sam_tk');
		await expect(holders).toContainText('max_ten');

		const aid = (await award('max_ten', 'Centurion'))!.aid;
		await page.locator(`#flair_remove_${aid}`).check();
		await holders.locator('input[type="submit"]').click();

		await expect(page.locator('body')).toContainText('Removed from 1 member');
		expect(await flairOf('max_ten')).not.toContain('Centurion');
		expect(await flairOf('sam_tk')).toContain('Centurion');
		expect(await moderatorLog()).toHaveLength(1);
	});

	test('a grant without the form key is refused', async ({ page }) => {
		const response = await page.request.post(PAGE, {
			headers: { 'Sec-Fetch-Site': 'same-origin' },
			form: {
				action: 'flair_manage',
				do: 'grant',
				ftid: String(ftid('Centurion')),
				usernames: 'trooper1',
				month: '1',
				year: '2025',
			},
		});
		expect(await response.text()).not.toContain('Granted to');
		expect(await award('trooper1', 'Centurion')).toBeNull();
	});
});
