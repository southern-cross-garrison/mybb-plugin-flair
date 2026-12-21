import { RowDataPacket } from 'mysql2/promise';
import { test, expect } from '../helpers/fixtures';
import { loginAs } from '../helpers/auth';
import { withSettings } from '../helpers/settings';
import {
	execute,
	grant,
	postOf,
	queryOne,
	setLegionFields,
	T,
	updateCategory,
	updateType,
} from '../helpers/db';
import { onDefaultTheme, openProfile, openThread, postFlair, TAG } from '../helpers/flair';

/**
 * The plugin's own rendering - the dog tag, with its stylesheet and script - on a theme
 * that knows nothing of it: MyBB's Default theme, which leaves no slots, so the template
 * edits put {$post['flair']} after the author's details. The garrison theme's placement,
 * and how the tag behaves, are theme-dogtag.spec.ts.
 */
test.describe('on posts', () => {
	test('a member with flair gets their ID, linked, and every honour in order', async ({ page }) => {
		await loginAs(page, 'trooper1');
		await onDefaultTheme('trooper1', async () => {
			await openThread(page);

			const flair = postFlair(page, postOf('sam_tk'));
			await expect(flair).toHaveCount(1);
			await expect(flair).toHaveClass(/dogtag--main/);
			// Typed "TK41207", with TK in the prefix field.
			await expect(flair.locator(TAG.id)).toHaveText('TK-41207');
			await expect(flair.locator(TAG.link)).toHaveAttribute(
				'href',
				'https://www.501st.com/member/41207/'
			);
			await expect(flair.locator(TAG.link)).toHaveAttribute('target', '_blank');
			await expect(flair.locator(TAG.unit)).toHaveText('SCG · 501ST');

			// By category order (Awards, Trooping, Supporter, Service, Events), then type order.
			await expect(flair.locator(TAG.name)).toHaveText([
				'Trooper of the Year 2025',
				'Centurion',
				'Expert Infantry',
				'100 troops',
				'Hosting supporter 2025–26',
				'10 years of service',
				'Charity troop 2025',
				'Convention crew 2026',
			]);
			await expect(flair.locator(TAG.date).first()).toHaveText('Dec 2025');
			await expect(flair.locator(TAG.bars)).toHaveCount(8);
			await expect(flair.locator(TAG.more)).toHaveText('');

			// The note on sam_tk's award stands in for the type's description.
			await expect(flair.locator(TAG.rows).nth(3)).toHaveAttribute(
				'data-desc',
				'112 troops logged so far.'
			);
			await expect(flair.locator(TAG.rows).nth(1)).toHaveAttribute(
				'data-desc',
				'The top costume accuracy award for their stormtrooper armour.'
			);
		});
	});

	test('the tag is styled and opens, on a theme that knows nothing of it', async ({ page }) => {
		await loginAs(page, 'trooper1');
		await onDefaultTheme('trooper1', async () => {
			await openThread(page);
			const flair = postFlair(page, postOf('sam_tk'));

			// flair.css is the master theme's, so the Default theme has it too.
			const small = flair.locator('button.dogtag__small:not(.dogtag__ghost)');
			await expect(small).toHaveCSS('width', '100px');
			await expect(flair.locator('.dogtag__panel')).toBeHidden();

			// And flair.js, which the plugin adds to the page.
			await small.click();
			await expect(flair).toHaveClass(/is-open/);
			await expect(flair.locator('.dogtag__list')).toBeVisible();
			await page.keyboard.press('Escape');
			await expect(flair).not.toHaveClass(/is-open/);
		});
	});

	test('nine or more honours draw six bars and a count of the rest, but list them all', async ({
		page,
	}) => {
		await loginAs(page, 'trooper1');
		await onDefaultTheme('trooper1', async () => {
			await openThread(page);
			const flair = postFlair(page, postOf('max_ten'));
			await expect(flair.locator(TAG.bars)).toHaveCount(6);
			await expect(flair.locator(TAG.more)).toHaveText('+4');
			await expect(flair.locator(TAG.rows)).toHaveCount(10);
		});
	});

	test('an ID and no flair is the ID alone; neither is nothing at all', async ({ page }) => {
		await loginAs(page, 'trooper1');
		await onDefaultTheme('trooper1', async () => {
			await openThread(page);

			const idOnly = postFlair(page, postOf('new_trooper'));
			await expect(idOnly).toHaveClass(/dogtag--id/);
			await expect(idOnly.locator(TAG.id)).toHaveText('TK-90311');
			await expect(idOnly.locator('a.dogtag__small')).toHaveAttribute(
				'href',
				'https://www.501st.com/member/90311/'
			);
			await expect(idOnly.locator('.dogtag__panel, .dogtag__bars')).toHaveCount(0);

			await expect(page.locator(`#post_${postOf('plain')} .flair`)).toHaveCount(0);
		});
	});

	test('flair without an ID is named by username, linked to the profile', async ({ page }) => {
		await loginAs(page, 'trooper1');
		await onDefaultTheme('trooper1', async () => {
			await openThread(page);
			const flair = postFlair(page, postOf('no_id'));
			await expect(flair).toHaveClass(/dogtag--name/);
			await expect(flair.locator(TAG.id)).toHaveText('no_id');
			await expect(flair.locator(TAG.link)).toHaveAttribute(
				'href',
				/member\.php\?action=profile&uid=\d+|user-\d+/
			);
			await expect(flair.locator(TAG.rows)).toHaveCount(1);
		});
	});

	test('the classic postbit carries it too, once', async ({ page }) => {
		await loginAs(page, 'trooper1');
		await onDefaultTheme(
			'trooper1',
			async () => {
				await openThread(page);
				await expect(page.locator(`#post_${postOf('sam_tk')}.classic .flair`)).toHaveCount(1);
				await expect(page.locator(`#post_${postOf('sam_tk')} .flair`)).toHaveCount(1);
			},
			{ classic: true }
		);
	});

	test('an inactive type, or a type in an inactive category, is not shown', async ({ page }) => {
		await updateType('Centurion', { active: 0 });
		await updateCategory('events', { active: 0 });

		await loginAs(page, 'trooper1');
		await onDefaultTheme('trooper1', async () => {
			await openThread(page);
			const names = postFlair(page, postOf('sam_tk')).locator(TAG.name);
			await expect(names).toHaveCount(5);
			await expect(names).not.toContainText(['Centurion']);
			await expect(names).not.toContainText(['Charity troop 2025']);
		});
	});
});

