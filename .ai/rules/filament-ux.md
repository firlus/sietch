# Dashboard UX Guidelines for FilamentPHP

Rules for building Filament panels: dashboards, stat widgets, tables, forms and infolists. Written to be loaded by a coding agent as a reference file.

## How to apply these rules

- **Filament owns the rendering.** Spacing, grid, typography, colours, dark mode, responsiveness, focus handling, markup and accessibility attributes come from Filament's components. Do not write custom Blade, CSS or Tailwind classes to achieve something a built-in component or method already does.
- **These rules own the decisions.** What to show, in which order, with which component, with which defaults and wording.
- Reach for a custom view only when no Filament component fits, and say so in one line.
- Method names below follow the current Filament docs (5.x). Names changed between major versions (for example `actions()` and `bulkActions()` in v3 became `recordActions()` and `toolbarActions()` later). This project installs `filament/filament` v5 (see `composer.json`). Confirm signatures in the v5 docs (`search-docs`) before writing code.
- Before building a screen, answer three questions. If you cannot answer them from the request or the code, ask.
  1. Who uses this screen, and how often?
  2. What question are they answering, or what task are they finishing?
  3. What do they do next?

---

## 1. Core principles

1. **Glance first, detail on demand.** Order every screen as summary, then context, then detail.
2. **One primary thing per view.** Each page, widget and form has exactly one most important element or action.
3. **Every element earns its place.** If a stat, column, field or icon does not change what the user does, remove it.
4. **Compare, don't just display.** Show a value against the previous period, a target or a trend.
5. **Position and length carry quantity. Colour carries status.** Prefer bars and lines over pies, donuts and gauges.
6. **Never rely on colour alone.** Pair status colour with a label or an icon.
7. **Consistency beats cleverness.** Same date format, same status badge, same action placement, same wording everywhere.
8. **Always show system status.** Loading, empty, error and no-permission cases are designed, not left to chance.
9. **Recognition over recall.** Labels, units, active filters and time ranges are visible on screen.
10. **Forgive mistakes.** Confirm destructive actions, keep entered data on failure, prefer soft deletes with restore.

---

## 2. Dashboard pages

