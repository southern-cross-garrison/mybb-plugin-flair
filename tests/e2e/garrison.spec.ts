import type { Page } from '@playwright/test';
import { RowDataPacket } from 'mysql2/promise';
import { test, expect } from '../helpers/fixtures';
import { gotoFlairAdmin, loginAs, loginToAdminCp } from '../helpers/auth';
import { adminLog, postOf, queryOne, setUserColumn, T, uid } from '../helpers/db';
import { dogtag, openProfile, openThread, profileDogtag, TAG } from '../helpers/flair';
import { withSettings } from '../helpers/settings';

/**
 * A member's own garrison letters: RBG · 501ST on their tag where the board's is
 * SCG · 501ST, set on their Member's Flair page or their own page in the Admin CP.
 */
async function garrisonOf(username: string): Promise<string> {
	const row = await queryOne<RowDataPacket>(
		`SELECT flair_garrison FROM ${T('users')} WHERE uid = ?`,
		[uid(username)]
	);
	return String(row!.flair_garrison);
}

async function openMemberTab(page: Page, username: string): Promise<void> {
	await page.goto(`/admin/index.php?module=user-users&action=edit&uid=${uid(username)}`);
	await page.locator('a[href="#tab_flair"]').first().click();
	await expect(page.locator('#tab_flair')).toBeVisible();
}

const saveMember = (page: Page) =>
	page.locator('input[type="submit"][value="Save User"]').first().click();

test.afterEach(async () => {
	for (const username of ['sam_tk', 'new_trooper']) {
		await setUserColumn(username, 'flair_garrison', '');
	}
});

test("shows on that member's tags, and nobody else's", async ({ page }) => {
	await setUserColumn('sam_tk', 'flair_garrison', 'RBG');
	await setUserColumn('new_trooper', 'flair_garrison', 'FSG');
	await loginAs(page, 'trooper1');
	await openThread(page);

	const sam = dogtag(page, postOf('sam_tk'));
	await expect(sam.locator(TAG.unit)).toHaveText('RBG · 501ST');
	await expect(sam.locator('.dogtag__head .dogtag__unit')).toHaveText(/^RBG · 501ST · 8 honours$/i);
	// A tag with an ID and no honours has the line too.
	await expect(dogtag(page, postOf('new_trooper')).locator(TAG.unit)).toHaveText('FSG · 501ST');
	await expect(dogtag(page, postOf('jo_scout')).locator(TAG.unit)).toHaveText('SCG · 501ST');

	await openProfile(page, 'sam_tk');
	await expect(profileDogtag(page).first().locator(TAG.unit)).toHaveText('RBG · 501ST');
});

for (const [setting, shown] of [
	['Southern Cross · 501st', 'RBG · 501st'],
	['SCG 501ST', 'RBG 501ST'],
	['SCG', 'RBG'],
	['', 'RBG'],
]) {
	test(`stands in for the garrison in the unit line "${setting}"`, async ({ page }) => {
		await setUserColumn('sam_tk', 'flair_garrison', 'RBG');
		const restore = await withSettings({ flair_unit: setting });
		try {
			await loginAs(page, 'trooper1');
			await openThread(page);
			await expect(dogtag(page, postOf('sam_tk')).locator(TAG.unit)).toHaveText(shown);
		} finally {
			await restore();
		}
	});
}

test("is set and cleared on the Member's Flair page", async ({ page }) => {
	await loginToAdminCp(page);
	await gotoFlairAdmin(page, `&action=member&uid=${uid('sam_tk')}`);
	const box = page.locator('#flair_garrison');
	const save = page.locator('input[type="submit"][value="Save Garrison Letters"]');

	await box.fill(' rbg ');
	await save.click();
	await expect(page.locator('#flash_message')).toContainText('garrison letters have been saved');
	await expect(box).toHaveValue('RBG');
	expect(await garrisonOf('sam_tk')).toBe('RBG');
	expect((await adminLog())[0]).toMatchObject({ module: 'config-flair', action: 'member' });

	await box.fill('R-<');
	await save.click();
	await expect(page.locator('.error')).toContainText('2 to 5 letters or digits');
	await expect(box).toHaveValue('R-<');
	expect(await garrisonOf('sam_tk')).toBe('RBG');

	await box.fill('');
	await save.click();
	await expect(page.locator('#flash_message')).toContainText('garrison letters have been saved');
	expect(await garrisonOf('sam_tk')).toBe('');
});

test("is set on the member's own Admin CP page, saved with the rest", async ({ page }) => {
	await loginToAdminCp(page);
	await openMemberTab(page, 'sam_tk');
	await page.locator('#flair_garrison').fill('rbg');
	await saveMember(page);
	await expect(page.locator('#flash_message')).toContainText('updated successfully');
	expect(await garrisonOf('sam_tk')).toBe('RBG');

	await openMemberTab(page, 'sam_tk');
	await expect(page.locator('#flair_garrison')).toHaveValue('RBG');
	await page.locator('#flair_garrison').fill('?!');
	await saveMember(page);
	await expect(page.locator('.error')).toContainText('2 to 5 letters or digits');
	await expect(page.locator('#flair_garrison')).toHaveValue('?!');
	expect(await garrisonOf('sam_tk')).toBe('RBG');
});
