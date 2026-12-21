import type { Page } from '@playwright/test';
import { test, expect } from '../helpers/fixtures';
import { gotoFlairAdmin, loginAs, loginToAdminCp } from '../helpers/auth';
import { BASE_URL } from '../helpers/config';
import { ftid, getType, postOf, updateType } from '../helpers/db';
import { onDefaultTheme, openThread, postFlair } from '../helpers/flair';

/**
 * Where a flair type's name links to: nowhere, its own page written in the Admin CP, or a
 * page on another site.
 */

const PAGE = () => `/misc.php?action=flair&ftid=${ftid('Centurion')}`;

/** sam_tk's Centurion, in the dog tag on their first post. */
const centurionOnPost = (page: Page) =>
	postFlair(page, postOf('sam_tk')).locator('.flair__item').filter({ hasText: 'Centurion' });

/** Look at sam_tk's first post on MyBB's Default theme, as trooper1. */
async function viewPost(page: Page, block: () => Promise<void>): Promise<void> {
	await loginAs(page, 'trooper1');
	await onDefaultTheme('trooper1', async () => {
		await openThread(page);
		await block();
	});
}

test.describe('in the Admin CP', () => {
	test.beforeEach(async ({ page }) => {
		await loginToAdminCp(page);
		await gotoFlairAdmin(page, `&action=edit_type&ftid=${ftid('Centurion')}`);
	});

	test('the link address and the page are only asked for when chosen', async ({ page }) => {
		await expect(page.locator('#link_type_none')).toBeChecked();
		await expect(page.locator('#row_link_url')).toBeHidden();
		await expect(page.locator('#row_page')).toBeHidden();

		await page.locator('#link_type_page').check();
		await expect(page.locator('#row_page')).toBeVisible();
		await expect(page.locator('#row_link_url')).toBeHidden();

		await page.locator('#link_type_url').check();
		await expect(page.locator('#row_link_url')).toBeVisible();
		await expect(page.locator('#row_page')).toBeHidden();
	});

	test('a link address has to be an http(s) URL, and a page has to be written', async ({
		page,
	}) => {
		await page.locator('#link_type_url').check();
		await page.locator('#link_url').fill('javascript:alert(1)');
		await page.locator('input[type="submit"]').click();
		await expect(page.locator('.error')).toContainText('The link address must be a full URL');

		await page.locator('#link_type_page').check();
		await page.locator('#flair_page').fill('   ');
		await page.locator('input[type="submit"]').click();
		await expect(page.locator('.error')).toContainText("Write the flair's page");

		expect((await getType('Centurion'))!.link_type).toBe('');
	});
});

test.describe('on the forum', () => {
	test('a type that links nowhere is plain text', async ({ page }) => {
		await viewPost(page, async () => {
			await expect(centurionOnPost(page)).toHaveCount(1);
			await expect(centurionOnPost(page).locator('a')).toHaveCount(0);
		});
	});

	test('a type with its own page links to it, and the page shows what was written', async ({
		page,
	}) => {
		// Written in the Admin CP, as an administrator would.
		await loginToAdminCp(page);
		await gotoFlairAdmin(page, `&action=edit_type&ftid=${ftid('Centurion')}`);
		await page.locator('#link_type_page').check();
		// Starting with "(" on purpose: MyBB cleans an input called "page" as a page number,
		// and on PHP 8 that turned text like this into 0.
		await page
			.locator('#flair_page')
			.fill(
				`(Awarded at the annual dinner.)\n[b]How it is earned[/b]\nAwarded by the GEC.\n[img]${BASE_URL}/images/logo.png[/img]`
			);
		await page.locator('input[type="submit"]').click();
		await expect(page.locator('#flash_message')).toContainText('saved');

		await viewPost(page, async () => {
			const link = centurionOnPost(page).locator('a.flair__link');
			await expect(link).toHaveText('Centurion');
			await expect(link).toHaveAttribute('href', `${BASE_URL}${PAGE()}`);
			await expect(link).not.toHaveAttribute('target', /.+/);

			// The list is in the open tag.
			await postFlair(page, postOf('sam_tk'))
				.locator('button.dogtag__small:not(.dogtag__ghost)')
				.click();
			await link.click();
			await expect(page).toHaveURL(new RegExp(`action=flair&ftid=${ftid('Centurion')}$`));
		});

		const body = page.locator('.flair-page');
		await expect(body.locator('.thead')).toContainText('Centurion');
		await expect(body.locator('.flair-page__description')).toContainText(
			(await getType('Centurion'))!.description
		);
		await expect(body.locator('.flair-page__body span[style*="bold"]')).toHaveText(
			'How it is earned'
		);
		await expect(body.locator('.flair-page__body')).toContainText(
			'(Awarded at the annual dinner.)'
		);
		await expect(body.locator('.flair-page__body')).toContainText('Awarded by the GEC.');
		await expect(body.locator('.flair-page__body img')).toHaveAttribute(
			'src',
			`${BASE_URL}/images/logo.png`
		);
	});

	test('a type with an external link opens it in a new tab, and has no page here', async ({
		page,
	}) => {
		await updateType('Centurion', {
			link_type: 'url',
			link_url: 'https://example.org/centurion',
			page: 'Not shown',
		});

		await viewPost(page, async () => {
			const link = centurionOnPost(page).locator('a.flair__link');
			await expect(link).toHaveAttribute('href', 'https://example.org/centurion');
			await expect(link).toHaveAttribute('target', '_blank');
			await expect(link).toHaveAttribute('rel', 'noopener');
		});

		await page.goto(PAGE());
		await expect(page.locator('body')).toContainText('That flair does not exist, or has no page.');
	});

	test("an inactive type's page goes with it", async ({ page }) => {
		await updateType('Centurion', { link_type: 'page', page: 'Hidden', active: 0 });
		await loginAs(page, 'trooper1');
		await page.goto(PAGE());
		await expect(page.locator('body')).toContainText('That flair does not exist, or has no page.');
		await expect(page.locator('body')).not.toContainText('Hidden');
	});

	test('the page is MyCode, never HTML', async ({ page }) => {
		await updateType('Centurion', {
			link_type: 'page',
			page: '<script>window.flairPageRan = 1</script>[i]as text[/i]',
		});
		await loginAs(page, 'trooper1');
		await page.goto(PAGE());

		const body = page.locator('.flair-page__body');
		await expect(body).toContainText('<script>window.flairPageRan = 1</script>');
		await expect(body).toContainText('as text');
		await expect(body.locator('script')).toHaveCount(0);
		expect(
			await page.evaluate(() => (window as unknown as { flairPageRan?: number }).flairPageRan)
		).toBeUndefined();
	});

	test('a link address that reached the table without being checked is never printed', async ({
		page,
	}) => {
		await updateType('Centurion', { link_type: 'url', link_url: 'javascript:alert(1)' });
		await viewPost(page, async () => {
			await expect(centurionOnPost(page)).toHaveCount(1);
			await expect(centurionOnPost(page).locator('a')).toHaveCount(0);
		});
	});
});
