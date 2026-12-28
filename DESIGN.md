# The Con: LCARS design system

The app uses the **LCARS Media Console** design system for type, layout, shape and components, recolored with this app's own **blue palette**. This file says how the two fit together.

LCARS is the fictional computer interface from _Star Trek: The Next Generation_. Borrow its visual grammar only: no franchise logos, insignia or catchphrases in the UI.

## Where things live

| File | Holds |
| --- | --- |
| `resources/css/lcars-tokens.css` | Palette, role tokens, spacing, shape, frame geometry, Red alert theme |
| `resources/css/lcars.css` | Component classes, all prefixed `lc-` |
| `resources/css/lcars-quill.css` | Rich text editor skin (unlayered, because Quill's own CSS is) |
| `resources/css/app.css` | Maps the roles onto Tailwind and shadcn/ui color names |
| `resources/js/components/lcars/` | `Frame`, `RailItem`, `Section`, `Readout`, `Status` |
| `resources/js/layouts/ConsoleLayout.vue` | The two-frame console: chosen section on top, services below |
| `resources/js/components/ui/` | shadcn/ui primitives, restyled with the `lc-` classes |

## Principles

1. **Color is structure.** Solid blocks carry the layout. A black 4px seam (`--space-1`) separates blocks, in place of borders, dividers and shadows. No gradients, no shadows.
2. **The frame is the brand.** Every screen sits in a `Frame`: elbow top left, header bar running to the page title, numbered rail down the left. The console stacks two: the top frame shows the section picked on its rail, and the bottom frame always shows the services.
3. **Everything has a number.** Sections have a two-digit code; small counts are zero-padded (`pad()` in `lib/utils.ts`).
4. **Text on a block is black, right-aligned and bottom-anchored** (`--ink-on-color`).
5. **Data is the content.** Decoration is limited to the frame and its two header segments.

## Color

Components use roles, never palette names.

| Role | Standard | Used for |
| --- | --- | --- |
| `--frame` | sky `#67abff` | Elbow, header bar, titles, field labels |
| `--action` | cyan `#22d3ee` | The main action, the current rail item, pressed filters, focused input cap, text links |
| `--nav-a` | pale sky `#b1d9ff` | Rail, secondary buttons, input caps, row nubs |
| `--nav-b` | deep cyan `#0891b2` | Rail, quiet buttons (Cancel, Edit, Details), default readouts |
| `--nav-c` | sky `#67abff` | Rail, tertiary buttons, block headers, section rules |
| `--rail-fill` | indigo `#1034b1` | The empty block that closes the rail. No text |
| `--highlight` | pale cyan `#a5f3fc` | Done rows |
| `--accent` | pale sky `#b1d9ff` | Counts, dates |
| `--seg-a`, `--seg-b` | indigo, signal blue `#0056c5` | Header segments. No text |
| `--signal-ok` / `-warn` / `-danger` / `-info` | green, tan, red-orange, sky | Status only, always with a label. Danger is also for destructive buttons |

Indigo and signal blue are too dark for black text, so they never carry a label. `tests/Unit/LcarsTokensTest.php` checks the contrast of every role that does.

Keep `--action` scarce: one main action per section. Everything else uses the secondary, tertiary or quiet button.

**Grounds:** the page is black (`--ground`). Content sits in wells (`--surface-100`). A container with that background needs `lc-raised`, so rows and inputs inside it drop back to black and stay visible.

**Red alert:** set `data-theme="red-alert"` on `<html>` to turn the console red. It is for a critical state only, alongside a danger alert. Nothing in the app sets it yet.

There is no light theme.

## Type

**Antonio** for everything, **Share Tech Mono** for dates, tags, URLs and codes. Both are self-hosted. Nothing is set below 13px. Labels, titles and buttons are uppercased by the styles: write them in normal case in the markup.

## Shape and motion

Blocks are square. Curves appear only at ends and corners: pill caps on the outer end of a bar or group, and the elbow. A button alone is a pill; in an `lc-btn-group` the first takes `shape="cap-left"`, the last `shape="cap-right"`, the rest `shape="block"`.

State changes are instant. The only animations are the stepped blink on a pulsing `Status` and the loading spinner.

## Sections

| Code | Section |
| --- | --- |
| 00 | Console (link home) |
| 01 | To do |
| 02 | Notes |
| 03 | Weather |
| 04 | Services |
| 05 | Settings: profile |
| 06 | Password |
| 07 | Two-factor |
| 08 | Dashboard |

## The console

`ConsoleLayout` fills the window. The bottom frame takes 36% of the height, and each frame's body scrolls on its own, so the services never leave the screen. Its rail holds the actions: Add service, Settings, Log out, Factory reset. Windows under 480px tall stack the frames and scroll as one page.

## Narrow screens

The frame keeps its shape. The rail narrows to 168px below 1100px and to 88px below 700px, where codes stack above labels and section actions wrap under the title. The frame pads itself by the NativePHP safe-area insets.

## Voice

Calm and terse. Say what is happening and what to do next. No jokes, no exclamation marks, no franchise jargon. Labels are one or two words, verb first. Use words, not icons.

## Accessibility

- Status, alerts and errors always pair color with text.
- Focus is a 3px light ring outside controls, or an inset black ring on rail items.
- Anything clickable is a real `button`, `a` or `input`. The current rail item sets `aria-current="page"`; toggles set `aria-pressed`.
- Every input has a label; a placeholder is not one.
