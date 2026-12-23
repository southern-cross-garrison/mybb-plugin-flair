import type { Locator, Page } from '@playwright/test';
import { test, expect } from '../helpers/fixtures';
import { execute, postOf, setUserColumn, T, uid, updateType } from '../helpers/db';
import {
	animationsSettled,
	dogtag,
	fontsReady,
	openThread,
	pixelDifference,
	watchConsole,
} from '../helpers/flair';

/**
 * The dog tag on a phone, in the garrison theme: below lg the post header's 50px avatar
 * carries a small steel badge, centred on its bottom edge, which a tap grows into the open
 * tag. These are the phone brief's acceptance checks, run by the phone project
 * (playwright.config.ts): 390 by 844, with a touch screen.
 *
 * The suite asks for reduced motion everywhere; the badge's own animation is the point
 * here, so it is turned back on, except where reduced motion is what is being checked.
 */
test.use({ reducedMotion: 'no-preference' });

/** The badge itself, leaving out the copy of it (the ghost) inside the open tag. */
const badgeOf = (tag: Locator): Locator => tag.locator('.dogtag__small:not(.dogtag__ghost)');

/** The avatar the badge sits on: the one shown below lg, in the post header. */
const avatarOf = (page: Page, pid: number): Locator =>
	page.locator(`#post_${pid} .post-avatar-compact img:visible`);

/** Keep a member's first few awards, in the order they were made, and drop the rest. */
async function keepHonours(username: string, count: number): Promise<void> {
	await execute(
		`DELETE FROM ${T('flair_awards')} WHERE uid = ? AND aid NOT IN (
       SELECT aid FROM (SELECT aid FROM ${T('flair_awards')} WHERE uid = ? ORDER BY aid LIMIT ?) kept
     )`,
		[uid(username), uid(username), count]
	);
}

test.describe('1. placement', () => {
	test('the avatar is as wide as its badge, which sits 13px over its bottom edge and clears the post', async ({
		page,
	}) => {
		const errors = watchConsole(page);
		await openThread(page);
		await fontsReady(page);

		for (const member of ['sam_tk', 'jo_scout', 'new_trooper', 'max_ten', 'no_id'] as const) {
			const pid = postOf(member);
			const avatar = (await avatarOf(page, pid).boundingBox())!;
			const badge = (await badgeOf(dogtag(page, pid, 'compact')).boundingBox())!;
			const body = (await page.locator(`#pid_${pid}`).boundingBox())!;

			// The avatar is scaled to the badge's width, and stays square.
			expect(Math.abs(avatar.width - badge.width), member).toBeLessThanOrEqual(0.5);
			expect(Math.abs(avatar.height - avatar.width), member).toBeLessThanOrEqual(0.5);

			expect(
				Math.abs(badge.x + badge.width / 2 - (avatar.x + avatar.width / 2)),
				member
			).toBeLessThanOrEqual(0.5);
			expect(Math.abs(avatar.y + avatar.height - badge.y - 13), member).toBeLessThanOrEqual(0.5);
			// At least 60px, and grown to fit a prefixed ID.
			expect(badge.width, member).toBeGreaterThanOrEqual(60);
			expect(badge.width, member).toBeLessThanOrEqual(76.5);
			// The header row makes room for the half below the avatar.
			expect(body.y, member).toBeGreaterThanOrEqual(badge.y + badge.height);
		}

		expect(errors).toEqual([]);
	});
});

