# Brevon POS — UI design guide (UI v2, "Brevon Corporate")

The accepted design (built on `ui/v2-redesign`, merged into `master` at 49996e1). Every new page, button, dialog or
feature uses it. Brand rules come from D-014 (the live landing page) and SRS §5.1 (sidebar admin, minimal-navigation
POS, accessible contrast).

**Before building anything, open an existing page with the same pattern and copy it.** The class strings below are
taken from the code; copy them as they are.

| Pattern                    | Copy from                                                                                   |
| -------------------------- | ------------------------------------------------------------------------------------------- |
| List page (filters, table) | `pages/admin/products/Index.vue`                                                            |
| Form page (sections)       | `pages/admin/products/Form.vue`                                                             |
| KPI cards, bar chart       | `pages/admin/Dashboard.vue`, `pages/admin/reports/Sales.vue`                                |
| Cashier screen             | `layouts/PosLayout.vue`, `pages/pos/Index.vue`, `components/pos/ProductTile.vue`            |
| Money dialogs              | `components/pos/PaymentDialog.vue`, `components/pos/SaleCompleteDialog.vue`                 |
| Note / info box            | `pages/admin/inventory/Stock.vue` (line ~134)                                               |
| Settings (Heading + cards) | `layouts/settings/Layout.vue`, `pages/settings/Profile.vue`                                 |
| Sign-in and error pages    | `layouts/auth/AuthSimpleLayout.vue`, `pages/errors/Show.vue`                                |
| Admin shell                | `layouts/app/AppSidebarLayout.vue` → `AppSidebar`, `NavMain`, `AppSidebarHeader`, `AppLogo` |

---

## 1. Brand tokens

Defined in `resources/css/app.css` (`@theme inline`). Use the Tailwind names, never raw hex.

