import fs from 'node:fs';
import path from 'node:path';

const root = process.cwd();
const from = path.join(root, 'resources', 'js');
const to = path.join(root, 'public', 'assets', 'js');

fs.mkdirSync(to, { recursive: true });

for (const entry of fs.readdirSync(from)) {
  const source = path.join(from, entry);
  if (!fs.statSync(source).isFile() || !entry.endsWith('.js')) continue;
  fs.copyFileSync(source, path.join(to, entry));
  console.log(`copied ${entry}`);
}
