import { test, expect } from '../helpers/fixtures';
import { loginAs } from '../helpers/auth';
import { postOf, updateType } from '../helpers/db';
import {
	animationsSettled,
	dogtag,
	fontsReady,
	maxPixelDifference,
	openProfile,
	openThread,
	profileDogtag,
	watchConsole,
} from '../helpers/flair';

/**
 * The garrison theme's dog tag: its flair templates, CSS and script, as SCG-Responsive
 * ships them, on the board the suite runs (scripts/install-theme.sh imports the theme).
 * These are the brief's acceptance checks for the theme. The compact badge the theme shows
 * on a phone has its own spec, theme-dogtag.phone.spec.ts, run by the phone project.
 *
 * The suite asks for reduced motion everywhere (playwright.config.ts); the tag's own
 * animation is the point here, so it is turned back on, except where reduced motion is
 * what is being checked.
 */
test.use({ reducedMotion: 'no-preference' });

const DESKTOP = { width: 1200, height: 1000 };
const PHONE = { width: 390, height: 844 };

test.describe('1. the members', () => {
	test('at 1200px, under the avatar', async ({ page }) => {
		const errors = watchConsole(page);
		await page.setViewportSize(DESKTOP);
		await openThread(page);

		const eight = dogtag(page, postOf('sam_tk'));
		await expect(eight).toBeVisible();
		await expect(eight.locator('.dogtag__small:not(.dogtag__ghost) .dogtag__id')).toHaveText(
			'TK-41207'
		);
		await expect(eight.locator('.dogtag__small:not(.dogtag__ghost) .dogtag__unit')).toHaveText(
			'SCG · 501ST'
		);
		await expect(eight.locator('.dogtag__small:not(.dogtag__ghost) .dogtag-bar')).toHaveCount(8);
		await expect(eight.locator('.dogtag__small:not(.dogtag__ghost) .dogtag__more')).toBeHidden();
		await expect(eight.locator('button.dogtag__small:not(.dogtag__ghost)')).toHaveAttribute(
			'aria-label',
			'TK-41207, 8 honours. Show honours'
		);

		const two = dogtag(page, postOf('jo_scout'));
		await expect(two.locator('.dogtag__small:not(.dogtag__ghost) .dogtag-bar')).toHaveCount(2);

		const ten = dogtag(page, postOf('max_ten'));
		await expect(ten.locator('.dogtag__small:not(.dogtag__ghost) .dogtag-bar')).toHaveCount(6);
		await expect(ten.locator('.dogtag__small:not(.dogtag__ghost) .dogtag__more')).toHaveText('+4');
		await expect(ten.locator('.dogtag__small:not(.dogtag__ghost) .dogtag__more')).toBeVisible();
		await expect(ten.locator('.dogtag__list li')).toHaveCount(10);

		// An ID only: a plain link to the member's Legion page that opens nothing.
		const idOnly = dogtag(page, postOf('new_trooper'));
		await expect(idOnly.locator('a.dogtag__small:not(.dogtag__ghost)')).toHaveAttribute(
			'href',
			'https://www.501st.com/member/90311/'
		);
		await expect(idOnly.locator('.dogtag__panel, .dogtag__bars')).toHaveCount(0);

		// Neither: nothing under the avatar or in the header.
		await expect(page.locator(`#post_${postOf('plain')} .dogtag`)).toHaveCount(0);

		// The Legion ID chip is hidden, the others are not.
		await expect(
			page.locator(`#post_${postOf('sam_tk')} .profilefield[data-field-name="Legion ID"]`)
		).toBeHidden();

		// Only the copy for this width is shown: the phone's badge is not, at lg and up.
		await expect(dogtag(page, postOf('sam_tk'), 'compact')).toBeHidden();
		await expect(page.locator('.dogtag--compact:visible')).toHaveCount(0);

		// The tags' element ids do not clash between the two copies.
		const ids = await page.locator('.dogtag__panel').evaluateAll((els) => els.map((e) => e.id));
		expect(new Set(ids).size).toBe(ids.length);

		expect(errors).toEqual([]);
	});

	test('on the profile page', async ({ page }) => {
		for (const viewport of [DESKTOP, PHONE]) {
			await page.setViewportSize(viewport);
			await openProfile(page, 'sam_tk');
			await expect(profileDogtag(page)).toBeVisible();
			await expect(
				profileDogtag(page).locator('.dogtag__small:not(.dogtag__ghost) .dogtag-bar')
			).toHaveCount(8);

			await openProfile(page, 'new_trooper');
			await expect(
				profileDogtag(page).locator('a.dogtag__small:not(.dogtag__ghost)')
			).toBeVisible();

			await openProfile(page, 'plain');
			await expect(page.locator('.dogtag')).toHaveCount(0);
		}
	});

	test('a member with honours and no ID is named by username', async ({ page }) => {
		await page.setViewportSize(DESKTOP);
		await openThread(page);
		const tag = dogtag(page, postOf('no_id'));
		await expect(tag).toHaveClass(/dogtag--name/);
		await expect(tag.locator('.dogtag__small:not(.dogtag__ghost) .dogtag__id')).toHaveText('no_id');
	});
});

