// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Drift check for the Builder Profile panel (Proposal 180).
 *
 * The panel is a pure consumer of `nvoos.builder.stats/1`: it reads the same
 * `stats.json` the engine writes. This script fails when the published schema
 * gains, loses, or renames a key that the TypeScript view model does not
 * mention. It is deliberately shallow — metric *keys* need no check because
 * the view model iterates them generically.
 */

import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const root = join(here, '..');

const schema = JSON.parse(
  readFileSync(join(root, 'docs/schemas/nvoos.builder.stats.v1.schema.json'), 'utf8'),
);
const model = readFileSync(join(root, 'src', 'lib', 'builderModel.ts'), 'utf8');

const expected = new Set();
const add = (object) => {
  for (const key of Object.keys(object ?? {})) expected.add(key);
};

add(schema.properties);
add(schema.properties?.data_quality?.properties);
add(schema.properties?.range?.properties);
add(schema.properties?.facts?.properties);

const missing = [...expected].filter((key) => !model.includes(key));

if (missing.length > 0) {
  console.error(
    `builderModel.ts does not mention these schema keys: ${missing.join(', ')}`,
  );
  process.exit(1);
}

console.log(`builder types: ${expected.size} schema keys present in builderModel.ts`);
