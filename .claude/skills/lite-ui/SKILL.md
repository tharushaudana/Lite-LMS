---
name: lite-ui
description: The look, building blocks and checks for Lite-LMS pages. Use before adding or changing any template, CSS or text in the core, a plugin or a site folder.
---

# Lite-LMS interface

People open this on a phone, in the evening, a few minutes before class, on mobile data. They want one thing: join, or
find what they missed. Organisers do the same small jobs many times a day. Design for that.

## Idea: time leads
The largest thing on a student's page is **when**: the next class time (`.next-time`), or "Live now". Below it, plain
lists. The course page is a line of topics with a dot for each (`.topics`), filled when there is something to open. This is
the one bold element. Keep everything around it quiet.

## Building blocks (assets/css/10-base.css)
| Need | Use |
|---|---|
| Things to open | `.items > li > a.item` with an icon, `<b>` title, `.muted.small` line. Not cards |
| Data to compare | `table.table.stackable`; give each `td` a `data-label`, on phones it becomes a stacked row |
| A few facts | `dl.facts` |
| State | `.tag` + `tag-good`, `tag-warn`, `tag-bad`, `tag-live`: always a word, never colour alone |
| One main action | `.btn`; the rest `.btn-quiet`; delete `.btn-danger` with `data-confirm` and `data-word="DELETE"` |
| Buttons in a table row | last `td > .row.acts` with `.btn-s`; `.btn-icon` (icon, `<span>` word, `title`) for the rarer ones. One form for all rows: `form="id"` and `formaction` on the button |
| Confirm | `data-confirm` on the form or the button, with `data-title`, `data-yes`, `data-note`, `data-word`, `data-pick`, `data-many`, `data-have`. Say what happens to whom, and if it can be undone |
| Input | `.form > .field > label + input + .hint`; error text on top in `.note.note-bad` with `role="alert"` |
| Message | `.note`, `Response::redirect(..., t('done'), 'ok')` |
| Result box, rarely | `.panel`. If a page has more than two, make lists |
| Empty | `.empty`: say what will appear and what to do |
| Space | `.stack-s`, `.stack`, `.stack-l` set the distance between children; do not add margins one by one |

Vertical space comes from one scale, `--s1` to `--s6`. The nearer two things belong together, the smaller the step: `--s1` title and
its small line, `--s2` label and input or heading and text, `--s3` paragraphs or heading and list, `--s4` parts of one block,
`--s5` after tabs or a page title, `--s6` between sections. Text directly after a heading already gets its distance from the
base rules. Body text has line height 1.65, because Sinhala and Tamil letters are tall: never set less than 1.4 on text that can wrap,
except large headings. Text must never touch a line, a button or an input.

Colours only through variables (`--accent`, `--ink`, `--muted`, `--line`, `--raised` ...), so light, dark and each site's
brand keep working. Text on `--accent` is `--on-accent`; links use `--accent-text`.

Type: Yaldevi (Latin) with the phone's own Sinhala font. Sizes come from `h1` to `h3`, body and `.small`. No capitals for
labels, no letter-spacing, no text over headings, no arrows in button text.

## Words
Say what happens: "Join class", "Send on WhatsApp", "Revoke". The same action keeps its word in the button, the question and
the result. Errors say what to do next. No "please note", no exclamation marks. Every string goes through `t()`.

## Speed
No inline `style` or script (blocked). No web fonts, icon fonts, packages or images for decoration. An icon is a line in
`core/icons.php`. Pictures get `width`, `height`, `loading="lazy"`. New CSS must be a reusable block, about 10 lines.
Motion only answers an action; nothing moves on load.

## Check before you finish
1. `node tools/shoot.mjs ... --sizes 390x844,1280x900` and look at the pictures: no sideways scrolling (the tool reports it),
   nothing cut off, the main action visible without scrolling on the phone.
2. Long names, long Sinhala text, an empty list, 100 rows.
3. Keyboard only: focus visible, order sensible, dialogs close with Esc.
4. Contrast 4.5:1 in light and dark.
5. Page still works with JavaScript off (students), and the `Server-Timing` query count did not grow.