test.describe('2. pixel match', () => {
	test(`the open tag's first frame is the closed tag, and closing puts it back exactly, at 1200px`, async ({
		page,
	}) => {
		await page.setViewportSize(DESKTOP);
		await openThread(page);
		await fontsReady(page);

		const tag = dogtag(page, postOf('sam_tk'));
		const small = tag.locator('.dogtag__small:not(.dogtag__ghost)');
		await small.scrollIntoViewIfNeeded();
		// Nothing hovered or focused, so neither changes the closed tag's look.
		await page.mouse.move(0, 0);

		const box = (await small.boundingBox())!;
		const clip = { x: box.x - 4, y: box.y - 4, width: box.width + 8, height: box.height + 8 };
		const closed = await page.screenshot({ clip });

		// Opened and every animation paused on its first frame in one step, as the brief
		// checked the reference.
		await small.evaluate((button: HTMLButtonElement) => {
			button.click();
			document.getAnimations().forEach((a) => {
				a.pause();
				a.currentTime = 0;
			});
		});
		await expect(tag).toHaveClass(/is-open/);
		const firstFrame = await page.screenshot({ clip });
		expect(await maxPixelDifference(page, closed, firstFrame)).toBeLessThanOrEqual(6);

		// Let it open, then close it from outside and let that finish.
		await page.evaluate(() => document.getAnimations().forEach((a) => a.play()));
		await animationsSettled(page);
		await page.evaluate(() => document.body.click());
		await expect(tag).not.toHaveClass(/is-open/);
		await animationsSettled(page);

		const after = await page.screenshot({ clip });
		expect(await maxPixelDifference(page, closed, after)).toBe(0);
	});
});

test.describe('3. hover', () => {
	test('opens, stays open in the open tag, closes after leaving', async ({ page }) => {
		await page.setViewportSize(DESKTOP);
		await openThread(page);

		const tag = dogtag(page, postOf('sam_tk'));
		await tag.locator('.dogtag__small:not(.dogtag__ghost)').hover();
		await expect(tag).toHaveClass(/is-open/);

		// Across into the part of the open tag that is past the small one.
		const frame = (await tag.locator('.dogtag__frame').boundingBox())!;
		await page.mouse.move(frame.x + frame.width - 20, frame.y + frame.height - 20, { steps: 5 });
		await page.waitForTimeout(600);
		await expect(tag).toHaveClass(/is-open/);

		// Pointing at a row shows its description.
		await tag.locator('.dogtag__list li').nth(3).hover();
		await expect(tag.locator('.dogtag__desc')).toHaveText('112 troops logged so far.');
		await expect(tag.locator('.dogtag__list li').nth(3)).toHaveClass(/is-current/);

		await page.mouse.move(1150, 20, { steps: 5 });
		await expect(tag).not.toHaveClass(/is-open/);
	});
});

test.describe('3a. a still mouse at the edge of the open tag', () => {
	// Offsets from the small tag's top left corner. The swing carries the open tag's top edge
	// off the first three, and its left edge over the last.
	for (const [x, y] of [
		[126, -5],
		[126, 0],
		[140, 2],
		[-8, 100],
	]) {
		test(`at ${x}, ${y} it does not open and close over and over`, async ({ page }) => {
			await page.setViewportSize(DESKTOP);
			await openThread(page);
			const tag = dogtag(page, postOf('sam_tk'));
			const small = tag.locator('.dogtag__small:not(.dogtag__ghost)');
			await small.scrollIntoViewIfNeeded();
			const box = (await small.boundingBox())!;

			await page.mouse.move(box.x + 30, box.y + 12);
			await expect(small).toHaveAttribute('aria-expanded', 'true');
			await small.evaluate((el) => {
				const w = window as unknown as { __toggles: number };
				w.__toggles = 0;
				new MutationObserver(() => w.__toggles++).observe(el, {
					attributes: true,
					attributeFilter: ['aria-expanded'],
				});
			});
			await page.mouse.move(box.x + x, box.y + y);
			// Longer than the swing, and than several rounds of opening and closing.
			await page.waitForTimeout(2500);

			expect(
				await page.evaluate(() => (window as unknown as { __toggles: number }).__toggles)
			).toBe(0);
			await page.mouse.move(1150, 20, { steps: 5 });
			await expect(small).toHaveAttribute('aria-expanded', 'false');
		});
	}
});

