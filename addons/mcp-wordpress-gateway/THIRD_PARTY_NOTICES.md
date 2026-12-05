# Third-Party Notices — mcp-wordpress Gateway

The mcp-wordpress Gateway (`addons/mcp-wordpress-gateway/`) is licensed under
**GPL-3.0-or-later**. It is a Node.js service deployed on Cloudways Velocity,
not a WordPress plugin.

## Bundled runtime packages

| Package | Version (declared) | License | Upstream |
|---------|--------------------|---------|----------|
| `@modelcontextprotocol/sdk` | 1.32.0 | MIT | https://github.com/modelcontextprotocol/typescript-sdk |
| `express` | 4.22.3 | MIT | https://github.com/expressjs/express |
| `mcp-wordpress` | 3.3.36 | MIT | https://github.com/docdyhr/mcp-wordpress |

`mcp-wordpress` is the same upstream project whose 30 WordPress tools were
ported into `includes/tools/` (see the “Ported Tool Surfaces” section of
[`CREDITS.md`](../../CREDITS.md)). This gateway consumes the npm package at
runtime rather than vendoring its source.

## MIT license text

The following text applies to the MIT-licensed packages listed above.

```
MIT License

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
```

The canonical repo-wide index is [`CREDITS.md`](../../CREDITS.md).
