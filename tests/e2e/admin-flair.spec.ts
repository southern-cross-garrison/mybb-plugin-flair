import { RowDataPacket } from 'mysql2/promise';
import { test, expect } from '../helpers/fixtures';
import { followAdminActionLink, gotoFlairAdmin, loginToAdminCp } from '../helpers/auth';
import {
	adminLog,
	cid,
	flairOf,
	ftid,
	getCategory,
	getType,
	query,
	queryOne,
	T,
} from '../helpers/db';

test.beforeEach(async ({ page }) => {
	await loginToAdminCp(page);
});

test.describe('categories', () => {
	test('the five starting categories are listed in order with their colours', async ({ page }) => {
		await gotoFlairAdmin(page, '&action=categories');
		const names = page.locator('tr[id^="flair_category_"] td:first-child');
		await expect(names).toHaveText(['Awards', 'Trooping', 'Supporter', 'Service', 'Events']);
		await expect(page.locator(`#flair_category_${cid('trooping')}`)).toContainText('#d98c00');
	});

	test('adding one makes its slug from the name, and checks the colour and name', async ({
		page,
	}) => {
		await gotoFlairAdmin(page, '&action=add_category');
		await page.locator('#name').fill('Costume Awards');
		await page.locator('#colour').fill('red');
		await page.locator('input[type="submit"]').click();
		await expect(page.locator('.error')).toContainText('six-digit hex colour');

		await page.locator('#colour').fill('#AA22CC');
		await page.locator('input[type="submit"]').click();
		await expect(page.locator('#flash_message')).toContainText('has been added');

		const category = await getCategory('Costume Awards');
		expect(category).toMatchObject({ slug: 'costume-awards', colour: '#aa22cc', active: 1 });
		// After the others.
		expect(Number(category!.disporder)).toBe(6);

		await gotoFlairAdmin(page, '&action=add_category');
		await page.locator('#name').fill('trooping');
		await page.locator('#colour').fill('#000000');
		await page.locator('input[type="submit"]').click();
		await expect(page.locator('.error')).toContainText('already a category with that name');

		expect((await adminLog())[0]).toMatchObject({ module: 'config-flair', action: 'add_category' });
	});

	test('editing, deactivating, reordering', async ({ page }) => {
		await gotoFlairAdmin(page, `&action=edit_category&cid=${cid('events')}`);
		await page.locator('#name').fill('Event Crew');
		await page.locator('#slug').fill('crew');
		await page.locator('input[type="submit"]').click();
		await expect(page.locator('#flash_message')).toContainText('has been saved');
		expect(await getCategory('Event Crew')).toMatchObject({ slug: 'crew' });

		await followAdminActionLink(page, `action=deactivate_category&cid=${cid('events')}`);
		expect((await getCategory('Event Crew'))!.active).toBe(0);
		await followAdminActionLink(page, `action=activate_category&cid=${cid('events')}`);
		expect((await getCategory('Event Crew'))!.active).toBe(1);

		await gotoFlairAdmin(page, '&action=categories');
		await page.locator(`#category_disporder_${cid('events')}`).fill('0');
		await page.locator('input[type="submit"][value="Save Order"]').click();
		await expect(page.locator('tr[id^="flair_category_"] td:first-child').first()).toHaveText(
			'Event Crew'
		);
	});

	test('a deactivate link without the post key does nothing', async ({ page }) => {
		await followAdminActionLink(page, `action=deactivate_category&cid=${cid('events')}`, {
			withKey: false,
		});
		expect((await getCategory('Events'))!.active).toBe(1);
	});

	test('a category with types is not deleted; an empty one is', async ({ page }) => {
		await gotoFlairAdmin(page, `&action=delete_category&cid=${cid('awards')}`);
		await expect(page.locator('#flash_message')).toContainText('still has flair types');
		expect(await getCategory('Awards')).not.toBeNull();

		await query(`DELETE FROM ${T('flair_types')} WHERE cid = ?`, [cid('service')]);
		await gotoFlairAdmin(page, `&action=delete_category&cid=${cid('service')}`);
		await page.locator('input[type="submit"][value="Yes"]').click();
		await expect(page.locator('#flash_message')).toContainText('has been deleted');
		expect(await getCategory('Service')).toBeNull();
	});
});