| Token      | Hex       | Tailwind            | Use                                                                |
| ---------- | --------- | ------------------- | ------------------------------------------------------------------ |
| navy       | `#1B2D52` | `brevon-navy`       | Structure: primary buttons, table heads, headings                  |
| navy-dark  | `#12203D` | `brevon-navy-dark`  | Sidebar, POS header, dialog backdrop, tooltips                     |
| navy-light | `#2C4170` | `brevon-navy-light` | Dark-mode navy surfaces (KPI card, thead)                          |
| gold       | `#C9A24A` | `brevon-gold`       | Accent lines, secondary button fill, active marks                  |
| gold-light | `#E3C77F` | `brevon-gold-light` | Figures and icons **on navy**                                      |
| cream      | `#FBF5EC` | `brevon-cream`      | Text on navy, tile image area, soft fills                          |
| cream-dark | `#F3EADB` | `brevon-cream-dark` | (= `secondary` in light mode)                                      |
| text / ink | `#2A2F3A` | `brevon-ink`        | (= `foreground`)                                                   |
| muted      | `#5E6472` | `brevon-muted`      | (= `muted-foreground`; darker than D-014's `#6B7180` for contrast) |

Semantic tokens (switch automatically in dark mode — prefer these for plain surfaces and text):

| Token                        | Light                                        | Dark                                          |
| ---------------------------- | -------------------------------------------- | --------------------------------------------- |
| `background`                 | `#F7F4EE`                                    | `#0B1428`                                     |
| `foreground`                 | `#2A2F3A`                                    | `#FBF5EC`                                     |
| `card` / `popover`           | `#FFFFFF`                                    | `#13223F`                                     |
| `primary` (+ foreground)     | navy / white                                 | gold-light / navy-dark                        |
| `secondary` (+ fg)           | `#F3EADB` / navy                             | `#1F3360` / cream                             |
| `muted` / `muted-foreground` | `#F3EEE4` / `#5E6472`                        | `#1A2B50` / `#C3C8D4`                         |
| `accent` (+ fg)              | `#EEF1F6` / navy                             | `#1F3360` / cream                             |
| `destructive`                | `#B42318`                                    | `#F97066`                                     |
| `border` / `input`           | `#E4DDD0` / `#D3CAB9`                        | `#263A66` / `#2C4170`                         |
| `ring`                       | navy                                         | gold-light                                    |
| `chart-1…5`                  | navy, gold, `#4F6B9A`, gold-light, `#8A5A2B` | gold-light, `#8FB0E8`, gold, cream, `#D99A5B` |

Shadows: `shadow-(--shadow-card)` for resting cards; `shadow-(--shadow-raised)` for dialogs, the highlight KPI card,
hovered tiles and tooltips. Radius: `--radius` is `0.5rem`; cards use `rounded-xl`, controls `rounded-md`, tiles
`rounded-lg`.

## 2. Fonts

- **DM Serif Display** — `font-display` — page titles (h1), section headings (h2), big money figures, the logo word.
- **Poppins** — `font-sans`, the body default — everything else.
- Numbers that line up use `tabular-nums`.

## 3. Page shell and header

Admin pages sit in `AppLayout` (sidebar + sticky top bar). Page body and header:

```html
<div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
    <header
        class="flex flex-wrap items-end justify-between gap-4 border-b border-border pb-4"
    >
        <div>
            <p class="eyebrow">Catalog</p>
            <h1
                class="font-display text-3xl text-brevon-navy md:text-4xl dark:text-brevon-cream"
            >
                Products
            </h1>
            <p class="text-sm text-muted-foreground">One-line subtitle.</p>
        </div>
        <button>…actions on the right…</button>
    </header>
    …
</div>
```

- **Every page header has an eyebrow** (`.eyebrow` = 0.68rem, semibold, 0.14em tracking, uppercase, muted) naming
  where the page lives:
    - admin pages: their sidebar group — **Operations, Inventory, Reports, Catalog** or **Administration**;
    - POS pages: **Point of sale**;
    - settings: **Account**;
    - Dashboard: the greeting ("Good evening, Harris").
- The header always has the `border-b border-border pb-4` divider, even with no actions (`<header class="border-b
  border-border pb-4">`).
- Shortcut: `<Heading eyebrow="Account" title="Settings" description="…" />` (`components/Heading.vue`) renders
  this header; put actions in its slot. `<Heading variant="small" title="…" description="…" />` renders a card
  section title (h2). Settings pages (`layouts/settings/Layout.vue`) use both.
- The Dashboard uses `md:p-8`, `pb-5`, and `mt-1 font-display text-4xl` for its h1 — the one exception.

## 4. Cards

```html
<section
    class="rounded-xl border border-border bg-card p-5 shadow-(--shadow-card)"
>
    …
</section>
```

Same as the `.panel` utility. Filter bars use the same card: `flex flex-wrap items-end gap-3 rounded-xl border
border-border bg-card p-4 shadow-(--shadow-card)`. Form sections add `grid gap-5 … md:grid-cols-2`.

**Section heading inside a card:**

```html
<h2 class="font-display text-lg text-brevon-navy dark:text-brevon-cream">
    Stock
</h2>
```

(Dashboard cards use `text-xl`; card headers with tools use `flex flex-wrap items-center justify-between gap-2
border-b border-border p-4`.)

## 5. KPI cards

**Highlight card — one per page**, for the headline figure (e.g. Net sales):

```html
<div
    class="relative overflow-hidden rounded-xl bg-brevon-navy p-5 text-white shadow-(--shadow-raised) dark:bg-brevon-navy-light"
>
    <span
        class="absolute inset-x-0 top-0 h-1 bg-brevon-gold"
        aria-hidden="true"
    />
    <dt class="text-sm text-brevon-cream/80">Net sales</dt>
    <dd class="mt-3 font-display text-3xl text-brevon-gold-light tabular-nums">
        ₱12,345.00
    </dd>
    <p class="mt-1 text-xs text-brevon-cream/70">note</p>
</div>
```

**Plain KPI cards** (the rest):

```html
<div class="rounded-xl border border-border bg-card p-5 shadow-(--shadow-card)">
    <dt class="text-sm text-muted-foreground">Orders</dt>
    <!-- icon: class="size-5 text-brevon-navy/60 dark:text-brevon-gold-light" -->
    <dd
        class="mt-3 text-2xl font-semibold text-brevon-navy tabular-nums dark:text-brevon-cream"
    >
        42
    </dd>
</div>
```

Wrap them in a `<dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-5">`. Smaller summary rows (Sales
report) use `p-4`, `mt-1 text-xl`, and `font-display text-2xl` on the highlight figure.

**Bar charts** (hand-built, no library): bars `rounded-t-sm bg-brevon-navy group-hover:bg-brevon-gold
dark:bg-brevon-gold-light`; gridlines `bg-[linear-gradient(to_top,var(--border)_1px,transparent_1px)]
bg-[length:100%_25%]`; tooltip `rounded-md bg-brevon-navy-dark px-2 py-1 text-xs text-white
shadow-(--shadow-raised)`; plus an `sr-only` value for each bar.

## 6. Tables

```html
<div
    class="overflow-x-auto rounded-xl border border-border bg-card shadow-(--shadow-card)"
>
    <table class="w-full text-left text-sm">
        <caption class="sr-only">
            Products
        </caption>
        <thead
            class="bg-brevon-navy text-[0.7rem] font-semibold tracking-wider text-brevon-cream uppercase dark:bg-brevon-navy-light"
        >
            <tr>
                <th scope="col" class="px-4 py-3 font-semibold">Name</th>
                …
                <th scope="col" class="px-4 py-3">
                    <span class="sr-only">Actions</span>
                </th>
            </tr>
        </thead>
        <tbody>
            <tr class="border-t border-border">
                <td class="px-4 py-3">…</td>
            </tr>
        </tbody>
    </table>
</div>
```

- Money and number columns: `text-right tabular-nums`.
- Row hover is global (`tbody tr:hover` in app.css) — don't add your own.
- **Empty state:** a single row with one cell that spans every column. app.css turns it into the centred empty state
  (gold inbox icon on a muted circle, muted text, 3rem padding) automatically:

    ```html
    <tr v-if="!rows.length">
        <td colspan="6" class="px-4 py-10 text-center text-muted-foreground">
            No products match.
        </td>
    </tr>
    ```

## 7. Buttons

From `components/ui/button/index.ts`:

| Variant       | Looks like                                           | Use for                                |
| ------------- | ---------------------------------------------------- | -------------------------------------- |
| `default`     | navy fill, white text, hover navy-dark               | The main action                        |
| `secondary`   | gold fill, navy-dark text, hover gold-light          | Highlighted second action ("Open POS") |
| `outline`     | card (white) fill, `border-input`, hover navy border | Cancel, Back, Print, filters           |
| `ghost`       | no fill, accent on hover                             | Icon buttons in rows                   |
| `destructive` | red fill, white text                                 | Delete / refund confirm                |
| `link`        | navy text, underline on hover                        | Inline links                           |

**Every control is at least 44px tall, so admin pages work on a tablet:**

| Control                                                | Height                                                                    |
| ------------------------------------------------------ | ------------------------------------------------------------------------- |
| `Button` `default` / `outline` / `secondary` / `ghost` | `h-11`; `lg` `h-11`; `icon` / `icon-lg` `size-11`                         |
| `Button` `sm` / `icon-sm` (row actions)                | `h-8` / `size-8` with a mouse, `pointer-coarse:h-11` / `size-11` on touch |
| `Input`, `SelectTrigger` (default)                     | `h-11`                                                                    |
| Native `<select>` — `selectClass` in `lib/format.ts`   | `h-11` (don't override it with `'h-10'`)                                  |
| Pagination, filter tabs, checkbox labels               | `min-h-11` (`min-w-11` for page numbers)                                  |
| Sidebar nav items (`NavMain`)                          | `h-9`, `pointer-coarse:h-11` on touch                                     |

Counter screens go bigger: money buttons in dialogs `min-h-12`, the pay button `min-h-14 w-full text-lg`, cashier
header tabs `min-h-11`. Inputs, selects and buttons share the 44px height, so filter bars line up with `items-end`.

## 8. Dialogs

`DialogContent` already gives `rounded-xl border border-t-4 border-t-brevon-gold bg-card p-6
shadow-(--shadow-raised)`, and `DialogOverlay` gives `bg-brevon-navy-dark/60`. Don't override them.

- Title: `<DialogTitle class="font-display text-2xl">`.
- **Money band** (amount due, change, refund):

    ```html
    <div
        class="flex items-center justify-between rounded-lg bg-brevon-navy px-4 py-3 text-brevon-cream/80 dark:bg-brevon-navy-dark"
    >
        <span class="text-xs font-medium tracking-[0.14em] uppercase"
            >Amount due</span
        >
        <span
            class="font-display text-4xl leading-none text-brevon-gold-light tabular-nums"
            >₱279.00</span
        >
    </div>
    ```

    The "Sale complete" version is centred with a gold top line: `relative overflow-hidden rounded-xl bg-brevon-navy
  px-4 py-6 text-center` + `absolute inset-x-0 top-0 h-1 bg-brevon-gold` + figure `font-display text-5xl text-white`.

- Selectable option rows: `flex min-h-12 cursor-pointer items-center gap-3 rounded-lg border border-border px-3
  has-[:checked]:border-brevon-navy has-[:checked]:bg-brevon-cream dark:has-[:checked]:bg-brevon-navy-dark`.
- Footer buttons on touch screens: `min-h-12`.

## 9. Notes and messages

**Note / hint box** (gold left border on secondary):

```html
<div
    class="rounded-lg border border-l-4 border-border border-l-brevon-gold bg-secondary p-3 text-sm"
>
    …
</div>
```

Error message inside a panel: `rounded-md bg-red-100 px-3 py-2 text-sm text-red-900 dark:bg-red-950/40
dark:text-red-300`. Warning box: `rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-950
dark:border-amber-800/60 dark:bg-amber-950/40 dark:text-amber-200`. Field errors use `<InputError>`.

## 10. Status badges

`components/StatusBadge.vue` — `inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold`, with
`tone`:

| tone      | light                                    | dark                                           | Example                 |
| --------- | ---------------------------------------- | ---------------------------------------------- | ----------------------- |
| `success` | `bg-emerald-100 text-emerald-900`        | `dark:bg-emerald-950/40 dark:text-emerald-300` | Active, Completed       |
| `warning` | `bg-amber-100 text-amber-900`            | `dark:bg-amber-950/40 dark:text-amber-300`     | Low stock, Needs review |
| `danger`  | `bg-red-100 text-red-900`                | `dark:bg-red-950/40 dark:text-red-300`         | Sold out, Rejected      |
| `info`    | `bg-sky-100 text-sky-900`                | `dark:bg-sky-950/40 dark:text-sky-300`         | Pending                 |
| `neutral` | `bg-secondary text-secondary-foreground` | (token switches by itself)                     | Archived, Inactive      |

These are the only non-brand colours allowed, and only as status tints. **Every light tint carries its `dark:`
pair** (`bg-*-100`/`bg-*-50` → `dark:bg-*-950/40`; `text-*-900` → `dark:text-*-300`; `text-red-700`/`-600` →
`dark:text-red-400`; `border-*-200`/`-300` → `dark:border-*-800/60`), so nothing shows as a bright pill on navy.
Always use `StatusBadge`, never hand-made pills. POS tile stock chips: `rounded px-1.5 py-0.5 text-[0.68rem]
font-semibold` with the same tints and dark pairs.

## 11. Icons (`@lucide/vue`)

Size `size-4` in buttons and nav, `size-5` on KPI cards and category rails; decorative icons get
`aria-hidden="true"`.

| Area                 | Icon              | Area                    | Icon             |
| -------------------- | ----------------- | ----------------------- | ---------------- |
| Dashboard            | `LayoutGrid`      | Sales report            | `ChartColumn`    |
| POS                  | `ShoppingCart`    | Refunds & voids         | `Undo2`          |
| My shift             | `Timer`           | Discounts (given/setup) | `BadgePercent`   |
| Shifts / Cash diff.  | `Coins`           | Stock in & out          | `ArrowLeftRight` |
| Products             | `Croissant`       | Waste                   | `Trash2`         |
| Categories           | `FolderTree`      | Locations               | `MapPin`         |
| Stock on hand        | `Package`         | Store settings          | `Settings2`      |
| Stock movements      | `History`         | Payment methods         | `Wallet`         |
| Counts & adjustments | `ClipboardCheck`  | Users                   | `Users`          |
| Dispatches           | `Truck`           | Roles                   | `ShieldCheck`    |
| Orders (POS)         | `ReceiptText`     | Audit log               | `ScrollText`     |
| Back office (POS)    | `LayoutDashboard` | System logs             | `Activity`       |
| Log out              | `LogOut`          | Date in top bar         | `CalendarDays`   |

POS categories (`categoryIcon` in `pages/pos/Index.vue`): All `LayoutGrid`, Regular `Donut`, Premium `Sparkles`,
Assorted boxes `Package`, Coffee `Coffee`, Matcha `Leaf`, Lemonade `CupSoda`, Combos `Gift`. Sale complete
`CheckCircle2`. Settings: Profile `UserRound`, Security `ShieldCheck`, Appearance `Palette`. New nav items go in `composables/useNavGroups.ts`.

## 12. Navigation

- **Admin:** SRS §5.1 sidebar (`AppSidebar`, `collapsible="icon"`), navy-dark, grouped Operations / Inventory /
  Reports / Catalog / Administration. Group labels: `text-[0.66rem] font-semibold tracking-[0.16em]
  text-brevon-gold-light/80 uppercase`. Active item: `bg-brevon-navy text-white` with a gold inset bar
  `shadow-[inset_3px_0_0_0_var(--color-brevon-gold)]` and a gold-light icon. Top bar (`AppSidebarHeader`): `h-16
  border-b bg-card`, breadcrumbs, Manila date/time, gold "Open POS" button.
- **POS:** `PosLayout` — `h-16 border-b-2 border-brevon-gold bg-brevon-navy-dark` header; tabs Sale / Orders /
  Shift / Back office; active tab `bg-brevon-gold text-brevon-navy-dark`, others `text-brevon-cream/80
  hover:bg-white/[0.06]`. Minimal navigation only.

## 13. Dark mode

Toggled with the `.dark` class (Appearance settings). The semantic tokens switch by themselves; the brand classes
don't, so pair them (status tints: see §10):

| Light                                                | Add                                                                        |
| ---------------------------------------------------- | -------------------------------------------------------------------------- |
| `text-brevon-navy` (headings, figures)               | `dark:text-brevon-cream` (figures on tiles: `dark:text-brevon-gold-light`) |
| `bg-brevon-navy` (KPI highlight, thead, active rail) | `dark:bg-brevon-navy-light`                                                |
| `bg-brevon-navy` (money band, sale complete)         | `dark:bg-brevon-navy-dark`                                                 |
| `bg-brevon-cream` (tile image, selected option)      | `dark:bg-brevon-navy-dark`                                                 |
| bars `bg-brevon-navy`                                | `dark:bg-brevon-gold-light`                                                |
| KPI icons `text-brevon-navy/60`                      | `dark:text-brevon-gold-light`                                              |
| outline/inputs                                       | already `dark:bg-input/30` in the primitives                               |

Check every new screen in both modes.

## 14. Tablet and responsive

- POS product grid: `grid grid-cols-[repeat(auto-fill,minmax(9.5rem,1fr))] gap-3`; tiles `min-h-40`.
- POS layout: category rail becomes a horizontal scroller below `md` (`md:w-24 lg:w-[7.5rem]` as a column); cart
  `md:w-[18rem] lg:w-[22rem] xl:w-[26rem]`, `max-h-[55svh]` when stacked.
- Header labels hide on small screens (`hidden md:inline`), icons stay.
- The admin sidebar collapses to icons (tooltips show the titles).
- Admin grids go one column first: `sm:grid-cols-2 lg:grid-cols-4`, forms `md:grid-cols-2`, tables in
  `overflow-x-auto`.

## 15. Accessibility

- Keep the focus rings: global `:focus-visible` = 2px navy outline (gold-light on navy surfaces —
  `focus-visible:outline-brevon-gold-light`). Never `outline-none` without a replacement.
- Icon-only buttons need `aria-label` (e.g. ``:aria-label="`One more ${line.name}`"``); decorative icons
  `aria-hidden="true"`; tables get an `sr-only` caption; charts an `sr-only` value per bar.
- Gold is a fill behind navy text (5.7:1) or a line — never text on cream (2.2:1).
- Motion: use `animate-fade` (240 ms); app.css turns all animation off under `prefers-reduced-motion`.

## 16. Don'ts

- No pink, yellow, mint or other bright fills; no new colours outside the tokens (status tints in §10 are the only
  exception).
- No cartoon or doughnut illustrations or playful/neubrutalist styling (rejected twice).
- No gold text on cream or white backgrounds.
- Don't restyle the primitives per page (`DialogContent`, `Button`) — use their variants.
- Never remove or rename `data-test` attributes; tests rely on them.
- Don't add a light status tint without its `dark:` pair, or a control under 44px tall.
- The starter-kit header layout, split/card auth layouts, `NavFooter` and `PhasePlaceholder` were deleted; the
  sidebar layout and `AuthSimpleLayout` are the only layouts.
