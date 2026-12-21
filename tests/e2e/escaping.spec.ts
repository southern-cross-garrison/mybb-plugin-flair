import type { Page } from '@playwright/test';
import { test, expect } from '../helpers/fixtures';
import { gotoFlairAdmin, loginAs, loginToAdminCp } from '../helpers/auth';
import { withSettings } from '../helpers/settings';
import {
	cid,
	execute,
	ftid,
	grant,
	postOf,
	setLegionFields,
	T,
	updateCategory,
	updateType,
} from '../helpers/db';
import { dogtag, onDefaultTheme, openThread, postFlair, TAG, typeMembers } from '../helpers/flair';

/**
 * Everything a member or an administrator can type that the plugin prints: type names
 * and descriptions, award notes, category names, the ID field, and the ID link and unit
 * line settings. Each is set to markup that would run if it were printed as it is, and
 * must come out as text.
 */
const NAME = '<b class="x">Bold</b> & "quoted"';
const DESCRIPTION = '<script>window.__flair_xss = 1</script> & <em>more</em>';
const NOTE = '<img src=x onerror="window.__flair_xss = 1"> noted';
const ID = '"><img src=x onerror="window.__flair_xss=1">';
const UNIT = '<i>SCG</i> & "501ST"';

/** No script from the page's text ran, and no element came from it. */
async function expectNothingRan(page: Page): Promise<void> {
	expect(
		await page.evaluate(() => (window as unknown as { __flair_xss?: number }).__flair_xss)
	).toBe(undefined);
	await expect(page.locator('b.x, img[src="x"]')).toHaveCount(0);
}

test.beforeEach(async () => {
	await updateType('Centurion', { name: NAME, description: DESCRIPTION });
	await execute(
		`UPDATE ${T('flair_awards')} SET note = ? WHERE uid = (SELECT uid FROM ${T('users')} WHERE username = 'sam_tk') AND ftid = ?`,
		[NOTE, ftid('100 troops')]
	);
	await setLegionFields('jo_scout', { id: ID, prefix: '' });
});

test('in the dog tag, as text', async ({ page }) => {
	const restore = await withSettings({ flair_unit: UNIT });
	try {
		await loginAs(page, 'trooper1');
		await openThread(page);

		const tag = dogtag(page, postOf('sam_tk'));
		await expect(tag.locator('.dogtag__name').nth(1)).toHaveText(NAME);
		await expect(tag.locator('.dogtag__list li').nth(1)).toHaveAttribute('data-desc', DESCRIPTION);
		await expect(tag.locator('.dogtag__list li').nth(3)).toHaveAttribute('data-desc', NOTE);
		await expect(tag.locator(TAG.unit)).toHaveText(UNIT);
		await expect(tag.locator(TAG.bars).nth(1)).toHaveAttribute('title', NAME);

		// The description is shown with textContent, so opening the tag runs nothing either.
		await tag.locator('button.dogtag__small:not(.dogtag__ghost)').click();
		await tag.locator('.dogtag__list li').nth(1).hover();
		await expect(tag.locator('.dogtag__desc')).toHaveText(DESCRIPTION);

		await expect(
			dogtag(page, postOf('jo_scout')).locator('.dogtag__small:not(.dogtag__ghost) .dogtag__id')
		).toHaveText(ID);
		await expectNothingRan(page);
	} finally {
		await restore();
	}
});

test('a link setting that is not a web link is not printed as one', async ({ page }) => {
	const restore = await withSettings({ flair_id_url: 'javascript:alert(1)//{id}' });
	try {
		await loginAs(page, 'trooper1');
		await onDefaultTheme('trooper1', async () => {
			await openThread(page);
			const href = await postFlair(page, postOf('sam_tk')).locator(TAG.link).getAttribute('href');
			expect(href ?? '').not.toContain('javascript');
		});
	} finally {
		await restore();
	}
});

test('a colour or image put straight into the tables is refused on output', async ({ page }) => {
	// The column holds seven characters: enough for a hex colour, and for this.
	await updateCategory('awards', { colour: 'red;x:1' });
	await updateType('Centurion', { image: 'javascript:alert(1)' });

	await loginAs(page, 'trooper1');
	await onDefaultTheme('trooper1', async () => {
		await openThread(page);
		const flair = postFlair(page, postOf('sam_tk'));
		await expect(flair.locator(TAG.bars).first()).toHaveAttribute(
			'style',
			'--flair-colour: #8d959d'
		);
		await expect(flair.locator(TAG.rows).first().locator('.dogtag-bar')).toHaveAttribute(
			'style',
			'--flair-colour: #8d959d'
		);
		const html = await flair.innerHTML();
		expect(html).not.toContain('red;');
		expect(html).not.toContain('javascript');
	});
});

test('in the Admin CP lists and grant page', async ({ page }) => {
	await updateCategory('awards', { name: NAME });
	await grant('trooper1', 'Centurion', 202601, NOTE);

	await loginToAdminCp(page);
	await gotoFlairAdmin(page);
	await expect(page.locator(`#flair_category_row_${cid('awards')}`)).toContainText(NAME);
	await expect(page.locator(`#flair_type_row_${ftid('Centurion')}`)).toContainText(NAME);
	await expect(page.locator(`#flair_type_row_${ftid('Centurion')}`)).toContainText(DESCRIPTION);

	await gotoFlairAdmin(page, '&action=categories');
	await expect(page.locator(`#flair_category_${cid('awards')}`)).toContainText(NAME);

	await gotoFlairAdmin(page, `&action=holders&ftid=${ftid('Centurion')}`);
	await expect(page.locator('#content')).toContainText(NOTE);

	await gotoFlairAdmin(page, `&action=edit_type&ftid=${ftid('Centurion')}`);
	await expect(page.locator('#name')).toHaveValue(NAME);

	await gotoFlairAdmin(page, '&action=grant');
	await expect(page.locator(`#ftid option[value="${ftid('Centurion')}"]`)).toHaveText(
		`${NAME}: ${NAME}`
	);
	await expectNothingRan(page);
});

test('on the front-end grant page', async ({ page }) => {
	await grant('trooper1', 'Centurion', 202601, NOTE);
	await loginAs(page, 'gec_member');
	await page.goto(`/misc.php?action=flair_manage&ftid=${ftid('Centurion')}`);
	await expect(page.locator(`#flair_ftid option[value="${ftid('Centurion')}"]`)).toHaveText(NAME);
	await expect(page.locator('.flair-manage__holders')).toContainText(NOTE);
	await expectNothingRan(page);

	// An unknown username comes back in the error as text.
	await typeMembers(page, 'flair_usernames', '<b class="x">nobody</b>');
	await page.locator('button[name="do"][value="grant"]').click();
	await expect(page.locator('body')).toContainText(
		'There are no members called <b class="x">nobody</b>'
	);
	await expectNothingRan(page);
});
