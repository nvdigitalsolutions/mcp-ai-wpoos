# NV oOS Frappe bridge frontend

React 19 + Vite 7 + Tailwind 4 + `@rtcamp/frappe-ui-react` **1.3.0** (exact
pin). The build output is written to `../nvoos_bridge/public/nvoos_bridge/`
and served same-origin by the Frappe app at `/assets/nvoos_bridge/nvoos_bridge/`.

## Prerequisites

- Node.js **24** (the kit documents Node 24).
- The npm `overrides` pin React to 19.2.4 so the kit's direct dependency cannot
  introduce a second copy.

## Commands

```sh
npm install
npm run build     # tsc --noEmit && vite build
npm test          # vitest
npm run dev       # VITE_MOCK_API=1 for a bench-free UI
```

`VITE_MOCK_API=1` serves deterministic fixtures from `src/api.ts`; the built
bridge never uses the mock.

## Layout

- `src/api.ts` — the same-origin Frappe method client and the mock.
- `src/App.tsx` — chat, assistant selector, manifest gating, error states.
- `src/ui/Button.tsx` — the **only** module importing the UI kit.
- `src/index.css` — Tailwind 4, the kit theme, and the `@source` directive.

## Licence

Proprietary. See `../LICENSE.txt`, `../NOTICE.md` and `../.reuse/dep5`.
`package.json` is `UNLICENSED`.
