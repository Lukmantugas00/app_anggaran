// Removes the previous frontend build from backend/public before `npm run build:laravel`,
// so old hashed bundles do not pile up. Laravel's own files (index.php, .htaccess, ...) are kept.
import fs from 'node:fs';
import path from 'node:path';

const publicDir = path.resolve(import.meta.dirname, '..', 'backend', 'public');

for (const target of ['assets', 'index.html']) {
  fs.rmSync(path.join(publicDir, target), { recursive: true, force: true });
}

console.log(`Cleaned previous frontend build in ${publicDir}`);
