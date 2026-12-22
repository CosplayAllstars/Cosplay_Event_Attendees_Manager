# The CEAM class contract

The standard front end classes of the Cosplay Event Attendees Manager
plugin: what they are, what they are for, and the rules that keep them
standard. Written for 0.91.0, the release that added the Brand kit
admin screen, and kept current under the maintenance rule at the end
of this document. Since 0.94.0 the kit lives on the Branding screen,
beside the editor that sets what it shows.

The system in one paragraph: front end components are built from a
small set of standard classes, one base class plus `--` modifiers in
the house pattern. The plugin's own stylesheets hold layout for those
classes; the visual treatment of buttons comes from the button
settings edited on the Branding screen, delivered as CSS variables
by `CEAM_Button_Style`, so the look survives a theme change. Headings
take the theme's typography whole. The Branding screen (Event
Attendees, Settings section) renders every component in this contract
from its real classes and the live settings, and is the visual check
for the whole system.

## Buttons

| Class | Role |
|---|---|
| `.ceam-button` | Base class on every standard front end button and button styled link |
| `.ceam-button--primary` | The main action in a form or view: Save, Submit, Send, Filter, Apply, Log in, Add, the result message OK |
| `.ceam-button--secondary` | Secondary forward actions and dismissal: Dismiss, Read more style actions |
| `.ceam-button--neutral` | Utility and reversible actions: Remove, Details, Change, Show more, Copy, Cancel, Amend, Download |
| `.ceam-button--accent` | Edit profile shortcuts only |
| `.ceam-button--danger` | Destructive actions: account closure, and a withdrawal once it is armed |
| `.ceam-button--danger-outline` | Withdraw in its first, unarmed state: neutral fill, danger colour on the border and the text; it fills with the danger colours on hover and focus |
| `.ceam-button--compact` | Size modifier, combined with a type modifier: picker rows and small promoted action links |

Rules:

1. Every standard button carries the base class plus exactly one type
   modifier, plus `--compact` where the compact size applies.
2. The disabled and busy treatment is the native `disabled` state,
   not a class: the muted background and text colours from Settings,
   no shadow and no movement, and the wait cursor. Forms disable
   their submits while a save is in flight.
3. The pressed in treatment lives on the hover, `focus-visible` and
   active states in `ceam-buttons.css`. There is no class that forces
   it; the values are computed from the shadow, shadow offset and
   press settings together, so switching the press off makes the
   state identical to the resting state.
4. A form's main submit stands taller than the standard minimum
   height: the registration, profile, proposal and enquiry submits,
   the result message OK and the login submit take the main submit
   height from Settings, applied by context rules in
   `ceam-buttons.css`. This is part of the button contract, not a
   per surface choice.
5. The visual rule set is `assets/css/ceam-buttons.css`, written
   entirely against the variables `CEAM_Button_Style` prints, with
   the agreed defaults as fallbacks. `ceam-public.css` and
   `ceam-gallery.css` hold layout for these classes only: padding,
   cursor, wrapping and the like. No colour, border, radius, shadow
   or font declaration for a standard button belongs anywhere else.
6. The legacy context classes (`.ceam-registration-form`,
   `.ceam-member-profile`, `.ceam-view-filters` and their kin) stay
   on the wrappers. They identify the surface, never the button
   type. Buttons never inherit their identity from a grandparent.

## Headings

| Class | Role |
|---|---|
| `.ceam-title` | The one standard heading class, carried by the h2 (and rare h1) headings in plugin output |

Rules:

1. The plugin sets spacing only for `.ceam-title`. Font family,
   size, weight, colour, letter spacing and text transform all come
   from the theme.
2. An h3 carrying `.ceam-title` has no rule of its own: theme
   typography, and no plugin spacing. There is no subtitle class.
3. If a heading needs a different look, that is a theme decision or
   a named exception agreed in advance, never a one off plugin rule.

## Notices

| Class | Role |
|---|---|
| `.ceam-notice` | Base notice, used on its own for a plain confirmation |
| `.ceam-notice--success` | A success message |
| `.ceam-notice--error` | An error message, printed with `role="alert"` |
| `.ceam-notice--info` | An information message |

Rules:

1. A notice is the base class plus at most one variant. Variants are
   `--` modifiers, following the button and pill pattern.
2. A paragraph inside a notice carries no margin of its own
   (`.ceam-notice p`), so single and multi paragraph notices space
   the same way.
3. The stylesheet also answers to the legacy `.alert` alias grouped
   with the success and info treatment. The alias is retained for
   old markup only; new markup uses the modifiers above.