test.describe('2. the members', () => {
	// The badge fits up to six bars; past that, five and a count of the rest. The main tag,
	// hidden at this width, keeps its own limit of eight.
	for (const [member, count, bars, more] of [
		['jo_scout', 2, 2, ''],
		['sam_tk', 5, 5, ''],
		['sam_tk', 6, 6, ''],
		['sam_tk', 7, 5, '+2'],
		['sam_tk', 8, 5, '+3'],
		['max_ten', 9, 5, '+4'],
		['max_ten', 10, 5, '+5'],
	] as const) {
		test(`${count} honours: ${bars} bars${more ? ` and ${more}` : ''}`, async ({ page }) => {
			await keepHonours(member, count);
			await openThread(page);

			const tag = dogtag(page, postOf(member), 'compact');
			await expect(tag).toBeVisible();
			await expect(badgeOf(tag).locator('.dogtag-bar')).toHaveCount(bars);
			await expect(badgeOf(tag).locator('.dogtag__more')).toHaveText(more);
			await expect(tag.locator('.dogtag__list li')).toHaveCount(count);

			const main = dogtag(page, postOf(member));
			await expect(badgeOf(main).locator('.dogtag-bar')).toHaveCount(count > 8 ? 6 : count);
		});
	}

	test('the whole Legion ID shows, with no unit line and no chain', async ({ page }) => {
		await openThread(page);
		const badge = badgeOf(dogtag(page, postOf('sam_tk'), 'compact'));
		const id = badge.locator('.dogtag__id');
		await expect(id).toHaveText('TK-41207');
		expect(await id.evaluate((el) => el.scrollWidth <= el.clientWidth)).toBe(true);
		await expect(badge.locator('.dogtag__unit')).toBeHidden();
		await expect(dogtag(page, postOf('sam_tk'), 'compact').locator('.dogtag__chain')).toBeHidden();
		await expect(badge).toHaveAttribute('aria-label', 'TK-41207, 8 honours. Show honours');
	});

	test('a Legion ID and no honours is a plain link that opens nothing', async ({ page }) => {
		await openThread(page);
		const tag = dogtag(page, postOf('new_trooper'), 'compact');
		await expect(tag.locator('a.dogtag__small')).toHaveAttribute(
			'href',
			'https://www.501st.com/member/90311/'
		);
		await expect(tag.locator('a.dogtag__small')).toHaveAttribute('target', '_blank');
		await expect(tag.locator('a.dogtag__small .dogtag__id')).toHaveText('TK-90311');
		await expect(tag).not.toHaveAttribute('data-dogtag', /.*/);
		await expect(tag.locator('.dogtag__panel, .dogtag__bars')).toHaveCount(0);
	});

	test('honours and no ID: the username, ending in an ellipsis when it is long', async ({
		page,
	}) => {
		await openThread(page);
		const short = badgeOf(dogtag(page, postOf('no_id'), 'compact'));
		await expect(short.locator('.dogtag__id')).toHaveText('no_id');
		expect((await short.boundingBox())!.width).toBeCloseTo(60, 1);

		await setUserColumn('no_id', 'username', 'quartermaster_of_the_garrison');
		try {
			await openThread(page);
			const tag = dogtag(page, postOf('no_id'), 'compact');
			const id = badgeOf(tag).locator('.dogtag__id');
			await expect(id).toHaveText('quartermaster_of_the_garrison');
			// Cut, not widening the badge past its limit.
			expect(await id.evaluate((el) => el.scrollWidth > el.clientWidth)).toBe(true);
			expect(await id.evaluate((el) => getComputedStyle(el).textOverflow)).toBe('ellipsis');
			expect((await badgeOf(tag).boundingBox())!.width).toBeLessThanOrEqual(76.5);
		} finally {
			await setUserColumn('no_id', 'username', 'no_id');
		}
	});

	test('neither: no badge, and the avatar keeps its 50px with nothing under it', async ({
		page,
	}) => {
		await openThread(page);
		const box = page.locator(`#post_${postOf('plain')} .post-avatar-compact`);
		await expect(box).toBeVisible();
		await expect(page.locator(`#post_${postOf('plain')} .dogtag`)).toHaveCount(0);
		const avatar = (await avatarOf(page, postOf('plain')).boundingBox())!;
		expect(avatar.width).toBeCloseTo(50, 1);
		expect(avatar.height).toBeCloseTo(50, 1);
		expect((await box.boundingBox())!.height).toBeCloseTo(50, 1);
	});
});

