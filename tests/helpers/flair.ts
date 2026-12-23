import { expect, Locator, Page } from '@playwright/test';
import { RowDataPacket } from 'mysql2/promise';
import { mainThread, queryOne, setUserColumn, uid } from './db';

/** Open "Flair Test Thread". */
export async function openThread(page: Page): Promise<void> {
	await page.goto(`/showthread.php?tid=${mainThread().tid}`);
}

/** Open a member's profile. */
export async function openProfile(page: Page, username: string): Promise<void> {
	await page.goto(`/member.php?action=profile&uid=${uid(username)}`);
}

/** The tid of MyBB's own Default theme: a theme that leaves the plugin no slots. */
export async function defaultThemeId(): Promise<number> {
	const row = await queryOne<RowDataPacket>("SELECT tid FROM mybb_themes WHERE name = 'Default'");
	return Number(row!.tid);
}

/**
 * Run a block with a member on MyBB's Default theme (and, if asked, its classic postbit),
 * putting them back on the board's theme afterwards whatever happens.
 */
export async function onDefaultTheme(
	username: string,
	block: () => Promise<void>,
	{ classic = false }: { classic?: boolean } = {}
): Promise<void> {
	await setUserColumn(username, 'style', await defaultThemeId());
	await setUserColumn(username, 'classicpostbit', classic ? 1 : 0);
	try {
		await block();
	} finally {
		await setUserColumn(username, 'style', 0);
		await setUserColumn(username, 'classicpostbit', 0);
	}
}

/**
 * The member's tag on a post: the root of flair_postbit or flair_postbit_idonly, which
 * carries the class "flair". On MyBB's Default theme there is one a post; the garrison
 * theme has a second, compact copy (see dogtag()).
 */
export const postFlair = (page: Page, pid: number): Locator => page.locator(`#post_${pid} .flair`);

/**
 * The parts of a tag, as selectors within it. The script lays a copy of the small tag
 * (the "ghost") inside the open tag once the page has loaded, so the small tag's parts
 * leave it out.
 */
export const TAG = {
	/** The ID (or username) on the small tag. */
	id: '.dogtag__small:not(.dogtag__ghost) .dogtag__id',
	/** The ID's link: in the open tag, or the whole small tag when there is no flair. */
	link: '.dogtag__head a.dogtag__id, a.dogtag__small',
	unit: '.dogtag__small:not(.dogtag__ghost) .dogtag__unit',
	/** The bars on the small tag: up to 8, or 6 and the count of the rest. */
	bars: '.dogtag__small:not(.dogtag__ghost) .dogtag-bar',
	more: '.dogtag__small:not(.dogtag__ghost) .dogtag__more',
	/** The open tag's rows, one an honour; each row's data-desc is what it explains. */
	rows: '.dogtag__list li',
	name: '.dogtag__name',
	date: '.dogtag__date',
} as const;

/**
 * The dog tag on a post, in the garrison theme: under the avatar at lg and up ('main'), and
 * below lg as a badge on the post header's avatar ('compact').
 */
export const dogtag = (page: Page, pid: number, layout: 'main' | 'compact' = 'main'): Locator =>
	page.locator(`#post_${pid} .dogtag--${layout}`);

/** The dog tag on a profile. */
export const profileDogtag = (page: Page): Locator => page.locator('.post-author .dogtag');

/** Console errors and uncaught exceptions, collected for the whole test. */
export function watchConsole(page: Page): string[] {
	const errors: string[] = [];
	page.on('console', (message) => {
		if (message.type() === 'error') {
			errors.push(message.text());
		}
	});
	page.on('pageerror', (error) => errors.push(String(error)));
	return errors;
}

/** Wait for the theme's web fonts, so screenshots are of the real tag. */
export async function fontsReady(page: Page): Promise<void> {
	await page.evaluate(() => document.fonts.ready.then(() => undefined));
}

/** Wait until every animation on the page has finished. */
export async function animationsSettled(page: Page): Promise<void> {
	await page.waitForFunction(() =>
		document.getAnimations().every((a) => a.playState === 'finished' || a.playState === 'idle')
	);
}

/**
 * The largest difference in any colour channel between two PNGs, worked out in the
 * browser so the suite needs no image library. 0 is identical.
 */
export async function maxPixelDifference(page: Page, a: Buffer, b: Buffer): Promise<number> {
	return (await pixelDifference(page, a, b)).max;
}

/**
 * How two PNGs differ: the largest difference in any colour channel, and the mean over
 * every channel of every pixel. Different sizes count as the largest difference.
 */
export async function pixelDifference(
	page: Page,
	a: Buffer,
	b: Buffer
): Promise<{ max: number; mean: number }> {
	return page.evaluate(
		async ([first, second]) => {
			const load = (data: string) =>
				new Promise<HTMLImageElement>((resolve, reject) => {
					const img = new Image();
					img.onload = () => resolve(img);
					img.onerror = reject;
					img.src = `data:image/png;base64,${data}`;
				});
			const [x, y] = await Promise.all([load(first), load(second)]);
			if (x.width !== y.width || x.height !== y.height) {
				return { max: 255, mean: 255 };
			}
			const pixels = (img: HTMLImageElement) => {
				const canvas = document.createElement('canvas');
				canvas.width = img.width;
				canvas.height = img.height;
				const context = canvas.getContext('2d')!;
				context.drawImage(img, 0, 0);
				return context.getImageData(0, 0, img.width, img.height).data;
			};
			const p = pixels(x);
			const q = pixels(y);
			let max = 0;
			let sum = 0;
			for (let i = 0; i < p.length; i++) {
				const difference = Math.abs(p[i] - q[i]);
				max = Math.max(max, difference);
				sum += difference;
			}
			return { max, mean: sum / p.length };
		},
		[a.toString('base64'), b.toString('base64')]
	);
}

/**
 * Pick members in a grant form's member chooser the way a person does: type the start of
 * each name and choose the member MyBB finds.
 *
 * @param id The id of the box the chooser was made from: 'usernames' in the Admin CP,
 *           'flair_usernames' on the front end.
 */
export async function chooseMembers(page: Page, id: string, usernames: string[]): Promise<void> {
	const chooser = page.locator(`#s2id_${id}`);
	for (const username of usernames) {
		// Focused rather than clicked: once a member is chosen the results stay open, and
		// their overlay covers the box.
		await chooser.locator('input.select2-input').focus();
		await chooser.locator('input.select2-input').pressSequentially(username.slice(0, 4));
		await page
			.locator('#select2-drop .select2-result-selectable')
			.filter({ hasText: new RegExp(`^${username}$`, 'i') })
			.click();
	}
	await expect(chosenMembers(page, id)).toHaveText(usernames);
}

/**
 * Put text straight into the box the chooser stands on: what a browser without JavaScript
 * posts, and the only way a name that is not a member - or is markup - reaches the server.
 */
export async function typeMembers(page: Page, id: string, text: string): Promise<void> {
	await page.locator(`#${id}`).evaluate((input, value) => {
		(input as HTMLInputElement).value = value;
	}, text);
}

/** The members shown chosen in a chooser, one chip each. */
export function chosenMembers(page: Page, id: string): Locator {
	return page.locator(`#s2id_${id} .select2-search-choice`);
}
