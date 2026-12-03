# JavaScript tests

Run all of them:   `npm test`
Watch while coding: `npm run test:watch`
Run one file:      `npx vitest run tests/js/launcherPage.test.js`

First time only: `npm install` (adds Vitest, Vue Test Utils and jsdom).
`routeNames.test.js` also needs `php` on the command line (the same one you use for `php artisan`).

These tests never touch the database or the server. They open the real Vue pages in a simulated
browser, click and type like a user, and check what is shown and what would be sent to the server.

## What is covered

| File | What it protects |
|---|---|
| `vuePages.test.js` | Safety net over ALL Vue files: every file compiles, every import resolves, every page a controller shows exists, the ERP and Analysis & Planning page shells stay separate, project rules (no string templates, no hidden inputs holding v-model, no `text-left`) |
| `routeNames.test.js` | Every `route('name')` used by a page exists on the server (reads `php artisan route:list`) |
| `useLocale.test.js` | The English/Arabic switch: starting language, toggle, `<html dir>`, `n()` / `t()` pickers, local date |
| `usePermissions.test.js` | Which buttons a user may see (Super Admin, listed permissions, nobody) |
| `launcherPage.test.js` | The intro page after login: product cards, validity line, empty state, language, Sign out |
| `analysisPages.test.js` | Analysis & Planning: top bar and user menu, tabs, overview tiles, the Data source setting and what Save sends |

## Support files (not tests)

- `_setup.js`   clean browser before every test
- `_helpers.js` walking folders, reading files
- `_pageHelpers.js` stand-ins for Inertia (Link, router, usePage, useForm that RECORDS what would be saved), `route()`, `openPage()`, `state()`

## Writing a page test — the pattern

```js
vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)
import Page from '../../resources/js/Pages/Something/Index.vue'

beforeEach(() => { resetPageWorld(); useLocale().setLocale('en') })

test('what the user can do', async () => {
    const w = openPage(Page, { /* props exactly as the controller sends them */ })
    await w.find('button').trigger('click')
    expect(saved[0].data).toEqual({ ... })       // what would be sent to the server
    expect(inertiaMock.router.post).toHaveBeenCalledWith('/logout')
})
```

Work out the expected numbers by hand first (write the arithmetic in a comment), then assert them.

## Known old leftovers (listed in the tests so a NEW slip fails)

- `Procurement/CreateEdit.vue` has an `<input type="hidden" v-model>` (harmless — the value is already in the form).
- `Components/TagInput.vue` uses `text-left`.
- `TagInput.vue`, `SubscriptionAlert.vue` and `stores/subscription.js` use routes that do not exist; nothing mounts them.
- Controllers can show `Accounting/Accounts/CreateEdit`, `Companies/Show`, `Slaughter/Show`, which were never built; no screen links to them.