test.describe("a theme's own templates", () => {
	/**
	 * A theme can still draw flair its own way: its copy of a flair template wins over the
	 * plugin's. Here MyBB's Default theme pictures a type with an image, which the plugin's
	 * own bar does not.
	 */
	test("a theme's copy of a flair template is used, with the type's image", async ({ page }) => {
		const set = await queryOne<RowDataPacket>(
			`SELECT sid FROM ${T('templatesets')} WHERE title = 'Default Templates'`
		);
		const sid = Number(set!.sid);
		await updateType('Centurion', { image: 'images/star.png' });
		await execute(
			`INSERT INTO ${T('templates')} (title, template, sid, version, status, dateline)
        VALUES ('flair_item_bar_image', ?, ?, '1841', '', UNIX_TIMESTAMP())`,
			[
				`<img class="theme-flair-image" src="{$flair_item['image']}" alt="{$flair_item['name']}" />`,
				sid,
			]
		);

		try {
			await loginAs(page, 'trooper1');
			await onDefaultTheme('trooper1', async () => {
				await openThread(page);
				const flair = postFlair(page, postOf('sam_tk'));
				const image = flair.locator('.dogtag__small:not(.dogtag__ghost) img.theme-flair-image');
				await expect(image).toHaveCount(1);
				await expect(image).toHaveAttribute('src', /images\/star\.png$/);
				await expect(image).toHaveAttribute('alt', 'Centurion');
				// The other seven are the plugin's own bars.
				await expect(flair.locator(TAG.bars)).toHaveCount(7);
			});
		} finally {
			await execute(
				`DELETE FROM ${T('templates')} WHERE title = 'flair_item_bar_image' AND sid = ?`,
				[sid]
			);
		}
	});
});

