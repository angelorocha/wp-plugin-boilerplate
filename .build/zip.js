import { crc32, deflateRawSync, inflateRawSync } from 'node:zlib';

// Classic ZIP only: fixed DOS timestamps, UTF-8 names, regular files, no ZIP64.
// Keep the archive bounded; fail rather than produce a truncated ZIP.
const MAX_BYTES = 256 * 1024 * 1024;
const FLAGS = 0x800;
const DATE = 0x21; // 1980-01-01
const compare = (a, b) => a < b ? -1 : a > b ? 1 : 0;

function nameBytes(name) {
	if (!name || name.includes('\\') || name.split('/').some((part) => !part || part === '.' || part === '..' || /[\x00-\x1f:<>"|?*]/.test(part) || /[ .]$/.test(part) || /^(?:con|prn|aux|nul|com[1-9]|lpt[1-9])(?:\.|$)/i.test(part))) {
		throw new Error(`Unsafe ZIP entry: ${name}`);
	}
	const bytes = Buffer.from(name, 'utf8');
	if (bytes.length > 65535) throw new Error('ZIP entry name is too long.');
	return bytes;
}

export function createZip(entries) {
	if (!entries.length || entries.length >= 65535) throw new Error('Invalid classic ZIP entry count.');
	const locals = [], central = [], names = new Set();
	let offset = 0, total = 0, centralSize = 0;
	for (const [name, data] of [...entries].sort(([a], [b]) => compare(a, b))) {
		const filename = nameBytes(name);
		const key = name.toLowerCase();
		if (names.has(key)) throw new Error(`Duplicate ZIP entry: ${name}`);
		names.add(key);
		total += data.length;
		if (total > MAX_BYTES) throw new Error('Distribution exceeds the 256 MiB uncompressed limit.');
		const compressed = deflateRawSync(data, { level: 9 });
		const packed = compressed.length < data.length ? compressed : data;
		const method = packed === compressed ? 8 : 0;
		const crc = crc32(data);
		const local = Buffer.alloc(30);
		local.writeUInt32LE(0x04034b50, 0);
		local.writeUInt16LE(20, 4);
		local.writeUInt16LE(FLAGS, 6);
		local.writeUInt16LE(method, 8);
		local.writeUInt16LE(DATE, 12);
		local.writeUInt32LE(crc, 14);
		local.writeUInt32LE(packed.length, 18);
		local.writeUInt32LE(data.length, 22);
		local.writeUInt16LE(filename.length, 26);
		const record = Buffer.alloc(46);
		record.writeUInt32LE(0x02014b50, 0);
		record.writeUInt16LE(0x314, 4); // Unix creator, ZIP 2.0
		record.writeUInt16LE(20, 6);
		record.writeUInt16LE(FLAGS, 8);
		record.writeUInt16LE(method, 10);
		record.writeUInt16LE(DATE, 14);
		record.writeUInt32LE(crc, 16);
		record.writeUInt32LE(packed.length, 20);
		record.writeUInt32LE(data.length, 24);
		record.writeUInt16LE(filename.length, 28);
		record.writeUInt32LE(0x81a40000, 38); // regular file, 0644
		record.writeUInt32LE(offset, 42);
		locals.push(local, filename, packed);
		central.push(record, filename);
		offset += local.length + filename.length + packed.length;
		centralSize += record.length + filename.length;
	}
	const end = Buffer.alloc(22);
	end.writeUInt32LE(0x06054b50, 0);
	end.writeUInt16LE(entries.length, 8);
	end.writeUInt16LE(entries.length, 10);
	end.writeUInt32LE(centralSize, 12);
	end.writeUInt32LE(offset, 16);
	return Buffer.concat([...locals, ...central, end]);
}

// Reopen the staged archive and verify its directory, entry names and payloads.
export function verifyZip(zip, entries) {
	const fail = () => { throw new Error('ZIP integrity verification failed.'); };
	const expected = new Map(entries);
	const end = zip.length - 22;
	if (end < 0 || zip.readUInt32LE(end) !== 0x06054b50 || zip.readUInt16LE(end + 4) || zip.readUInt16LE(end + 6) || zip.readUInt16LE(end + 20)) fail();
	const count = zip.readUInt16LE(end + 10);
	const centralStart = zip.readUInt32LE(end + 16);
	if (count !== expected.size || count !== zip.readUInt16LE(end + 8) || centralStart + zip.readUInt32LE(end + 12) !== end) fail();
	let cursor = centralStart, nextLocal = 0;
	for (let i = 0; i < count; i++) {
		if (cursor + 46 > end || zip.readUInt32LE(cursor) !== 0x02014b50) fail();
		const method = zip.readUInt16LE(cursor + 10), crc = zip.readUInt32LE(cursor + 16);
		const packed = zip.readUInt32LE(cursor + 20), size = zip.readUInt32LE(cursor + 24);
		const n = zip.readUInt16LE(cursor + 28), local = zip.readUInt32LE(cursor + 42);
		if (zip.readUInt16LE(cursor + 8) !== FLAGS || zip.readUInt16LE(cursor + 30) || zip.readUInt16LE(cursor + 32) || cursor + 46 + n > end || local !== nextLocal || local + 30 + n + packed > centralStart) fail();
		const name = zip.subarray(cursor + 46, cursor + 46 + n);
		const data = expected.get(name.toString('utf8'));
		if (!data || data.length !== size || zip.readUInt32LE(local) !== 0x04034b50 || zip.readUInt16LE(local + 6) !== FLAGS || zip.readUInt16LE(local + 8) !== method || zip.readUInt32LE(local + 14) !== crc || zip.readUInt32LE(local + 18) !== packed || zip.readUInt32LE(local + 22) !== size || zip.readUInt16LE(local + 26) !== n || zip.readUInt16LE(local + 28) || !zip.subarray(local + 30, local + 30 + n).equals(name)) fail();
		const payload = zip.subarray(local + 30 + n, local + 30 + n + packed);
		const actual = method === 0 ? payload : method === 8 ? inflateRawSync(payload, { maxOutputLength: Math.max(1, size) }) : fail();
		if (crc32(actual) !== crc || !actual.equals(data)) fail();
		expected.delete(name.toString('utf8'));
		nextLocal = local + 30 + n + packed;
		cursor += 46 + n;
	}
	if (expected.size || cursor !== end || nextLocal !== centralStart) fail();
}
