#!/usr/bin/env node
// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Generate THIRD_PARTY_NOTICES.md for the NV oOS Complete Console.
 *
 * The console ships a prebuilt `dist/` bundle (Velocity runs no build step),
 * so the bundled third-party packages are not visible from the mirror's
 * `package.json` — the sync workflow strips dependencies. This script walks
 * `package-lock.json` from the app's runtime dependencies and writes a
 * self-contained notices file:
 *
 *   - a summary table (package, version, licence);
 *   - each package's own LICENSE / NOTICE text, verbatim;
 *   - the full canonical Apache License 2.0 text (the @ai-sdk packages ship
 *     only the short Apache boilerplate, and Apache-2.0 §4(a) requires a copy
 *     of the licence to accompany the distribution).
 *
 * Obligations satisfied for a redistributed binary bundle:
 *   - MIT / ISC / BSD: retain the copyright and permission notice in copies;
 *   - Apache-2.0 §4: give recipients a copy of the licence, retain notices,
 *     reproduce NOTICE attributions.
 *
 * Usage:
 *   node scripts/generate-third-party-notices.mjs           # write the file
 *   node scripts/generate-third-party-notices.mjs --check   # verify freshness
 *
 * Run by `npm run sync:dist`; also `npm run notices`.
 */

import { readFileSync, readdirSync, statSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const appDir = dirname(dirname(fileURLToPath(import.meta.url)));
const outputPath = join(appDir, 'THIRD_PARTY_NOTICES.md');
const checkOnly = process.argv.includes('--check');

// Type-only declaration packages ship no runtime code and are never compiled
// into dist/, so they are not bundled dependencies for notice purposes.
const TYPE_ONLY = /^@types\//;

// LICENSE / LICENCE / COPYING / NOTICE files at a package root: LICENSE,
// LICENSE.md, LICENSE-MIT, LICENSE-APACHE, COPYING, NOTICE.txt, … Script
// filenames such as cytoscape's `license-update.mjs` must not match.
const LICENCE_FILE =
  /^(licen[cs]e|copying|notice)([._-][a-z0-9]+)*(\.(md|txt|markdown|rst))?$/i;

const APACHE_2_0 = `                                 Apache License
                           Version 2.0, January 2004
                        http://www.apache.org/licenses/

   TERMS AND CONDITIONS FOR USE, REPRODUCTION, AND DISTRIBUTION

   1. Definitions.

      "License" shall mean the terms and conditions for use, reproduction,
      and distribution as defined by Sections 1 through 9 of this document.

      "Licensor" shall mean the copyright owner or entity authorized by
      the copyright owner that is granting the License.

      "Legal Entity" shall mean the union of the acting entity and all
      other entities that control, are controlled by, or are under common
      control with that entity. For the purposes of this definition,
      "control" means (i) the power, direct or indirect, to cause the
      direction or management of such entity, whether by contract or
      otherwise, or (ii) ownership of fifty percent (50%) or more of the
      outstanding shares, or (iii) beneficial ownership of such entity.

      "You" (or "Your") shall mean an individual or Legal Entity
      exercising permissions granted by this License.

      "Source" form shall mean the preferred form for making modifications,
      including but not limited to software source code, documentation
      source, and configuration files.

      "Object" form shall mean any form resulting from mechanical
      transformation or translation of a Source form, including but
      not limited to compiled object code, generated documentation,
      and conversions to other media types.

      "Work" shall mean the work of authorship, whether in Source or
      Object form, made available under the License, as indicated by a
      copyright notice that is included in or attached to the work
      (an example is provided in the Appendix below).

      "Derivative Works" shall mean any work, whether in Source or Object
      form, that is based on (or derived from) the Work and for which the
      editorial revisions, annotations, elaborations, or other modifications
      represent, as a whole, an original work of authorship. For the purposes
      of this License, Derivative Works shall not include works that remain
      separable from, or merely link (or bind by name) to the interfaces of,
      the Work and Derivative Works thereof.

      "Contribution" shall mean any work of authorship, including
      the original version of the Work and any modifications or additions
      to that Work or Derivative Works thereof, that is intentionally
      submitted to Licensor for inclusion in the Work by the copyright owner
      or by an individual or Legal Entity authorized to submit on behalf of
      the copyright owner. For the purposes of this definition, "submitted"
      means any form of electronic, verbal, or written communication sent
      to the Licensor or its representatives, including but not limited to
      communication on electronic mailing lists, source code control systems,
      and issue tracking systems that are managed by, or on behalf of, the
      Licensor for the purpose of discussing and improving the Work, but
      excluding communication that is conspicuously marked or otherwise
      designated in writing by the copyright owner as "Not a Contribution."

      "Contributor" shall mean Licensor and any individual or Legal Entity
      on behalf of whom a Contribution has been received by Licensor and
      subsequently incorporated within the Work.

   2. Grant of Copyright License. Subject to the terms and conditions of
      this License, each Contributor hereby grants to You a perpetual,
      worldwide, non-exclusive, no-charge, royalty-free, irrevocable
      copyright license to reproduce, prepare Derivative Works of,
      publicly display, publicly perform, sublicense, and distribute the
      Work and such Derivative Works in Source or Object form.

   3. Grant of Patent License. Subject to the terms and conditions of
      this License, each Contributor hereby grants to You a perpetual,
      worldwide, non-exclusive, no-charge, royalty-free, irrevocable
      (except as stated in this section) patent license to make, have made,
      use, offer to sell, sell, import, and otherwise transfer the Work,
      where such license applies only to those patent claims licensable
      by such Contributor that are necessarily infringed by their
      Contribution(s) alone or by combination of their Contribution(s)
      with the Work to which such Contribution(s) was submitted. If You
      institute patent litigation against any entity (including a
      cross-claim or counterclaim in a lawsuit) alleging that the Work
      or a Contribution incorporated within the Work constitutes direct
      or contributory patent infringement, then any patent licenses
      granted to You under this License for that Work shall terminate
      as of the date such litigation is filed.

   4. Redistribution. You may reproduce and distribute copies of the
      Work or Derivative Works thereof in any medium, with or without
      modifications, and in Source or Object form, provided that You
      meet the following conditions:

      (a) You must give any other recipients of the Work or
          Derivative Works a copy of this License; and

      (b) You must cause any modified files to carry prominent notices
          stating that You changed the files; and

      (c) You must retain, in the Source form of any Derivative Works
          that You distribute, all copyright, patent, trademark, and
          attribution notices from the Source form of the Work,
          excluding those notices that do not pertain to any part of
          the Derivative Works; and

      (d) If the Work includes a "NOTICE" text file as part of its
          distribution, then any Derivative Works that You distribute must
          include a readable copy of the attribution notices contained
          within such NOTICE file, excluding those notices that do not
          pertain to any part of the Derivative Works, in at least one
          of the following places: within a NOTICE text file distributed
          as part of the Derivative Works; within the Source form or
          documentation, if provided along with the Derivative Works; or,
          within a display generated by the Derivative Works, if and
          wherever such third-party notices normally appear. The contents
          of the NOTICE file are for informational purposes only and
          do not modify the License. You may add Your own attribution
          notices within Derivative Works that You distribute, alongside
          or as an addendum to the NOTICE text from the Work, provided
          that such additional attribution notices cannot be construed
          as modifying the License.

      You may add Your own copyright statement to Your modifications and
      may provide additional or different license terms and conditions
      for use, reproduction, or distribution of Your modifications, or
      for any such Derivative Works as a whole, provided Your use,
      reproduction, and distribution of the Work otherwise complies with
      the conditions stated in this License.

   5. Submission of Contributions. Unless You explicitly state otherwise,
      any Contribution intentionally submitted for inclusion in the Work
      by You to the Licensor shall be under the terms and conditions of
      this License, without any additional terms or conditions.
      Notwithstanding the above, nothing herein shall supersede or modify
      the terms of any separate license agreement you may have executed
      with Licensor regarding such Contributions.

   6. Trademarks. This License does not grant permission to use the trade
      names, trademarks, service marks, or product names of the Licensor,
      except as required for reasonable and customary use in describing the
      origin of the Work and reproducing the content of the NOTICE file.

   7. Disclaimer of Warranty. Unless required by applicable law or
      agreed to in writing, Licensor provides the Work (and each
      Contributor provides its Contributions) on an "AS IS" BASIS,
      WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or
      implied, including, without limitation, any warranties or conditions
      of TITLE, NON-INFRINGEMENT, MERCHANTABILITY, or FITNESS FOR A
      PARTICULAR PURPOSE. You are solely responsible for determining the
      appropriateness of using or redistributing the Work and assume any
      risks associated with Your exercise of permissions under this License.

   8. Limitation of Liability. In no event and under no legal theory,
      whether in tort (including negligence), contract, or otherwise,
      unless required by applicable law (such as deliberate and grossly
      negligent acts) or agreed to in writing, shall any Contributor be
      liable to You for damages, including any direct, indirect, special,
      incidental, or consequential damages of any character arising as a
      result of this License or out of the use or inability to use the
      Work (including but not limited to damages for loss of goodwill,
      work stoppage, computer failure or malfunction, or any and all
      other commercial damages or losses), even if such Contributor
      has been advised of the possibility of such damages.

   9. Accepting Warranty or Additional Liability. While redistributing
      the Work or Derivative Works thereof, You may choose to offer,
      and charge a fee for, acceptance of support, warranty, indemnity,
      or other liability obligations and/or rights consistent with this
      License. However, in accepting such obligations, You may act only
      on Your own behalf and on Your sole responsibility, not on behalf
      of any other Contributor, and only if You agree to indemnify,
      defend, and hold each Contributor harmless for any liability
      incurred by, or claims asserted against, such Contributor by reason
      of your accepting any such warranty or additional liability.

   END OF TERMS AND CONDITIONS

   APPENDIX: How to apply the Apache License to your work.

      To apply the Apache License to your work, attach the following
      boilerplate notice, with the fields enclosed by brackets "[]"
      replaced with your own identifying information. (Don't include
      the brackets!)  The text should be enclosed in the appropriate
      comment syntax for the file format. We also recommend that a
      file or class name and description of purpose be included on the
      same "printed page" as the copyright notice for easier
      identification within third-party archives.

   Copyright [yyyy] [name of copyright owner]

   Licensed under the Apache License, Version 2.0 (the "License");
   you may not use this file except in compliance with the License.
   You may obtain a copy of the License at

       http://www.apache.org/licenses/LICENSE-2.0

   Unless required by applicable law or agreed to in writing, software
   distributed under the License is distributed on an "AS IS" BASIS,
   WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
   See the License for the specific language governing permissions and
   limitations under the License.`;

/** Resolve a dependency from `fromKey` using Node's node_modules walk-up. */
function resolveDependency(packages, fromKey, dependency) {
  let base = fromKey;
  for (;;) {
    const candidate = base
      ? `${base}/node_modules/${dependency}`
      : `node_modules/${dependency}`;
    if (packages[candidate]) {
      return candidate;
    }
    if (!base) {
      return null;
    }
    const nested = base.lastIndexOf('/node_modules/');
    base = nested >= 0 ? base.slice(0, nested) : '';
  }
}

/** BFS the runtime dependency closure from the root package in the lockfile. */
function collectRuntimeClosure(packages) {
  const seen = new Set();
  const queue = [''];
  while (queue.length > 0) {
    const key = queue.shift();
    if (seen.has(key)) {
      continue;
    }
    seen.add(key);
    const entry = packages[key] ?? {};
    const dependencies = {
      ...(entry.dependencies ?? {}),
      ...(entry.optionalDependencies ?? {}),
    };
    for (const dependency of Object.keys(dependencies)) {
      const resolved = resolveDependency(packages, key, dependency);
      if (resolved && !seen.has(resolved)) {
        queue.push(resolved);
      }
    }
  }
  seen.delete('');
  return [...seen];
}

/** Package name from a lockfile node_modules key. */
function nameFromKey(key) {
  const marker = key.lastIndexOf('node_modules/');
  return key.slice(marker + 'node_modules/'.length);
}

function readJson(path) {
  try {
    return JSON.parse(readFileSync(path, 'utf8'));
  } catch {
    return null;
  }
}

function repositoryUrl(value) {
  if (!value) {
    return null;
  }
  let url = typeof value === 'string' ? value : value.url;
  if (!url) {
    return null;
  }
  url = String(url)
    .replace(/^git\+/, '')
    .replace(/^git:\/\//, 'https://')
    .replace(/^github:/, 'https://github.com/')
    .replace(/^git@github\.com:/, 'https://github.com/')
    .replace(/\.git$/, '');
  return url;
}

/** License/notice files shipped at the package root, sorted deterministically. */
function licenceFiles(dir) {
  let names;
  try {
    names = readdirSync(dir);
  } catch {
    return [];
  }
  return names
    .filter((name) => LICENCE_FILE.test(name))
    .filter((name) => {
      try {
        return statSync(join(dir, name)).isFile();
      } catch {
        return false;
      }
    })
    .sort((a, b) => a.localeCompare(b))
    .map((name) => ({
      name,
      text: readFileSync(join(dir, name), 'utf8')
        .replace(/\r\n/g, '\n')
        .replace(/\s+$/, ''),
    }))
    .filter((file) => file.text.length > 0);
}

function fenced(text) {
  const longest = Math.max(0, ...[...text.matchAll(/`+/g)].map((m) => m[0].length));
  const fence = '`'.repeat(Math.max(3, longest + 1));
  return `${fence}text\n${text}\n${fence}`;
}

function buildNotices() {
  const lock = readJson(join(appDir, 'package-lock.json'));
  if (!lock || !lock.packages) {
    throw new Error(
      'package-lock.json is missing or has no `packages` map — run `npm install` first.',
    );
  }

  const packages = lock.packages;
  const entries = collectRuntimeClosure(packages)
    .map((key) => {
      const entry = packages[key] ?? {};
      const dir = join(appDir, key);
      const meta = readJson(join(dir, 'package.json')) ?? {};
      const name = meta.name || nameFromKey(key);
      return {
        key,
        name,
        version: entry.version || meta.version || 'unknown',
        licence: entry.license || meta.license || 'UNKNOWN',
        repository: repositoryUrl(meta.repository) || repositoryUrl(entry.repository),
        files: licenceFiles(dir),
      };
    })
    .filter((entry) => !TYPE_ONLY.test(entry.name))
    .sort(
      (a, b) =>
        a.name.localeCompare(b.name) ||
        a.version.localeCompare(b.version) ||
        a.key.localeCompare(b.key),
    );

  const lines = [];

  lines.push('<!-- Generated by scripts/generate-third-party-notices.mjs — do not edit by hand. -->');
  lines.push('');
  lines.push('# Third-Party Notices — NV oOS Complete Console');
  lines.push('');
  lines.push(
    'The NV oOS Complete Console — including its prebuilt `dist/` bundle, which',
  );
  lines.push(
    'compiles in the proprietary NV oOS Pro SPA v2 (`LicenseRef-Proprietary`) — is',
  );
  lines.push('proprietary software. See [`LICENSE.txt`](LICENSE.txt).');
  lines.push('');
  lines.push(
    'The prebuilt bundle includes the third-party packages listed below. They',
  );
  lines.push(
    'remain under their own upstream licences; nothing in `LICENSE.txt` re-licenses',
  );
  lines.push(
    'them, and nothing in their licences re-licenses the proprietary code of',
  );
  lines.push('NV Digital Solutions.');
  lines.push('');
  lines.push(
    'This file is generated from `package-lock.json` — the runtime dependency',
  );
  lines.push(
    'closure of the app, i.e. the packages Vite compiles into `dist/`.',
  );
  lines.push(
    'TypeScript type-only packages (`@types/*`) ship no runtime code and are',
  );
  lines.push(
    'omitted. Regenerate with `npm run notices` (also run by `npm run sync:dist`).',
  );
  lines.push('');
  lines.push(`Bundled third-party packages: **${entries.length}**.`);
  lines.push('');
  lines.push('## Summary');
  lines.push('');
  lines.push('| Package | Version | Licence |');
  lines.push('| --- | --- | --- |');
  for (const entry of entries) {
    lines.push(`| \`${entry.name}\` | ${entry.version} | ${entry.licence} |`);
  }
  lines.push('');
  lines.push('## Third-party licences and notices');
  lines.push('');
  lines.push(
    'Each package follows with the licence and notice files shipped in its npm',
  );
  lines.push('package, reproduced verbatim.');
  lines.push('');

  for (const entry of entries) {
    lines.push(`### ${entry.name} ${entry.version} — ${entry.licence}`);
    lines.push('');
    if (entry.repository) {
      lines.push(`Source: ${entry.repository}`);
      lines.push('');
    }
    if (entry.files.length === 0) {
      lines.push(
        `> No licence file was shipped in this package; the licence declared in its \`package.json\` is \`${entry.licence}\`.`,
      );
      lines.push('');
    } else {
      for (const file of entry.files) {
        lines.push(`\`${file.name}\`:`);
        lines.push('');
        lines.push(fenced(file.text));
        lines.push('');
      }
    }
    if (entry.licence.includes('Apache-2.0')) {
      lines.push(
        'The full Apache License 2.0 text is reproduced in [Appendix A](#appendix-a-apache-license-20).',
      );
      lines.push('');
    }
  }

  lines.push('## Appendix A: Apache License 2.0');
  lines.push('');
  lines.push(
    'Canonical text of the Apache License, Version 2.0, included because the',
  );
  lines.push(
    '`@ai-sdk/*` packages ship only the short Apache boilerplate (their `LICENSE`',
  );
  lines.push(
    'file carries the copyright line but not the licence body).',
  );
  lines.push('');
  lines.push(fenced(APACHE_2_0));
  lines.push('');

  return lines.join('\n');
}

let output;
try {
  output = buildNotices();
} catch (error) {
  console.error(`[third-party-notices] ${error instanceof Error ? error.message : error}`);
  process.exit(1);
}

if (checkOnly) {
  let current = '';
  try {
    current = readFileSync(outputPath, 'utf8').replace(/\r\n/g, '\n');
  } catch {
    console.error(
      '[third-party-notices] THIRD_PARTY_NOTICES.md is missing — run `npm run notices`.',
    );
    process.exit(1);
  }
  if (current !== output) {
    console.error(
      '[third-party-notices] THIRD_PARTY_NOTICES.md is stale — run `npm run notices` and commit it.',
    );
    process.exit(1);
  }
  console.log('✅ THIRD_PARTY_NOTICES.md matches the lockfile dependency closure.');
  process.exit(0);
}

writeFileSync(outputPath, output, 'utf8');
console.log(
  `[third-party-notices] wrote ${outputPath} (${output.length} bytes).`,
);