- Reading order is top-left to bottom-right. Control it with widget `$sort` and `$columnSpan`.
- Standard order: stats overview first, then the one chart or table that answers the page's main question at full width, then secondary widgets, then detail tables.
- Size signals importance. Give the primary widget the widest span. Do not give every widget the same span.
- Keep a dashboard to roughly 8 to 12 widgets. If you need more, create additional dashboard pages or use tabs by topic.
- Use dashboard-level filters (the dashboard filters form or filter action) for anything that applies to all widgets, typically the date range. Widgets read them through the page filters trait. A filter that affects one widget belongs to that widget (for charts, the widget's own filter).
- Give every widget a heading that says what it shows: "Revenue by channel", not "Overview". Use the widget description for the scope or time range.
- Use resource header and footer widgets for numbers that belong to one resource's list or record, not the global dashboard.
- Restrict widgets with `canView()` so users never see widgets for data they cannot access.
- Polling: stats widgets poll every 5 seconds by default. Set `$pollingInterval` to a sensible value for the data, or `null` if it rarely changes.
- Keep lazy loading on for expensive widgets, so the page appears quickly.

---

## 3. Stat widgets (StatsOverviewWidget)

**Anatomy of one `Stat`**

- Label: what is measured, including scope if ambiguous ("Active users, 30 days").
- Value: one formatted number.
- `description()`: the comparison against a named baseline, such as "12.4% vs. last month".
- `descriptionIcon()`: trend arrow up or down.
- `color()`: `success`, `danger`, `warning` or `gray` by meaning.
- `chart()`: optional sparkline of recent values.

**Rules**

- One metric per stat. 3 to 5 stats per widget, never more than 6. With more candidates, keep the ones the user acts on.
- Prefer actionable metrics. For each stat, you should be able to say what the user does when it moves.
- Always name the baseline in the description. "+12%" alone is not information.
- Colour follows *good or bad*, not *up or down*. A falling error rate is `success`. Neutral changes are `gray`.
- Always combine colour with the icon and the text, so direction is readable without colour.
- Format values for reading: abbreviate large numbers (`12.4K`, `1.2M`), one decimal for percentages, same precision across stats in one widget. Use Laravel's `Number` helpers.
- Order stats by importance and keep the order stable.
- All stats in a widget share the same structure. If one has a description and a chart, all should.
- Make a stat link to its detail view (filtered resource list) when one exists.
- No data: show an em dash or a short phrase, not `0`, unless zero is the true value. If the comparison cannot be computed, omit the description. Never output "NaN" or "+∞%".
- If data is cached or delayed, state the freshness in the widget description.

---

## 4. Chart widgets

- Pick the chart type from the question:
  - Change over time: line. Bar for a few discrete periods.
  - Comparing categories: bar, sorted by value.
  - Part of a whole: stacked bar. Pie or doughnut only for 2 to 3 slices where one dominates.
- Avoid radar, polar area and gauge-style charts on overview dashboards.
- Bar charts start at zero.
- At most about 5 datasets per chart. Group the rest as "Other".
- Give each chart a heading that states what it shows and a description with the unit or time range.
- Use the widget filter for time ranges ("Last 7 days", "Last 30 days", "This year") with a sensible default.
- Use theme colours consistently. One colour means one thing across the dashboard. Reserve `success`, `warning` and `danger` for status.
- Set a fixed max height so charts do not dominate the page.

---

## 5. Tables

A table must support four tasks: **find** records, **compare** values, **view or edit** one record, and **act** on records.

### 5.1 Columns

- The first column is a human-readable identifier (name, title, number), never the database ID. Make it `searchable()`, `sortable()` and give it medium weight.
- Order columns by importance. Keep related columns adjacent.
- Show 5 to 8 columns by default. Mark the rest `toggleable(isToggledHiddenByDefault: true)`. A good default set matters more than customisation.
- Timestamps like `created_at` and `updated_at` are toggleable and hidden by default unless the list is about recency.
- Combine related data in one column with `description()` (name with email underneath) instead of adding columns.
- Put the unit in the column label, not in every cell. Do not repeat the label's words in cells.
- Labels are short nouns in sentence case.
- Use relationship dot notation for related names. Never show raw foreign keys.

### 5.2 Formatting and alignment

- Text stays start-aligned. Quantitative numbers (amounts, counts, percentages) get `numeric()` or `money()` and `alignEnd()`. Identifier-like numbers (dates, phone numbers, postal codes) stay start-aligned.
- Never centre text. Centre only icon and toggle columns.
- Same number of decimals within a column.
- Dates: one format across the panel. Use `since()` with a date tooltip for recent activity, absolute dates for anything that must be exact.
- Long text: `limit()` or `lineClamp()` with a tooltip showing the full value. Use `wrap()` only for description-like columns. Do not truncate the identifier column.
- Empty values: `placeholder('—')`. Never blank, "null" or "N/A".

### 5.3 Status and rich cells

- Status is a `TextColumn` with `badge()`. Define label, colour and icon once on a PHP enum (`HasLabel`, `HasColor`, `HasIcon`) so the mapping is identical in tables, infolists, filters and forms.
- Fixed colour vocabulary: `success` for active or done, `warning` for pending, `danger` for failed or blocked, `info` for in progress, `gray` for draft or inactive.
- Booleans: `IconColumn` with `boolean()`. Never "true/false" or "1/0".
- Images and avatars: `ImageColumn`, small, before the identifier.
- Values people copy (IDs, emails, references): `copyable()`.
- Use `ToggleColumn`, `SelectColumn` or `TextInputColumn` only for a value that is changed often and safely from the list (active flag, status, sort order). Everything else is edited in the form.

### 5.4 Search, sort, filter

- Set `defaultSort()` to match the task: newest first, or most urgent first. Never leave database order.
- Every column the user would reasonably sort by is `sortable()`.
- Make the identifier and one or two obvious text columns `searchable()`. Set `searchPlaceholder()` to say what is searched: "Search by name or email".
- Offer filters for the dimensions users slice by: status, owner, category, date range, and `TrashedFilter` when soft deletes exist.
  - `SelectFilter` for enums and relationships, with `searchable()` and `preload()` where the list is long.
  - `TernaryFilter` for nullable booleans.
  - A custom filter with two date pickers for ranges.
- Up to about 3 frequently used filters: place them above the table content. More than that: keep the default dropdown or a slide-over.
- Filter indicators must stay accurate. For custom filters, define `indicateUsing()` so the user always sees what is filtered.
- For distinct subsets users switch between daily ("All", "Open", "Overdue"), use list page tabs with badge counts instead of a filter.
- Persist search, filters and sort in the session for tables users return to.
- Use `groups()` when users think in a category, and `summarize()` for totals on numeric columns.

### 5.5 Pagination and performance

- Keep pagination on. Default page size 25, options up to 100. Avoid "All" on tables that can grow.
- Eager-load relationships used by columns (`modifyQueryUsing` with `with()`). No N+1 queries.
- Use `deferLoading()` for slow queries and `poll()` only for data that changes while the user watches.
- Do not use `striped()` on tables with row selection or many interactive cells.

### 5.6 Record actions

- Row click goes to the most common destination: view if a view page exists, otherwise edit. Set `recordUrl()` or `recordAction()` explicitly when the default is wrong.
- One or two actions: show them inline.
- Three or more: the most frequent one inline, the rest in an `ActionGroup`. Order by frequency. Destructive actions last.
- Icon-only actions (`iconButton()`) need a `tooltip()` and a label.
- Destructive actions use `color('danger')` and `requiresConfirmation()`.
- Hide actions the user may not perform with `visible()` or `authorize()`. Do not show disabled actions without a reason. If you disable, add a tooltip that explains why.

### 5.7 Bulk and toolbar actions

- Add bulk actions only where users really act on many records. No bulk actions means no checkboxes.
- Group bulk actions in a `BulkActionGroup`. Destructive ones last, with confirmation.
- Confirmation text states the consequence in plain words. Use `deselectRecordsAfterCompletion()`.
- The create action lives in the page header as the single primary action, with a verb-object label ("New invoice").

### 5.8 Where to view and edit a record

| Situation | Pattern |
|---|---|
| Simple resource, under about 6 fields | Simple (modal) resource: create and edit in modals |
| Quick look or edit while keeping the list in view | `slideOver()` on the view or edit action |
| Long or complex record, relations, history | Dedicated view and edit pages |
| One value changed often | Editable column (5.3) |
| Children of a record | Relation manager, or a separate tab on the record page |

- Prefer a slide-over to a centred modal for anything with more than a few fields. Users often refer to the list while editing.
- Never open a modal from a modal.

### 5.9 Empty states

- Set `emptyStateHeading()`, `emptyStateDescription()` and `emptyStateActions()` on every table. Say what will appear here and offer the create action: "No customers yet", "Add your first customer to start invoicing."
- Use an icon that matches the resource.
- In relation managers, phrase the empty state for the relation: "No invoices for this customer yet".

### 5.10 Small screens

- Decide column priority up front. Hide low-priority columns below a breakpoint with `visibleFrom()`.
- For tables that are used on phones, build the row with `Split` and `Stack` layout columns so each record collapses into a readable block with the identifier on top.

---

## 6. Forms

### 6.1 Structure

- Ask only for what is needed. Remove, defer or derive fields before arranging them.
- Default to one column of fields. Set `columns(1)` on the schema or section when the default would spread unrelated fields side by side. Put fields next to each other only when they belong together: postal code and city, first and last name, start and end date.
- Order fields the way the user thinks about the task, most familiar first.
- Group fields into `Section`s with a heading and a one-line description. Aim for 3 to 7 fields per section.
- Use `columnSpanFull()` for rich editors, textareas, repeaters and anything long.
- Do not let short fields stretch across a wide page. Constrain them with column spans.
- Long forms: one page with sections. Put secondary settings in an `aside()` section or a narrower side column (status, visibility, dates), main content in the wide column.
- Use `Tabs` only for clearly separate topics that are rarely edited together. Validation errors in hidden tabs are easy to miss.
- Use `Wizard` only when steps depend on each other or creation is long and done rarely. Label every step and give it a description.
- Progressive disclosure: show conditional fields with `visible()` driven by a `live()` field. Put rarely used settings in a `collapsed()` section.

### 6.2 Labels and help

- Every field has a visible label. Filament places it above the field. Do not hide labels and do not use the placeholder as a label.
- Labels are short nouns in sentence case, without a colon. Override auto-generated labels when they read badly ("Vat id" should be "VAT ID").
- `helperText()` for guidance the user needs every time, such as format rules. `hint()` for short extra context. `hintIcon()` with a tooltip only for optional background.
- `placeholder()` only for an example value.
- Use `prefix()` and `suffix()` for units and currencies instead of putting them in the label.
- State constraints up front in helper text ("At least 12 characters").
- Most fields required: let Filament mark the required ones. Do not add your own "(required)" text.

### 6.3 Choosing the field

| Data | Field |
|---|---|
| One of 2 to 5 options | `ToggleButtons` or `Radio`, all options visible |
| One of 6 to 15 options | `Select` |
| One of many, or a relationship | `Select` with `searchable()` and `preload()` when the list is small enough |
| Several of a few | `CheckboxList` |
| Several of many | `Select` with `multiple()` and `searchable()` |
| On or off | `Toggle` |
| Explicit agreement | `Checkbox` |
| Date, time | `DatePicker`, `DateTimePicker` |
| Number | `TextInput` with `numeric()`, min, max and step |
| Short text | `TextInput` with the right type (`email()`, `tel()`, `url()`) |
| Long plain text | `Textarea` with `autosize()` |
| Formatted text | `RichEditor` or `MarkdownEditor`, with a reduced toolbar |
| List of structured items | `Repeater` with item labels, or a relation manager when items are large |
| Free tags | `TagsInput` |
| Files | `FileUpload` with accepted types and max size stated in helper text |

- Prefer visible options over a dropdown when there are few.
- Options come from the same enum that drives badges, so labels and colours match everywhere.
- Set `default()` wherever a sensible default exists. Never preselect a choice with legal or financial consequences.
- Let users create a missing related record in place with `createOptionForm()` instead of sending them to another page.
- Set `maxLength()` to match the database column, so users hit the limit in the form, not as a server error.
- Do not split one value across several inputs. Accept flexible input and normalise it on save (trim, strip spaces from IBANs and phone numbers). Use `mask()` only when the format is truly fixed.
- Derived values (slug from title, total from line items) are filled automatically and remain editable or are shown read-only.

### 6.4 Validation and errors

- Declare rules on the field (`required()`, `email()`, `unique(ignoreRecord: true)`, `minValue()`, and so on) so messages appear under the field.
- Validate on blur, not while typing: `live(onBlur: true)` for fields where early feedback helps, such as uniqueness or format. Use plain `live()` only when other fields depend on the value immediately, and prefer `debounce` for text.
- Do not make every field live. Each live field costs a server round trip.
- Write custom messages where the default is unclear. Say what is wrong and how to fix it: "Enter a date after the start date". Never show raw exception text.
- Set `validationAttribute()` when the label makes the default message read badly.
- Errors that belong to no field go into a danger notification with a clear title and body.
- A failed save keeps everything the user entered.

### 6.5 Actions

- One primary action per form, labelled with verb and object where the default is vague. Keep Filament's standard action placement and order. Do not rearrange per page.
- "Create & create another" stays only where users enter many records in a row. Remove it elsewhere.
- After create, redirect to where the user continues: the list for quick-entry resources, the view or edit page for records that need follow-up. Set `getRedirectUrl()` deliberately.
- Success notifications name what happened: "Invoice INV-204 created". Override the default title where it is generic.
- Turn on the unsaved changes alert for the panel.
- Settings pages use one explicit save.

---

## 7. Infolists (information lists, detail views)

Use infolists for read-only facts about **one** record: view pages, slide-over details, summaries. The same fields for several records is a table.

### 7.1 Structure

- Group entries into `Section`s by topic ("Contact", "Billing", "Activity"), each with a heading. Aim for 4 to 8 entries per section.
- Within a section, order by importance, then by logical sequence. Keep related entries adjacent.
- The record's identity and status belong at the top: record title as the page heading, status badge and key actions in the header.
- Put the 3 to 5 most important facts in the first section. Everything else follows.
- Technical metadata (IDs, timestamps, audit fields) goes in a last section, `collapsed()` by default.
- Mirror the form: same grouping, same order, same labels. A user who knows the edit form should recognise the view page.
- Use 2 to 3 columns on full pages, 1 in slide-overs and modals. Never more than 4. Keep each topic within one section rather than spreading it across columns.
- Use `Tabs` when a record has clearly separate areas. Put relation managers in their own tabs with badge counts.

### 7.2 Entries

- Labels are short nouns in sentence case. They match the table column and form field labels.
- Format values for humans with the same methods as table columns: `date()`, `since()`, `money()`, `numeric()`, `badge()`.
- Status uses the same enum-driven `badge()` as in tables.
- Booleans: `IconEntry` with `boolean()`.
- Missing values: `placeholder('—')`. Keep the entry visible so the user sees the field exists but is empty. Hide an entry only when it does not apply to this record at all.
- Values people copy: `copyable()` with a confirmation message.
- Values that point somewhere are links: related records by `url()`, emails and phone numbers as `mailto:` and `tel:`, external links opening in a new tab.
- Long text: `columnSpanFull()`. Use `markdown()` or `prose()` for formatted content, `lineClamp()` for previews.
- Several values under one label: badges with `listWithLineBreaks()` or `bulleted()`, limited with `limitList()` and an expand option.
- Nested lists: `RepeatableEntry`. For more than a handful of items or anything needing sort and search, use a relation manager table instead.
- Secrets are never shown in full. Show a masked form and offer a reveal or copy action.
- Images: `ImageEntry`, small, near the top.

### 7.3 Actions on a record

- Header actions on the view page: the most common one visible ("Edit"), the rest in an `ActionGroup`. Destructive ones last with confirmation.
- State-changing actions ("Mark as paid", "Archive") are explicit actions with their own label, icon and confirmation, not a status dropdown hidden in the edit form.
- Small, local actions (copy, regenerate, resend) can sit on the entry as a suffix or hint action.

---

## 8. States

| State | What to do in Filament |
|---|---|
| Loading | Use built-in loading indicators. Keep widgets lazy. Use `deferLoading()` on slow tables. Never show an empty state before data has loaded. |
| Empty, first use | Custom empty state heading, description and create action (5.9). |
| Empty, no results | Filter indicators stay visible so the user can remove them. |
| Empty, all done | Positive wording: "No open tickets". |
| Error | Danger notification with a plain title, a body that says what to do, and a retry action where possible. Never raw exception text. |
| No permission | Hide navigation, widgets and actions through policies and `canView()`. A user should not reach an empty screen that is really a permission problem. |

---

## 9. Actions and feedback

- Every action has a clear label (verb plus object), and an icon where it helps recognition. Avoid "Submit", "OK", "Yes".
- One primary coloured action per page header. Others are `gray` or grouped.
- `color('danger')` only for destructive actions.
- Destructive or irreversible actions use `requiresConfirmation()` with a `modalHeading()` that names the object and a `modalDescription()` that states the consequence. The confirm button repeats the verb ("Delete project").
- Prefer soft deletes with restore over hard deletes. Offer force delete separately.
- Actions that need input use an action modal with a short form, or a slide-over when the form is longer. Set the modal width to fit the content.
- Every completed action sends a notification: `success` for done, `warning` for done with caveats, `danger` for failed. Title says what happened. Body only when there is something to add.
- Use database notifications for results of queued or long-running work.
- Long operations (imports, exports, bulk processing) run in the queue with progress and a notification at the end, not in a blocking request.

---

## 10. Navigation and naming

- Group navigation items by domain, at most about 7 items per group. Order by frequency of use.
- Every resource has a fitting icon, a plural navigation label and correct singular and plural model labels.
- Use navigation badges only for counts that need attention (open tickets), with a matching colour.
- Set `recordTitleAttribute` on every resource and enable global search for resources users look up by name.
- Use the same word for the same thing in navigation, headings, labels, actions and notifications. Do not alternate "Delete", "Remove" and "Trash".
- All user-facing strings go through translations if the panel is or may become multilingual.

---

## 11. Formatting conventions

- **Numbers**: locale-aware separators. Abbreviated in stats, exact in tables and infolists.
- **Currency**: `money()` with an explicit currency. Never mix currencies in one column without showing the code.
- **Percentages**: one decimal by default.
- **Dates**: one display format per panel, configured centrally. Show the year when it is not the current year. Show the timezone wherever time matters.
- **Durations**: `2h 15m`, not `2.25 hours` or `8100s`.
- **Status**: enum-driven label, colour and icon, defined once.
- **Text**: sentence case, plain language.
- **Empty**: em dash placeholder.

---

## 12. Review checklist

**Dashboard**
- [ ] The page's main question is answerable in about 5 seconds.
- [ ] Stats first, primary widget widest, at most 12 widgets.
- [ ] Global filters at page level. Time range visible.
- [ ] Polling intervals set deliberately.

**Stats**
- [ ] 3 to 5 stats, same structure.
- [ ] Each has a description naming the baseline, an icon, and a colour by meaning.
- [ ] No fake zeros, no NaN.

**Tables**
- [ ] First column is a readable identifier, searchable and sortable.
- [ ] 5 to 8 default columns, the rest toggleable.
- [ ] Numbers formatted and end-aligned. Empty values use a placeholder.
- [ ] Status as enum-driven badge.
- [ ] `defaultSort()` set. Search placeholder says what is searched.
- [ ] Filters for the main dimensions, with accurate indicators.
- [ ] Record actions ordered by frequency, destructive last with confirmation.
- [ ] Custom empty state with create action.
- [ ] Relationships eager-loaded.

**Forms**
- [ ] Only necessary fields, in sections, one column unless fields belong together.
- [ ] Right field type per data. Sensible defaults. Max lengths set.
- [ ] Helper text for format rules. No placeholder-as-label.
- [ ] Validation rules on fields, live on blur only where it helps.
- [ ] Redirect and success notification chosen deliberately.

**Infolists**
- [ ] Sections mirror the form. Key facts first, metadata last and collapsed.
- [ ] Values formatted, placeholders for empty values, copyable where useful.
- [ ] State-changing actions are explicit header actions.

**Everywhere**
- [ ] Only built-in components. No custom CSS for things Filament provides.
- [ ] Policies control visibility of navigation, widgets and actions.
- [ ] Same terms, formats and status colours across the panel.