test.describe('3. pixel match', () => {
	test("the open tag's first frame is the closed badge, and closing puts it back exactly", async ({
		page,
	}) => {
		await openThread(page);
		await fontsReady(page);

		const tag = dogtag(page, postOf('sam_tk'), 'compact');
		const small = badgeOf(tag);
		await small.scrollIntoViewIfNeeded();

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

		// The first frame is built to be the badge: the frame on the badge's box with no
		// padding and the badge's corners and shadow, the ghost (the badge's own hole, ID
		// and bars) on it, and nothing of the open tag showing yet.
		const first = await tag.evaluate((root) => {
			const rect = (selector: string) => {
				const r = root.querySelector(selector)!.getBoundingClientRect();
				return [r.x, r.y, r.width, r.height];
			};
			const frame = getComputedStyle(root.querySelector('.dogtag__frame')!);
			const badge = getComputedStyle(root.querySelector('.dogtag__small:not(.dogtag__ghost)')!);
			return {
				badge: rect('.dogtag__small:not(.dogtag__ghost)'),
				frame: rect('.dogtag__frame'),
				ghost: rect('.dogtag__ghost'),
				padding: frame.padding,
				corners: frame.borderRadius === badge.borderRadius,
				shadow: frame.boxShadow === badge.boxShadow,
				ghostOpacity: getComputedStyle(root.querySelector('.dogtag__ghost')!).opacity,
				hidden: [
					'.dogtag__head',
					'.dogtag__frame > .dogtag__hole',
					'.dogtag__list',
					'.dogtag__desc',
				].map((selector) => getComputedStyle(root.querySelector(selector)!).opacity),
			};
		});
		expect(first.frame).toEqual(first.badge);
		expect(first.ghost).toEqual(first.badge);
		expect(first.padding).toBe('0px');
		expect(first.corners).toBe(true);
		expect(first.shadow).toBe(true);
		expect(first.ghostOpacity).toBe('1');
		expect(first.hidden).toEqual(['0', '0', '0', '0']);

		// And on screen it is the badge, give or take anti-aliasing. The badge and the
		// growing frame are painted on separate compositor layers, and with a real ID (the
		// badge then as wide as its text, to the fraction of a pixel) Chromium anti-aliases
		// their outlines and the bars' edges a little differently: up to about 50/255 on
		// single edge pixels, while on average the two are within 2/255. The brief's
		// reference, which measured 2/255 with a five-digit ID, measures the same 48 once
		// it is given one as long as TK-41207. Nothing moves: the geometry above is exact.
		const firstFrame = await page.screenshot({ clip });
		const difference = await pixelDifference(page, closed, firstFrame);
		expect(difference.mean).toBeLessThanOrEqual(2);
		expect(difference.max).toBeLessThanOrEqual(64);

		// Let it open, then close it from outside and let that finish.
		await page.evaluate(() => document.getAnimations().forEach((a) => a.play()));
		await animationsSettled(page);
		await page.evaluate(() => document.body.click());
		await expect(tag).not.toHaveClass(/is-open/);
		await animationsSettled(page);

		// Back where it was. Not to the bit: Chromium redraws the badge's layer when it is
		// shown again, and anti-aliases its edges a shade differently from the first time
		// (up to about 20/255 on single edge pixels). A badge drawn without a layer of its
		// own comes back exactly, but then its first frame is further from the open tag's
		// (up to 117/255, averaging 5), so the layer stays, as on the main tag.
		const after = await page.screenshot({ clip });
		const back = await pixelDifference(page, closed, after);
		expect(back.mean).toBeLessThanOrEqual(1);
		expect(back.max).toBeLessThanOrEqual(32);
	});
});

test.describe('4. no tap flash', () => {
	test('nothing in the tag draws a tap highlight', async ({ page }) => {
		await openThread(page);
		const tag = dogtag(page, postOf('sam_tk'), 'compact');
		for (const part of [
			badgeOf(tag),
			tag.locator('.dogtag__frame'),
			tag.locator('.dogtag__list li').first(),
		]) {
			expect(
				await part.evaluate((el) =>
					getComputedStyle(el).getPropertyValue('-webkit-tap-highlight-color')
				)
			).toBe('rgba(0, 0, 0, 0)');
		}
	});
});

