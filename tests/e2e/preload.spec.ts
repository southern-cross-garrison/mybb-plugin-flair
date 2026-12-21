import type { Page } from '@playwright/test';
import { test, expect } from '../helpers/fixtures';
import { loginAs } from '../helpers/auth';
import { grant } from '../helpers/db';
import { onDefaultTheme } from '../helpers/flair';

/**
 * Every poster's flair is read in one query, however many posts the page has - not one
 * query a post. MyBB's debug page (?debug=1, for an administrator) lists every query the
 * page made; the ones that read flair_awards are counted.
 */
async function awardQueries(page: Page, url: string): Promise<string[]> {
	await page.goto(`${url}${url.includes('?') ? '&' : '?'}debug=1`);
	await expect(page.locator('body')).toContainText('Query');
	const html = await page.content();

	// One block per query: "#3 - Select Query", then its SQL and EXPLAIN.
	return html
		.split(/<strong>#\d+ - /)
		.slice(1)
		.filter((block) => /flair_awards/.test(block))
		.map((block) =>
			block
				.replace(/<[^>]+>/g, ' ')
				.replace(/\s+/g, ' ')
				.slice(0, 400)
		);
}

test("a thread reads every poster's flair in one query", async ({ page }) => {
	// Every poster in the thread holds flair but plain and new_trooper; give them some too,
	// so there is nothing to skip.
	await grant('plain', 'Centurion');
	await grant('new_trooper', '10 troops');

	await loginAs(page, 'admin');
	const queries = await awardQueries(page, '/showthread.php?tid=1');
	expect(queries, queries.join('\n\n')).toHaveLength(1);
});

test('so does the threaded view, on the Default theme', async ({ page }) => {
	await loginAs(page, 'admin');
	await onDefaultTheme('admin', async () => {
		const queries = await awardQueries(page, '/showthread.php?tid=1&mode=threaded');
		expect(queries, queries.join('\n\n')).toHaveLength(1);
	});
});

test("a profile reads the member's flair in one query", async ({ page }) => {
	await loginAs(page, 'admin');
	const queries = await awardQueries(page, '/member.php?action=profile&uid=2');
	expect(queries, queries.join('\n\n')).toHaveLength(1);
});