test.describe('3b. hover on a tablet', () => {
	test('between md and lg, a mouse opens the compact badge and closes it on leaving', async ({
		page,
	}) => {
		await page.setViewportSize({ width: 900, height: 1000 });
		await openThread(page);

		const tag = dogtag(page, postOf('sam_tk'), 'compact');
		await expect(dogtag(page, postOf('sam_tk'))).toBeHidden();
		await tag.locator('.dogtag__small:not(.dogtag__ghost)').hover();
		await expect(tag).toHaveClass(/is-open/);

		await page.mouse.move(880, 20, { steps: 5 });
		await expect(tag).not.toHaveClass(/is-open/);
	});
});

test.describe('4. click, tap and keys', () => {
	test('a click pins it open; an outside click closes it', async ({ page }) => {
		await page.setViewportSize(DESKTOP);
		await openThread(page);

		const tag = dogtag(page, postOf('jo_scout'));
		await tag.locator('.dogtag__small:not(.dogtag__ghost)').click();
		await expect(tag).toHaveClass(/is-open/);
		await expect(tag.locator('.dogtag__small:not(.dogtag__ghost)')).toHaveAttribute(
			'aria-expanded',
			'true'
		);
		await expect(tag.locator('.dogtag__small:not(.dogtag__ghost)')).toHaveAttribute(
			'aria-label',
			'TK-66104, 2 honours. Hide honours'
		);

		// Pinned: leaving does not close it.
		await page.mouse.move(1150, 20, { steps: 5 });
		await page.waitForTimeout(600);
		await expect(tag).toHaveClass(/is-open/);

		// A row click picks the row and keeps it open.
		await tag.locator('.dogtag__list li').nth(1).click();
		await expect(tag.locator('.dogtag__desc')).toHaveText(
			'Donated to keep the forum and website online in 2026.'
		);
		await expect(tag).toHaveClass(/is-open/);

		await page.mouse.click(1150, 20);
		await expect(tag).not.toHaveClass(/is-open/);
		await expect(tag.locator('.dogtag__small:not(.dogtag__ghost)')).toHaveAttribute(
			'aria-expanded',
			'false'
		);
	});

	test('clicking the open tag closes it, but not its ID link', async ({ page }) => {
		await page.setViewportSize(DESKTOP);
		await openThread(page);
		const tag = dogtag(page, postOf('jo_scout'));
		await tag.locator('.dogtag__small:not(.dogtag__ghost)').click();
		await expect(tag).toHaveClass(/is-open/);

		const link = tag.locator('.dogtag__head a.dogtag__id');
		await expect(link).toHaveAttribute('href', 'https://www.501st.com/member/66104/');
		await expect(link).toHaveAttribute('target', '_blank');

		await tag.locator('.dogtag__desc').click();
		await expect(tag).not.toHaveClass(/is-open/);
	});

	test('Enter opens it, Escape closes it and focus returns to the tag', async ({ page }) => {
		await page.setViewportSize(DESKTOP);
		await openThread(page);
		const tag = dogtag(page, postOf('sam_tk'));
		const small = tag.locator('.dogtag__small:not(.dogtag__ghost)');

		await small.focus();
		await page.keyboard.press('Enter');
		await expect(tag).toHaveClass(/is-open/);

		// Rows are reachable with Tab and show their description when focused.
		await page.keyboard.press('Tab'); // the ID link
		await page.keyboard.press('Tab'); // the first row
		await page.keyboard.press('Tab'); // the second
		await expect(tag.locator('.dogtag__desc')).toHaveText(
			'The top costume accuracy award for their stormtrooper armour.'
		);

		await page.keyboard.press('Escape');
		await expect(tag).not.toHaveClass(/is-open/);
		await expect(small).toBeFocused();
	});

	test('focus leaving the tag closes it', async ({ page }) => {
		await page.setViewportSize(DESKTOP);
		await openThread(page);
		const tag = dogtag(page, postOf('jo_scout'));
		await tag.locator('.dogtag__small:not(.dogtag__ghost)').focus();
		await page.keyboard.press('Enter');
		await expect(tag).toHaveClass(/is-open/);
		await page.locator('body').evaluate(() => (document.activeElement as HTMLElement).blur());
		await page.keyboard.press('Shift+Tab');
		await expect(tag).not.toHaveClass(/is-open/);
	});
});

/** A description too long for the room the open tag first had. */
const LONG_DESCRIPTION =
	"The second-level costume accuracy award for their stormtrooper armour, judged by the Legion's detachment at a fitting, after a written submission with photographs of every piece.";