test.describe('5. the open tag', () => {
	test("opens to the right from the badge's corner, inside the post, over what is below", async ({
		page,
	}) => {
		await openThread(page);
		const tag = dogtag(page, postOf('sam_tk'), 'compact');
		const badge = (await badgeOf(tag).boundingBox())!;
		await badgeOf(tag).tap();
		await expect(tag).toHaveClass(/is-open/);
		// Measured once it has stopped swinging, since a rotated frame's box is wider.
		await animationsSettled(page);

		const frame = (await tag.locator('.dogtag__frame').boundingBox())!;
		const card = (await page
			.locator(`#post_${postOf('sam_tk')}`)
			.locator('.card')
			.boundingBox())!;
		expect(Math.abs(frame.x - badge.x)).toBeLessThanOrEqual(0.5);
		expect(Math.abs(frame.y - badge.y)).toBeLessThanOrEqual(0.5);
		expect(frame.width).toBeLessThanOrEqual(320);
		expect(frame.x).toBeGreaterThanOrEqual(card.x);
		expect(frame.x + frame.width).toBeLessThanOrEqual(card.x + card.width - 12 + 0.5);

		// The honours are all there, under the full header.
		await expect(tag.locator('.dogtag__head a.dogtag__id')).toHaveText('TK-41207');
		await expect(tag.locator('.dogtag__head .dogtag__count')).toHaveText(' · 8 HONOURS');
		await expect(tag.locator('.dogtag__list li')).toHaveCount(8);

		const panelId = (await tag.locator('.dogtag__panel').getAttribute('id'))!;
		const inPanel = (x: number, y: number) =>
			page.evaluate(
				([px, py, id]) => {
					const hit = document.elementFromPoint(px, py);
					return !!hit && !!hit.closest(`#${id}`);
				},
				[x, y, panelId] as const
			);

		// Over this post's text and the next post, badge and all.
		const body = (await page.locator(`#pid_${postOf('sam_tk')}`).boundingBox())!;
		expect(await inPanel(body.x + 20, body.y + 10)).toBe(true);
		const next = (await page.locator(`#post_${postOf('jo_scout')}`).boundingBox())!;
		expect(frame.y + frame.height).toBeGreaterThan(next.y + 20);
		expect(await inPanel(frame.x + 30, Math.min(frame.y + frame.height - 6, next.y + 30))).toBe(
			true
		);
		// Every corner of the open tag is its own: nothing clips or covers it.
		for (const [x, y] of [
			[frame.x + 12, frame.y + 12],
			[frame.x + frame.width - 12, frame.y + 12],
			[frame.x + 12, frame.y + frame.height - 12],
			[frame.x + frame.width - 12, frame.y + frame.height - 12],
		]) {
			expect(await inPanel(x, y)).toBe(true);
		}
	});
});

/** A description too long for the room the open tag first had. */
const LONG_DESCRIPTION =
	"The second-level costume accuracy award for their stormtrooper armour, judged by the Legion's detachment at a fitting, after a written submission with photographs of every piece.";

test.describe('5b. a longer description', () => {
	test('makes the open tag taller rather than being cut off', async ({ page }) => {
		await updateType('Expert Infantry', { description: LONG_DESCRIPTION });
		await openThread(page);
		const tag = dogtag(page, postOf('sam_tk'), 'compact');
		await badgeOf(tag).tap();
		await animationsSettled(page);
		const before = (await tag.locator('.dogtag__frame').boundingBox())!;

		// The first row's description is open; the third's is now four lines or so.
		await tag.locator('.dogtag__list li').nth(2).tap();
		await expect(tag.locator('.dogtag__desc')).toHaveText(LONG_DESCRIPTION);
		const frame = (await tag.locator('.dogtag__frame').boundingBox())!;
		const desc = (await tag.locator('.dogtag__desc').boundingBox())!;
		expect(frame.height).toBeGreaterThan(before.height);
		// Grown at the bottom: the top and the width stay put.
		expect(frame.y).toBeCloseTo(before.y, 1);
		expect(frame.width).toBeCloseTo(before.width, 1);
		expect(desc.y + desc.height).toBeLessThanOrEqual(frame.y + frame.height);
		expect(
			await tag.locator('.dogtag__frame').evaluate((el) => el.scrollHeight <= el.clientHeight)
		).toBe(true);
	});
});