4. `.ceam-feature-notice`, the dismissible new feature banner, is a
   separate component with its own styling. It is not a notice
   variant and does not take the modifiers.

## The filter bar

| Class | Role |
|---|---|
| `.ceam-view-filters` | The shared filter bar form: Events, My Registrations, Members, Groups, the Character Directory and Event Characters |

Rules:

1. One family for every filter bar: a form carrying the class,
   labelled fields (search inputs, selects, date inputs), and a
   standard primary button as its action.
2. The bar's own rules are layout only: a wrapping flex row with
   end aligned fields. Its button follows the button contract.

## The result message (modal)

| Class | Role |
|---|---|
| `.ceam-result-modal` | The result message root |
| `.ceam-modal-backdrop` | The backdrop behind the dialog |
| `.ceam-modal-dialog` | The dialog itself |
| `.ceam-modal-message` | The message body |
| `.ceam-modal-summary` | The optional summary under the message |
| `.ceam-modal-ok` | The OK button's script hook; see the rule below |
| `.ceam-modal-close` | The close cross; a named exception, below |

Rules:

1. The message is built by `assets/js/ceam-public.js` as a string,
   so class changes for this family are made in the script as well
   as in any PHP.
2. The OK button carries `.ceam-modal-ok` plus the standard classes
   (`ceam-button ceam-button--primary`). `.ceam-modal-ok` itself
   carries no styling; the look is the standard primary button,
   including the main submit height inside `.ceam-result-modal`.

## Pills, status chips and award badges

The pattern reference families: base plus modifier, documented as
standard, with no code change needed to keep them so.

| Class | Modifiers |
|---|---|
| `.ceam-pill` | `--available`, `--taken`, `--full`, `--unlimited` |
| `.ceam-status` | `--confirmed`, `--pending_approval`, `--withdrawn`, `--none` |
| `.ceam-registration-status` | `--confirmed`, `--pending_approval`, `--withdrawn` |
| `.ceam-award` | Parts, not state modifiers: `.ceam-award-badge`, `.ceam-award-icon`, `.ceam-award-tip`; lists use `.ceam-awards`, `.ceam-awards-list`, `.ceam-awards-compact`, `.ceam-awards-carnivals` |

## Named exceptions

These controls and surfaces deliberately sit outside the standard
classes. Each is an agreed exception, not an oversight, and none of
them is to be swept up by a broad selector in a later pass.

1. **The account panel** in the site header (`.ceam-user-menu` and
   its parts, including the panel's links). A named navigation panel
   with its own positional colours, taken from the same palette the
   button defaults came from. It consumes the settings variables
   where practical; its markup contract does not change under this
   system.
2. **Table sort buttons** (`.ceam-sort`). Column headers, not
   actions; they keep their own minimal treatment.
3. **The modal close cross** (`.ceam-modal-close`). A small dismiss
   glyph in the dialog corner, not a button type.
4. **The avatar toggle and the login icon toggle**
   (`.ceam-user-menu-button`, `.ceam-login-menu-button`). Round
   header toggles with their own classes, part of the account panel
   exception.
5. **The login submit.** WordPress core prints the login form, so
   its submit carries no plugin classes; `ceam-buttons.css` maps it
   to the primary type by its context selector
   (`.ceam-login-box form input[type="submit"]`). The one context
   mapping the button contract allows, because the markup is not
   the plugin's to class.
6. **The themed display dashboards and the For Fun controls.** They
   have their own stylesheets (`ceam-display-*.css`,
   `ceam-for-fun-pages.css`) and their own lighting, and sit outside
   this system entirely.
7. **Admin screens.** Plain WordPress classes throughout
   (`button`, `widefat`, `nav-tab` and the rest). Admin buttons never
   carry `.ceam-button`, and `ceam-admin.css` holds no front end
   component rules. The Branding screen is the one deliberate
   crossing: its frame is plain admin, its editor edits the real
   button settings, and only its examples carry the front end
   classes, from the front end stylesheets loaded for that page
   only.
8. **The secure enquiry pages.** They print their own stylesheet and
   never load the front end ones. Their buttons (primary and danger
   only) are the miniature rule set generated by
   `CEAM_Button_Style::secure_page_css()` from the same variables,
   so their values cannot drift from the members area.

## The maintenance rule

Adding or renaming a standard class updates the Branding screen
template (`includes/class-ceam-branding.php`) and this document in
the same release. The Branding screen is the standing visual
regression check: after any plugin update or theme change, open it
and compare the examples against its values table. If the examples
look right, every surface built from these classes looks right.