test.describe('the ID', () => {
	test('without a prefix it is shown as typed and linked by its number', async ({ page }) => {
		await setLegionFields('jo_scout', { prefix: '' });
		await loginAs(page, 'trooper1');
		await onDefaultTheme('trooper1', async () => {
			await openThread(page);
			const flair = postFlair(page, postOf('jo_scout'));
			await expect(flair.locator(TAG.id)).toHaveText('tk-66104');
			await expect(flair.locator(TAG.link)).toHaveAttribute(
				'href',
				'https://www.501st.com/member/66104/'
			);
		});
	});

	test('the prefix comes from the prefix field, whatever was typed', async ({ page }) => {
		await setLegionFields('jo_scout', { prefix: 'DZ', id: 'TK 66104' });
		await loginAs(page, 'trooper1');
		await onDefaultTheme('trooper1', async () => {
			await openThread(page);
			await expect(postFlair(page, postOf('jo_scout')).locator(TAG.id)).toHaveText('DZ-66104');
		});
	});

	test('the link and unit line follow their settings', async ({ page }) => {
		const restore = await withSettings({
			flair_id_url: 'https://example.test/troopers/{id}?from=forum',
			flair_unit: 'SKULL · 501ST',
		});
		try {
			await loginAs(page, 'trooper1');
			await onDefaultTheme('trooper1', async () => {
				await openThread(page);
				const flair = postFlair(page, postOf('sam_tk'));
				await expect(flair.locator(TAG.link)).toHaveAttribute(
					'href',
					'https://example.test/troopers/41207?from=forum'
				);
				await expect(flair.locator(TAG.unit)).toHaveText('SKULL · 501ST');
			});
		} finally {
			await restore();
		}
	});

	test('with no ID field chosen, members with flair are named by username', async ({ page }) => {
		const restore = await withSettings({ flair_id_field: '0' });
		try {
			await loginAs(page, 'trooper1');
			await onDefaultTheme('trooper1', async () => {
				await openThread(page);
				await expect(postFlair(page, postOf('sam_tk')).locator(TAG.id)).toHaveText('sam_tk');
				await expect(page.locator(`#post_${postOf('new_trooper')} .flair`)).toHaveCount(0);
			});
		} finally {
			await restore();
		}
	});
});

test.describe('on profiles', () => {
	test('each of the three cases', async ({ page }) => {
		await loginAs(page, 'trooper1');
		await onDefaultTheme('trooper1', async () => {
			await openProfile(page, 'sam_tk');
			await expect(page.locator('.flair')).toHaveCount(1);
			await expect(page.locator(`.flair ${TAG.id}`)).toHaveText('TK-41207');
			await expect(page.locator(`.flair ${TAG.rows}`)).toHaveCount(8);

			await openProfile(page, 'new_trooper');
			await expect(page.locator('.flair.dogtag--id a.dogtag__small .dogtag__id')).toHaveText(
				'TK-90311'
			);

			await openProfile(page, 'plain');
			await expect(page.locator('.flair')).toHaveCount(0);
		});
	});
});

test.describe('postbits without a thread', () => {
	test('a reply preview has no flair, and logs nothing', async ({ page }) => {
		await grant('trooper1', 'Centurion');
		await loginAs(page, 'trooper1');
		await onDefaultTheme('trooper1', async () => {
			await page.goto(`/newreply.php?tid=1`);
			// MyBB's editor hides the textarea and writes its own content back on submit,
			// so the message goes in through the editor. (Turning the editor off instead
			// makes MyBB's own newreply template log undefined variables on PHP 8.)
			await page.waitForFunction(() => 'MyBBEditor' in window && !!window.MyBBEditor);
			await page.evaluate(() => window.MyBBEditor.val('Previewing a reply.'));
			await page.locator('input[name="previewpost"]').click();
			await expect(page.locator('.post').first()).toBeVisible();
			await expect(page.locator('.post').first()).toContainText('Previewing a reply.');
			await expect(page.locator('.post .flair')).toHaveCount(0);
		});
	});
});

declare global {
	interface Window {
		/** MyBB's SCEditor instance, on pages with a message editor. */
		MyBBEditor: { val(text: string): void };
	}
}
