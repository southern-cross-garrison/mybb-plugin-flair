import fs from 'node:fs';
import path from 'node:path';
import mysql, { Connection, RowDataPacket, ResultSetHeader } from 'mysql2/promise';
import { DB, FORUM_DIR, TABLE_PREFIX } from './config';
import { runPhp } from './container';

let connection: Connection | null = null;

export async function db(): Promise<Connection> {
	if (!connection) {
		connection = await mysql.createConnection({
			...DB,
			multipleStatements: true,
			dateStrings: true,
		});
	}
	return connection;
}

export async function closeDb(): Promise<void> {
	if (connection) {
		await connection.end();
		connection = null;
	}
}

export async function query<T extends RowDataPacket>(
	sql: string,
	params: unknown[] = []
): Promise<T[]> {
	const [rows] = await (await db()).execute<T[]>(sql, params);
	return rows;
}

export async function queryOne<T extends RowDataPacket>(
	sql: string,
	params: unknown[] = []
): Promise<T | null> {
	const rows = await query<T>(sql, params);
	return rows[0] ?? null;
}

export async function execute(sql: string, params: unknown[] = []): Promise<ResultSetHeader> {
	const [result] = await (await db()).execute<ResultSetHeader>(sql, params);
	return result;
}

export const T = (name: string) => `${TABLE_PREFIX}${name}`;

// ---------------------------------------------------------------------------
// Fixtures written by scripts/provision.php
// ---------------------------------------------------------------------------

export interface ThreadFixture {
	tid: number;
	/** In posting order: pids[0] is the opening post. */
	pids: number[];
}

export interface Fixtures {
	password: string;
	groups: { gec: number };
	forums: { general: number };
	users: Record<string, number>;
	threads: { main: ThreadFixture };
	profileFields: { legion_id: number; legion_prefix: number };
	/** Category ids by slug. */
	categories: Record<string, number>;
	/** Flair type ids by name. */
	types: Record<string, number>;
}

let fixturesCache: Fixtures | null = null;

export function fixtures(): Fixtures {
	if (!fixturesCache) {
		const file = path.join(FORUM_DIR, 'flair-fixtures.json');
		if (!fs.existsSync(file)) {
			throw new Error(`Fixture map not found at ${file}. Run scripts/bootstrap.sh first.`);
		}
		fixturesCache = JSON.parse(fs.readFileSync(file, 'utf8')) as Fixtures;
	}
	return fixturesCache;
}

export const uid = (username: string): number => {
	const id = fixtures().users[username];
	if (!id) {
		throw new Error(`Unknown fixture user "${username}"`);
	}
	return id;
};

/** A provisioned flair type's id, by name. */
export const ftid = (name: string): number => {
	const id = fixtures().types[name];
	if (!id) {
		throw new Error(`Unknown flair type "${name}"`);
	}
	return id;
};

/** A category's id, by slug. */
export const cid = (slug: string): number => {
	const id = fixtures().categories[slug];
	if (!id) {
		throw new Error(`Unknown category "${slug}"`);
	}
	return id;
};

/**
 * The posts of "Flair Test Thread", one each in this order: sam_tk (8 honours), jo_scout
 * (2), new_trooper (ID only), max_ten (10), no_id (honours, no ID), plain (neither), and
 * sam_tk again.
 */
export const mainThread = () => fixtures().threads.main;

export const POSTERS = [
	'sam_tk',
	'jo_scout',
	'new_trooper',
	'max_ten',
	'no_id',
	'plain',
	'sam_tk',
] as const;

/** The post a member wrote in the main thread (their first). */
export const postOf = (username: (typeof POSTERS)[number]): number =>
	mainThread().pids[POSTERS.indexOf(username)];

// ---------------------------------------------------------------------------
// Plugin state
// ---------------------------------------------------------------------------

const backupOf = (table: string) => `${TABLE_PREFIX}${table}_e2e_backup`;

const PLUGIN_TABLES = ['flair_categories', 'flair_types', 'flair_awards', 'flair_group_awards'];
const USERFIELDS_BACKUP = backupOf('userfields');
const GROUPS_BACKUP = backupOf('usergroups_flair');
const CACHE_BACKUP = backupOf('flair_datacache');

/**
 * Take a copy of the flair as provisioned - categories, types, awards and the datacache
 * row built from them - and of the members' profile fields and groups' permission, which
 * tests change.
 */