test.describe('4c. a longer description', () => {
	test('makes the open tag taller rather than being cut off', async ({ page }) => {
		await updateType('Expert Infantry', { description: LONG_DESCRIPTION });
		await page.setViewportSize(DESKTOP);
		await openThread(page);
		const tag = dogtag(page, postOf('sam_tk'));
		await tag.locator('.dogtag__small:not(.dogtag__ghost)').click();
		await animationsSettled(page);
		const before = (await tag.locator('.dogtag__frame').boundingBox())!;

		await tag.locator('.dogtag__list li').nth(2).click();
		await expect(tag.locator('.dogtag__desc')).toHaveText(LONG_DESCRIPTION);
		const frame = (await tag.locator('.dogtag__frame').boundingBox())!;
		const desc = (await tag.locator('.dogtag__desc').boundingBox())!;
		expect(frame.height).toBeGreaterThan(before.height);
		expect(frame.y).toBeCloseTo(before.y, 1);
		expect(desc.y + desc.height).toBeLessThanOrEqual(frame.y + frame.height);
		expect(
			await tag.locator('.dogtag__frame').evaluate((el) => el.scrollHeight <= el.clientHeight)
		).toBe(true);
	});
});

test.describe('5. one open at a time', () => {
	test('opening a second tag closes the first', async ({ page }) => {
		await page.setViewportSize(DESKTOP);
		await openThread(page);
		const first = dogtag(page, postOf('sam_tk'));
		const second = dogtag(page, postOf('max_ten'));

		await first.locator('.dogtag__small:not(.dogtag__ghost)').click();
		await expect(first).toHaveClass(/is-open/);
		await second.locator('.dogtag__small:not(.dogtag__ghost)').click();
		await expect(second).toHaveClass(/is-open/);
		await expect(first).not.toHaveClass(/is-open/);
	});
});

test.describe('6. reduced motion', () => {
	test.use({ reducedMotion: 'reduce' });

	test('opens and closes at once, with no animations', async ({ page }) => {
		await page.setViewportSize(DESKTOP);
		await openThread(page);
		const tag = dogtag(page, postOf('sam_tk'));

		await tag.locator('.dogtag__small:not(.dogtag__ghost)').click();
		await expect(tag).toHaveClass(/is-open/);
		expect(await page.evaluate(() => document.getAnimations().length)).toBe(0);
		await expect(tag.locator('.dogtag__list')).toBeVisible();

		await page.mouse.click(1150, 20);
		await expect(tag).not.toHaveClass(/is-open/);
		expect(await page.evaluate(() => document.getAnimations().length)).toBe(0);
		await expect(tag.locator('.dogtag__small:not(.dogtag__ghost)')).toBeVisible();
	});
});

test.describe('7. layering', () => {
	test("the open tag covers the next post's avatar and text, and is not clipped", async ({
		page,
	}) => {
		await page.setViewportSize(DESKTOP);
		await openThread(page);
		const tag = dogtag(page, postOf('sam_tk'));
		await tag.locator('.dogtag__small:not(.dogtag__ghost)').click();
		await animationsSettled(page);

		const frame = (await tag.locator('.dogtag__frame').boundingBox())!;
		const next = page.locator(`#post_${postOf('jo_scout')}`);
		const nextBox = (await next.boundingBox())!;
		expect(frame.y + frame.height).toBeGreaterThan(nextBox.y + 20);

		const panelId = (await tag.locator('.dogtag__panel').getAttribute('id'))!;
		const inPanel = (x: number, y: number) =>
			page.evaluate(
				([px, py, id]) => {
					const hit = document.elementFromPoint(px, py);
					return !!hit && !!hit.closest(`#${id}`);
				},
				[x, y, panelId] as const
			);

		// Over the next post's avatar column, and over its text.
		const y = Math.min(frame.y + frame.height - 6, nextBox.y + 30);
		expect(await inPanel(frame.x + 20, y)).toBe(true);
		expect(await inPanel(frame.x + frame.width - 20, y)).toBe(true);
		// Every corner of the open tag is its own: nothing clips or covers it.
		for (const [x, cy] of [
			[frame.x + 12, frame.y + 12],
			[frame.x + frame.width - 12, frame.y + 12],
			[frame.x + 12, frame.y + frame.height - 12],
			[frame.x + frame.width - 12, frame.y + frame.height - 12],
		]) {
			expect(await inPanel(x, cy)).toBe(true);
		}
	});
});

test.describe('8. clean console', () => {
	test('opening and closing every tag on the page logs nothing', async ({ page }) => {
		const errors = watchConsole(page);
		await loginAs(page, 'trooper1');
		for (const viewport of [DESKTOP, PHONE]) {
			await page.setViewportSize(viewport);
			await openThread(page);
			// Taken before any opens: an open tag hides its small tag, and covers the next.
			const buttons = await page.locator('button.dogtag__small:not(.dogtag__ghost):visible').all();
			expect(buttons.length).toBeGreaterThan(0);
			for (const button of buttons) {
				await button.click();
				await page.waitForTimeout(100);
				await page.keyboard.press('Escape');
				await animationsSettled(page);
			}
		}
		expect(errors).toEqual([]);
	});
});