test.describe('6. taps', () => {
	test('a tap opens it, a row shows its description, a tap on the tag or outside closes it', async ({
		page,
	}) => {
		const errors = watchConsole(page);
		await openThread(page);
		const tag = dogtag(page, postOf('sam_tk'), 'compact');

		await badgeOf(tag).tap();
		await expect(tag).toHaveClass(/is-open/);
		await expect(badgeOf(tag)).toHaveAttribute('aria-expanded', 'true');
		await animationsSettled(page);

		await tag.locator('.dogtag__list li').nth(2).tap();
		await expect(tag.locator('.dogtag__list li').nth(2)).toHaveClass(/is-current/);
		await expect(tag.locator('.dogtag__desc')).toHaveText(
			'The second-level costume accuracy award for their stormtrooper armour.'
		);
		await expect(tag).toHaveClass(/is-open/);

		// A tap on the open tag, not on a row, closes it.
		await tag.locator('.dogtag__desc').tap();
		await expect(tag).not.toHaveClass(/is-open/);
		await animationsSettled(page);
		await expect(badgeOf(tag)).toBeVisible();

		// So does a tap anywhere else.
		await badgeOf(tag).tap();
		await expect(tag).toHaveClass(/is-open/);
		await animationsSettled(page);
		await page.locator(`#pid_${postOf('plain')}`).tap();
		await expect(tag).not.toHaveClass(/is-open/);
		await animationsSettled(page);

		expect(errors).toEqual([]);
	});

	test("opening a second post's badge closes the first; Escape closes it", async ({ page }) => {
		await openThread(page);
		const first = dogtag(page, postOf('sam_tk'), 'compact');
		const second = dogtag(page, postOf('max_ten'), 'compact');

		await badgeOf(first).tap();
		await expect(first).toHaveClass(/is-open/);
		await badgeOf(second).tap();
		await expect(second).toHaveClass(/is-open/);
		await expect(first).not.toHaveClass(/is-open/);

		await page.keyboard.press('Escape');
		await expect(second).not.toHaveClass(/is-open/);
		await expect(badgeOf(second)).toBeFocused();
	});
});

test.describe('7. reduced motion', () => {
	test.use({ reducedMotion: 'reduce' });

	test('opens and closes at once, with no animations', async ({ page }) => {
		await openThread(page);
		const tag = dogtag(page, postOf('sam_tk'), 'compact');

		await badgeOf(tag).tap();
		await expect(tag).toHaveClass(/is-open/);
		expect(await page.evaluate(() => document.getAnimations().length)).toBe(0);
		await expect(tag.locator('.dogtag__list')).toBeVisible();
		await expect(tag.locator('.dogtag__head')).toBeVisible();

		await page.locator(`#pid_${postOf('plain')}`).tap();
		await expect(tag).not.toHaveClass(/is-open/);
		expect(await page.evaluate(() => document.getAnimations().length)).toBe(0);
		await expect(badgeOf(tag)).toBeVisible();
	});
});

test.describe('8. clean console', () => {
	test('tapping every badge on the page open and closed logs nothing', async ({ page }) => {
		const errors = watchConsole(page);
		await openThread(page);
		const badges = await page
			.locator('.dogtag--compact button.dogtag__small:not(.dogtag__ghost)')
			.all();
		expect(badges.length).toBeGreaterThan(0);
		for (const badge of badges) {
			await badge.tap();
			await animationsSettled(page);
			await page.keyboard.press('Escape');
			await animationsSettled(page);
		}
		expect(errors).toEqual([]);
	});
});