export async function snapshotPluginState(): Promise<void> {
	const conn = await db();
	for (const table of PLUGIN_TABLES) {
		await conn.query(`DROP TABLE IF EXISTS ${backupOf(table)}`);
		await conn.query(`CREATE TABLE ${backupOf(table)} AS SELECT * FROM ${T(table)}`);
	}

	await conn.query(`DROP TABLE IF EXISTS ${USERFIELDS_BACKUP}`);
	await conn.query(`CREATE TABLE ${USERFIELDS_BACKUP} AS SELECT * FROM ${T('userfields')}`);

	await conn.query(`DROP TABLE IF EXISTS ${GROUPS_BACKUP}`);
	await conn.query(
		`CREATE TABLE ${GROUPS_BACKUP} AS SELECT gid, canmanageflair FROM ${T('usergroups')}`
	);

	await conn.query(`DROP TABLE IF EXISTS ${CACHE_BACKUP}`);
	await conn.query(
		`CREATE TABLE ${CACHE_BACKUP} AS SELECT * FROM ${T('datacache')} WHERE title IN ('flair', 'usergroups')`
	);
}

/**
 * Put the flair back as provisioned.
 *
 * Restored rather than truncated, so ids are the provisioned ones in every test. Deleting
 * rows does not rewind a MyISAM AUTO_INCREMENT, so a type a test adds never reuses an id
 * an earlier test's had.
 */
export async function resetPluginData(): Promise<void> {
	const conn = await db();
	for (const table of PLUGIN_TABLES) {
		await conn.query(`DELETE FROM ${T(table)}`);
		await conn.query(`INSERT INTO ${T(table)} SELECT * FROM ${backupOf(table)}`);
	}

	await conn.query(`DELETE FROM ${T('userfields')}`);
	await conn.query(`INSERT INTO ${T('userfields')} SELECT * FROM ${USERFIELDS_BACKUP}`);

	await conn.query(
		`UPDATE ${T('usergroups')} g INNER JOIN ${GROUPS_BACKUP} b ON b.gid = g.gid
        SET g.canmanageflair = b.canmanageflair`
	);

	// MyBB reads its datacache from the database on every request, so restoring the row is
	// the same as rebuilding it.
	await conn.query(`DELETE FROM ${T('datacache')} WHERE title IN ('flair', 'usergroups')`);
	await conn.query(`INSERT INTO ${T('datacache')} SELECT * FROM ${CACHE_BACKUP}`);

	// The admin tests read the admin log back, the grant tests the moderator log.
	await conn.query(`TRUNCATE TABLE ${T('adminlog')}`);
	await conn.query(`TRUNCATE TABLE ${T('moderatorlog')}`);
}

/** Rebuild the flair datacache row, after a test has changed the tables directly. */
export async function rebuildFlairCache(): Promise<void> {
	await runPhp(`
require_once MYBB_ROOT.'inc/plugins/flair/inc/flair_functions.php';
flair_rebuild_cache();
echo "rebuilt";
`);
}

// ---------------------------------------------------------------------------
// Flair
// ---------------------------------------------------------------------------

/**
 * Give a usergroup a flair type straight in the database, and rebuild the datacache the
 * group awards are read from.
 */
export async function grantGroup(
	gid: number,
	type: string | number,
	earned = 202601,
	note = ''
): Promise<void> {
	await execute(
		`INSERT IGNORE INTO ${T('flair_group_awards')} (ftid, gid, earned, note, granted_by, dateline)
     VALUES (?, ?, ?, ?, 0, UNIX_TIMESTAMP())`,
		[typeof type === 'number' ? type : ftid(type), gid, earned, note]
	);
	await rebuildFlairCache();
}

/** The groups that hold a type, by gid. */
export async function groupsHolding(type: string | number): Promise<number[]> {
	const rows = await query<RowDataPacket>(
		`SELECT gid FROM ${T('flair_group_awards')} WHERE ftid = ? ORDER BY gid`,
		[typeof type === 'number' ? type : ftid(type)]
	);
	return rows.map((row) => Number(row.gid));
}

/** The flair type names a member holds, sorted. */
export async function flairOf(username: string): Promise<string[]> {
	const rows = await query<RowDataPacket>(
		`SELECT t.name FROM ${T('flair_awards')} a
       INNER JOIN ${T('flair_types')} t ON t.ftid = a.ftid
      WHERE a.uid = ? ORDER BY t.name`,
		[uid(username)]
	);
	return rows.map((row) => String(row.name));
}