test.describe('flair types', () => {
	test('the list groups types by category with their holders', async ({ page }) => {
		await gotoFlairAdmin(page);
		await expect(page.locator(`#flair_category_row_${cid('awards')}`)).toContainText('Awards');
		const row = page.locator(`#flair_type_row_${ftid('Centurion')}`);
		await expect(row).toContainText('Centurion');
		// sam_tk and max_ten.
		await expect(row.locator('a[href*="action=holders"]').first()).toHaveText('2');
	});

	test('adding one, with its checks', async ({ page }) => {
		await gotoFlairAdmin(page, '&action=add_type');
		await page.locator('input[type="submit"]').click();
		await expect(page.locator('.error')).toContainText('Give it a name');
		await expect(page.locator('.error')).toContainText('Choose a category');

		await page.locator('#name').fill('Centurion');
		await page.locator('#cid').selectOption(String(cid('awards')));
		await page.locator('#image').fill('javascript:alert(1)');
		await page.locator('input[type="submit"]').click();
		await expect(page.locator('.error')).toContainText('already a flair type with that name');
		await expect(page.locator('.error')).toContainText('path inside the forum');

		await page.locator('#name').fill('500 troops');
		await page.locator('#cid').selectOption(String(cid('trooping')));
		await page.locator('#description').fill('Reached 500 troops with the garrison.');
		await page.locator('#image').fill('images/flair/500.png');
		await page.locator('input[type="submit"]').click();
		await expect(page.locator('#flash_message')).toContainText('has been added');

		expect(await getType('500 troops')).toMatchObject({
			cid: cid('trooping'),
			description: 'Reached 500 troops with the garrison.',
			image: 'images/flair/500.png',
			active: 1,
		});
		expect((await adminLog())[0]).toMatchObject({ action: 'add_type' });
	});

	test('editing, deactivating and reordering', async ({ page }) => {
		await gotoFlairAdmin(page, `&action=edit_type&ftid=${ftid('Centurion')}`);
		await expect(page.locator('#name')).toHaveValue('Centurion');
		await page.locator('#description').fill('Top accuracy award.');
		await page.locator('input[type="submit"]').click();
		await expect(page.locator('#flash_message')).toContainText('has been saved');
		expect((await getType('Centurion'))!.description).toBe('Top accuracy award.');

		await followAdminActionLink(page, `action=deactivate_type&ftid=${ftid('Centurion')}`);
		expect((await getType('Centurion'))!.active).toBe(0);
		// Its holders keep it.
		expect(await flairOf('sam_tk')).toContain('Centurion');
		await followAdminActionLink(page, `action=activate_type&ftid=${ftid('Centurion')}`);
		expect((await getType('Centurion'))!.active).toBe(1);

		await gotoFlairAdmin(page);
		await page.locator(`#disporder_${ftid('Centurion')}`).fill('99');
		await page.locator('input[type="submit"][value="Save Order"]').click();
		await expect(page.locator('#flash_message')).toContainText('order has been saved');
		expect((await getType('Centurion'))!.disporder).toBe(99);
	});

	test('deleting one says how many hold it, and takes it from them', async ({ page }) => {
		await gotoFlairAdmin(page, `&action=delete_type&ftid=${ftid('Centurion')}`);
		await expect(page.locator('.confirm_action')).toContainText('2 members hold it');
		await page.locator('input[type="submit"][value="Yes"]').click();
		await expect(page.locator('#flash_message')).toContainText('has been deleted');

		expect(await getType('Centurion')).toBeNull();
		const left = await queryOne<RowDataPacket>(
			`SELECT COUNT(*) AS total FROM ${T('flair_awards')} WHERE ftid = ?`,
			[ftid('Centurion')]
		);
		expect(Number(left!.total)).toBe(0);
		expect(await flairOf('sam_tk')).not.toContain('Centurion');
	});
});