export async function award(
	username: string,
	type: string
): Promise<{ aid: number; earned: number; note: string; granted_by: number } | null> {
	const row = await queryOne<RowDataPacket>(
		`SELECT aid, earned, note, granted_by FROM ${T('flair_awards')} WHERE uid = ? AND ftid = ?`,
		[uid(username), ftid(type)]
	);
	return row
		? {
				aid: Number(row.aid),
				earned: Number(row.earned),
				note: String(row.note),
				granted_by: Number(row.granted_by),
			}
		: null;
}

export async function grant(
	username: string,
	type: string | number,
	earned = 202601,
	note = ''
): Promise<void> {
	await execute(
		`INSERT IGNORE INTO ${T('flair_awards')} (ftid, uid, earned, note, granted_by, dateline)
     VALUES (?, ?, ?, ?, 0, UNIX_TIMESTAMP())`,
		[typeof type === 'number' ? type : ftid(type), uid(username), earned, note]
	);
}

export async function getType(name: string): Promise<RowDataPacket | null> {
	return queryOne<RowDataPacket>(`SELECT * FROM ${T('flair_types')} WHERE name = ?`, [name]);
}

export async function getCategory(name: string): Promise<RowDataPacket | null> {
	return queryOne<RowDataPacket>(`SELECT * FROM ${T('flair_categories')} WHERE name = ?`, [name]);
}

/** Change a type directly and rebuild the cache the pages read it from. */
export async function updateType(
	type: string | number,
	values: Partial<{
		name: string;
		description: string;
		active: number;
		image: string;
		cid: number;
		link_type: '' | 'page' | 'url';
		link_url: string;
		page: string;
	}>
): Promise<void> {
	const id = typeof type === 'number' ? type : ftid(type);
	const sets = Object.keys(values).map((key) => `${key} = ?`);
	await execute(`UPDATE ${T('flair_types')} SET ${sets.join(', ')} WHERE ftid = ?`, [
		...Object.values(values),
		id,
	]);
	await rebuildFlairCache();
}

/** Change a category directly and rebuild the cache. */
export async function updateCategory(
	slug: string,
	values: Partial<{ name: string; colour: string; active: number; slug: string }>
): Promise<void> {
	const sets = Object.keys(values).map((key) => `${key} = ?`);
	await execute(`UPDATE ${T('flair_categories')} SET ${sets.join(', ')} WHERE cid = ?`, [
		...Object.values(values),
		cid(slug),
	]);
	await rebuildFlairCache();
}

/** Set a member's Legion ID and prefix profile fields. */
export async function setLegionFields(
	username: string,
	values: { id?: string; prefix?: string }
): Promise<void> {
	const f = fixtures().profileFields;
	if (values.id !== undefined) {
		await execute(`UPDATE ${T('userfields')} SET fid${f.legion_id} = ? WHERE ufid = ?`, [
			values.id,
			uid(username),
		]);
	}
	if (values.prefix !== undefined) {
		await execute(`UPDATE ${T('userfields')} SET fid${f.legion_prefix} = ? WHERE ufid = ?`, [
			values.prefix,
			uid(username),
		]);
	}
}

// ---------------------------------------------------------------------------
// Board state
// ---------------------------------------------------------------------------

export async function getSetting(name: string): Promise<string> {
	const row = await queryOne<RowDataPacket>(`SELECT value FROM ${T('settings')} WHERE name = ?`, [
		name,
	]);
	return String(row?.value ?? '');
}

export async function setUserColumn(
	username: string,
	column: string,
	value: string | number
): Promise<void> {
	await execute(`UPDATE ${T('users')} SET ${column} = ? WHERE uid = ?`, [value, uid(username)]);
}

/** The newest administrator log entries, newest first. */
export async function adminLog(): Promise<RowDataPacket[]> {
	return query<RowDataPacket>(
		`SELECT module, action, data FROM ${T('adminlog')} ORDER BY dateline DESC, uid DESC`
	);
}

/** The moderator log's entries, newest first. */
export async function moderatorLog(): Promise<RowDataPacket[]> {
	return query<RowDataPacket>(
		`SELECT uid, action FROM ${T('moderatorlog')} ORDER BY dateline DESC, uid DESC`
	);
}
