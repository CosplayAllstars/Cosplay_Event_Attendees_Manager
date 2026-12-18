# Cosplay Event Attendees Manager - Admin How To Guide

**Cosplay Allstars | CEAM 0.88.0 | Database 1.17.0 | 18 December 2026**

This guide is the administrator reference for the Cosplay Event Attendees Manager (CEAM) at version 0.88.0. It was written from the actual 0.52.2 code, updated for the Admin Help screen and fault codes added in 0.53.0, for the event appearance enquiries added in 0.54.0 for the uncoded normal prompts in 0.54.1, for the all-history CSV added in 0.55.0, for Member since dating a member from their earliest linked history year in 0.55.1, for the simple historical attendance CSV added in 0.56.0 and for the upcoming-events shortcode added in 0.57.0, for the 16:9 event cover display in 0.57.1 for adding event gallery photos several at a time in 0.58.0 for the secure read-only dashboard feed in 0.59.0 for the phone header login panel fix in 0.59.1 for the member login redirect guard in 0.59.2 for the member toolbar guard in 0.59.3 for My Favourite Cosplay in 0.60.0 for its no-default headline and administrator control in 0.60.1 for the automatic Member Feature Notice and sidebar version in 0.61.0 for the Jarvis display dashboard in 0.62.0 for its prototype fonts and Sir Reginald image fix in 0.62.1 for the Star Wars inspired display dashboard in 0.63.0 for its phone header fix in 0.63.1 for the Toy Story inspired display dashboard in 0.64.0 for its double tap claw machine fix in 0.64.1 for the Ghostbusters inspired display dashboard in 0.65.0 for the Back to the Future inspired display dashboard in 0.66.0 for the Doctor Who inspired display dashboard in 0.67.0 for the dashboards index page in 0.68.0 for the two phone clock styling fixes in 0.68.1 for the privacy light dashboard visit counter in 0.69.0 for the For Fun hub in 0.70.0 for the eight For Fun pages, breadcrumbs and Our Allstars in 0.71.0 for the previous and next dashboard links in 0.72.0 and for the branded downloadable cards, countdown event selector, parade growth setting and member Our Allstars photo choice in 0.73.0 and for the past-participant mailshot safety fix in 0.73.1 and for the per-event character choices lock and catalogue master image rule in 0.74.0 and for the Event Enquiries Release B shared conversation in 0.75.0 for private member history queries in 0.76.0 and for members only, opt in Happy Birthday shout outs and the member wording sweep in 0.77.0, for bulk mail throttling and honest delivery state in 0.78.0 and for administrator staff registration adding and the fault count correction in 0.79.0 and for the button lighting styling point fix in 0.79.1 and for the Event Gallery in 0.80.0 for gallery credit editing in 0.80.1 and for administrator navigation and at a glance in 0.81.0 and for the hidden screen fix in 0.81.1 for hidden screen titles and menu highlighting in 0.81.2 and for the eight item menu correction in 0.81.3 for the Settings tabs in 0.82.0 for the award matrix, Profile Warrior and Currently awarding in 0.83.0 for administrator feedback Batch A in 0.84.0 for expandable Overview Needs doing queues with quick actions in 0.85.0 and for enquiry list Edit, Delete, bulk status and bulk delete in 0.86.0 and for administrator History Edit in 0.87.0 and for its combined Save, mark sorted and email action in 0.87.1 and for the hidden empty Confirmed characters section in 0.87.2 and for the search first character picker, catalogue search aliases and claimed-only games in 0.88.0, so screen names, button labels and messages match the plugin. Chapter 5 is the fault-code register: unique codes such as `[CEAM-EVENT-005]` for failure, warning and refusal messages. **CEAM displays the codes** at the end of those messages; type a code or some words from the message into the Admin Help search to look it up. The same register is bundled with the plugin beside this guide as CSV and JSON, and the JSON is the copy Admin Help reads.

A build being available is not by itself an instruction to put it on live, and installing 0.88.0 opens neither the public enquiry form nor the dashboard feed: both are off by default, and switching either on is a deliberate, separate decision (sections 3.13 and 4.11). The public Jarvis, Star Wars inspired, Toy Story inspired, Ghostbusters inspired, Back to the Future inspired and Doctor Who inspired displays are separate and on by default, each with its own Settings switch, and so are the dashboards index page that lists them and the For Fun hub above it (section 4.12). The privacy light visit counter is on by default too, one count per page per day with no cookies, no IP addresses and no member tracking, and logged in administrators are not counted unless Settings says otherwise (sections 4.6 and 4.12). Report issues with the exact message, the screen you were on, and what you were trying to do.

> **Golden rules:** take a backup before imports, deletions or resets; never use the full event-data reset on live; test with clearly labelled TEST data; and if a message blocks you, read it - CEAM usually refuses to protect data, and Chapter 5 explains why and how to fix it.

## Event Gallery, 0.80.0 and 0.80.1

Set each event Cover image as its hero, then add photos on Event gallery. Drag or type a position to order them. Every administrator credit dropdown starts **No credit**, **Photographer credited in image**, then the WordPress users. Use Photographer credited in image for a watermarked photo or a photographer who is not a member; it is a separate credit, not a fake user, and public pages show those exact words without Photo by in front. A chosen person reads Photo by Name and No credit shows no credit line. Member photos remain pending and credited to the member. For photos already in a gallery, change any row dropdowns and choose **Save credits** at the top or bottom of the list. At the top of the gallery, **Update all and save** applies one chosen credit to every pending and approved photo in that event only, after a count warning and a second confirming click. Both saves refuse a stale page or an invalid credit without changing anything, report how many credits really changed, and leave photo order and status untouched. A photo can keep its own deleted account, shown as User #id (deleted account), but that account cannot be chosen for another photo or the whole event. Put `[ceam_gallery]` on the Gallery page. It shows archived events only where at least one gallery photo is approved, so a hero alone never appears. Settings, Gallery controls newest or oldest first and photos before See more, default four. If Freeze archived events is on, archived galleries are read only until the event is un-archived or the freeze is turned off. Existing fault codes cover migration, reorder, invalid or stale credit and frozen gallery refusals; no code was added.

## Contents

- [1. Overview, Settings and Members](#1-overview-settings-and-members)
  - [1.1 What CEAM does and who can administer it](#11-what-ceam-does-and-who-can-administer-it)
  - [1.2 Navigation and the tab bar](#12-navigation-and-the-tab-bar)
  - [1.3 The Overview screen](#13-the-overview-screen)
  - [1.4 Terminology](#14-terminology)
  - [1.5 Settings](#15-settings)
  - [1.6 How people become members](#16-how-people-become-members)
  - [1.7 Creating a user manually](#17-creating-a-user-manually)
  - [1.8 The Members screen](#18-the-members-screen)
  - [1.9 Member character finder](#19-member-character-finder)
  - [1.10 Login box and all shortcodes](#110-login-box-and-all-shortcodes)
- [2. Characters, Groups and Awards](#2-characters-groups-and-awards)
  - [2.1 The character catalogue](#21-the-character-catalogue)
  - [2.2 Reserved characters](#22-reserved-characters)
  - [2.3 Catalogue tools](#23-catalogue-tools)
  - [2.4 Character proposals](#24-character-proposals)
  - [2.5 Claims and personal characters](#25-claims-and-personal-characters)
  - [2.6 Groups directory](#26-groups-directory)
  - [2.7 Awards](#27-awards)
  - [2.8 What cannot be undone](#28-what-cannot-be-undone)
- [3. Events, Registrations and Character Cards](#3-events-registrations-and-character-cards)
  - [3.1 Creating a dated event](#31-creating-a-dated-event)
  - [3.2 Planned months, unplanned events and voting](#32-planned-months-unplanned-events-and-voting)
  - [3.3 Duplicating an event](#33-duplicating-an-event)
  - [3.4 Activities](#34-activities)
  - [3.5 Activity character rules](#35-activity-character-rules)
  - [3.6 Registration questions](#36-registration-questions)
  - [3.7 Event information, files and gallery](#37-event-information-files-and-gallery)
  - [3.8 Announcing an event: test mailshot and mailshot](#38-announcing-an-event-test-mailshot-and-mailshot)
  - [3.9 What the public sees](#39-what-the-public-sees)
  - [3.10 Managing registrations](#310-managing-registrations)
  - [3.11 What members see and do](#311-what-members-see-and-do)
  - [3.12 Character cards](#312-character-cards)
  - [3.13 Event appearance enquiries](#313-event-appearance-enquiries)
- [4. Email, History, Reports and Safety](#4-email-history-reports-and-safety)
  - [4.1 Email settings, templates and announcements](#41-email-settings-templates-and-announcements)
  - [4.2 Mail log](#42-mail-log)
  - [4.3 Past-participant invitations](#43-past-participant-invitations)
  - [4.4 History, previous events and account association](#44-history-previous-events-and-account-association)
  - [4.5 Member Help FAQs](#45-member-help-faqs)
  - [4.6 Reports and exports](#46-reports-and-exports)
  - [4.7 Statistics shortcode](#47-statistics-shortcode)
  - [4.8 Updates, backups, test data and permissions](#48-updates-backups-test-data-and-permissions)
  - [4.9 Deletion and reset dangers](#49-deletion-and-reset-dangers)
  - [4.10 Routine workflows and checklists](#410-routine-workflows-and-checklists)
  - [4.11 Dashboard feed](#411-dashboard-feed)
  - [4.12 Display dashboards](#412-display-dashboards)
  - [4.13 For Fun pages and Our Allstars](#413-for-fun-pages-and-our-allstars)
- [5. Fault Codes and Message Index](#5-fault-codes-and-message-index)
  - [The scheme](#the-scheme)
  - [The register](#the-register)
  - [How the codes are implemented](#how-the-codes-are-implemented)
  - [Known gaps found while extracting](#known-gaps-found-while-extracting)

# 1. Overview, Settings and Members

CEAM 0.58.0, database 1.9.0. **Bold** labels are plugin labels; WordPress and role labels may vary by site.

## 1.1 What CEAM does and who can administer it

CEAM manages private event appearance enquiries, events, activities, the character catalogue, registrations and allocations, profiles and onboarding, proposals, groups, awards, Member Help, history, reports, email and character cards. Members use shortcode pages; administrators use WordPress admin.

Every CEAM admin screen and admin action described here requires the WordPress `manage_options` capability. In a normal installation that means an Administrator. Holding the CA Member role alone does not give access to the CEAM admin. The section tabs are also hidden from anyone without `manage_options`.

To open CEAM:

1. Log in to the WordPress admin as an administrator.
2. Select **Event Attendees** in the left-hand menu.
3. Check that the page heading is **Cosplay Event Attendees Manager**.
4. Use either the tabs at the top of the CEAM screen or the **Event Attendees** submenu on the left.

## 1.2 Navigation and the tab bar

The left menu has eight sections: **Overview**, **Events**, **Registrations**, **Members**, **Characters**, **Email**, **Reports** and **Settings**. Hover or focus uses the normal WordPress flyout. Short tabs at the top of a section reach its other screens, so **Approvals** is under Members, proposals and catalogue tools are under Characters, templates and the mail queue and log are under Email, and history is under Reports. With an event chosen, the tabs become that event workspace: Details, Activities, Registration questions, Activity character rules, Event information, Files, Gallery, Registrations and Cards. Every old screen address still works.

A red WordPress count bubble means work is waiting. The parent total is the sum of the section counts, and there is no bubble at zero. Red covers pending registrations, members awaiting approval, visible pending proposals, pending groups, received history queries, new or overdue enquiries, pending gallery photos and mail stuck while sending for at least 30 minutes. Members with no profile, normally queued mail, retention reviews, birthdays and stored card readiness are not red.

Getting started: check **Needs doing**, open an event, review registrations, and use **Help for this screen**. For first setup, work through Settings, Characters, Events and their activities and questions, Members and Approvals, Registrations, Email, Reports and history, using this guide section for each screen. **Admin Help** is linked from Overview, the Settings tabs and every screen help button. It is searchable by words or a fault code such as `CEAM-EVENT-005`, administrators only, and changes nothing.

## 1.3 The Overview screen

**Needs doing** comes first and lists only non zero queues. Open a queue in place to see the actual items, the first 10 in a queue and, for gallery photos grouped by event, up to 10 pending photos per event, then **and N more** to the full screen where there are more. Each queue also links to its filtered full screen, or for gallery photos the affected event, and each item has its own full Edit or full screen link. At zero it says **Nothing needs doing**. **At a glance** shows CA Members, with a profile, no profile yet, upcoming events, confirmed registrations and catalogue characters. Upcoming means not archived and not ended, including planned undated events. **Next events** shows three, with date or planned month, registration state, confirmed count and an **Edit** link to that event. **New here?** gives four short steps. Plugin and database versions are small text, while a database error stays prominent. If the database is not ready, do not treat zeroes as proof that data has been deleted.

Quick actions do only the decisions that can be made safely in place, with the context for that decision on screen, then return to Overview with that queue reopened where it still has items. Buttons that send mail, publish, close a query or remove data are two step: the first click arms the button and renames it, the second does it. The single click exceptions are **Mark reviewing**, **Assign to me** and group **Reject**, which send no mail and are reversible or narrow. Every item is re-read before anything is written. If it is missing, changed or already dealt with, if that queue has been switched off, or if the request did not come as a POST from its Overview button, nothing is changed and CEAM-GEN-016 says so; reload Overview and check the item as it is now. A saved decision whose email could not be sent says exactly that, so check the Mail log rather than repeating the decision. The eight switches are in **Settings, Advanced** (section 1.5). Installing this release changes no record and sends no email, but pressing a button may send the existing email named below, where that email type is on.

- **Registrations pending approval** (section 3.10): event, activities and Staff or character by date, member notes and question answers. **Approve registration** and **Withdraw registration**, both two step and usually emailed, pending only, with the full screen checks for activities, characters and capacity. No buttons for a frozen event or a missing event record. Changing status, role, notes, activities or characters, Staff conversion and Delete stay on the full screen.
- **Members awaiting approval** (section 1.6): username, email, registration date, current roles and whether a profile exists, with no birthdate or postcode. **Approve member** and **Decline member**, both two step and usually emailed. Approve adds the CA Member role, creates no profile or claims, and there is no unapprove button. Decline keeps the account and data; Reopen on the full screen returns them to pending without restoring the role. No quick action where the account can now manage options or has gone. Profile editing, active or inactive and close account stay on the full record.
- **Event enquiries new or overdue** (section 3.13): reference, status, reason, reply by, next action, town, date, assignee and converted or duplicate flags, with no contact detail, notes or conversation. **Mark reviewing** only from New, and **Assign to me** only where unassigned; neither sends email, and reply by stays as it is, so an overdue enquiry remains overdue. Every other status, dates, notes, the conversation, resends, decline, conversion and delete stay on the full enquiry.
- **Character proposals pending** (section 2.4): character, franchise, description, proposer, image, reference links, catalogue matches and Reserved flags. **Reject proposal** only, two step, with optional moderation notes prefilled and included in the usual email; clearing the box clears the stored notes. Approve and Merge stay on the full moderation card, because they need corrected wording, match, image and allocation choices. Hide, Revoke and Delete stay there too.
- **Groups pending** (section 2.6): the full description, location, addresses, logo, submitter and member links, so everything approval would publish is visible. **Approve and publish as shown**, two step, and **Reject**. Neither emails anybody, the suggester is not linked, and both can be reversed later. Editing and Delete stay on the full group.
- **History queries received** (section 4.4): account, query, full message and log, linked history, finished confirmed registrations and possible text only matches. **Ask for more information** with a required note, offered only where the account still exists, **Mark sorted** with an optional note, and **Do not change the history** with a required note, all two step and usually emailed where the account still exists. None of them changes any history. Mark sorted and Do not change close the query, and a closed query cannot be reopened. Linking, adding, correcting or moving an entry, and the retention purge, stay on the full screen.
- **Gallery photos pending, by event** (section 3.7): thumbnail, filename, credit, submitted date and position, with a warning where the attachment is missing or not a usable image. **Approve photo**, offered only for a usable image, publishes it where it already sits, with the credit shown, nobody is emailed and there is no unapprove button. **Remove photo** deletes that pending gallery row only and renumbers the rest; the Media Library file stays and nobody is emailed. Both are two step, a photo approved since the page loaded cannot be removed here, and a frozen event shows no buttons. Credits, Update all, reorder, add and upload stay on the Event gallery screen.
- **Mail queue items stuck** (sections 4.1 and 4.2): claimed time and age, campaign, type, recipient, subject and queued date, never the message text, and a warning that CEAM cannot know whether the original was handed to the mail system. **Mark failed**, two step, clears the stored message text so CEAM cannot retry it, although the original may already have been handed over. **Requeue, may duplicate**, two step and only for an active or paused campaign, sends nothing immediately; a later batch sends it under the hourly ceiling, or it waits until a paused campaign is resumed, and the person may receive it twice. Process a batch now, pause, resume, cancel, delete campaign and rejected address requeue stay on the full Mail queue.

The WordPress Dashboard also has an administrators only **Event Attendees** widget with aggregate Needs doing counts only, member and confirmed counts and the next dated event. It has no expanded items or quick action buttons, and carries no names, emails or enquiry detail, and each administrator can move or hide it in the normal WordPress way.

### Reset event data - use with extreme care

**Reset all event data** is on the Settings **Advanced** tab. It is a destructive testing tool. Read the warning, ensure a backup exists outside CEAM, select it only if a complete reset is intended, then select **Click again to reset ALL event data**.

The screen says it deletes every event, activity, registration and question, except protected events with imported history entries and frozen archived events. It does not clear the character catalogue, proposals, members and their claimed characters, settings or the sent-mail log. Event enquiries, organisers and venues are not deleted either: a converted enquiry is unlinked and kept, so enquiry personal data remains after a reset. The completion notice reports how many events were deleted and how many protected events were skipped.

## 1.4 Terminology

| Term | Meaning |
| --- | --- |
| WordPress account | The login in WordPress **Users**: name, username, email, password and roles. |
| CA Member | A user holding the role whose slug is `um_ca-member`. CEAM uses the slug; the role's display name is set on the site. |
| CEAM profile | CEAM data such as town, postcode area, biography, image, birthdate, visibility or claimed characters. Approval alone does not fill it in. |
| Pending / declined | New-account states on **Member onboarding**, separate from a registration pending approval. |
| Inactive member | Keeps account and role, but is hidden from the directory and finder and cannot make new registrations. |
| Event / activity | The overall occasion, and a dated part members can attend. Older code sometimes says slot; the admin label is **Activities**. |
| Registration / allocation | One member's record for one event, and the character assigned to it for a day. |
| Catalogue / claimed character | The shared master record, and a character ticked on a member's profile. A claim is not an event allocation. |
| Proposal / history entry | A request for a new catalogue character; imported past participation, linked to an account or **Text only**. |
| Enquiry / organiser | A private request for an appearance, and the person or organisation asking. An enquiry is not an event, and an organiser is not a member and has no account (section 3.13). |

## 1.5 Settings

Go to **Event Attendees > Settings** (**Event Attendees Settings**, with **Plugin version** and **Database version**). Seven tabs sit under the title: **Members**, **Events**, **Email**, **Enquiries**, **Dashboards**, **For Fun** and **Advanced**. Each tab saves only its own settings, so save one tab before opening another; the browser warns where a settings change has not been saved. Long tabs have the same save button above and below their panels, **Events** saves at the bottom, and **Advanced** has one form for plugin updates and the eight Overview Needs doing quick action switches, because the dashboard feed and reset are separate actions. There are 120 registered settings options in all, 9 of them on Advanced. The old Settings address opens **Members**. **Send a test email** is on **Email**. The dashboard feed, shortcodes, hidden proposals, Admin Help and **Reset event data** are on **Advanced**. Defaults are code defaults when never saved; always read the current saved values first.

### Mandatory profile fields

Name and email are always required because they belong to the WordPress account. **Town / city**, **Postcode area**, **Biography** and **Characters** are all off by default. Tick any that a member must supply when saving their own profile; **Characters** means at least one submitted character. If a mandatory field is missing, nothing from that save is written. Caution: this is not enforced on administrator edits on the **Members** screen.

### Member profiles

| Option | Default | What it does and cautions |
| --- | --- | --- |
| **Default profile visibility** | **Public** | **Private**, **Members only** or **Public**, where a profile has no explicit stored choice, including the Peepso port. Existing choices are not rewritten. |
| **Default member icon URL** | Logo URL shown on screen | Used when a member has no profile image. Clearing it is a saved choice and uses the WordPress default avatar. |
| **Character awaiting image URL** | Empty (off) | Shown where a character has no photo. Upload to the Media Library and paste the address here. |
| **Member Help page URL** | Empty | Page carrying `[ceam_member_help]`. While set, My Profile, Event Registration and My Event Registrations show **Need help?**; empty hides it. |
| **Delete a member's profile image when their account is closed** | On | Closure also deletes the image file and Media Library record. |

Caution: if a member has no stored visibility, administrator **Edit profile** starts at **Private**, not the default above. Check **Profile visibility** before saving.

### Character catalogue

| Option | Default | What it does |
| --- | --- | --- |
| **Character proposals are limited to CA Members** | On | Only CA Members who are not inactive, and administrators, can propose. Off allows any logged-in user to propose. |
| **Members can attach an image and reference links to a proposal** | On | Adds one image upload and a reference-links box. Turning it off does not delete images or links already submitted. |
| **Members can add a costume photo to each activity when registering** | On | Adds an optional costume photo to each attendance activity. Turning it off hides the uploads; existing photos stay stored and visible where the code already shows them. |

The **Character picker** panel (since 0.88.0, on the **Events** tab beside this one) holds the six settings for how members choose characters. Each defaults to the agreed behaviour.

| Option | Default | What it does |
| --- | --- | --- |
| **Show pictures while choosing a character** | Off | The pickers are name first: no pictures while choosing, so a long list stays fast and text sized. Pictures still show on the browse page and on profile cards either way. |
| **Matches shown at a time** | 20 (5-50) | How many picker matches load before **Show more**. |
| **Show taken characters in registration** | On | A character filled for the ticked activities stays visible in event registration, labelled with the activity it is taken for, and cannot be chosen. Off hides taken and full characters again, as before 0.88.0. |
| **Your characters first in registration** | On | A member's own characters lead each registration date as one tap choices. Off returns the single search list with their saved choice kept as a radio. |
| **Browse page shows characters nobody portrays yet** | Off | The catalogue browse page shows the characters our members portray. On lists every active catalogue character there, claimed or not. Pickers always search the whole active catalogue either way, and public character counts have only ever counted claimed characters. |
| **Games use characters nobody portrays yet** | Off | The Random Cosplay Challenge and the Character Memory Game draw on characters our members portray. On lets both games use the whole active catalogue. |

Not settings, because they are the safety of the feature rather than a preference: a member's chosen characters are always submitted with their profile, the server checks every registration choice again on save, and Reserved and character lock rules are unchanged.

### Reports & exports, and Archive

**Include email addresses in CSV exports** defaults to off. It adds email to the registrations and members CSV exports only; leave it off unless the export genuinely needs personal data.

**Freeze archived events** defaults to on. Events are archived automatically the day after they end; while frozen, the event, activities and registrations cannot be changed. To change one, un-archive it by saving it on the Events screen with a different status. Turning this off makes archived events editable and removes frozen-archive protection from tools that check it.

### Member history queries

**New history queries enabled** defaults to on. Untick to close new queries only: queries already sent stay visible to their member, a member asked for more information can still answer, and the inbox still works. **Open queries per member** and **Queries per member per day** default to 5 and 5, clamped to 1-50, the day being the site-local day. The same open query is refused whatever they say. **Closed query retention months** defaults to 24, clamped to 1-240, and only puts a review count and a ticked delete button in the inbox. Nothing is deleted automatically, and an open query is never in the count. The two email switches are on the **Email** tab and the wording is on **Email templates**. Section 4.4 has the workflow.

### Birthday shout outs

**Birthday shout outs enabled** defaults to on, which shows nobody until a member ticks the box: every member starts unticked, the Peepso port included, and no administrator screen can tick it for them. Unticking the setting hides the member tick box, the dashboard card and the upcoming list together, and ticks already recorded are kept. **Upcoming birthdays days** defaults to 30 calendar days, today included, clamped to 1-90. **29 February in a year without one** defaults to **28 February**, with **1 March** as the other choice, and the wording under the member tick box follows it. There is no birthday email setting, because there is no birthday email. Section 1.8 has the rules and the **Birthdays** screen.

### Finder & map

All seven checkboxes default to on.

| Option | What it does |
| --- | --- |
| **Plot town-only members on the map** | Geocodes the town when there is no postcode. Town markers are less precise and labelled as town-based. |
| **Location search finds members within a radius** | Text matches are kept and nearby members within the radius are added. |
| **One row per member in the finder table** | Groups characters in one cell, rather than one row per association. |
| **Show geocoding failures on the finder** | Explains unreachable or unlocatable postcode areas and towns. |
| **Cap long map popups** | Lists the first 5 members on a shared marker, with a link to show all. |
| **Load Leaflet from the plugin (bundled)** | Loads Leaflet from plugin files, not unpkg.com. Tiles still come from OpenStreetMap. |
| **Directory search matches town** | Ordinary directory search can match town, although town is not shown on cards. The public-only directory never matches town. |
| **Nearby search radius (miles)** | Default 10, clamped to 1-50; invalid or below 1 becomes 10. |

Only outward postcode codes and town names are sent to Postcodes.io. Never enter a full home address as a postcode area.

### Notifications

**From email address** and **Admin notification recipient** fall back to the site admin email when empty; an invalid address is stored as empty. **From name** falls back to the site name. The admin recipient receives admin alerts and the test email.

Under **Email types**, these default to on: **Registration status emails to members**, **Registration alerts to the admin recipient**, **Membership decision emails**, **Proposal outcome emails to proposers** (including administrator notes), **New proposal alerts to the admin recipient**, **Event announcements** (all CA Members except profile opt-outs), **History query alerts to the admin recipient** and **History query outcome emails to the member**. **Automatic new-event email** defaults to off; if on, creating an event in the admin emails all CA Members except opt-outs.

Cautions: the My Profile opt-out covers announcements and the automatic new-event email, not transactional registration, membership, proposal or history query email. The manual event **Mailshot** button does not consult the automatic toggle, so leaving that off does not disable a deliberate mailshot. Ported-members and past-participant emails have no toggle here because they are sent manually, and neither do the enquiry emails: verification and receipt follow the enquiry settings below, and the declined and member vote emails are always sent by hand (section 3.13). The My Profile opt-out does exclude a member from the manual vote invitation. **Email wording** links to **Email templates**; templates are not edited on Settings.

### Event appearance enquiries settings

**Event appearance enquiries** controls the private pipeline behind `[ceam_appearance_enquiry]` (the full workflow is section 3.13). Manual enquiries in the admin work whatever these say.

| Option | Default | What it does and cautions |
| --- | --- | --- |
| **Public enquiry form enabled** | Off | While off, the shortcode shows a short not-open message and accepts nothing. Switch it on only when the page and privacy wording are ready. |
| **Verify the organiser email address** | On | A public enquiry stays **Unverified**, with no admin alert, until the single-use link in its verification email is used. |
| **Enquiry alert recipient** | Empty | Where verified-enquiry alerts go. Empty, or not a valid address, uses the **Admin notification recipient**. |
| **Response-time wording** | Blank | Blank makes no promise at all, on screen or in the received email. Only set a time the team can really keep. |
| **Privacy notice URL** | Empty | Linked beside the privacy tick box. Set this before opening the form. |
| **Responsible for enquiry data** | Empty | Shown in the privacy tick box; empty reads "Cosplay Allstars, via the site administrator". |
| **Privacy notice version** | Empty | Recorded on each public enquiry, so it is clear which wording was shown. |
| **Verification link days** | 7 | How long a single-use verification link lasts; clamped to 1-60. |
| **Enquiries per address per day** | 10 | Accepted public enquiries in a day from one hashed network address; clamped to 1-500. |
| **Enquiries per email per day** | 5 | Accepted public enquiries in a day from one email address; clamped to 1-500. This is also the verification-mail limit. |
| **Shared enquiry conversation enabled** | On | Inert until an administrator sends a link or a shared reply. Untick to refuse every secure conversation link at once; messages stay as the record and an email confirmation can still complete. |
| **Conversation link days** | 30 | One live link per enquiry; a new link or reply replaces it once the email is accepted. Clamped to 1-180. |
| **Secure link requests per address per hour** | 60 | Valid and invalid together, by hashed network address, checked before a token lookup. Clamped to 5-500. |
| **Organiser changes per enquiry per day** | 20 | Messages, detail changes and withdrawal together. Clamped to 1-200. |
| **Spam retention days** | 30 | Retention review period for spam; clamped to 1-3650. |
| **Declined retention months** | 12 | Retention review period for declined or withdrawn enquiries; clamped to 1-240. |
| **Confirmed retention years** | 3 | Retention review period for confirmed or archived enquiries; clamped to 1-50. |

Retention periods only drive a review count in the enquiry inbox. Nothing is deleted or anonymised automatically. Since 0.86.0 a person can preview and confirm **Delete** on the enquiry list, with converted enquiries blocked, so the count is still a prompt for a person, never a tidy-up that runs itself. There is no anonymise button. Like the other Settings numbers, a nonsense value is clamped or replaced by the default without a settings error.

### Member notices

**Show automatic new-feature notices to members** defaults to on, and it is only a kill switch. A new feature announces itself where `[ceam_member_notice]` sits, at the very top of My Dashboard: the notice is bundled with the feature release, so there is no text to write and nothing to switch on or remember to switch off. Each active member or administrator can dismiss it once they have read it, and the dismissal records that notice's ID against their own account. The release rule is that a feature release replaces the whole notice under a new ID, which is what makes it appear again, while a point or bug-fix release must not change the ID or the notice, so bug fixes are never announced here and a dismissed notice stays dismissed across them. Unticking the setting stops notices appearing at all; dismissals stay recorded and `[ceam_version]` is unaffected. See section 1.10.

### Display dashboards

**Display dashboards** controls Jarvis, the Star Wars inspired console, the Toy Story inspired console, the Ghostbusters inspired console, the Back to the Future inspired console and the Doctor Who inspired console, full screen skins over one shared display data contract. They are public at `/dashboards/jarvis/`, `/dashboards/star-wars/`, `/dashboards/toy-story/`, `/dashboards/ghostbusters/`, `/dashboards/back-to-the-future/` and `/dashboards/doctor-who/` on pretty permalinks, served by CEAM without the theme, each with its own on by default switch and character image address. Every other display setting is shared, so a date or count is changed once and all six consoles agree. Three events show at a time, with paging and auto cycle through the configured maximum, 12 by default. Planned events appear on consoles only, marked **UNCONFIRMED**, with a planned month where set and no exact date or countdown. Drafts and undated private enquiry conversions never appear, descriptions are never read, and planned events remain private on every other public CEAM page.

**For Fun hub page enabled**, on by default, controls `/for-fun/`, the parent page above the dashboards index, with one card for each child page that exists and is switched on, today **Dashboards** alone, an original preview scene, a short plain description and a link. Nothing unbuilt is listed or promised. The hub reads the display switches and child page addresses only: no member data is built for it, and no event or count is queried either, the visit counter apart. The **Dashboards** card appears only where it leads somewhere worth going, the index switched on and at least one console switched on. While the index is off, or every console is off, the card is absent and the hub answers with an honest empty state, **Nothing here at the moment**, rather than a missing page at an address the main menu may point to. Unticking the hub switch takes the page away altogether and returns the same plain not available page as a switched off console. Plain permalinks use `?ceam_display=for-fun`. A genuine WordPress page at `for-fun` wins that address, exactly as a page at `dashboards` or a console address wins its own, and Settings then links to the query form. CEAM does not change any menu by itself: to use the hub, point the FOR FUN menu entry at the hub address shown in Settings and leave its Dashboards child on the index address.

**Dashboards index page enabled**, on by default, controls `/dashboards/`, one page showing every switched on console with an original preview scene, a short plain description and a link to that console. A switched off console is not listed at all. The index reads the display switches and console addresses only: no member data is built for it, and no event or count is queried either, because the cards describe the consoles rather than copying their facts. Where every console is switched off it still answers with an honest empty state, **No dashboards are switched on**, rather than a missing page at an address a menu may point to. Unticking the index switch takes the page away altogether and returns the same plain not available page as a switched off console. Plain permalinks use `?ceam_display=index`. A genuine WordPress page at `dashboards` wins that address, exactly as a page at a console address wins its own, and Settings then links to the query form. Settings links to the hub, the index and all six consoles. To put the index in a site menu, add a custom link to the index address shown in Settings; CEAM does not change any menu by itself.

**Previous and next dashboard links**, on by default, controls the big themed links at the bottom of each console since 0.72.0. It is a plain kill switch for a wall screen that should stay one console, nothing more: the order is always the dashboards index order, the ends always wrap, a switched off console is always skipped, and the breadcrumbs at the top are unaffected either way. Section 4.12 has the detail, including the one and two console cases.

**Count dashboard visits**, on by default, keeps one count per page per day in the site timezone for the For Fun hub, the index and each console, because those pages are served by CEAM without the theme and site analytics probably never see them. Nothing else is stored: no cookies, no IP addresses, no user agents, no referrers, no user IDs, no sessions and no row per visit, so the figures are visits or page loads, never unique visitors. Only a served page counts, never a switched off console, a missing page or a HEAD check, and obvious bots and health checks are skipped without storing anything about them. **Count logged in administrators too** is off by default, so testing a console does not inflate the figures; either way no account is recorded. Untick the counter to stop new counts, nothing already counted is deleted. **See dashboard visits on Reports** links to the figures. Sections 4.6 and 4.12 have the limits in full.

The counts are the configured season Event Qty, 2027 by default; distinct confirmed characters for the next Worthing Carnival; Carnival Qty from distinct finished carnival years; and Max Character Attendance, Over 120 from the 2025 parade by default. Leave the Worthing event ID and Carnival Qty override at 0 normally. The ID is for a renamed next carnival, and the override only where the archive and real history disagree. Auto cycle 0 stops automatic movement. Sound always starts off, even where the control is allowed.

Since 0.73.0 **Parade growth** in the same Display dashboards group is the one table every console and Our Allstars read through the shared group facts. Each row has a year, a value that sets the bar, and a label, so 2025 can have value 120 and label **Over 120**. Leave a label empty to show the value, use the blank rows to add years, and tick **Remove** to take a year away. The shipped figures are 2018 3, 2019 10, 2021 14, 2022 20, 2023 39, 2024 65 and 2025 Over 120, with no 2020 bar. The archived 2019 event notes say 10 characters. Simon's 2021 figure of 14 is his recollection, in his words "I think", and the setting exists so it can be corrected easily if better evidence turns up. Rows are shown in year order, one row a year, up to 20 years, with a year from 1900 to 2100, a positive whole value and a label of no more than 30 characters. An empty or invalid setting, a repeated year, an incomplete row or every row removed falls back to the shipped figures rather than showing half a history. The same validator runs on the save and on every read. Jarvis and Star Wars add horizontal rows, the four vertical charts follow the real year count rather than assuming five, and Our Allstars wraps its figures. Check seven years on a real phone after installing, because local layout arithmetic is not a rendered browser.

The members panel is server gated to active CEAM members and administrators. It rotates random explicit Public or Members only profiles with a local photo, genuine favourite cosplay and bio. Private, missing and unknown visibility are excluded, as are inactive members, email, town, history and registrations. Public visitors receive no member data in the HTML or JSON, and the console is sent no-cache. See section 4.12.

### Plugin updates, test email and the rest of the screen

**Check GitHub for plugin updates** defaults to on. A newer version on the repository's main branch can then be offered by WordPress; branch builds are not offered. The screen says the check is cached for 12 hours and sends no site data. Unticking stops checking; manual ZIP installs still work. An update offer is not an instruction to update a live site without the normal backup and approval process.

**Overview Needs doing quick actions**, on **Advanced** in the same form as plugin updates, is eight switches, all on by default, one per queue and no master switch: **Registration quick actions** (Approve and Withdraw), **Member approval quick actions** (Approve and Decline), **Enquiry quick actions** (Mark reviewing and Assign to me), **Character proposal quick actions** (Reject with optional notes), **Group quick actions** (Approve and Reject), **History query quick actions** (Ask for more information, Mark sorted and Do not change), **Gallery quick actions** (Approve photo and Remove photo) and **Mail queue quick actions** (Mark failed and Requeue). Untick one and its count, expanded items and full Edit links still show on Overview, its action buttons do not, and a posted quick action for that queue is refused with CEAM-GEN-016, so a stale tab cannot post past the setting. A switch never turns off the full screen, the badge or the feature itself, and it changes no record. The cap of 10 items, or 10 gallery photos per event, and the stale checks are structural, not settings. Section 1.3 says what each button does and what stays on the full screen.

After saving notification settings, use **Send a test email** and then **Send test email**, and check the admin recipient mailbox and **Mail log**. Success only means WordPress handed the message to the mail system; non-arrival points to the site's mail transport.

**Dashboard feed** is the private counts feed for a dashboard outside WordPress, off until a key is generated; section 4.11 is the whole story, including why the key is shown once. Below that, **Shortcodes** lists 15 common shortcodes, not the complete code list (see 1.10). **Hidden proposals** gives the count and **View hidden proposals**; hidden proposals remain in the database. **Other settings** repeats that name and email are always required. No other CEAM settings are registered on this screen, although individual screens store their own records, templates and logs.

## 1.6 How people become members

CEAM has no public registration form or authentication system: WordPress is the account authority. A new WordPress account is flagged pending unless it can `manage_options`, whether self-registered or created by an administrator.

1. The person creates a WordPress account through the site's registration route.
2. An administrator reviews it on **Event Attendees > Member onboarding**.
3. **Approve** adds the CA Member role, keeps other roles, records who approved it and when, and sends the decision email if that type is on.
4. The member completes their CEAM profile; approval does not fill it in.
5. With the role, and not inactive, they can register for events. Administrators can register without the role.

Cautions: if WordPress **New User Default Role** is the CA Member role, accounts hold it before approval. Onboarding warns about this and says to use Subscriber if approval should gate membership. CEAM does not create the `um_ca-member` role, so it must already exist. Some pages, including the profile editor and dashboard, check only that the user is logged in, so seeing a profile form does not mean a pending user was approved.

### Approve, decline or reopen

1. Go to **Event Attendees > Member onboarding**.
2. Under **Pending approvals**, open **Pending**. The table shows **Member**, **Username**, **Email**, **Registered** and **Action**, oldest first, up to 200 accounts.
3. Check the identity carefully, then select **Approve** or **Decline**.
4. Read the notice. Approval says the member was given the CA Member role. Declining says the account was not deleted.

Declining removes the CA Member role if present, leaves the account and other roles untouched, and sends the declined email if that type is on. There is no reason field.

To reconsider:

1. Open the **Declined** list on **Member onboarding**.
2. Select **Move back to pending**.
3. Return to **Pending** and make a fresh **Approve** or **Decline** decision.

### Peepso member port and ported-members email

The lower part of **Member onboarding** holds the one-off **Peepso member port**: only CA Members whose Peepso status is Community Member or Community Administrator, with city as town, About Me plus Character Info as biography, birthdate, and a found avatar copied to the Media Library. Imported profiles use the Settings default visibility; people already ported or already having a CEAM profile are skipped.

1. Select **Preview import** and check the counts, statuses and rows marked **Would import**.
2. Only then select **Run the import**, if present, and review **Last port run**.

**Email ported members about their profile** is manual only, needs the confirmation click **Click again to send the email**, and sending again emails every ported member again. The screen text says the template is on Settings, but templates are edited on **Email templates**.

## 1.7 Creating a user manually

There is no general add-member form in CEAM. Use WordPress for the account, then CEAM for approval and profile data.

### WordPress Users > Add New

1. Go to WordPress **Users > Add New** and create the account with the correct username and email. Follow the site's normal password and notification practice; CEAM does not control that form.
2. Unless the new account is an administrator, CEAM flags it pending, even though an administrator created it.
3. Go to **Event Attendees > Member onboarding** and select **Approve**. This adds the CA Member role and may send the approved email.
4. Ask the member to complete their profile, or open **Event Attendees > Members**, select the member and use **Edit profile**.

Assigning the role directly in WordPress may still leave the account pending, and never creates CEAM profile data. Approving on onboarding records the decision cleanly.

### History: Create account from email

**History entries** has one narrow exception. **Create account from email** appears only for a text-only entry with a valid email belonging to no account.

1. Check the person and email, especially where families share an address.
2. Select **Create account from email**.
3. Review and approve the new pending account on **Member onboarding**, unless it is an administrator account.

The username comes from the email before `@`, numbered if needed; the history name becomes the display name, a password is generated, the site default role is assigned, and every text-only entry with the same email is linked to the account. No notification is sent, no filled-in profile is created, and the person is not an approved CA Member merely because the account exists. They need the site's normal password-setting or reset route.

## 1.8 The Members screen

**Event Attendees > Members** lists established CA Members only, by display name, limited to the first 200. Accounts awaiting a decision are on **Member onboarding**.

1. Enter **Search name or email** (username is also searched).
2. Choose any of **Profile**, **Visibility**, **Completeness** and **Status**, then **Filter**. **Clear filters** starts again.
3. Select the member's name.

Completeness bands are **Incomplete (under 50%)**, **Partly complete (50-99%)** and **Complete (100%)**: name and email 25% each, with town, postcode, biography, characters, profile image and birthdate sharing the rest. The record shows account details, **Member status**, **Approval status**, completeness and missing items, **Profile**, characters with claim dates, **Awards** and **Registration history**, each registration with **View / edit**. A stored birthdate is shown in words, day month year, on the read only record; the editor keeps its date picker.

### Edit a profile as an administrator

1. Open the member and select **Edit profile**.
2. Edit **Town / city**, **Postcode area (outward code only)**, **Birthdate**, **Biography** and **Profile visibility** as needed.
3. For **Profile image**, either tick **Remove the current profile image** or use **Upload a new profile image (JPG, PNG or WebP, no larger than 5 MB)**.
4. Tick or untick active **Characters**. Archived characters already on the profile are listed read-only and are not removed by saving.
5. Tick **Awards** and set **Worthing Carnivals Attended** if required.
6. Select **Save profile**, or **Cancel** to leave without saving.

Name and email are read-only here and must be changed in WordPress **Users**. An invalid outward postcode or an invalid or future birthdate saves nothing. Mandatory profile fields are not enforced on admin edits. Social links, groups, gallery and personal character details that a member can maintain on the front end are not fields in this admin form.

Check reserved-character consequences before changing someone else's claims.

### Visibility

| Visibility | Directory and profile effect |
| --- | --- |
| **Private** | Not listed. The detail profile is available only to the member and administrators. |
| **Members only** | Listed in the ordinary directory to logged-in users; detail available to logged-in users, the member and administrators. |
| **Public** | Listed to logged-out visitors and in the public-only directory; detail is public. |

Listing is by stored visibility, not characters. Inactive members are hidden from both directories. Cards show no email or town; the public-only directory never searches by town.

**Member since** on a profile - the chip under the member's name and the **At a glance** fact, on the detail page and in the member's own My Profile - is the earliest year there is evidence for (0.55.1): the earliest history entry linked directly to that account, or the year the WordPress account was created, whichever is earlier. A member with no linked history reads from their account, history later than the account never moves the year forwards, and a year outside 1900 to 2100 is ignored, so a stored 0 or a typo cannot date a profile. There is no setting and nothing is stored: assigning or correcting a history entry changes the year on the next page load. Note what this shows: a public profile now reveals the member's earliest linked history year, deliberately. That one year is all that is taken from the history, never an event, a character or a contact detail, the profile still shows no town and no email, visibility still decides who can see the profile at all, and the directory cards do not show Member since. The **Registered** date on the Members record above is still the account date, so the two can differ and both be right.

### Birthday shout outs and the Birthdays screen, since 0.77.0

Members only and opt in, Simon's choice. A birthdate alone includes nobody. The member ticks **Show a birthday shout out for me** under **Birthdate** on My Profile, off unless ticked, and can untick it at any time. The birthdate help now says plainly that administrators can see the birthdate on the member record, other members never see it, and the shout out tick is the one exception. A parent or guardian should make the choice for a young member.

On the day only, the member portal on My Dashboard shows **Happy Birthday!** with a card per member: display name linked to their profile, the profile headline cosplay where there is one, and their own personal character or profile photo under the Our Allstars photo choice, or an initial. Several on one day are alphabetical, the same size, with no ranking. Logged in active members and administrators only, checked on the server, and the portal page is sent no-cache while the feature is on. Logged out, pending and inactive accounts are sent no birthday data, and an ordinary day shows no heading or count. The year, age, full birthdate, email, town and postcode are never shown to members. There is no catch-up card, email, social posting, scheduled job or separate shortcode.

Who may appear is one rule for the card and the list: the member role itself, active, their own tick, a real birthdate in the past and an explicit **Public** or **Members only** profile. **Private**, missing and unknown visibility never appear, whatever the tick says, a pure administrator without the member role is not a subject, and a pending account appears only once approved and active. The Our Allstars opt out is a different choice and is not read. The tick does not count towards profile completeness, and account closure or WordPress user deletion removes it with the account.

**Event Attendees > Birthdays** is read only and lists the same members who will actually show in the Settings window, 30 days by default, day and month with the weekday and no year, age or contact details, even though the member record above holds the full birthdate. Nothing is posted or emailed from there. The tick is for the members area, so ask the member first before naming them on social media or anywhere else public.

Member and public wording does not say CEAM since 0.77.0, because members do not know the plugin by that name: it says Cosplay Allstars, the members area or a member profile, and `[ceam_version]` shows **Version** and the number. Administrator screens, this guide, code and fault codes keep CEAM. Stored email templates and stored Member Help questions are not rewritten, so check any wording edited on the site by hand.

### Mark inactive, mark active or close an account

**Actions** contains **Edit profile**, **Mark inactive** or **Mark active**, and, where allowed, **Close account**. Inactive hides the member from the directory and finder and blocks new registrations; it is reversible, and you cannot change your own status here.

**Close account** opens **Close this account**; select **Yes, close this account** only if certain, or **Cancel**. Closure cannot be undone: profile, personal information, character choices and, since 0.76.0, the member's history queries and their logs are deleted, registrations are kept unlinked, catalogue characters they created are kept without the association, and posts are reassigned to an administrator. The profile image file follows the Settings option. Administrators cannot be closed here, nor can you close your own account. Without the CA Member role, member actions are unavailable.

## 1.9 Member character finder

**Event Attendees > Member character finder** is administrator-only.

1. Choose **Character** and **Franchise / Theme**, or leave them on **All characters** and **All franchises / themes**.
2. Optionally enter **Town or postcode area** and **Member name or email**, then **Filter**.
3. Use **Approximate member locations** and the table; names link to **Members** records.

It includes non-inactive people with a claimed character or stored profile visibility; someone with no active character can appear unless a character or franchise filter excludes them. Markers are outward-code areas or town centroids, not home addresses. **(not plotted)** appears only when **Show geocoding failures on the finder** is on. With that setting on, **Members who could not be plotted** names each such member once, with their stored town or postcode area, the reason and **Edit**, and **Members with no town or postcode** does the same for missing locations. The notice counts are member counts, not character rows, so they match the lists. **Clear cached locations** makes Postcodes.io lookups run again; use it for stale or failed lookups.

## 1.10 Login box and all shortcodes

CEAM uses WordPress login. Member-only shortcodes generally show an inline login box and return the user to the same page. `[ceam_login]` instead shows a compact **Log in** icon and dropdown form when logged out, and an avatar menu (**Dashboard**, **My profile**, **My registrations**, **Log out**) when logged in, omitting links whose published page does not exist. After login it uses a valid `redirect_to`, otherwise the `[ceam_member_portal]` page, otherwise the home page. Since 0.59.2 that rule is guarded for every login route: a non-admin CEAM member keeps a requested destination only when WordPress validates it for this site and its path is neither wp-admin nor wp-login.php, so the direct WordPress login screen, an empty, external or invalid destination and any wp-admin address land on the member dashboard (home where no dashboard page is published), while safe front-end pages and their query strings are preserved. Administrators and people without the member role are unchanged, and that guard touches no role or capability. Since 0.59.3 a logged-in non-admin CEAM member also gets no front-end WordPress toolbar, decided in code rather than from a per-user preference, so future members are covered and nobody's stored preference is edited. Hiding the toolbar removes the easy Dashboard and Edit Profile links, but it does not by itself block a typed wp-admin or wp-admin/profile.php address, WordPress does not consult the filter inside wp-admin, and admin-post.php and admin-ajax.php are untouched. Administrators, logged-out visitors and people without the member role, pending subscribers included, are unchanged.

When setting up pages:

1. Put one main shortcode on each member page, apart from deliberate small items such as stats or awards.
2. Publish it. CEAM finds pages by searching published content and uses the lowest page ID if a shortcode is published twice.
3. Test logged out, as a member and as an administrator. The Settings table omits the public directory, the full public events list, stat, my awards and public groups.

| Shortcode | Purpose and access |
| --- | --- |
| `[ceam_member_notice]` | The automatic new-feature notice, for the very top of My Dashboard above the stat cards and portal. Static text with a **Dismiss** button, no scroller and no JavaScript. Active CA Members and administrators only; logged-out, pending and inactive accounts, a member who dismissed this notice ID, and everyone while the Member notices setting is off see nothing. The current notice announces Happy Birthday shout outs, version 0.77.0, and links to My Profile. |
| `[ceam_member_portal]` | Member dashboard: profile summary, today's opted in Happy Birthday cards for active members and administrators only since 0.77.0, incomplete-profile prompt, upcoming events and registered characters. Logged-in users; login box otherwise. |
| `[ceam_member_profile]` | Own profile editor, characters and account-closure route. Logged-in users. |
| `[ceam_my_registrations]` | Own registrations, with event filter and sorting. Logged-in users. |
| `[ceam_event_registration]` | Registration forms for all currently open, dated events within their registration window. Active CA Members and administrators. There is no per-event registration shortcode. |
| `[ceam_events_by_month]` | Upcoming open or closed events by month. Dated events: any logged-in user. Planned events and voting: active CA Members and administrators only, since 0.54.0. |
| `[ceam_appearance_enquiry]` | Public event appearance enquiry form, off by default in Settings. It renders no heading of its own; the page Heading block is its title. See section 3.13. |
| `[ceam_events_public]` | Public searchable upcoming and past events, and the public event detail when an event slug is requested. Draft and unplanned events are not public. |
| `[ceam_events_upcoming limit="3"]` | The next few public events only, soonest first, for the home page. No heading, search or Past section; `limit` defaults to 3 and a whole number is kept between 1 and 12. Draft, planned, archived and past events never appear. |
| `[ceam_character_directory]` | Active character catalogue with character, franchise, event, activity and wanted filters, searching search aliases too, 24 cards at a time with **Show more**. CA Members and administrators only since 0.88.0 (it was any logged-in user before); by default it shows characters members portray, and the event filter never offers draft or archived events. |
| `[ceam_character_proposal]` | Character proposal form. By default active CA Members and administrators; see Settings. |
| `[ceam_event_characters event_id="1"]` | Confirmed character allocations for one event, with filters and places remaining. Logged-in users. `event_id` is required unless supplied in the address as `ceam_event_id`. |
| `[ceam_member_directory]` | Directory and member detail. Logged out: public profiles. Logged in: public and members-only profiles. |
| `[ceam_member_directory_public]` | Public profiles only for every viewer; search never matches town. |
| `[ceam_groups_public]` | Searchable approved cosplay groups. Public; no member data. |
| `[ceam_member_help]` | Member Help questions and answers accordion. Public; renders nothing if no usable questions remain. |
| `[ceam_my_awards]` | Logged-in user's own awards in compact sidebar format. Renders nothing logged out or when there are no awards to show. |
| `[ceam_version]` | A small "Version 0.88.0" from the plugin's own version, with no CEAM in member wording since 0.77.0, for below the awards in the members sidebar. Active CA Members and administrators only, and every future release updates it with no page edit. |
| `[ceam_login]` | Compact login icon and form, or logged-in account menu. Suitable for a header. |
| `[ceam_stat type="characters"]` | One live number. See below. |

### `[ceam_stat]`

A bare `[ceam_stat]`, or an unknown type, prints only an HTML comment and no visible number. Valid `type` values are:

- `upcoming_events` - events in the viewing user's dashboard upcoming list; logged out, open events that have not ended. Planned (undated) events count only for an active CA Member or administrator, matching the dashboard list.
- `characters` - distinct characters members have claimed, each once, even if the catalogue entry was later archived.
- `registrations` - site-wide confirmed plus pending-approval registrations.
- `my_registrations` - the viewer's confirmed plus pending-approval registrations; 0 logged out.
- `my_characters` - the viewer's claimed active characters; 0 logged out.
- `members` - CA Members with a CEAM profile.

Optional attributes are `tag` (`span` by default, or `div`, `p`, `h1`-`h6`), `class` for extra CSS classes, and `align` (`left`, `center` or `right`; note the code spelling `center`). Example: `[ceam_stat type="characters" tag="h2" align="center"]`. Heading tags also carry the `ceam-title` class.

# 2. Characters, Groups and Awards

This section covers **Characters**, **Character proposals**, **Catalogue tools**, **Groups** and **Awards** under **Event Attendees**, plus the parts members do themselves.

Keep three ideas apart:

| Thing | What it means |
|---|---|
| Catalogue character | The master record: character, franchise, image, description and allocation rule. Administrators own it. |
| Claim | A member saying "I can portray this", possibly with their own name, photo and bio. It books nothing. |
| Allocation | A character actually given to a member for a date on a registration. This is what allocation rules limit. |

Archiving, rejecting and hiding are almost always the safe options. Deleting is usually permanent.

## 2.1 The character catalogue

Go to **Event Attendees > Characters**, headed **Character catalogue**. The form is at the top and **Existing characters** below.

To find a character, use **Search** for part of a character or franchise name, or one of its search aliases (since 0.88.0), narrow with **Franchise** and **Status** (**All statuses**, **Active**, **Archived**), then click **Filter**. **Clear filters** starts again. The table shows **Image**, **Character**, **Franchise / Theme**, **Default allocation**, **Wanted**, **Status**, **Reserved**, **Records** and **Actions**. **Records** counts live allocations, slot rules and member claims, so check it before changing a character in use.

### Adding and editing

1. Under **Add a character**, enter **Character name**. It is the only required field.
2. Enter **Franchise / Theme** and a **Description**. The description shows in the character directory and is the fallback bio on profiles where a member has not written their own.
3. Set the **Character image** and **Default allocation rule**.
4. Tick **Mark this character as wanted** if you are recruiting for it.
5. Leave **Catalogue status** as **Active** unless members should not see it yet.
6. Click **Add character**.

To edit, click **Edit** in the row. The form becomes **Edit character**; save with **Update character** or leave it with **Cancel**. Renaming a character or changing its franchise changes it everywhere, including profiles and registrations, because they point at the same record. That suits a spelling correction. It is not a way to turn one character into another.

While editing, **Who holds this character** lists members holding allocations, with event, date, activity, registration number and status. It is read only: change an allocation on the registration itself.

**Search aliases** (since 0.88.0) are the other names members type for this character: a stage name, a short form, a common misspelling. One per line on the character edit form. Every member search matches them: the profile picker, event registration, proposals and the browse page, and this screen's own search. They are member facing wherever a match explains itself, so keep them recognisable names, never notes about a person. The catalogue CSV carries them in a `search_aliases` column joined with " | " (section 2.3); an import file without the column leaves aliases untouched.

**Franchise is free text.** There is no franchise manager, so the spelling you type is the franchise. The member pickers filter by franchise, ignoring capital letters. Since 0.88.0 the pickers are search first (section 2.5), so a split franchise spelling now splits the filter list instead of a group. Small differences split a group, so filter by **Franchise** and copy the spelling already in use.

**Wanted** is a recruitment flag, not a restriction. Wanted characters sort first in the directory, appear under its **Wanted only** filter, and are labelled "Wanted: additional participants welcome".

### Images and allocation rules

Click **Select image**, choose or upload an image in the media window headed **Select a character image**, click **Use this image**, then save the character. Selecting alone saves nothing. **Remove image** only unlinks it; the file stays in the Media Library. A character with no image shows the awaiting image from **Character awaiting image URL** in **Settings**, if set. Changing the catalogue image does not change photos members uploaded for themselves, but it does change what shows for members who have none. The reverse is a hard rule since 0.74.0: a member personal character photo, costume photo or proposal image never replaces this catalogue master by itself, not even for a custom or one off character. Only an administrator deliberately selecting an image here, importing a catalogue image ID, or ticking the proposal box in section 2.4 sets a master.

| Rule | Effect |
|---|---|
| **Single: one allocation per attendance slot** | One member per activity. |
| **Multiple: no allocation cap** | No numeric limit. |
| **Capped: set a maximum per attendance slot** | Uses **Maximum allocations**. |

These are defaults. A slot-specific rule can override them for one activity. The same rule also limits active catalogue entries sharing a name and franchise: Single allows one, Capped up to its maximum, Multiple no limit. Archived entries do not use that capacity. If you are refused over the active character-entry limit, you have probably tried to create a duplicate.

### Archive, delete and cleanup

**Archive** is the normal way to retire a character: click **Archive**, then again when it becomes **Confirm archive?**. You can also set **Catalogue status** to **Archived**, which is how you return one to **Active**. Archiving keeps the record, history and existing claims, and removes the character from the directory and from picker search. Two exceptions, both in the holder's own hands: a name from the imported history matching an archived record can be offered in the profile picker, and ticking it reactivates the record; and a member who already holds the archived character sees it in **Your characters** on their profile, ticked, and saving their profile brings it back to Active. Archiving is not an absolute lock on a character in the history.

**Delete** appears only when nothing refers to the character: no allocations, slot rules, claims, linked proposal or linked history. It needs a second click on **Confirm delete?** and cannot be undone.

**Cleanup delete** appears for an **archived** character with associations, if nothing live blocks it. Read the counts under the button. It permanently removes the character, its member claims **including personal names, photo links and bios**, slot rules, inactive allocations and linked proposals. Imported history is kept but unlinked. Members and media files are not deleted. The button becomes **Click again to delete character and associations** before it acts. Cleanup is refused, with nothing changed, for an active character or one with live, legacy or unrecognised-status allocations. Use it for test records and true duplicates, not characters people have portrayed.

## 2.2 Reserved characters

Use Reserved where only one person may portray a character, not merely where numbers are limited. That is what Single and Capped are for.

1. Edit the character.
2. Under **Reserved character**, tick **Reserve this character for one member**.
3. Choose the **Assigned member**. The list shows WordPress users with email addresses, so check the account.
4. Click **Update character**.

Only the assigned member can newly claim the character or register with it. Others see it labelled **Reserved**, with the tick box disabled. **Claims and allocations already held are left in place:** reserving blocks new claims, it does not take the character from anyone. Leaving **- Nobody assigned -** blocks everybody, shown as "Reserved - nobody assigned". Administrators can still allocate the character manually on a registration, but ticking it for someone else on **Members** will not create a claim, because the same check applies. Assign it to that member first. Untick the box and save to end a reservation.

## 2.3 Catalogue tools

Go to **Event Attendees > Catalogue tools**. Export before any import and keep the file.

**Download catalogue CSV** under **Export catalogue** exports active and archived characters with `character_name`, `franchise`, `description`, `allocation_type`, `allocation_limit`, `is_wanted`, `status`, `image_attachment_id` and, since 0.88.0, `search_aliases` (the character's other names joined with " | "). Image IDs mean something only on this site, and Reserved settings, claims and personal details are absent, so this is not a full backup.

### Import catalogue

1. Use the headers above. `allocation_type` is `single`, `multiple` or `capped`; `status` is `active` or `archived`; capped rows need a limit of at least 1. `is_wanted` counts for `1`, `yes`, `true` or `wanted`. `search_aliases` is optional: where the column is present its value replaces the character's aliases (split on " | "), and where it is absent the aliases are left untouched.
2. Choose the file.
3. Leave **Update matching existing records** ticked to update matches, or untick it to add only new characters.
4. Click **Import CSV** and read the report of added, updated and skipped rows.

Matching is by name and franchise, ignoring case and surrounding spaces, and the **first** match is updated. Characters absent from the file are left alone. Rows are skipped for a blank name, unrecognised type or status, missing capped limit, wrong number of columns, or the active entry limit. Files over 5 MB are refused and only the first 5,000 data rows are processed.

Care: a blank, missing or invalid `image_attachment_id` clears the image link on update, and `status` set to `archived` archives the character. Do not import a cut-down spreadsheet over a good catalogue. Reserved settings are not imported; existing reservations stay, and new characters are never Reserved. There is no preview or undo.

**Create demo dataset** under **Demo dataset** creates a sample open event, three activities and test characters. It is a testing tool. Do not run it live to see what it does: the event is open and the characters are real records to clear up afterwards.

## 2.4 Character proposals

Members propose characters they cannot find. By default proposals are limited to CA Members and administrators, and members may attach one image and reference links. Both are in **Settings**: **Character proposals are limited to CA Members** and **Members can attach an image and reference links to a proposal**.

A proposal is refused at submission if it matches an active catalogue character with a compatible franchise, or the same character is already pending. A blank franchise does not get round this. A Reserved match is the exception, below. Images must be JPG, PNG or WebP, no larger than 5 MB; a failed upload fails the whole proposal.

On **Event Attendees > Character proposals**, tabs are **Visible**, **Pending**, **Approved**, **Rejected** and **Hidden**, with counts. Rows show the character, franchise, submitter, date, status, description, image, **Reference links:** and any **Moderation notes:**. **Moderate** jumps to the card under **Moderate pending proposals**.

### Approve, merge or reject

1. Check the image and links so you know which character is meant.
2. Correct **Approved character name** and **Franchise / Theme**, using the franchise spelling already in use.
3. Write **Moderation notes** for the member. They are included in the outcome email, so they are not a private aside.
4. Choose **Action**: **Approve into catalogue**, **Merge with existing character** or **Reject**.
5. For approval, **Catalogue image (for approval)** starts empty, whatever the member submitted. Leave it empty for no catalogue image, use **Select image** to choose one deliberately, or, where the proposal has an image, tick **Use submitted image as catalogue image**. The tick is off unless you tick it, and a selected image is used instead of the tick. Then set **Allocation rule (for approval)** and **Maximum allocations (Capped only)** if capped.
6. For a merge, choose **Existing character for merge**.
7. Click **Save moderation decision**.

Approval creates an active character from the member's description and gives the proposer a claim. The submitted image stays with the proposal unless the tick above made it the new character's catalogue image; it is not copied into the proposer's personal character photo. Merging, and **Use the existing character** below, claim the existing character for them and never change its catalogue image or any other character field, and the email names that character. Rejection creates nothing. The proposer is emailed either way, so no decision is quiet.

If the proposal looks like an existing character, allowing for case, punctuation and a franchise repeated in brackets, the card asks which should happen. **Use the existing character** is pre-selected because it cannot duplicate. **Create a new character anyway** suits genuine near-namesakes, but an exact active match is still refused.

The merge list includes archived characters, marked **(Archived)**, and merging does not reactivate one. Reactivate it first or merge elsewhere.

### Reserved matches

A proposal naming a Reserved character is allowed and flagged, in the row and on the card, as "Reserved - assigned to" followed by the member's name. Approval does not override the reservation. If the proposer is not the assigned member, the automatic claim is skipped: they are told the proposal was approved, yet still cannot claim or register with the character. Explain that in **Moderation notes**, or reject with an explanation.

### Hide, revoke, delete and bulk actions

| Action | Effect |
|---|---|
| **Hide** | Removes an actioned proposal from view. It stays stored; **Show again** on **Hidden** brings it back. |
| **Clear all actioned** | Hides all approved and rejected proposals. Click again to confirm. |
| **Revoke** | Returns an approved or rejected proposal to Pending and tries to remove its linked character. |
| **Delete** | Permanently deletes the proposal. Its character is deleted only if nothing else refers to it, otherwise kept untouched. |

**Hide is the normal way to clear the list.** Delete is for test and spam records.

**Revoke is not a tidy undo.** If the linked character has active allocations it is archived. If it has none, the character is deleted with its member claims, personal details and slot rules, even where a proposal was merged into a character that existed beforehand. Before revoking an approved proposal, open the character from the **Catalogue character ID** link and check **Records** and **Who holds this character**. If others claim it, edit or archive the character instead. Revoking a rejection is harmless: there is no linked character.

For bulk actions, tick proposals, choose **Hide selected**, **Revoke selected** or **Delete selected** from **Bulk actions**, then **Apply**. There is no extra confirmation; the notice reports hidden, revoked, deleted and skipped. Bulk revoke repeats the danger above. Bulk hide can hide a pending proposal, which the single **Hide** link will not, so check your tab before selecting everything.

## 2.5 Claims and personal characters

In their profile form, under **Characters I can portray**, members are told they can tick any characters they can portray, not only ones they have appeared as at a carnival, choose one favourite to show it under their name, and that with several characters and no favourite none is shown there. Since 0.88.0 the picker is search first. **Your characters** come first, always shown and always submitted with the form, each with **Edit details** for its personal fields and **Remove** to untick it; a Reserved character held by the member stays ticked and cannot be removed there, exactly as before. Under **Add a character** one search box and a **Franchise** filter find any other active character: nothing is listed until at least two characters are typed or a franchise is chosen, matches are ranked exact name, starts with, search alias, then contains, and load 20 at a time with **Show more** (the **Matches shown at a time** setting). A match already held says **Already in your characters**, a Reserved one says **Reserved**, a multiple one says **Several members can portray this**, and **Add** moves the character into **Your characters** with its personal fields open; there are no pictures while choosing unless the **Show pictures while choosing a character** setting is on. Imported history names that are not active characters are still offered under **From past events**: a name matching an archived record reactivates it with its fields kept when ticked, and a name with no record becomes a new active character with no franchise, for an administrator to flesh out. Bare new characters usually come from here. A search with no close match leads to **Propose a character** with the name filled in, and proposals themselves now search first too (section 2.4). Without JavaScript the same form carries a plain search that reloads the page with its matches, and **Your characters** are submitted either way, so no claim can be lost by the picker itself.

For each active character held or newly ticked, a **My Favourite Cosplay** radio and three optional fields appear. Only one favourite can be chosen: that character, under the member's personal name when set, is shown under their name and its card comes first on My Profile and the public member detail, with the other cards keeping franchise, then character name order. With no valid choice and exactly one active character, that only character is shown under their name; with several and no valid favourite, including a favourite later unticked, archived or deleted, no character headline is shown at all, although the cards keep the established order. A character picked from the import list has no personal block until it has been claimed and the form reloads, so it can be chosen on the next edit. This is profile display only. The three optional fields are:

- **Your name for this character**, such as a TK number. Blank means the catalogue name.
- **Your photo for this character**, JPG, PNG or WebP up to 5 MB. **Use the catalogue photo instead of mine** hands it back.
- **Your bio for this character**. Blank means the catalogue description.

They click **Save profile**. Each field falls back separately, and nothing is copied from the catalogue. A catalogue correction therefore reaches members who left a field blank, and nobody who filled it in.

Unticking an active character deletes the claim and its personal details. Re-ticking starts again. An archived character a member already holds still shows in **Your characters**, ticked, and a claim for an archived character is never deleted by a profile save, so it cannot be lost there.

As an administrator, open the member on **Members**. **Characters** lists claims with any personal name first and the catalogue character and franchise in brackets, archived ones marked, plus the date claimed. Click **Edit profile** and tick or untick active characters under **Characters**, then **Save profile**. Archived characters are listed read only and kept.

There are no personal fields on the admin form, so saving leaves personal details untouched and you cannot correct them for the member. Since 0.60.1 there is a **My Favourite Cosplay** dropdown: **No favourite** plus the member's current active claims, personal name first with the catalogue character and franchise where that helps. It is validated after the claim save against the claims then in the database, so **No favourite**, a character unticked in the same save or any other non-current value clears the choice. A character newly ticked here can be chosen after the form reloads. A stored favourite that is not a current active character is not presented as current or listed; the form warns that saving clears that stale choice unless a current character is chosen. Unticking here deletes the claim and its personal details, just as for the member. A claim never reserves a place at an event.

## 2.6 Groups directory

**Event Attendees > Groups**, headed **Cosplay groups**, holds the other groups members belong to. Approved groups appear in the public directory and in **My other groups** on member profiles, alphabetically. There are no per-group pages.

1. Under **Add a group**, enter **Group name** (required), **Description**, **Where based**, and any of **Website**, **Facebook** and **Instagram**.
2. Set **Group logo** with **Select logo**, then **Use this image**.
3. Leave **Status** as **Approved** to publish, or choose **Pending** or **Rejected**.
4. Click **Add group**.

Use **Edit** and **Update group** to change one, or **Cancel**. Web addresses must be real: a bare address gains a scheme, but text that is not an address stops the save. Only completed links show publicly. **Remove logo** unlinks the logo, leaving the file in the Media Library. **Existing groups** filters by **Status** and shows **Logo**, **Group**, **Where based**, **Status**, **Members** and **Actions**. **Members** counts links whatever the status, and submitted groups name their submitter.

Members suggest a missing group with **Suggest a group** under their profile form, then **Suggest group**. There is no logo upload. It arrives **Pending**, and the member is **not** joined automatically: after approval it appears in their picker and they tick it themselves. Check **Pending** regularly. Before approving, look for a near-duplicate, tidy the description and add a logo if you have one.

- **Approve** publishes the group in the directory and picker.
- **Reject** archives it: off the site, kept here, approvable again. Member links are kept but never displayed, so re-approval restores them.
- **Delete**, then **Confirm delete?**, removes the group and its member links for good.

Reject anything that might return. Deleting a duplicate does not move its members to the group you keep; they must tick that group themselves. Approved groups show on profiles under **Also a member of**. The public directory shows no member data, and **Search groups** searches name, base and description.

## 2.7 Awards

Awards show in an **Awards** section on the member's profile, in their own awards block where placed on the site, in the profile awards count and on Our Allstars cards where that member already appears. Profile visibility, inactive and Our Allstars opt out rules always win. Manual milestones are never awarded automatically. **Profile Warrior** is the one automatic award.

Starter manual types, created once, are **Founding Member**, **Long Service**, **Event Team**, **Spotter**, **10 Events**, **25 Events**, **50 Events**, **Fundraiser**, **Maker**, **Photographer**, **Helping Hand** and **Dino Approved**. A deleted type is not seeded back. Fundraiser starts not currently awarding in 0.83.0, because it is not being awarded at the moment. It is kept, with its holders, and can be switched back on.

**Event Attendees > Awards** has three tabs: **Award matrix** first, **Award types** and **CSV import**.

### Award matrix

Every CA Member is on one page in display name order, inactive members included and labelled. There is no pagination. **Search name or username** and **Show** only hide rows already on the page, so filtering never loses unsaved ticks. **With awards** means a manual award, including one that is not currently awarding, or Profile Warrior, when the page was loaded. **No awards** means none of those. A **Worthing Carnivals Attended** count on its own is not an award, so that member is under **No awards**.

Tick the manual awards each member holds and set **Worthing Carnivals Attended**. Changed cells are highlighted and counted. **Save all** is at the top and bottom, and only changed members and changed fields are saved. Leaving with unsaved matrix changes warns first. Putting a field back as it was clears that change. The table scrolls sideways in its own box, with member names and headings kept in sight where the browser can.

A type that is not currently awarding has no column and its holders keep it. **Profile Warrior** is read only. If the types, or a member you changed, changed since the page was loaded, the whole save is refused with CEAM-AWARD-015 and nothing is written. An incomplete or invalid submit is refused with CEAM-AWARD-016. Reload and check the current awards rather than trying to rescue an old page. Search, filtering, highlighting and the warning need JavaScript. Without it every member is shown and Save all still checks every complete row before writing.

**Worthing Carnivals Attended** is a whole number an administrator sets. It is not calculated from registrations or history and never increases by itself. Zero shows nothing. Decide who updates it after each carnival, or it will go stale.

### Profile Warrior

Profile Warrior shows only while a CA Member profile is exactly 100% complete by the same calculation as My Profile: a real display name, a valid email address, town or city, postcode area, biography, at least one character row, a profile image whose attachment still exists and a real birthdate that is not in the future. The actual code allows a birthdate today. Dropping below 100% removes the badge on the next page load. Completing the profile again brings it back. It is never stored in the member's manual awards, cannot be ticked, renamed or deleted, and shows after the manual awards.

On **Award types**, under **Automatic award**, choose **Select image**, pick the Profile Warrior image from the Media Library, choose **Use this image**, then **Save Profile Warrior**. **Remove** and save returns it to its name as text. Untick **Currently awarding** to hide the automatic award everywhere. Switching it back on shows it again for every profile then at 100%.

### Types, icons, Currently awarding and order

Under **Award types**, each manual type has its own block. Change **Name**, set **Icon** with **Select image** and **Use this image** or **Remove**, set **Currently awarding**, then **Save award type**. Renaming changes only the label: members keep the award, and the CSV import still recognises Founding Member and Long Service.

Unticked **Currently awarding** keeps the type, icon, order and holders, and existing holders still show it. It removes only the tick box from the matrix and member records, so it cannot be given or taken away there by accident. Tick it and save to use it again. A saved on state persists, Fundraiser included.

Icons are optional. With one, profiles show the icon alone with the name as its tooltip and accessible label. Without one, or where the attachment has gone, the name shows as text. The matrix always shows the readable name as well as any icon. Keep images simple because they show small.

Under **Add an award type**, enter **Name**, set an **Icon** if wanted, and click **Add award type**. It goes last, starts currently awarding and is immediately in the matrix and on member records. Names are required and limited to 100 characters.

Drag a manual type by its handle, or enter its position and choose **Move**. This is the manual order on profiles, in the matrix and on member records. Profile Warrior always follows the manual awards and is not in the reorder list. If types changed since you loaded the page, the reorder is refused; reload and retry.

**Delete award type** opens **Delete this award type**, stating how many members hold it. **Yes, delete this award type** deletes the type and removes it from all of them; **Cancel** leaves it. There is no undo, and re-adding the name restores nobody. Carnival counts are unaffected. Leaving a type not currently awarding is usually better than deleting it.

### One member record

1. Open the member on **Members** and click **Edit profile**.
2. Under **Awards**, tick the currently awarding manual awards they hold.
3. Set **Worthing Carnivals Attended**.
4. Click **Save profile**.

A held award that is not currently awarding is named read only and kept. Profile Warrior is shown as Yes or No, automatic and read only.

### Import awards from a CSV

Headers must be `Name`, `Email`, `Founding`, `Long Service` and `Carnivals`. Choose the file, click **Import CSV**, then read the report. Rows match first by email, then by name. A name matching several accounts is not guessed at. Unmatched rows are reported, up to a limit. Files over 5 MB are refused; only the first 10,000 rows are read.

The import **sets** values, it does not add to them:

| Column | Effect |
|---|---|
| `Founding` | `Y` or `1` means they hold Founding Member. Anything else, including blank, means they do not. |
| `Long Service` | The same for Long Service. |
| `Carnivals` | A number sets the count. Blank or non-numeric leaves it unchanged; non-numeric is reported. |

Currently awarding does not stop this deliberate import. If Founding Member or Long Service is off, it has no tick box, but a matched CSV row still sets it as above. Profile Warrior is automatic and is never imported.

A file listing people to add, with the other award column blank, will take that award from everyone in the file. Complete both columns for every row. Other award types and members absent from the file are untouched. If a type has been deleted, its column does nothing. There is no preview or undo, so check the file first and read the report afterwards.

## 2.8 What cannot be undone

| Action | What is lost |
|---|---|
| Character **Delete** | The record, offered only when nothing refers to it. |
| **Cleanup delete** | Archived character, claims and personal details, slot rules, inactive allocations, linked proposals. History kept, unlinked. |
| Proposal **Delete** | The proposal, and its character if nothing else refers to it. |
| Proposal **Revoke**, approved | The linked character with claims and slot rules, unless active allocations mean it is archived. |
| Unticking a claim | The claim and personal name, photo link and bio. |
| Group **Delete** | The group and all member links. |
| **Yes, delete this award type** | The type and the award on every holder. |
| Either CSV import | Whatever the file overwrites. |

When in doubt, archive, reject or hide. All three can be reversed.

# 3. Events, Registrations and Character Cards

CEAM 0.58.0, for WordPress administrators. Labels are exact. An appearance enquiry comes before all of this (section 3.13); for the event itself, work in order: draft event, activities and rules, questions and information, files and photos, open, mailshot, approve registrations, then cards.

## 3.1 Creating a dated event

**Event Attendees > Events**: **Add an event** above **Existing events**. **Edit** reloads it as **Edit event**, with **Update event** and **Cancel**.

| Field | What to enter and what it does |
|---|---|
| **Event name** | Required, up to 200 characters. A new event's public web address (its slug) is made from this name, numbered if that address is already taken. Renaming an existing event does not change its address, so shared links keep working. |
| **Description** | A plain text box. It is shown on the event's public page, and for a planned event it is shown to active CA Members in Coming Up (for a converted enquiry, that is the member-safe summary), and the form notes that it is also shown as the notes on the Previous events list once the event is archived. Paragraph breaks are kept. |
| **Event type** | Optional free text, up to 100 characters, for example Carnival, Parade or Fayre. Shown on the public event page as **Event type:** followed by your text, and on the Previous events list. |
| **Location** | Optional, up to 200 characters, for example a gardens or venue name and town. Shown publicly and used in the directions link. |
| **Postcode** | Optional full postcode, up to 20 characters. It is trimmed and stored in upper case, with no strict format check, so type it carefully. See section 9 for directions. |
| **Activities: Show activities publicly** | Off unless ticked. Ticked, the event's active activities are listed on its public page. Unticked, activities are only seen by members as part of registering. |
| **Character cards: Generate character cards for this event** | Off unless ticked. Only accepted for an event starting on a Sunday and ending the following Monday. See section 12. |
| **Cover image** | Use **Select cover image** to pick a Media Library image, or **Remove cover image** to detach it. The form advises 1200 x 675 px, JPG, under 300 KB. Any image is accepted and the original is never changed, but every front-end display is a 16:9 centre crop, so text or detail near the edges of a differently shaped image may be cropped out; keep important text well inside the image, or make the cover 1200 x 675 px. It appears on public and home page event cards, including past events, the public event page and the member registration list. The admin preview still shows the whole image. Removing it from the event leaves the image in the Media Library. |
| **Event dates: Exact dates not known yet** | Leave unticked for a dated event. Ticking it makes a planned event, covered in section 2. |
| **Start date** and **End date** | The event's first and last days. The end date cannot be before the start date. For a one-day event, set both to the same day: automatic archiving and several lists rely on the end date. |
| **Registration opens** and **Registration closes** | Optional date and time, using the WordPress site timezone. Closing cannot be before opening. Leave either empty for no limit at that end. |
| **Character choices lock** | Optional date and time in the site timezone, since 0.74.0. Empty locks member character choices when registration closes; both empty means no character lock beyond the event status. An earlier lock settles characters while other details and staff registration stay open. It must be after registration opens and no later than registration closes where those are set. A past time inside that window is allowed and locks choices now. Planned and undated events carry no lock. |
| **Status** | **Draft**, **Open**, **Closed** or **Archived**. A new event starts on **Draft**. |

Press **Create event**. You should see **Event saved.** If you see **The event could not be saved. Check the details and try again.**, the usual causes are an empty name, an invalid date, an end date before the start date, a registration closing time before the opening time, or a cover image that is not a Media Library image.

Editing protections: a date change that would leave an activity outside the new range is refused until you edit those activities; a frozen archived event accepts only a status change away from **Archived**. Creating a new event can email members at once if the automatic new-event email is on in Settings (default off; edits never send it), so check before making test events live.

### What each status means

| Status | Public list and page | Member registration form | Coming Up (month view) |
|---|---|---|---|
| **Draft** | Hidden | Hidden | Hidden |
| **Open** | Shown if it has a start date | Shown if dated; the form itself is only usable inside the registration window and once active activities exist | Dated shown to any logged-in user; planned to active CA Members and administrators only |
| **Closed** | Shown if it has a start date, without a register link | Hidden | Dated shown to any logged-in user; planned to active CA Members and administrators only |
| **Archived** | Shown if it has a start date, labelled **Past event** | Hidden | Hidden |

Registration is usable only when all of these are true: the status is **Open**, the event has dates, the current time is at or after **Registration opens** (if set) and at or before **Registration closes** (if set), and at least one activity is **Active**. An open dated event outside its window still appears to members with a reason such as **Registration opens on** a date or **Registration closed on** a date. An open event with no active activities says **No activities have been published for this event yet, so registration is not available.**

**The character lock, exactly.** It takes effect at its stated time. A live confirmed or pending character registration must keep its role, exactly its still-active activities and exactly its character for every attended date, because allocation is per activity and adding or dropping an activity could grab or free a Single or Capped place. An activity you have since cancelled is not demanded back. Questions, notes and costume photos still follow **Registration closes**, and the ordinary Reserved, hidden, capacity and duplicate checks still run, so an archived or newly hidden character can still need your help. A live staff registration can change activities and details but cannot become a character online. Nobody with no live registration, a withdrawn member included, can start or restart a character registration online after the lock; staff registration stays open until the ordinary close. Withdrawal is unchanged and still works before the event starts, so nobody who cannot attend is trapped, but withdrawal and re-registering can never change a character. Administrators override the lock on the member form and on **Registrations**, including approving a pending registration, subject to the usual character checks and a frozen archived event. Members see the lock time before and after on the registration form and My registrations.

An event is archived automatically the day after its end date, with no grace period, whatever its previous status. Events with no end date are never auto-archived, which is another reason to set both dates. Whether an archived event is frozen depends on the **Freeze archived events** setting.

> **Danger: Delete.** Deleting an event permanently deletes it together with its activities, registrations and question responses, and its other attached records such as rules, votes, files links, gallery links, information values and cards. There is a two-step confirmation (**Confirm delete event & records?**, or a sterner wording for an archived event), but no undo. The one hard refusal is an event with imported history entries attached: imported history is never deleted by the event tools. Media Library files themselves are not deleted. An enquiry converted into the event is unlinked inside the same transaction and kept, with its notes and personal data, so deleting the event is never a way to delete the enquiry. Prefer **Closed** or **Archived** for real events.

## 3.2 Planned months, unplanned events and voting

1. On **Events**, enter at least the **Event name**, and any description, type, location or cover image you already have.
2. Tick **Exact dates not known yet**. The exact, registration and character lock date fields are disabled, and on save they are cleared whatever a stale form contained. An event saved with neither exact date clears the character lock too.
3. Optionally set **Planned month** to a month and year. Leave it empty if even the month is unknown.
4. Set **Status** to **Open** or **Closed** when you want members to see and vote on it. A **Draft** planned event is hidden from members, and **Archived** is not votable.
5. Press **Create event** or **Update event**.

Planned events are never public and cannot take registrations or activities. Since 0.54.0 they are also tighter inside the site, because a planned event can carry the member-safe summary of a private appearance enquiry: Coming Up, the member dashboard list, the `upcoming_events` stat and the vote itself show or accept planned events only for an active CA Member or an administrator. A pending, inactive or ordinary logged-in account does not see them at all, and a vote posted anyway is refused with **Planned events and voting are for active CA Members only.** Dated events are unchanged: any logged-in account still sees them in Coming Up and on the dashboard.

On the members' Coming Up month view (`[ceam_events_by_month]`, which needs a logged-in user, and an active CA Member or administrator for the planned rows):

- With a planned month that has not passed, the event sits in that month's box, after the dated events, labelled **Exact dates to be confirmed**.
- With no month, or a month that has already passed, it sits in the **Dates to be confirmed** box, with the note **Registration opens once dates are set.** A passed planned month is still named there, so tidy it up rather than leaving members to guess.

A planned event's description is shown under it in Coming Up, as plain text with its line breaks. For a converted enquiry that description is the administrator's member-safe summary, proposed exact date included; the raw enquiry is never read there. It also means a planned event created by hand should carry only member-safe wording in its description.

Voting is attached to the planned event itself. Members see how many members would come (or **No members yet**), an **I would come to this** button, and after voting, **You said you would come** with a **Withdraw** button. One vote per member per event; voting again simply reports that they have already said they would come. Voting is only open while the event has no start and no end date and its status is **Open** or **Closed**. In the admin **Existing events** list, the **Dates** column shows **Planned:** and the month, or **No date yet**, with the number interested.

When the dates are confirmed, edit the event, untick **Exact dates not known yet**, enter the exact and registration dates, and save. The planned month is cleared automatically. Votes are kept in the database but the event is no longer votable, so do not expect the vote button or count to follow it onto the registration form. Then add activities and questions before announcing it.

## 3.3 Duplicating an event

**Duplicate** opens **Duplicate event**. The source is only read, archived and frozen events included.

- the event details, description, type, location, postcode, cover image and **Show activities publicly** setting;
- activities, with their status and order;
- activity character rules;
- registration questions, including type, options, required and active state and position;
- event information values with their access settings;
- the character cards switch, but only if the copy's new dates are still a Sunday to the following Monday.

It never copies registrations, responses, allocations, votes, imported history, files, gallery photos, logs or the mailshot record, and nobody is emailed.

To duplicate:

1. Check the **New event name**. It is pre-filled with the source name plus **(copy)**; change it to the real name, up to 200 characters. The copy gets its own web address from this name.
2. For a dated source, enter the **New start date**. The end date, every activity date, the registration opening and closing dates and the character choices lock move by the same number of days, keeping their times and the lock's distance from the event. A planned copy has no lock, and a stored lock outside its own registration window refuses the copy as unsafe source data.
3. For a planned source, review the optional **New planned month**, pre-filled from the source. The copy stays planned with no exact dates.
4. Press **Duplicate as draft**.

> **Danger: a copy dated in the past** can be archived by the usual auto-archive check, because auto-archiving applies to any status. Also note the refusal case: if the source carries a record the plugin cannot copy safely, for example an activity outside the event dates or a rule pointing at a character that no longer exists, nothing is copied and you are told to check the source event and its activities.

## 3.4 Activities

Go to **Manage activities** from the event's row, or the **Activities** screen and select the event. In **Add an activity**:

| Field | Notes |
|---|---|
| **Activity name** | Required. This is the main label members see. |
| **Date** | Required, and must fall within the parent event dates. |
| **Activity** | Optional detail, for example Parade, Steyne Gardens or Meet and greet. Shown in brackets after the name in several lists. |
| **Start and end time**, **Start** and **End** | Optional 24-hour times. Leave both blank if unknown. If both are given, the end must be later than the start. |
| **Status** | **Active** or **Cancelled**. Only active activities can be registered for or shown publicly. |

Press **Add activity** or **Update activity**. Ordering: activities are ordered by date first, then by position within that date. A new activity, or one moved to a different date, goes to the end of its date. In **Activities for this event**, use the drag handle or the position number in the **Order** column to reorder within a date. If the date's activities changed since the page loaded, the order is refused rather than guessed; reload and try again.

Important behaviour:

- A member chooses one character per date, applying to every activity they selected that date. Activities do not each get a different character.
- Moving an activity to a new date is refused if a member on it already has a different character allocated on the new date. Resolve those registrations first.
- Cancelling an activity stops new selections, but existing registration rows are a matter to review in **Registrations**; do not assume cancellation tidies members' plans or emails anyone. No email is sent by the activity screens.
- A frozen archived event's activities cannot be changed.

> **Danger: Delete activity.** After **Confirm delete?**, the activity is deleted together with its attendance records, character rules and legacy allocations. Members registered only for that activity can be left with a registration that has no activities, which will then fail approval checks. On a live event, **Cancelled** is usually safer.


## 3.5 Activity character rules

**Activity character rules** overrides catalogue defaults for one activity; inherit uses the catalogue.

1. Open **Activity character rules**, use **Select an event** and **Load event**, then **Select an activity**. Activities are labelled **Active** or **Cancelled**.
2. Use **Filter characters** (character or franchise) if the list is long. **Showing** a count **of** a count **characters** confirms the filter, and **Clear filter** removes it.
3. For the character, check the **Catalogue default** column first, then set the three controls and press **Save rule**.

| Control | Options | Effect |
|---|---|---|
| **Slot allocation** | **Inherit default**, **Single**, **Multiple / no cap**, **Capped** with a **Maximum** | How many confirmed registrations may hold this character on this activity. Single means one. Capped needs a maximum of at least one. |
| **Wanted status** | **Inherit default**, **Wanted**, **Not wanted** | Records the wanted state for this activity. |
| **Slot visibility** | **Visible**, **Hidden** | Hidden means the character cannot be chosen for a registration that includes this activity. |

**Reset to defaults** removes the character's rule from that activity entirely, so catalogue defaults apply again.

**Apply to all activities in this event** sets one character's rule on every activity, cancelled included, with **Set this rule on every activity**, or removes it everywhere with **Reset to defaults on every activity**; press **Apply to all activities**.

How enforcement feels to members:

- Only active catalogue characters are offered. A character hidden on every activity that date is left out of the picker for that date. Since 0.88.0 a character that is taken or full for the ticked activities stays visible in the picker, labelled with the activity it is taken for, and cannot be chosen (the **Show taken characters in registration** setting, section 1.5, returns the old hiding).
- The save is checked again properly, activity by activity. A character hidden on, or full for, one selected activity is refused, and since 0.88.0 the refusal names the character, the date and the activity (CEAM-REG-013, CEAM-REG-014, CEAM-REG-015 and CEAM-REG-017), even if the picker offered it because another activity that date had room.
- Only confirmed registrations count towards limits. A pending registration records its requested character without taking the place, so approval can later fail if someone else was confirmed first. Approve in a fair order and promptly.
- Reserved characters are a catalogue matter, not an activity rule: a member cannot take a character reserved for someone else.

> **Danger: tightening rules after registrations exist** does not remove or re-check existing confirmed registrations. It only affects later saves and approvals. If an event is already over a new cap, you must sort the registrations out by hand.

## 3.6 Registration questions

Per event, on **Registration questions** (**Event registration questions**); select the **Event**. In **Add question**:

| Field | Notes |
|---|---|
| **Question** | The wording members see. Required. |
| **Answer type** | **Short text**, **Long text**, **Yes / no**, **Checkbox** or **Dropdown**. |
| **Dropdown options** | One option per line, used only for dropdown questions. A dropdown needs at least one option. |
| **Required: Member must answer this question** | A required active question blocks the member's save until answered. Think carefully before requiring a checkbox, since an unticked box is an empty answer. |
| **Active: Show this question on the registration form** | Unticked questions are kept, with their responses, but not shown or required. |
| **Position** | The actual place in this event's list, including inactive questions. Questions between the old and new places shift to make room. |

Press **Add question**, or **Update question** when editing. In **Existing questions** you can also reorder with the drag handle or position number, **Edit**, and **Activate** or **Deactivate** directly. If the questions changed since the page loaded, an order save is refused; reload and try again.

> **Danger: editing live questions.** Changing the wording changes what past answers appear to mean. Removing a dropdown option can make an existing answer invalid the next time that member amends their registration. Adding a new required question means every member who next amends must answer it, but it does not chase members who never return. Prefer adding a new question and deactivating the old one once answers exist.

> **Danger: Delete question.** Only an inactive question, on an event that is not archived or frozen, can be deleted. It is a two-step action (**Click again to delete question and responses**) and permanently removes the question and all its responses, then renumbers the rest. Deactivate, check the response count in the confirmation wording, and only then decide.

## 3.7 Event information, files and gallery

### Custom event information

Define fields once site-wide (for example Access From, Parking), then fill values per event. None are created for you; an event with nothing filled in shows no section.

Under **Information fields**, **Add a field** takes:

| Field | Notes |
|---|---|
| **Label** | Shown exactly as typed. |
| **Type** | **Short text**, **Long text** or **Time**. Times must be real HH:MM times or empty. |
| **Default access** | What a new value starts as. Access can still be changed event by event. |
| **Active: Use this field on events** | Unticked, the field and its values are kept but shown nowhere, and the field can then be deleted. |
| **Position** | The actual place in the list, including inactive fields. Drag and drop reordering is also available. |

A type cannot change while values exist. **Delete field** (inactive only, two-step) permanently removes the field and all its values.

Under **Information for an event**, select the **Event**, fill in the active fields, choose **Who can see this** for each value, and press **Save event information**. An empty field is hidden for that event. If any time is not a real time, nothing at all is changed, so correct it and save again.

| Access | Who sees the value on the public event page |
|---|---|
| **Public (anyone)** | Everyone, logged in or not. |
| **Members only** | Administrators and active CA Members. A logged-in account without the member role, or an inactive member, does not count. |
| **Members registered for this event** | Administrators, plus members whose registration for this event is confirmed or pending approval. Withdrawn members lose it. |

> **Danger: check access after duplicating.** Information values and their access settings are copied to a duplicate. Last year's private access time, parking arrangement or code may be wrong, and a value you meant to keep restricted may have been public on the source.

### Event files

Use **Files** from the event row, or **Event files** and select the event. In **Add a file**, **Select file** picks from the Media Library, where you can also upload. **Title** is what members see; leave it empty to use the file's own title. **Availability: Available to all members** is the key choice:

- Unticked: only members registered for this event, confirmed or pending approval, can open it through CEAM. There is no administrator bypass on that link; open the file in the Media Library instead.
- Ticked: the form says any logged-in member can open it. In the code the download check itself accepts any logged-in user for an all-members file, although the list is only shown in the members' registration area, so do not use this setting for anything sensitive.

Press **Add file** or **Update file**. **Files for this event** shows **Available to** (**All members** or **Registered members only**), **Views**, **Added by**, **Added** and actions. **View log** shows the total views and the most recent viewers by member and time, which is useful for checking whether a briefing has been read. It records opens through CEAM, not whether the document was actually read.

> **Danger: Media Library reality.** CEAM controls its own file link, but the file itself lives in the WordPress Media Library. Do not assume a sensitive document is protected from someone who already has its direct Media Library address. **Delete** on this screen, after **Confirm remove file & its view log?**, removes the file from the event together with its view log; the file stays in the Media Library.

### Cover image and gallery

As an admin you can **Add photos** with **Select photos** from the Media Library, up to 100 at a time, or use **Or upload new photos** and **Upload photos**, up to 20 at a time. The picker lists the count and file names you chose, choosing again replaces that selection, and photos are added in the order you chose them. Admin photos are credited to you and approved straight away, so they appear on the public event page immediately if the event itself is public.

A submission over its limit is refused whole, in the browser and again on the server, so nothing is quietly shortened. Inside the limit every photo is checked on its own and the usable ones are kept: the notice counts how many were added, skipped and refused, with the reasons counted and coded and no file name or path in it. A photo already in this gallery, or repeated in the same selection, is skipped rather than added twice; rows a gallery already held twice before 0.58.0 are left as they are. The same photo can still be in two different events' galleries. A newly uploaded photo that cannot be saved is deleted again, so a refusal leaves nothing behind. Host upload and request-size limits still apply underneath, so keep batches light and send a very large shoot in several goes.

Members registered for the event, confirmed or pending, see **Share your photos** on the registration page and can submit up to 10 **Photos (JPG, PNG or WebP)** at a time with **Add photos to the gallery**, with the same counted added, skipped and refused report. Member photos start as **Pending approval**, each approved or deleted on its own here. In **Photos in this gallery**, check the thumbnail, **Credit**, **Status** and **Added**, then **Approve** or **Delete**. Approved photos appear in the public gallery credited as **Photo by** and the member's display name.

Uploads are JPG, PNG or WebP only, maximum 8 MB each; advised longest side 1920 px or less, roughly 300 to 600 KB. The Media Library picker keeps its old rule, any image already in the library, because those files are already on the site. Cover image is on the event form (section 1). Gallery photos keep their own shape; only the event cover is displayed as the 16:9 centre crop described there.

> **Danger: approval is publication.** Check consent, children, number plates, private areas and anything in the background before approving. **Delete**, after **Confirm remove photo from the gallery?**, removes the photo from the gallery only; it stays in the Media Library and may still be reachable by its direct address.

## 3.8 Announcing an event: test mailshot and mailshot

The manual mailshot sends the new-event email template for one event. It works whether or not the automatic new-event email is switched on in Settings. Recipients are all CA Members who have not opted out of announcement emails on My Profile, not just members registered for the event, and not administrators unless they also hold the member role. The email uses the event name, its dates text and a link to the registration page.

Always test first:

1. In **Existing events**, find the event and check the **Mailshot** column. **Not sent** means no real mailshot has been recorded. Otherwise it shows when it was sent and to how many members.
2. Press **Test mailshot** and confirm **Confirm test mailshot (admin recipient only)?** These are two-step links: the first click arms the confirmation, the second acts.
3. Read the test email, whose subject is prefixed **[Test]**. Check the event name, dates and registration link. No members are emailed and the event is not marked as sent.
4. Fix the event or the email template if needed, and test again.
5. Press **Mailshot** and confirm **Confirm mailshot to all CA Members?** If it has been sent before, the confirmation instead reminds you when it was last sent and asks you to confirm a re-send.
6. Check the success notice, which says how many emails WordPress accepted, and use the Mail log if anyone reports a problem.

> **Danger: there is no schedule, preview list or undo.** The mailshot does not check status, dates, activities or registration window, and re-sending emails the whole eligible membership again, including people who have already registered. Open the event, publish activities, and test before you send.

## 3.9 What the public sees

The public list is `[ceam_events_public]`: dated **Open**, **Closed** or **Archived** events, split into **Upcoming events** (soonest first) and **Past events** (most recent first, labelled **Past event**). Past means archived, or end date (or start date if no end date) before today. Drafts and planned events never appear. **Search events** matches name or location only, so a venue search can return past events too.

For the home page, `[ceam_events_upcoming limit="3"]` (0.57.0) shows that **Upcoming events** section on its own: the same events, in the same soonest-first order, in the same cards, with no search box, no **Past events** and no heading of its own, so put the page's own Heading block above it. `limit` is optional and defaults to 3; a plain whole number is kept between 1 and 12, and anything else falls back to 3. With nothing upcoming it says **There are no upcoming events to show at the moment. Please check back soon.** Never put `[ceam_events_public]` on the home page instead: it prints the search and every past event, and CEAM treats the lowest-ID published page carrying it as the events page, so event addresses could move. The upcoming shortcode has no such effect, and its cards link under the real events page.

**Read More** leads to the event's own page under the public events page, addressed by its slug; an unknown, draft or undated slug gives **Event not found.** The page shows **Back to Events**, cover image, name, dates, location and postcode with **Get directions**, **Event type:**, description, permitted event information, **Activities** only if **Show activities publicly** is ticked (active activities by date, in your order), **Confirmed characters** by date, only where at least one character is confirmed (since 0.87.2 the section does not appear at all while nobody is confirmed), the approved gallery, and **Register for this event** for an open, non-past event. That link does not check the registration window.

**Get directions** opens Google Maps using location and postcode together; either alone still gets a link. Neither is strictly validated, so click it once yourself before announcing an event.

**Confirmed characters** excludes staff, pending and withdrawn registrations. The character name always shows; the member's name, profile link, personal character name and Facebook or Instagram links appear only for a public, non-inactive profile. Files, questions, notes and votes are never public.

## 3.10 Managing registrations

**Registrations** (**Member registrations**) filters by **Event**, **Status** (**Confirmed**, **Pending approval**, **Withdrawn**) and **Member**, then **Filter**. Rows show member, event, status, **Character(s)** or **Staff**, **Activities** and actions.

A member's first registration for an event is always **Pending approval**, as is an amendment of a pending or withdrawn one. Amending an already confirmed registration keeps it confirmed, provided the new selection passes every check. Pending registrations do not take character places, do not appear in **Confirmed characters**, and get no character card, but they do count as registered for event files, restricted event information and gallery submissions.

### Approving

Pending rows have an **Approve** action.

1. Read the row, and open **View / edit** first if you need the question responses, notes or costume photos.
2. Press **Approve**.
3. On success you see **Registration approved. Its character allocations are now active.** The member is emailed about the status change, subject to the email settings.

Approval re-checks current data and is refused if not pending, no activities, no character for a date, a character is full or hidden, or the event is frozen. Fix the registration or talk to the member. No bulk approve or decline button exists.

### Viewing and editing

**View / edit** shows **Event question responses**, the **Member’s notes for the organiser** (read only), **Attending as** (**As a character** or **Staff - spotter, photographer or event team**, an administrator control since 0.74.0), **Registration status**, **Admin notes**, and **Activities and daily characters** grouped by date. Activity checkboxes are labelled with their ID and name, cancelled activities are marked, and any **Member’s costume photo** is shown under its activity. For a character registration, each date has **Character for this date** with **Choose character**; reserved characters are labelled **Reserved**. The character picker is shown for staff too, so an administrator can change the role and choose characters in one save; it is ignored while the role stays staff.

To edit:

1. Tick the activities the member is attending. Only active activities can be selected.
2. For a character registration, choose an active character for every selected date.
3. Set **Registration status** and update **Admin notes**.
4. Press **Save registration**. **Back to registrations** returns without saving.

Rules on save: a confirmed registration must include at least one active activity; a non-withdrawn registration needs at least one activity; hidden and full characters are refused for the selected activities; and a frozen archived event's registrations cannot be changed. Confirmed allocations become active, pending ones stay inactive, and withdrawn ones are made inactive. If you change the status of an existing registration, the member is emailed about the new status, subject to the email settings. Editing activities, characters or notes without a status change sends no status email, so tell the member yourself about material changes.

> **Danger: the status dropdown is powerful.** Setting **Confirmed** here is an approval by another route, with the same character checks. Setting **Pending approval** on a confirmed member frees their character places at once. Setting **Withdrawn** withdraws them. Check the member's name at the top of the screen before saving, especially with several tabs open.

### Staff

Members choose **As staff - spotter, photographer or event team** on the registration form. Staff select activities and answer questions, but character fields and costume photos are hidden, no character is allocated, and they never appear in confirmed characters or cards. Staff registrations still start pending and still need approval; approval skips the character checks. A member who picked the wrong role should normally amend their own registration before the character lock. Since 0.74.0 the registration edit screen also has an **Attending as** administrator control, so an administrator can override the lock for another member too: staff clears character allocations and costume photo links, and a character needs a character for every selected date. Note that a fresh member registration after withdrawal is pending again.

### Adding a registration by hand

**Add registration** opens **Add a member registration**. This is a blunt, ID-based tool, best kept for fixing problems:

1. Choose the **Member** and **Event**.
2. Choose **Attending as**, **As a character** or **Staff - spotter, photographer or event team**. The staff choice is here since 0.79.0; before that this tool could only create a character registration.
3. Enter **Activity IDs (comma separated)**. Activity IDs are shown in the activity labels on a registration edit screen. At least one active activity is needed for either role.
4. For a character registration only, enter **Date to character ID pairs (one per line, YYYY-MM-DD=ID, character registrations only)**, one line per attended date. Character IDs are shown in the character dropdowns and catalogue. Leave the box empty for staff.
5. Add **Admin notes** and press **Create registration**.

The member must not already have a registration for that event, activities must be active and belong to the event, and a frozen archived event refuses. Character rules are checked on the server, so a character registration without an active character for every selected date, or with a hidden or full character, is still refused even though the pairs box is not browser required. Staff holds no character allocation or costume photo, and any pairs typed for staff are ignored. The new registration is created confirmed and no email is sent, so tell the member yourself; there are no question answers either. This administrator save is the character choices lock override, for adding and editing, staff and character alike. Prefer asking the member to register normally where you can, so questions, notes and costume photos are captured.

### Withdrawing and deleting

On the edit screen, confirmed and pending registrations have **Withdraw registration**, a two-step link confirmed with **Confirm withdrawal?** Withdrawal sets the registration and its attendance to withdrawn and its allocations inactive, freeing character places, files access and restricted information. The member is emailed, subject to settings. Unlike members, admins are not stopped by the event start date, but a frozen archived event still refuses. A withdrawn registration keeps its history and can be seen with the **Withdrawn** filter; the member can register again through the form while it is open and before the character lock, which revives the registration as pending. After the lock they can come back as staff online, but a character registration needs an administrator.

**Delete this registration** is separate and permanent. After **Click again to delete permanently**, **Delete registration permanently** removes the registration, attendance, allocations and question responses. The member and event are not affected, and a frozen archived event refuses. No status email is sent by deletion.

> **Danger: withdraw, do not delete, for real people.** Withdrawal keeps the record, frees the place and notifies the member. Deletion is for test and duplicate data, and cannot be undone.

## 3.11 What members see and do

**Coming Up** (`[ceam_events_by_month]`) needs a logged-in user and shows open and closed dated events starting today or later. Planned events, their member-safe summary and the vote buttons appear only for an active CA Member or an administrator (sections 3.2 and 3.13); the member dashboard list and the `upcoming_events` stat follow the same rule. Dated events link out with **View event**.

**Event registration** (`[ceam_event_registration]`, one form for all open events) is for active CA Members and administrators; logged-out, non-member and inactive accounts get an explanation instead. Each open dated event is saved separately, with cover image, dates, location, a state such as **Not registered** or **Registered - Pending approval**, and **Register now** or **Amend**. Existing selections are pre-filled. The member answers **How are you attending?** (**As a character** or **As staff - spotter, photographer or event team**), ticks activities by date, picks **Character for this date** for each attended date using **Search characters…**, optionally adds a **Costume photo (optional, JPG, PNG or WebP)** per activity up to 5 MB if costume photos are on (**Remove costume photo** removes one), answers your questions, adds **Notes for the organiser** (administrators only), and presses **Save registration for** the event.

Validation is all or nothing: at least one activity, required questions answered, and one available, non-hidden, non-full, non-reserved character per attended date. An error means no changes were saved. Since 0.74.0 each event with a lock says **Character choices lock at** its date and time, and after it the form says what is fixed for that member: a live character registration shows role, activities and character disabled as saved, staff keeps editable activities, and somebody with no live registration is offered staff only. The server compares a live character registration with the database, so a stale or edited form gets CEAM-REG-051, and a new or restarted character registration gets CEAM-REG-052.

**My registrations** (`[ceam_my_registrations]`) filters by **Event** and sorts by **Date**, **Event name** or **Status**, showing status, activities, character per date or **Attending as staff**, and cards where switched on. **Amend registration** appears while the window is open. **Withdraw from event** (**Confirm withdrawal?**) works only before the start date; afterwards members must contact an administrator.

`[ceam_event_characters event_id="..."]`, shown per event in **Existing events**, needs a logged-in user and lists confirmed characters by activity with **Character**, **Franchise**, **Activities**, **Registered** and **Places remaining**.

## 3.12 Character cards

Fixed template A card fronts, 750 x 1050 px PNG: character name, HP 100, photo, franchise, PHOTO POSE 30 and CARNIVAL SPIRIT 50, short bio, card ID, event and day. No template editor or card back. Text comes from the personal character name and bio where set, otherwise the catalogue and a standard line; long names are shrunk with a warning.

### Switching cards on

Sunday start to the following Monday only. Set those dates, tick **Generate character cards for this event**, save. Any other shape is refused with nothing changed, including later date edits while cards are ticked.

### Who gets a card, and the card ID

Only confirmed character registrations with an active allocation on the Sunday or Monday get active cards. Staff, pending and withdrawn registrations have no active card.

The ID is CA, then the member's WordPress user ID padded to at least three digits, then a day suffix where needed:

| Registration | Card | Example for user ID 42 |
|---|---|---|
| Sunday only | One Sunday card | CA042S |
| Monday only | One Monday card | CA042M |
| Same character both days | One card, no suffix, marked BOTH DAYS, using the Sunday photo | CA042 |
| Different characters | Two cards | CA042S and CA042M |

### Photo rules

A real member photo is required. Catalogue images, placeholders, profile photos and cover images are never used. For each card the plugin looks, in order, for:

1. The first usable costume photo on that member's attended activities for that date, in activity order. A both-days card uses the Sunday.
2. The member's personal character photo for that character.

The photo must be a readable JPG, PNG or WebP in the Media Library. It is fitted to a 654 x 482 px frame. If it needs no enlargement it is ready. If it must be enlarged at all, it is low resolution: it will print, but a larger photo would be sharper. If it must be enlarged by more than 3.5 times, it is treated as missing, with **Photo is too small to print.** No photo gives **No real member photo yet.** In practice, ask members for a clear photo at least about 1300 px on its long side, with the character large in frame and some space around the head, because the frame is landscape and the crop can only move within the photo.

### Generating, checking and cropping

**Character cards**: choose **Event**, press **Show**. The screen reconciles with current registrations and summarises active, ready, low resolution, missing photo, and generated and current.

1. Press **Generate next 20 cards**. Up to 20 cards that have a usable photo and are not already current are rendered. Missing-photo cards are skipped.
2. Repeat while cards still say **Not generated**. The notice reminds you: **Card batch generated. Generate again if cards still say Not generated.**
3. Inspect every preview. Each panel shows the card ID and character, member, day and readiness, any warning, and **Download PNG** once current.
4. Chase **Missing photo** and low resolution members. Once they add a costume or personal character photo, reopen the screen and generate again.
5. Crop where needed. **Focal X %** and **Focal Y %** run from 0 to 100 and say which point of the photo to centre on; the defaults are 50 and 35, slightly above middle, which suits heads. **Zoom %** runs from 100 to 300. Press **Save crop and regenerate** and check the new preview. Lower Focal Y moves the view up the photo; higher zoom crops tighter and can make a low resolution photo look worse.

### The ZIP and manifest

Press **Download active ZIP and manifest** only when every photo-ready card is generated and current. If any still needs generating, the ZIP is refused, so an incomplete print set can never look complete. Missing-photo cards do not block the ZIP, which is exactly why you must read the summary first.

The ZIP is named with the event ID and contains one PNG per generated active card, named by card ID, plus `manifest.csv` with columns `card_id`, `day`, `dates`, `character`, `franchise`, `member`, `status`, `file` and `warning`. Missing-photo cards appear in the manifest with no file, so the manifest is your chase list and your print check. Compare summary, manifest and PNG counts, and check warnings before printing.

### Member downloads, changes and withdrawals

On **My registrations**, a member with active cards sees a **Character cards** list. A card with a usable photo has **Download card**; downloading renders it on demand if it is not current, so a member can get their card before you run the batches. A missing photo instead says **(add a costume or personal character photo to make this card)**. Only the member and administrators can open a card file, and superseded or switched-off cards are never served, even from an old link.

Cards follow the registration every time they are reconciled:

- **Character, day or role change:** the old card is superseded and a new active card is made. A member who moves from one character both days to different characters goes from CA042 to CA042S and CA042M, and the reverse collapses back to one card.
- **Photo, name, bio, franchise or event name change:** the card is no longer current and must be regenerated, or will be rendered on member download. The admin crop is kept for the same card.
- **Withdrawal, pending status, staff role or deleted registration:** no active card. The old card is superseded, not served, and excluded from the ZIP.
- **Cards switched off:** cards are not listed or served. Switching back on for the same Sunday to Monday event reconciles them again.

> **Danger: print is a snapshot.** Since 0.74.0 a **Character choices lock** stops members changing a live character, its activities or role, or adding a character registration online, but it does not stop a costume or personal photo changing while registration remains open, a withdrawal before the event starts, or an administrator override. Set the lock before the print run, consider **Registration closes** as the photo deadline, download the final ZIP after the point you mean to print from, and check the manifest again. No usable real member photo still means no automatic card file, whatever catalogue image exists. A card in a printed pack for someone who has since withdrawn is a process problem, not a plugin error.

## 3.13 Event appearance enquiries

**Event Attendees > Event enquiries** is the private pipeline for "would Cosplay Allstars come to our event?" - enquiry, private administrator review, optional member interest, then a real event. The governing rule is that **an enquiry is not an event, and an organiser is not a member**. A submission or a manual entry creates one private enquiry and nothing else: nothing is published, no account is created, and no member is emailed automatically. Members only ever see a summary an administrator wrote. Member interest informs the decision; it never accepts an appearance by itself.

Every enquiry screen and action needs `manage_options`, like the rest of the CEAM admin. There is no smaller enquiry-only capability in 0.54.0, so every WordPress administrator can read every enquiry. Database 1.9.0 adds six tables for this: the enquiries, private organiser and venue records, internal notes, hashed verification tokens and an append-only activity record.

Release A in 0.54.0 deliberately had no shared thread. **0.75.0 Release B adds it, below.** Still not here: organiser accounts, attachments, inbound email parsing (a reply by email does not enter CEAM), a public organiser or venue directory, record merging, Release C insights or an enquiry export, and any anonymise or silent retention deletion. **0.86.0 adds administrator list Edit, Delete, bulk status and bulk delete, below.** Do not promise the rest to an organiser.

### The public enquiry form

`[ceam_appearance_enquiry]` is a CEAM custom form in the registration form's style, and it is **off by default**. While **Settings > Event appearance enquiries > Public enquiry form enabled** is unticked, the shortcode shows **The event enquiry form is not open at the moment. Please contact Cosplay Allstars another way.** and accepts nothing. Manual enquiries work either way.

Before switching it on:

1. Put the shortcode on its page. It renders no heading of its own, so the page's Heading block is the title.
2. Set **Privacy notice URL**, **Responsible for enquiry data** and **Privacy notice version** in Settings, and check the **Enquiry alert recipient**.
3. Leave **Response-time wording** blank unless the team can really keep the time it states. Blank makes no promise.
4. Read the enquiry email templates (section 4.1). Keep `{verification_link}` in the verification template; a conversation or confirmation link is added to the body if an edited template loses it, and stripped from a subject so the Mail log never holds it.
5. Test with a controlled external address, then switch the form on deliberately.

The form says at the top that submitting it does not confirm an appearance, volunteer numbers or particular characters, and that "not known yet" is always an acceptable answer. Its sections are **About you**, **About the event**, **When and where**, **What you would like** and **Practical details (optional)**. There are no attachments, and it never asks for a home address, date of birth, identity or bank details, medical details or children's data. A private party is asked for the general type only, and a school or youth event must confirm responsible adults will be present throughout.

Required from the public: name, organisation or organiser (their own name or "Individual" is fine), a valid email address, event name, event type, approximate times ("Not known yet" will do), town or area, what they would like Cosplay Allstars to do, and the privacy tick box. The venue name is required unless **Venue not confirmed yet** is ticked. Fixed or provisional dates need a start date, and it cannot be in the past; a month or range needs a planned month or date notes; a charity fundraiser must name the charity or cause; an end date cannot be before the start. Everything else - role, phone, preferred contact, website, attendance band, indoor or outdoor, postcode, numbers hoped for, franchises, activities, changing space, parking, expenses, safeguarding, answer-by date and how they heard about Cosplay Allstars - is optional. Errors are marked under the questions and the answers stay on the page; nothing is sent until they are fixed.

The privacy tick box names who is responsible for the details, says they are used to review the enquiry and coordinate volunteers, and says members only ever see an administrator's summary, never contact details. The marketing tick box below it is separate, unticked and never bundled: ticking it records a consent time on the enquiry, and nothing in 0.54.0 sends marketing mail. The privacy notice version from Settings is recorded on each public enquiry.

Spam and abuse controls, all of which return the same generic message so the form is never an oracle: a nonce, a honeypot, a signed form time (at least 3 seconds, at most a day), allow-lists and length limits on every field, at most 3 links across all the free-text boxes together, and daily rate limits on accepted enquiries by hashed network address and by email address (Settings, default 10 and 5). Only the direct network address is used, never a forwarding header, and it and the browser string are stored as hashes. Because a verification email only follows an accepted enquiry, the email limit is also the mail-bombing limit. Sending the same signed form again - a refresh or a double click - returns the same enquiry and reference, never a second enquiry or a second verification email. A possible duplicate is flagged for the administrator, never refused and never revealed to the submitter.

Each enquiry gets a reference such as `CA-ENQ-2026-XXXXXX`, with a random part, so it exposes no enquiry volume. It is a reference to quote, never a password: knowing it opens nothing.

### Verification, receipt and the admin alert

With **Verify the organiser email address** on, the default, a public enquiry is stored **Unverified** and one verification email is sent. No admin alert goes out yet. The link is single-use, lasts **Verification link days** (default 7), and only its hash is stored; the token is never logged. Using it confirms the address, moves the enquiry to **New**, sends the received email to the organiser and the fixed alert to the enquiry alert recipient. The alert carries the reference, event and town plus the inbox link, not the private submission.

An unknown, expired, revoked or already-used link all get the same plain refusal, with no caching and no indexing. If the verification email itself could not be sent, the enquiry is still saved and the visitor is told to contact Cosplay Allstars and quote the reference. On an unverified enquiry with an email address, **Resend verification email** issues a fresh link and revokes the old one, so one live link exists at a time.

With verification off, a public enquiry is **New** at once and the received email and admin alert are sent immediately. Either way, a CEAM success only means WordPress accepted the mail; check **Mail log** and the site mail setup if something does not arrive. Status changes never email the organiser.

### The enquiry inbox

**Event enquiries** is a work queue. **New** enquiries and then overdue ones come first, then by **Reply by** and last activity, and at most 100 are listed, so filter or search to narrow them. Status counts above the list link straight to that status. **Search** matches reference, event, organisation, contact name, contact email or venue; the other filters are **Status**, **Source**, **Assigned to**, **Town** and **Month** (the start date's month or the planned month). Rows show the event, reference and organisation, a **possible duplicate** or **converted** note where it applies, status, when, town, source, reply by - marked **Overdue** where the date has passed and the enquiry is still live - and the next action.

Where enquiries are past the retention periods in Settings, a warning gives the counts: spam, declined or withdrawn, and confirmed or archived. That is a review prompt only. Nothing is deleted automatically; use **Delete** on this list only where deletion is the decision, and remember converted enquiries are blocked and mail log entries are kept. The counts and this warning are the whole of enquiry reporting: Release C insights are not built, and there is no enquiry dashboard, report or export.

**List actions (0.86.0).** Tick boxes select the visible rows only, at most 100, with select all visible in the heading. Under each event title, **Edit** opens the existing detail and review screen, which does not rewrite the original submission, and **Delete** opens a confirmation preview. A converted enquiry instead says **Delete blocked: an event is linked** `[CEAM-ENQ-027]`. Bulk bars at the top and bottom offer **Set status to** every status except **Unverified**, and **Delete selected**. Every bulk change and every delete previews first and changes nothing on the preview: references, titles, current statuses, converted flags and what will happen or be skipped are listed, with the warnings that apply. Confirm checks a signed fingerprint per row, so a row whose status or event link changed in between is skipped and reported while unchanged rows proceed.

Bulk status never fails a mixed list whole and never coerces a move. Unverified may only become New, Duplicate, Spam or Archived; Declined, Withdrawn, Duplicate, Spam and Archived may only be reopened to Reviewing or Archived; every other status may move to anything except Unverified. Already that status is skipped with no activity and no link revocation. A changed row gets the same side effects as single review: decision who and when for Declined, Confirmed, Provisionally accepted and Approved for member interest, a pending email change cleared and thread and email change links revoked for Duplicate, Spam and Archived, one activity row and bumped times. Assignee, next action, reply by, decline reason, notes, summary, location and every other review field stay as they are, so an overdue enquiry moved to Reviewing is still overdue. **No emails are sent**, declined organisers are not told unless the declined email is sent from the enquiry, and converted enquiries keep their event and queued vote mail.

Delete is permanent, one transaction per enquiry: internal notes and the shared conversation, every secure link, activity, inbound duplicate references and their possible duplicate flag, then the enquiry. Secure links stop at once. It never deletes an event, organiser record, venue record, member, mail queue entry or mail log entry, orphan organiser and venue records are left, and no deletion record or tombstone is kept, so the activity proof goes too and a reference could in theory be generated again. Deleting recent spam can free public form rate limit room and removes that submission replay protection. A non zero event link blocks delete even where the event row has gone by another route; deleting the event through the event cascade is the route that unlinks and keeps the enquiry. The result is shown straight from the confirmation, with exact changed or deleted, blocked, skipped and failed counts and a reason per row, and no title is put in an address.

### Adding an enquiry manually

**Add enquiry manually** is for an enquiry that arrived by email, phone, text, Messenger, WhatsApp, in person or another way, including the live enquiries that predate the form. **No email is sent** - no acknowledgement, no alert, no backdated messages.

1. Choose the **Source** (the website form is not offered), the **Original received date** if known, the **Status** to start at (anything except **Unverified**) and any **Source detail**.
2. Fill in what is actually known, in the same fields as the public form. Validation is deliberately light: an event name, at least a contact name or an organisation, a valid email address only if one is given, and an end date not before the start.
3. Press **Add enquiry**. You land on the enquiry, with **Enquiry added. No email was sent.**

An email address is optional, though no shared conversation link is possible until one is supplied and confirmed, and the declined email needs one. Summarise rather than copying a whole chat, and leave out irrelevant personal and third-party details and photos. A refused manual entry comes back with everything typed still in it. Migrate live enquiries and recent repeat organisers rather than every old message, and remember a historical enquiry cannot be converted into a past event (below).

### Reviewing an enquiry

Open the event name. The top of the screen shows the reference, status, source and dates, whether the email is verified and whether marketing consent was given, any duplicate or missing-event warning, and the converted event or the **Convert to an event** button.

The **Review** checklist is advisory, not a score: credible organiser, date and clashes, travel, notice, suitability, changing space and toilets, parking and access, costs and expenses, safeguarding, photography, no specific-character promise, insurance or risk information, member summary safe. Record facts, not subjective labels - internal notes may be disclosable.

| Field | Notes |
| --- | --- |
| **Status** | **Unverified**, **New**, **Reviewing**, **Awaiting organiser**, **Approved for member interest**, **Member interest open**, **Member interest closed**, **Provisionally accepted**, **Confirmed**, **Declined**, **Withdrawn**, **On hold**, **Duplicate**, **Spam** or **Archived**. Only the moves allowed from the current status are offered, and the server checks them again. |
| **Assigned to** | An administrator, or **Nobody**. |
| **Next action** | Short text and an optional date, shown in the inbox. |
| **Reply by** | Drives the inbox order and the **Overdue** mark. A public enquiry's answer-by date starts it. |
| **Decline reason (internal)** | Date clash, insufficient volunteers, distance, late notice, unsuitable, facilities or safeguarding, costs or logistics, characters unavailable, no response or other. Never shown to the organiser automatically. |
| **Checklist notes** and **Decision notes (internal)** | Administrator only. |
| **Member-safe summary** | Written by you, and the only enquiry text members ever see. See below. |
| **Member-safe location** | The location conversion offers; empty, conversion suggests the venue name and town for you to check. |

Press **Save review**. **The organiser was not emailed**, whatever the status did. The moves are practical rather than a maze: a live enquiry moves freely between live states, an unverified one can only stay unverified or become **New**, **Duplicate**, **Spam** or **Archived**, a closed one - declined, withdrawn, duplicate, spam or archived - can only be reopened to **Reviewing** or archived, and nothing goes back to **Unverified**. A move to **Approved for member interest**, **Provisionally accepted**, **Confirmed** or **Declined** records who decided and when. The original submission itself is not editable here; correct the record in the review fields and notes rather than rewriting what was sent.

**Original enquiry** shows the submission or manual entry as recorded, including source detail, original received date and privacy notice version. **Internal notes** are administrators only and never sent anywhere: **Save internal note** adds one, newest first, with its author and time. Summarise phone, WhatsApp or email contacts there rather than copying whole conversations; replies by email do not enter CEAM by themselves. **Activity** is the append-only record - submitted, verified, manual created, status changes, notes, links, conversion, vote mail, unlinking - newest first, at most 100 rows, with small non-sensitive detail only.

A **possible duplicate** warning means an earlier enquiry has the same email address and the same event name or start date, with a link to it. Check before replying twice, then set the status yourself: nothing is merged or closed for you.

### Organiser and venue records

**Organiser and venue** holds one private record link each. Records are never shown to members or the public, and there is no directory, map or public picker. Suggestions are exact matches only: an organiser by normalised organisation name or by website or email domain, a venue by normalised venue name or postcode. They are labelled **Suggested:** in the dropdown, above every other active record.

Choose a record, **Create a new record from this enquiry**, or **Unlink**, then **Save link**. Nothing auto-merges, and 0.54.0 has no merge tool and no record editing screen, so linking to the right record here is what keeps duplicates from forming. Check that a suggestion really is the same organisation or venue - the same name or domain is not proof. A new record is made from the enquiry's snapshot, and the enquiry keeps its own snapshot either way, so a later record never rewrites what was sent. Do not create a reusable venue record for a private home.

### The shared conversation, since 0.75.0

**Shared conversation** on an enquiry is the same conversation the organiser sees. There is no organiser WordPress account and no link is sent by installing the release, by a public submission or by a manual entry. An administrator presses **Email secure conversation link**, or posts the first reply with **Send to organiser**. That is deliberate: existing and manual enquiries are never mailed by surprise.

The link is 64 random characters for one enquiry only. Only its hash is stored, it lasts **Conversation link days** (30 by default), and one conversation link is live at a time. **Email a new secure link** or a shared reply replaces it once WordPress accepts the email, so the organiser should always use the latest email; a failed send leaves the earlier link alone. **Revoke secure link** stops it at once and sends nothing. No token or hash is shown in the admin, written to activity, put in an export (there is no enquiry export) or kept in the Mail log, whose subject has any link stripped. CEAM cannot control a hosting access log recording an address a browser requested, so treat the link as private and revoke or replace it if it may have been shared.

The organiser page is served without the theme, scripts, images or analytics, with no cache, no index, no referrer and no framing. Unknown, expired, revoked, used, malformed, rate limited and switched off links all get CEAM-ENQ-022, the same page. Requests are limited per hashed network address before a token is looked up, with no raw address stored. Writes are POST only, with a two hour, one-off form signed for that action and token, and organiser changes are limited per enquiry per day.

While an enquiry is new, reviewing, awaiting the organiser, in member interest, provisionally accepted, confirmed or on hold, the organiser can read the shared messages, reply in up to 4,000 characters with at most three links, update only their name, phone, preferred contact, approximate times and venue name, town, postcode and confirmed tick, and withdraw with an optional message and a confirmation tick. Dates, the event, the request, the email address, the status and every internal field cannot be changed there; a date change belongs in a message. Detail changes are audited by field name only, never by value. Declined and withdrawn pages are read only. Unverified, duplicate, spam and archived enquiries open nothing, and moving an enquiry to duplicate, spam or archived revokes its links and clears a pending email change. Withdrawal closes the enquiry and alerts the team; it does not by itself cancel or change a converted event, which needs a person.

Internal notes are excluded by the conversation query itself, which selects only shared messages and no author user ID, and the admin screen uses that same query. The organiser sees a friendly status, never the member summary, internal decline reason, assignee, checklist or decision notes. Administrators appear as **Cosplay Allstars**; the existing patterns have no optional first name, and no personal contact detail is shown. There are no attachments.

Four editable templates cover the secure link, a conversation update to the organiser, a conversation update to the admin and an email confirmation. Notifications say to use the secure link and that email replies are not added; they carry no message text, and the admin one carries no contact details. There is no inbound parsing. If somebody emails anyway, summarise it yourself.

**Organiser email address** is the only change route. Check the address with the organiser, tick the checked box and press **Request email confirmation**. Every earlier conversation and verification link stops working at once, the new address is pending, and it changes only when somebody opens its single-use confirmation link and presses the button there, so a mail scanner alone changes nothing. A manual enquiry with no email uses the same route and gets no conversation link until the address confirms itself. **Cancel pending email change** clears the pending address; revoked links stay revoked.

Members are not told about this release and nothing member-facing changes: they still see only the administrator written member-safe summary, with no organiser contact details. Privacy, retention, spam and withdrawal rules from Release A stay, and the conversation is personal data in the same retention review. Nothing is deleted automatically.

### The member-safe summary

Members never see the raw enquiry. Write the **Member-safe summary** yourself, in **Review**, before converting: the proposed date and times, town or area, venue type or name where appropriate, event type, volunteer role, indoor or outdoor, attendance band, changing and parking, practical support, any deadline and the uncertainties. Never include contact email or phone, a private address, negotiation, internal notes or unreviewed chat text.

That summary becomes the converted event's description, is shown to active CA Members under a planned event in Coming Up, and is the text of the manual vote email. Because voting only works while an event has no exact dates, the proposed exact date belongs in the summary text. Conversion refuses to run without a summary, which is the safeguard, not an inconvenience to work around by pasting the submission in.

### Declining an enquiry

Set the status to **Declined**, record the internal **Decline reason** and decision notes, and save. That sends nothing. A **Declined email** section then appears, where the enquiry has an email address: write anything organiser-facing in the box and press **Send declined email to organiser** only if you mean to send it. The internal reason is not included, the send is recorded in the **Mail log** and the enquiry's activity, and there is no test send, so proofread first. Declining is not final in the data: a declined enquiry can be reopened to **Reviewing**, but it cannot be converted while declined.

### Converting an enquiry to an event

**Convert to an event** is offered for a live enquiry with no converted event. Unverified, spam, duplicate, declined, withdrawn and archived enquiries cannot be converted. It is a review screen, never a blind copy, and only what is on that screen reaches the event:

- the **Event title**, your **Member-safe summary (event description)**, the **Event type** and the **Member-safe location**, all editable there;
- the **Postcode** only if **This postcode may be shown on the event** is ticked;
- the exact dates or the planned month, according to the mode.

Contact details, the original submission, logistics and notes stay on the private enquiry. No cover, activities, questions, files, gallery, votes or registrations are invented, character cards and public activities stay off, the registration window is empty, and **nobody is emailed** - conversion never calls the automatic new-event email, whatever that switch says.

| Mode | What it makes |
| --- | --- |
| **Draft dated event (private; no vote)** | A draft with both exact dates. The route where no member vote is needed. |
| **Draft planned event (private, no exact dates)** | A draft with no exact dates and an optional planned month. Members do not see it. |
| **Planned open event for member vote (active CA Members and administrators only, never public)** | An undated open event, votable in Coming Up, with the summary shown. The enquiry becomes **Member interest open**, unless it was already provisionally accepted or confirmed. |

There is deliberately no direct open dated shortcut. A dated conversion needs both dates, with the end on or after the start, and **past-dated conversion is refused**: a past event is auto-archived and can become public as Past, so historical enquiries stay enquiries. A planned month that has already passed is refused too; choose a current or future month, or leave it empty. Planned modes ignore the exact-date fields.

Conversion runs in one transaction with the enquiry locked, so a double click or two administrators at once cannot make two events: an enquiry that already has a converted event is refused with **This enquiry has already been converted, so no second event was created.** If the converted event no longer exists, the enquiry says so and converting again clears the old link first. The summary and location you convert with are saved back onto the enquiry.

Afterwards the enquiry shows the converted event, its status and dates, and how many members would come. That count is for administrators: an organiser never sees member names, comments or individual responses, and any summary of interest you give them is your own ordinary wording. When the decision is made, give the event its exact dates on **Events** in the usual way, which closes voting by itself and clears the planned month, then add activities and questions before announcing it; or close or archive the planned event if the appearance is not going ahead. Remember the description is then the event's public description once it is dated and open, so re-read it as public wording at that point.

### The manual member vote email

**Member vote email** appears on the enquiry only where the converted event exists, is undated, is **Open** and carries a summary. A closed, draft or dated event, or an empty description, is refused and nothing is sent. This is its own email, not the new-event mailshot, which links to registration and has no dates to show for a planned event.

1. Read the **Preview**: the exact subject and message, with the member-safe summary from the event description and no organiser contact details. Fix the event description or the template, not the preview.
2. Read the recipient count. Recipients are active CA Members minus announcement opt-outs; an administrator without the member role is not one.
3. Press **Send test to the admin recipient only** and read it. The test goes to the **Admin notification recipient**, not the enquiry alert recipient, no member is emailed and the sent record is untouched.
4. Tick **Yes, email this vote invitation to N active CA Members now.** and press **Send vote email**.

Without the tick, nothing is sent, and with no active CA Members left after opt-outs, nothing is sent either. Each email is recorded in the **Mail log**, and the enquiry records when the vote mail was last sent, how many the mail system accepted and by whom. Acceptance is not delivery. Sending again is allowed and is a deliberate reminder to the whole eligible membership, including people who have already voted, so read the last-sent line first.

### Planned events after 0.54.0

The tightening is not limited to converted enquiries. Every planned (undated) event is now active CA Member and administrator only in Coming Up, on the member dashboard list and in the `upcoming_events` stat, its description is shown in Coming Up, and the vote handler refuses anyone else. Dated events are unchanged in every one of those places, and planned events were never public and still are not. If a pending or inactive member says a planned event has vanished, that is this rule, not lost data.

### Enquiry privacy, deletion and reset

Enquiry personal data - contact name, email, phone, notes, the submission itself - is administrator-only in CEAM, and the member-safe summary is the only part designed to leave it. The public form stores hashed network and browser strings, not the address itself, and verification tokens as hashes. Keep screenshots of enquiry screens out of chats and public links, record facts rather than labels, and remember that deleting anything in CEAM would not delete inboxes, chats, downloads or backups.

Deleting a converted event, and the full event-data reset, unlink the enquiry inside the event deletion transaction and keep it, with its notes, activity and personal data; the reset warning says so. Neither is an enquiry tidy-up tool, and the reset must still never be run on live as housekeeping. Retention periods produce inbox counts only and nothing is deleted automatically. Since 0.86.0 list **Delete** permanently removes an unconverted enquiry with its notes, conversation, secure links and activity, but mail log and queue entries, organiser and venue records, inboxes, chats, downloads and backups remain, and there is no anonymise, export or tombstone. A retention or rights request still needs a considered administrator procedure, not an improvised database edit.

# 4. Email, History, Reports and Safety

This section is for CEAM 0.58.0 with database version 1.9.0. All screens named here are under **Event Attendees** in WordPress admin unless stated otherwise, and need a WordPress administrator account (`manage_options`).

## 4.1 Email settings, templates and announcements

CEAM has no mail transport of its own. It hands plain-text messages to WordPress with `wp_mail()`, so delivery depends on the site mail setup. A CEAM success message means WordPress accepted the message, not that it reached an inbox.

### Check the sender and switches first

1. Open **Settings** and find **Notifications**. Check **From email address**, **From name** and **Admin notification recipient**. Blank or invalid addresses fall back to the site admin email; a blank From name uses the site name.
2. Under **Email types**, read the live ticks. Registration status, registration admin alerts, membership decisions, proposal outcomes, new proposal admin alerts and announcements default on; **Automatic new-event email** defaults off.
3. Save any changes, then use **Send test email** under **Send a test email**. It goes only to the admin recipient. Check the mailbox and spam; if CEAM says sent but nothing arrives, investigate site mail transport.

The member opt-out, **Email me about new events and announcements** on My Profile, excludes that CA Member from announcements and from both automatic and manual new-event broadcasts. It also excludes that member from the manual enquiry vote invitation (section 3.13). It does not stop registration status, membership decision or proposal outcome mail. The ported-members button and past-participant invitation do not check that opt-out, so treat those manual sends with extra care.

### Every editable template

Open **Email templates**, choose one item in **Email template**, then choose **Show template**. The templates below and the four enquiry conversation templates in section 3.13 are editable:

| Template shown in admin | When it is used | Placeholders that work |
|---|---|---|
| **Registration status changed (to the member)** | An administrator approves, withdraws or otherwise changes a registration status, if that type is on. | `{member_name}`, `{event_name}`, `{event_dates}`, `{registration_status}`, `{my_registrations_link}`, `{site_name}`, `{site_url}` |
| **Membership approved (to the new member)** | A pending member is approved, if membership decisions are on. | `{member_name}`, `{login_link}`, `{profile_link}`, `{site_name}`, `{site_url}` |
| **Membership declined (to the new member)** | A member is declined, if membership decisions are on. | `{member_name}`, `{site_name}`, `{site_url}` |
| **Character proposal outcome (to the proposer)** | A proposal is approved, merged or rejected, if that type is on. Blank notes become “No notes were added.” | `{member_name}`, `{character_name}`, `{proposal_outcome}`, `{admin_notes}`, `{site_name}`, `{site_url}` |
| **New event created (automatic, to all CA Members)** | A brand-new event if the automatic switch is on, and also the manual **Mailshot** and **Test mailshot** actions. Edits do not trigger the automatic send. | `{member_name}`, `{event_name}`, `{event_dates}`, `{registration_link}`, `{site_name}`, `{site_url}` |
| **Ported members one-off email (Member onboarding button)** | Only when an administrator uses the ported-members button. There is no separate switch. | `{member_name}`, `{login_link}`, `{profile_link}`, `{site_name}`, `{site_url}` |
| **Past participant invitation (to a past participant who is not a member)** | Only for people ticked in its manual panel. There is no automatic send or switch. | `{participant_name}`, `{register_link}` (or `{register_url}`), `{login_link}`, `{site_name}`, `{site_url}` |

| **Appearance enquiry - verify your email address (to the organiser)** | A public enquiry while verification is on, and **Resend verification email**. Keep `{verification_link}` in it, or the organiser cannot confirm. | `{contact_name}`, `{reference}`, `{event_name}`, `{verification_link}`, `{site_name}`, `{site_url}` |
| **Appearance enquiry received (to the organiser)** | After verification, or at once when verification is off. `{response_promise}` is the Settings wording, blank by default. | `{contact_name}`, `{reference}`, `{event_name}`, `{response_promise}`, `{site_name}`, `{site_url}` |
| **Appearance enquiry declined (sent only when an administrator chooses)** | Only the **Send declined email to organiser** button on a declined enquiry. `{decline_message}` is the organiser-facing text typed there; the internal decline reason is never included. | `{contact_name}`, `{reference}`, `{event_name}`, `{decline_message}`, `{site_name}`, `{site_url}` |
| **Member interest vote invitation (manual, to active CA Members)** | Only the manual vote email on a converted enquiry, and its admin-only test. `{member_summary}` is the converted event's description; `{coming_up_link}` is the `[ceam_events_by_month]` page. | `{member_name}`, `{event_name}`, `{member_summary}`, `{coming_up_link}`, `{site_name}`, `{site_url}` |
| **History query alert (admin)** | An active member sends a history query or the extra information asked for, if that type is on. No message text or contact details. | `{member_name}`, `{update_type}`, `{query_type}`, `{query_year}`, `{event_name}`, `{query_status}`, `{admin_link}`, `{site_name}`, `{site_url}` |
| **History query outcome (to the member)** | An administrator asks for more information, sorts a query or closes it as not changed, if that type is on. `{admin_note}` is the note written for that member. | `{member_name}`, `{query_type}`, `{query_year}`, `{event_name}`, `{query_status}`, `{admin_note}`, `{profile_link}`, `{site_name}`, `{site_url}` |

Member-page links are found from the page carrying the relevant shortcode, falling back to the home page if none is found. Test links after moving member pages. `{register_link}` is the WordPress registration address. Since 0.73.1 a link placeholder also works ending in `_url` instead of `_link`, so `{register_url}` and `{register_link}` give the same address, and the same applies to login, profile, my registrations, registration, verification and coming up links where that email supplies them, with `{site_link}` as well as `{site_url}`. An alias never gives a template data its email never had, and names, dates, statuses, notes and references keep one spelling only. Stored templates were not rewritten. Three admin alerts have fixed wording: a member registering, amending or withdrawing; a new character proposal; and a verified event enquiry, which carries the reference, event and town plus the inbox link, not the private submission. The test email is also fixed. No enquiry template should be edited into a promise of attendance, volunteer numbers or particular characters, and the vote invitation must never carry organiser contact details.

### Edit, restore and audit a template

1. Copy the current **Subject** and **Message** somewhere safe before a substantial edit. CEAM records that a field changed, but not its old wording.
2. Use only placeholders listed under that template, with the `_url` spelling of a listed link placeholder allowed since 0.73.1. Anything else, including a misspelt placeholder, is sent as typed.
3. Keep the message plain text. Do not rely on HTML formatting or attachments.
4. Choose **Save template**. The new wording applies to later sends of that type.
5. Where possible, prove it safely. For the new-event template use **Test mailshot**. For other types, use a controlled test account or test site rather than changing a real member record merely to generate mail.

Clearing **Subject** or **Message** and saving restores the default for that field only. **Reset to default wording** resets both fields for the selected template. It is a two-step button: choose it once, read the changed label, then choose **Click again to reset to the default wording** only if you mean it.

**Template change log**, at the foot of the screen, keeps the latest 50 saves and resets, newest first. It shows **When**, **Template**, **Changed by** and **What changed**. A save with no actual difference is still logged as **Saved (no changes)**.

### Announcements and the ported-members button

**Announcements** opens as **Event announcements** and sends to all CA Members except opt-outs, not just one event's registrants. Read the recipient count, enter **Subject** and **Message** (only `{member_name}`, `{site_name}` and `{site_url}` are replaced), and proofread carefully: there is no test-send or two-step confirmation. Choose **Queue announcement** once, then check **Mail queue** (section 4.2). If announcements are switched off, the form cannot send.

On **Member onboarding**, **Email ported members about their profile** sends the ported template to every Peepso-ported account. The screen shows the count and any previous send. It needs a second click, but re-sending emails every ported member again. Do not use it as a general announcement.

### New-event mailshot cross-reference

The full event workflow is in the Events section of this guide. The safety points are: in **Existing events**, use **Test mailshot** first; it prefixes the subject with `[Test]`, goes only to the admin recipient, and does not mark the event sent. **Mailshot** then queues the new-event template to all CA Members except opt-outs, whether or not the automatic new-event switch is on. The list changes from **Not sent** to the latest queued time and recipient count; older records keep their sent wording. A re-send is allowed after its two-step confirmation and replaces that indicator; it is not limited to people who missed the first send.

## 4.2 Mail log

Open **Mail log**. Every CEAM send attempt that reaches its shared sender gets one row, including one row per broadcast recipient. The log is newest first, 20 rows per page, with **Email type** and **Filter**. Types are **Registration status (member)**, **Registration alert (admin)**, **Membership approved**, **Membership declined**, **Proposal outcome (proposer)**, **New proposal alert (admin)**, **Announcement**, **New event (automatic)**, **Ported members one-off**, **Past participant invitation**, **Test email**, **Appearance enquiry verification (organiser)**, **Appearance enquiry received (organiser)**, **Appearance enquiry alert (admin)**, **Appearance enquiry declined (organiser)**, **Member interest vote invitation** and **Member interest vote test (admin)**. Manual and test mailshots also appear under **New event (automatic)**; a test is recognisable by `[Test]` in the subject.

Columns are **When**, **Type**, **Recipient**, **Subject**, **Status** and **Details**. The body is not stored.

- **Handed to the mail system** means `wp_mail()` returned success, including older rows stored as sent. It is not proof of delivery: on 2026-12-15 the host accepted a 112 recipient mailshot and discarded the excess over its 100 an hour domain limit.
- **Rejected after acceptance** means an administrator has since learned that happened, from the Mail queue rejected route. The older row stays, so the log keeps the whole story.
- **Failed** means WordPress could not hand the message to the mail system.
- **Skipped** covers an invalid or missing address, or a recipient account that no longer exists.

Nothing expires automatically. To purge, tick only the rows to remove, choose **Delete selected**, then **Click again to delete the selected entries**. The header box selects the visible page. Purging cannot be undone in CEAM, and there is no mail-log CSV export. Purging a past participant row removes it from the already invited check, and purging rows from the last hour removes them from the hourly throttle, so never purge recent mail to make room.

### Bulk mail, the hourly ceiling and the Mail queue (0.78.0)

Bulk means one action emailing a list: announcements, the automatic and manual new-event mailshots, the ported members one-off, past participant invitations and the enquiry member vote invitation. There are no reminder emails. All of those are queued, one row per recipient, and handed over in batches of up to 25 every five minutes under **Maximum CEAM emails per hour** in Settings, Notifications: 80 by default, clamped to 1-500, in any rolling hour and counting failed attempts. Keep it safely below the host limit, which counts the whole domain, WordPress core, other plugins and the mailbox included, none of which CEAM can see. Every bulk screen says the recipient count, the ceiling, what CEAM has handed over and attempted in the last hour, and an estimated batches and finish window that is not a promise.

Everyday mail about one person, registration, membership, proposal, enquiry and history query email, plus admin tests, still goes at once even where the ceiling is reached. The setting governs bulk headroom, the gap below the host limit is there for everyday mail, and those emails count towards the hour so the queue yields. WordPress scheduled jobs need visits to the site; **Mail queue** shows the next batch and **Process a due batch now**, which takes exactly the same path and ceiling.

The wording is a snapshot rendered when the campaign was queued, so a template or event edit half way through changes nothing for the second half. The audience is checked again at send time: joined, opted out, role lost, inactive where the send was active only, account deleted, event deleted or a vote event no longer eligible all skip, and a changed member address is used. One recipient once per campaign, in code and in the database. A row is claimed conditionally inside a database lock, failures are never retried by themselves, and a crash after the claim leaves an interrupted row on the Mail queue after 30 minutes for an administrator to mark failed or requeue knowing it may duplicate. Pause keeps the queue, cancel cancels the queued remainder, message text is cleared as rows finish, and a finished campaign record can be deleted. Deleting an account cancels its queued rows. The event reset does not delete campaigns; a deleted event's remaining rows skip at send time. There is no uninstall routine and no new privacy exporter: queue addresses are administrator only, in no report or export, and finished records can be deleted by hand.

**Rejected past participant invitations**, on the Mail queue, takes a pasted host list of at most 500 addresses and 20,000 characters. The preview changes nothing and counts matched, now registered, already queued, unmatched or never invited, duplicates and non-addresses. Confirming rechecks everything, adds a rejected Mail log row, and queues only the matched people through the same throttle. The pasted list is not stored. Queued or sending past participants cannot be queued twice, paused campaigns included; cancelled, failed and skipped rows block nothing, a rejected invitation counts as not invited, and a later hand over invites again.

## 4.3 Past-participant invitations

This is a manual invitation, never an automatic campaign. Installing 0.73.1 sent no email, and opening this panel sends none either.

1. Open **Email templates** and select **Past participant invitation (to a past participant who is not a member)**.
2. Review and save the wording first. `{register_link}` and `{register_url}` both give the registration address.
3. Under **Send the invitation**, read the exact counts first: qualifying addresses, already invited and not yet invited, then how many rows share an exact name and how many have a suspicious address.
4. Inspect **Name**, **Email**, **Years they took part**, **Invited** and **Check before sending**. Correct a wrong address in the history before ticking it, or leave that row unticked.
5. Tick a small pilot group, ideally one or two people who can confirm receipt, or use **Select all not yet invited** once the list, the template and the final count have been approved.
6. Read **Selected**, choose **Queue invitation for selected**, then read the button again: it now says how many selected people the second click would queue. Choose it again only where that count is the count meant.
7. Check the success count and the **Mail queue**, then the **Mail log** as batches hand over, before queueing more.

A person qualifies only if an imported history entry has a valid email, that entry is not assigned to an account, and no WordPress account exists with that address. Entries are grouped by email address, so there is one row per address and the years are combined. At send time CEAM rechecks ticked addresses against the current qualifying list, so a stale page cannot email somebody who has since joined or been assigned, and each address is sent to at most once per send however many times a form repeats it.

**Invited** comes from the CEAM mail log, this email type only, matched by normalised address. **Already invited** with a date means the latest invitation WordPress accepted for that address; accepted is not proof of delivery. A failed attempt is shown under **Not invited**, because WordPress could not hand the message to the mail system and no invitation went out, so it never suppresses a later send. Dates are the site local dates stored in the log. The log is the whole record, so purging a past-participant row on the **Mail log** screen removes that invitation from this check. **Select all not yet invited** ticks only people not yet invited and not already queued, and a rejected invitation counts as not invited. Somebody already invited can still be ticked by hand, one row at a time, where a second invitation is really meant, and unticking Select all clears every tick. Changing any tick after the first click on the send button disarms it, so a changed selection must be confirmed again with its new count. The button stays disabled while nobody is ticked.

**Check before sending** warns in words and changes nothing. A repeated exact name means the same name, case and repeated spaces set aside, on more than one address: it may be one person with two addresses or two people who share a name, and CEAM never merges them. A suspicious address is one of three conservative patterns: 8 or more digits in a row before the @, which can mean a phone number was pasted in; a mistyped domain ending such as .con, .cmo, .ocm, .comm, .couk or .co.ik; or a domain very close to a well known mail provider, or a provider name with an unusual common ending. Known provider domains, including real lookalikes such as mail.com and ymail.com, and provider domains in another country are not warned about. A warned address can still be real, an unwarned address can still be wrong, and near duplicates with a different spelling are not guessed at, so read the list as well. Nothing is deleted, merged, corrected or removed by a warning.

Limits: there is no dry run email and no test send to real people, so the panel counts, the template wording and a small pilot are the check. A shared address is one recipient and its name comes from one entry, so check it manually. The invitation does not create an account; normal registration and onboarding still apply.

## 4.4 History, previous events and account association

### Previous events

**Previous events** lists archived events only: imported historical events, events set to Archived, and events automatically archived the day after their end date. Columns are **Event**, **Type**, **Location**, **Dates**, **Notes** and **Participation**, with **View report**. Participation separately counts confirmed live registrations and imported entries.

Auto-archive runs daily, with a throttled admin check; no end date means no auto-archive. While **Freeze archived events** is on in **Settings**, an archived event, its activities and registrations cannot normally be changed. To correct one, save it on **Events** with a different status, correct it, then restore the intended status. Think before turning the freeze off site-wide.

### Historical import

Back up the database before any import. **Historical import** accepts the MERGED-format CSV, one row per person and character, and creates one entry for each usable year from 2024 to 2026. It finds or creates that year's Worthing Rotary Carnival historical event as archived.

1. Choose **Download sample CSV** and compare headers exactly.
2. Required headers are `Your Name`, `Character Name`, `Franchise / Universe`, `Years`, `Character Picture`, `Character Bio`, `Email Address`, `Phone Number`, `Facebook Account`, `Instagram Account`, `Tik Tok Account` and `Registration Notes`.
3. Clean the file away from CEAM. Check shared emails, spelling, years and character names. Keep the untouched source.
4. Under **Import a MERGED-format CSV**, choose the file and **Import CSV**.
5. Read the stored import report on the screen in full. Check added, updated, skipped and flagged counts, then spot-check **Previous events** and **History entries**.

Files over 5 MB are refused. Only the first 10,000 data rows are read. A row with the wrong number of columns, no name, no Years value, or no year from 2024 to 2026 is skipped. Unusable year tokens on an otherwise usable row are flagged and ignored. The report keeps a limited number of row reasons.

People match accounts by email only; unmatched people are text-only. Missing characters are created archived. Contact details are administrator-only. Importing sends no email. Re-running the same file updates entries with the same year, identity (email, or normalised name), character and franchise. That can overwrite manual corrections and assignment, while a changed email, character or franchise may create a different entry. Do not casually reimport an old file.

### Simple historical attendance CSV

**Historical import**, under **Simple historical attendance CSV**, is the lean way to add who was at a past event (0.56.0), for a one-off list that should not mean handling the whole archive and its contact columns. One row per person and event, four columns, and it only ever adds entries that are not already recorded: nothing is overwritten or deleted, no event, account or catalogue character is created, and no email is sent. Use the all-history file below when an entry needs correcting, contact details or any field beyond these four.

1. Choose **Download attendance sample CSV**. The headers are `user_id`, `person_name`, `event_id` and `character_name`, with two example rows whose IDs must be replaced or whose rows must be deleted. The order of the four may change, but nothing may be missing, renamed, duplicated or extra, so a MERGED or all-history file chosen here is refused rather than misread.
2. `user_id` is optional. Blank or 0 makes a text-only entry, and then `person_name` is required. Otherwise it must be a WordPress account that already exists, any role, because history can predate onboarding and an account made from a history entry is a Subscriber until then. There is no user ID column in admin, so copy the ID from an exported history row for the same person, or leave it blank and assign the entry afterwards. With an account, a blank `person_name` is filled from the account display name, and a typed `person_name` is kept as typed, so a name as it was at the time survives. The account email and contact details are never copied onto the entry: the link is enough, and a copied address would go stale and could match a family by email.
3. `event_id` is required, from the **ID** column on **Events**, and the event must already exist, have a start date and have ended. The entry year is the start date's year, so there is no year column and a year can never disagree with its event. Undated and planned-month events are refused, because they have no year to record, and so are events still running or in the future, whatever their status: attendance at those is a registration, not history. An event counts as ended as auto-archive judges it, its end date before today, with the start date standing in where no end date is stored. Archived is the normal case; a past event that is not archived, such as one with no end date or one un-archived by hand, is accepted with a warning and its status is left alone. For an event the archive does not hold yet, create it first with its real dates and set it to **Archived**.
4. `character_name` is optional text, stored as typed. It is linked to the catalogue, with the catalogue franchise, only when exactly one catalogue character, active or archived, has that name ignoring letter case and punctuation. No match stays text only, which is ordinary history; more than one match warns and stays text only too, because this file has no franchise column to tell same-named characters apart. No character is ever created.
5. Choose **Dry run attendance CSV (change nothing)** first, always. The stored report counts new, duplicates skipped, error rows and warnings, and lists error rows first by spreadsheet row number with every problem on the row, then warnings, duplicates and new rows, up to 50 lines. It carries row numbers, IDs and counts only, never a name.
6. Then choose the same file again, tick **I have run the dry run and reviewed its report. Apply this attendance file to the history archive.** and choose **Apply attendance CSV**. No copy of the file is kept on the server between the two steps, so the file is checked again against the archive as it stands. Any error row blocks the whole file, and the new entries are added in one transaction: together, or not at all. Each carries the source `attendance_csv` and a fresh key scoped to this tool, the event and the person, so a later MERGED re-import can never claim it.

Duplicates are skipped and listed, never treated as errors, in the archive and inside the file: the same account at the same event, even where the row names a different character, or the same `person_name` at the same event, ignoring letter case and punctuation, where either side is text-only. Two different accounts that happen to share a name can both be recorded, and the first usable row for a person and event is the one that counts. The entry already there always wins, so a rich record from the MERGED import or the all-history file is never thinned down to four columns, and applying the same file again adds nothing. That cuts both ways: this tool cannot link a text-only entry to an account or correct a character, because the row is simply skipped. Assign or **Edit** the entry on **History entries**, or use the all-history CSV for the fields Edit does not carry. A genuine second entry for one person at one event, such as a second character on a second day, also belongs in the all-history CSV, which warns rather than skipping.

Files over 5 MB are refused, and a file over 10,000 rows is refused whole rather than read in part. IDs must be plain whole numbers, a name longer than 200 characters is an error rather than being cut, and wholly blank rows are not records. The frozen-event rule does not block this tool: like the **History entries** controls, it records history, not the event. A linked entry counts for **Member since** at once, which is the usual reason for adding one; a text-only entry does not, because it carries no email address and is assigned to nobody.

### All history records CSV

**Historical import**, under **All history records**, also carries the whole archive as one file (0.55.0). **Download all history records CSV** exports every history entry, every year and event and every stored field, read in batches with no pagination or row limit: `id`, `event_id`, `entry_year`, `user_id`, `person_name`, `email`, `phone`, `facebook`, `instagram`, `tiktok`, `character_id`, `character_name`, `character_franchise`, `character_picture`, `character_bio`, `registration_notes`, `dedupe_key`, `source`, `created_at` and `updated_at`, then three reference columns, `event_title`, `user_display_name` and `character_catalogue_name`, so the IDs can be read. The upload ignores the reference columns completely, and they may be deleted.

The file is personal data. It holds every entry's email address, phone number, social handles and notes whatever **Include email addresses in CSV exports** says, because it is the record itself and the file it is updated from. Administrators only, keep it private, never share it, delete working copies, and back up the database before applying an edited file.

Under **Update history from an edited CSV**:

1. Edit the export in a spreadsheet. A row with an `id` updates that exact entry; a blank `id` is a new entry; an entry missing from the file is never deleted or changed, and there is no delete column. **Delete entry** on **History entries** stays the only delete.
2. A blank cell clears that field, except `source`: blank keeps the stored value, and a new entry with no source becomes `manual_csv`. A typed source must be a lower-case token such as `carnival_2018`. `user_id` and `character_id` blank or 0 mean none. `dedupe_key`, `created_at` and `updated_at` are ignored on upload: an entry keeps its stored key and creation date whatever its fields become, a changed entry's updated date is set for you, and a new entry gets a fresh non-colliding key scoped to this tool and its event, so a later MERGED re-import cannot claim it.
3. Every row needs `person_name`, an `entry_year` from 1900 to 2100 (not the MERGED import's 2024 to 2026), and the `event_id` of an event that already exists. For a year or event the archive does not hold yet, create the event first, set it to **Archived**, and take its ID from the **ID** column on **Events**. `user_id` and `character_id` must exist too: copy them from an exported row for the same person or character, or leave them blank and assign the entry afterwards. Nothing is created for you, no account or catalogue character is made, and no email is sent. An ID an entry already carries is kept even if what it pointed at has gone, such as a deleted account, so an untouched export always dry-runs clean; only a new or changed link has to exist.
4. Keep the exported headers. Their order may change and the reference columns may go, but a missing, renamed, duplicated or extra column refuses the file. Values longer than their column are errors, never silently cut, an email must be blank or valid, and IDs must be plain whole numbers, so check a spreadsheet has not turned one into scientific notation.
5. Choose **Dry run (change nothing)** first, always. The stored report counts updates, new, unchanged, error rows and warnings, lists error rows first by spreadsheet row number with every problem on the row, then warnings, then each update with the fields that differ and each new row, up to 50 lines. A new entry that looks like one already recorded (same event, year, person, character and franchise; the person is the name, never a shared family email), and a new or moved entry pointed at an event that is not archived, warn but do not block.
6. Then choose the same file again, tick **I have run the dry run and reviewed its report. Apply this file to the history archive.** and choose **Apply history CSV**. No copy of the file is kept on the server between the two steps, so the file is chosen again and checked again against the archive as it stands. Any error row blocks the whole file, and the writes run in one transaction: applied completely, or not at all.
7. Download a fresh export before editing further. Applying the same file again would add its blank-id rows a second time, which the duplicate warning will say.

Watch what a spreadsheet does on opening the file: a phone number can lose its leading 0, and a long ID can become scientific notation. The dry run is the check, because it names every field that differs, so a mangled phone column shows as updates you never made. Dates are safe whatever the spreadsheet does to them, because the upload ignores them.

Files over 5 MB are refused, and a file over 10,000 rows is refused whole rather than read in part, because this file is meant to hold the whole archive. The frozen-event rule does not block this tool: like the **History entries** controls, it corrects history records, not the event. The MERGED import above is untouched, and its warning still stands: re-running an old MERGED file can overwrite corrections made here to the entries it matches.

### History entries and association

**History entries** shows 20 entries per page. Filter by **Year**, **Account** (**All entries**, **Matched to an account** or **Text-only**) and **Search**, then choose **Filter**. Search covers person, character and email. Columns are **Year**, **Event**, **Person**, **Character**, **Account**, **Stored details** and **Actions**.

Association has two routes in a member's **Your history**:

- an entry assigned directly to that WordPress user; or
- a text-only entry whose stored email equals the account email, ignoring letter case.

Confirmed registrations for archived or ended events also appear there. Pending and withdrawn registrations do not count as participation in that history block.

**Member since** uses the first of those two routes only (0.55.1, section 1.8). A text-only entry matching the account email shows in the member's own history but does not date their profile, because families share an address; nor do confirmed registrations, which the account year already covers. So a long-serving member still reading as this year usually means their early entries are text-only or assigned to somebody else: assign the earliest entry to their account here, or give it their `user_id` in the all-history CSV, and the profile follows at once.

**Edit (0.87.0)** corrects one existing entry in plain WordPress admin: **Event**, **Entry year**, **Person name**, **Character name** and **Character franchise**. The account is shown read only, and the stored email and other contact details are neither shown nor changed there. Character and franchise may be blank. The typed franchise is kept exactly after sanitising, and blank stays blank even where a catalogue character has a franchise. A blank character clears the catalogue link so member history cannot fall back to a catalogue name. An unchanged character keeps its link; a changed name relinks only where exactly one catalogue character, active or archived, has the same name ignoring case and punctuation. Person, character and franchise are at most 200 characters, the person is required and the year is 1900 to 2100, as the all-history CSV rules them. Overlong text is refused, never cut down.

**Save, mark sorted and email (0.87.1).** Where Edit was opened from an open history query and the entry is currently linked to that query member, the form also shows an optional **Note to the member** and a **Save, mark sorted and email** button. The note is included in the outcome email and the query log and has the usual 1000 character limit. That one action checks the entry and query again under lock, saves the edit and closes the query as Sorted in one transaction, logs **History entry edited and marked sorted**, then sends the existing history query outcome email where it is switched on. An email failure does not undo the saved edit or closure, and the returned notice says so. Ordinary **Save history entry** still closes nothing, logs no decision and sends no email. The combined button is not shown for standalone History entries, a closed query or a possible text-only match, because a text-only entry is not linked yet; link it with the existing query decision first.

The event picker offers finished events only, using the history query rule, plus the event already stored where it has gone or no longer fits. Keeping that stored event is allowed; a different draft, planned, undated, current, future or missing event is refused. The entry year is not changed for you when the event changes, so check both. There is no duplicate block, because an administrator may be correcting one of a genuine pair already recorded, but Edit adds no entry. The stored key, source, creation time, account, contact details, picture, bio and notes stay as they are, and the updated time changes only where something really changed. A form made stale by another correction changes nothing. Year, account filter and page are kept on return; search text is deliberately not carried in Edit addresses because it can be a name or email address.

To fix one entry:

1. Search for the person and check every year separately. Controls act on one row, not the whole person.
2. In the account list, choose the correct display name and email, or **- Text only (no account) -**.
3. Choose **Assign**.
4. If a text-only entry still appears for the wrong member because of its email, either correct the address with **Set email**, or use **Clear email** and confirm. Unassigning alone does not stop email matching.
5. Recheck the member history if possible.

**Set email** changes only that row's email and rejects an invalid address. It does not itself assign the row, although a text-only row may then match an account by email. **Clear email** keeps the archive entry and its assignment state, but removes email matching and invitation eligibility for that row.

Families may share an address. CEAM deliberately has no bulk shared-email clean-up. Decide who should carry each entry and fix rows individually.

### Create an account from history

**Create account from email** appears only for a text-only row with a valid email that no WordPress account uses.

1. Confirm the address belongs to that person and is not a shared or site address.
2. Choose **Create account from email**.
3. CEAM creates a WordPress user with a generated password, a username derived from the email, the history name as display name, and the site's default new-user role.
4. Every text-only history entry with the same email is assigned to the new account.
5. No email is sent. Tell the person through an agreed route to use the login page's forgotten-password process, and complete any normal onboarding or role checks. Do not assume the site default role is the CEAM member role.

If an account already exists, use **Assign** instead. **Delete entry** permanently deletes that one history row after a two-step confirmation. It is the deliberate exception to the event tools protecting imported history.

### Member history queries, since 0.76.0

**Something missing or wrong?** sits under **Your History** on My Profile, whether or not any history is linked yet. Active CEAM members only, checked on the server: the account must hold the CEAM member role itself and not be inactive, so a pure administrator account works the inbox instead and an administrator who is also a member passes as a member. Logged-out visitors, pending subscribers and other members see nothing, and a public profile never carries it.

The member picks **Missing attendance**, **Wrong character**, **Wrong year or event**, **My history is not linked to me** or **Something else**, the year it should be from 1900 to this year, a finished event if they know it or **Not listed or not known**, an optional character in plain text and a message of up to 1,000 characters. Finished means not a draft, a real start date, no unusable end date and ended as auto-archive judges it, and a chosen event's year must match, so the member chooses the event it should be or explains. No attachments, no catalogue character is created, history is never edited by the member and a query changes no profile by itself, **Member since** included. Text over a limit is refused, never cut.

The same open query is refused: type, year and event where an event is known, whatever character spelling was typed, and type, year and normalised character where it is not. That key is unique per member while open and cleared on closing. **Open queries per member** and **Queries per member per day** default to 5 each. The member sees their own queries, open ones first then the latest closed ones, 50 in all, and log only, as **Received**, **Needs more information**, **Sorted** or **Not changed**, with administrators named as Cosplay Allstars. Where more information was asked for, one follow-up of up to 1,000 characters returns the query to **Received**; it is not a general message thread, and the switch closing new queries does not stop that answer.

**History queries** is the plain WordPress inbox, open first, 50 to a page. One query shows the account, the message, current linked history, confirmed registrations for finished events, possible text-only matches and the log. Since 0.87.0, **Edit** beside a linked entry or possible text-only match opens the same History Edit and returns to that query. Ordinary saving there does not close the query, log a decision or send email; use the decision controls afterwards where it is still open. Since 0.87.1, Edit for a linked entry on an open query also offers **Save, mark sorted and email**, with an optional member note, as one checked and logged action. A possible text-only match gets no combined button because it is not linked yet: link it first with the existing decision, or handle the query by another existing decision. Matches are by exact account name, display or first plus last, or stored email only, with the reason shown and no phone, socials, bio or notes. A shared family email can match somebody else and email alone never links anybody. An entry under another spelling is not guessed at: assign it on **History entries**, then mark the query sorted.

Every decision is one form, checked again under lock inside one transaction, and logged with the administrator and time. The note is shown to the member; there is no internal note here. **Link a text-only entry** takes only a suggested exact name or email match that is still text-only. **Add attendance** takes a finished event, the name as recorded and optional character text, copies no account contact detail, and links the catalogue only where exactly one character, active or archived, has that name ignoring case and punctuation. **Correct a character** and **Move an entry to the right event** take only this member's linked entry; a move takes the target year and keeps the stored key and every other field. **Ask for more information** and **Close as not changed** need a note. **Mark sorted** is for a correction made another way. There is no reopen button; the member can send a new query where something is still wrong.

One attendance per person per event. Linking, adding or moving is refused where a confirmed registration, a linked entry or a same-name text-only entry already covers the member and target event, the entry being linked or moved set aside. Adding where a text-only entry shares only the account email needs **I checked the text-only matches at this event and none sharing the account email is this member**; that tick never overrides a hard duplicate. **Edit** can correct an existing entry and clear its character, but it adds no entry. A genuine second character at one event belongs in the all-history CSV, as do stored contact details and the other stored fields, then **Mark sorted** where that is right. The frozen-event rule does not block a decision, like the history screens and CSVs: it corrects the history record, not the event or a registration. A member made inactive after sending can still have the query decided. Where the account has gone, only sorted or not changed remain, though closure normally deletes the queries first.

Two editable templates and two switches, both on by default. The admin alert carries no message text or contact details; the member outcome carries the note written for that member. There is no mailshot, installing sends nothing, and a failed member email never undoes a saved decision. Queries are private to the member and administrators, are not in a CEAM report or export, and survive an event delete or reset, a deleted event then reading as not listed. Closed queries past **Closed query retention months**, 24 by default, put a count and a ticked delete button in the inbox; nothing is deleted automatically. Account closure and WordPress user deletion delete the account's queries and logs and no history entry. The WordPress personal data exporter and eraser cover history queries only, with no administrator identity in the export; CEAM had no privacy exporter for its older records and this release does not claim one.

## 4.5 Member Help FAQs

The public page uses `[ceam_member_help]`. In **Settings**, **Member Help page URL** controls the small “Need help?” lines on My Profile, Event Registration and My Event Registrations. Leaving it blank hides those lines but does not remove the page or FAQs.

Open **Member Help**. Until edited, CEAM uses 11 built-in questions covering logging in, profiles, visibility, characters, personal character details, registering, changing a registration, groups, badges, sharing a profile and closing an account.

To add a question:

1. Under **Add a question**, enter **Question** and **Answer**. Both are required.
2. Set **Position** if needed. Position 1 is first; the default puts it last.
3. Choose **Add question**.
4. View the public Member Help page.

Use **Edit**, then **Save question**, to change wording without moving it. Reorder by dragging or with the position control and **Move** where shown. If CEAM says the list changed since the page loaded, reload. Keep answers short and plain; simple formatting such as bold is allowed.

**Delete** opens **Delete this question**; only **Yes, delete this question** commits it. The first change stores the whole list, built-ins included. **Reset to the built-in questions** removes every edit, addition and reordering, so copy custom questions first.

## 4.6 Reports and exports

Open **Reports**. Event and member figures count registrations, not attendance. **Dashboard visits** at the end of the screen are page loads, a different thing again. CEAM has no check-in, so confirmed does not mean the person turned up. Pending approval and withdrawn are kept separate. Profile visibility does not filter admin reports; private members are included. Handle screenshots and downloads as personal data.

### Event report

1. Under **Event report**, choose **Event** and **Show report**.
2. Read **Confirmed**, **Pending approval**, **Withdrawn** and **Confirmed members**.
3. Use **Characters per day** for distinct characters, distinct members and character allocations from confirmed registrations with active daily allocations.
4. Use **Characters per activity** for every activity, including empty ones. It is not a capacity or places-remaining report.

For an archived event, imported history is included in confirmed figures, confirmed members, unique characters and most-registered character calculations where applicable. Imported entries have no day or activity split, so per-day and per-activity tables remain live registrations only.

### Compare events

Under **Compare events**, choose **First event**, **Second event** and **Compare**. They must be different CEAM events. The table compares confirmed, pending and withdrawn registrations, confirmed members and unique characters, with **Difference**. **Characters per day** lines up day 1 with day 1, not calendar dates. **Most-registered characters** compares character counts. Check the archived-history note before drawing conclusions.

### Members, characters and proposals

**Members** shows **CA Members**, **Members with a CEAM profile**, **Members without a CEAM profile** and **Inactive members**, then town, postcode area, characters claimed, completeness and events registered for.

**Characters** contains **Most-registered characters** across all events (active daily allocations on confirmed live registrations; imported history excluded) and **Wanted characters nobody has claimed**.

**Character proposals** shows **Received**, **Approved**, **Rejected** and **Still pending**, plus **Proposals by month**. Months use the received date but current outcome, so a later revocation can change an old month.

### Dashboard visits

**Dashboard visits**, at the end of Reports and linked from **Settings**, **Display dashboards**, shows page loads for the For Fun hub since 0.70.0 and for the dashboards index and each console since 0.69.0. The dashboards are served clean by CEAM without `wp_head`, so Google Analytics and Jetpack probably do not see them, and this counter exists so the group is not guessing when a sponsor asks. One count per page per day in the site timezone, and nothing else: no cookies, no IP addresses, no user agents, no referrers, no user IDs, no sessions, no fingerprinting and no row per visit. **They are visits or page loads, never unique visitors.** Without tracking CEAM cannot know how many people they were, so never quote them as people, reach or audience.

The screen names the leading console in the last 30 days and since counting began, a tie said as a tie and the For Fun hub and the index never named the winner because they are the pages that link to the consoles, then **Today**, **Last 7 days**, **Last 30 days** and **All time** for every page with a simple bar beside the all time figure, **Visits by day, last 30 days** newest first with quiet days shown as zeros, and **Download dashboard visits CSV** for every day counted. Last 7 and last 30 are calendar days including today. Counting starts when 0.69.0 is installed, for the For Fun hub when 0.70.0 is installed, so all time means since then for each page, not since the dashboards launched, and there is no way to recover the loads before it.

Only a served page counts: a switched off console, a missing page, a database not ready answer and a HEAD check never do. Obvious bots and health checks are skipped by looking at the request user agent for that one decision and never storing it, and logged in administrators are not counted unless **Count logged in administrators too** is ticked in Settings, so testing does not inflate the figures. Members and public visitors count the same way, as one load with nothing recorded about who they were. The limits, plainly: some bots will still count, some real loads may be answered by a host or browser cache before CEAM sees them even though the consoles send no-cache headers, one person reloading a console counts every time, and a wall screen left running counts once, not once per person who walked past it. Use the figures to compare consoles and to show a trend, not as a headcount. If the visits table is not available the section says so with CEAM-GEN-003 rather than showing zeros, and the dashboards themselves keep working.

### Every CEAM export or download set

| Download | Where | Contents and cautions |
|---|---|---|
| **Download registrations CSV** | **Reports**, after choosing an event | One row per live registration: name, status, dates, activities and character by date. Imported history is not included. A deleted account may appear as “User N”. |
| **Download dashboard visits CSV** | **Reports**, **Dashboard visits** | One row per dashboard per day counted: date, dashboard key, dashboard and visits. Everything the counter holds, so no personal data. Visits are page loads, never unique visitors. |
| **Download members CSV** | **Reports**, **Export members** | Name, town, postcode area, characters claimed, profile completeness and events registered for. |
| **Download catalogue CSV** | **Catalogue tools**, **Export catalogue** | Active and archived characters, including status and same-site image attachment ID. It is not a portable image backup and has no member emails. |
| **Download sample CSV** | **Historical import** | Headers and one example row only. It is not an export of history. |
| **Download attendance sample CSV** | **Historical import**, **Simple historical attendance CSV** | The four attendance headers and two example rows only, whose IDs must be replaced. It is not an export of history. |
| **Download all history records CSV** | **Historical import**, **All history records** | Every history entry and every stored field, contact details and notes included, plus three read-only reference columns. Personal data: keep it private. It is also the file **Update history from an edited CSV** takes back, dry run first (section 4.4). |
| **Download active ZIP and manifest** | **Character cards** | Current photo-ready card PNGs and `manifest.csv`. Missing-photo cards are listed in the manifest without a PNG. See the print checklist. |
| **Download PNG** | One generated card on **Character cards** | That card front only. |

**Settings**, **Reports & exports**, **Include email addresses in CSV exports** is off by code default. Turning it on adds email to the registrations and members CSVs only. The all-history CSV always carries the contact columns, setting or not, because it is the record itself. Turn it on for a defined need, store the file securely, and consider turning it off again. CSV cells are guarded against spreadsheet formula injection, but that does not make personal data safe to share.

There is no CEAM export for the full database, mail log, settings, templates, FAQs, awards, groups or enquiries. Enquiries have status counts and a retention review count in their inbox only; there is no enquiry report, dashboard or CSV in 0.54.0, and organiser personal data should never be copied into a sponsor figure. CSVs are working extracts, not backups.

## 4.7 Statistics shortcode

`[ceam_stat]` is the only CEAM statistics shortcode. It prints one live integer and needs a valid `type`; bare or unknown types print only an HTML comment, so visitors see no number.

| Type | Exact meaning |
|---|---|
| `upcoming_events` | Non-archived, not-ended events that are open, plus events the viewing member has any registration for. Logged out, open not-ended events only. Planned (undated) events are excluded unless the viewer is an active CA Member or an administrator. |
| `characters` | Distinct characters in member claims, each once however many members claim it. Archived catalogue characters still count if claimed; deleted characters do not. |
| `registrations` | All confirmed and pending-approval registrations. Withdrawn excluded. |
| `my_registrations` | The viewing member's confirmed and pending-approval registrations; 0 logged out. |
| `my_characters` | The viewing member's claims for active characters; 0 logged out. |
| `members` | CA Members with a CEAM profile, using the same definition as admin counts. |

Examples:

```text
[ceam_stat type="characters"]
[ceam_stat type="upcoming_events" tag="h2" align="center"]
[ceam_stat type="members" tag="p" class="site-stat"]
```

`tag` may be `span`, `div`, `p`, or `h1` to `h6`; anything else becomes `span`. Headings also receive the `ceam-title` class. `align` may be `left`, `center` or `right` (the code spelling is `center`). `class` adds sanitised CSS classes. Put the human label in the page around the shortcode; CEAM prints the number only.

## 4.8 Updates, backups, test data and permissions

### Current release discipline

Do not treat a build as a routine live update, and do not update live merely because files exist somewhere: confirm the approved version and source first. 0.54.0 raises the database to 1.9.0 with six new enquiry tables, and its public enquiry form is off by default, so installing it and opening the form to the public are two separate decisions.

CEAM's updater, when **Settings**, **Plugin updates**, **Check GitHub for plugin updates** is on, reads the Version header from the public GitHub repository's main branch. It caches a successful check for 12 hours and a failure for one hour, sends no site data, and offers only a higher main version through the normal WordPress Plugins or Dashboard Updates screens. Branch builds are never offered. The downloaded main ZIP is renamed to the installed plugin folder during the WordPress update.

Transients Manager stays installed and active on the live site. If a known main release is not offered, or a stale offer remains, an authorised administrator may need to delete `ceam_github_latest_version` and `_site_transient_update_plugins`, then check updates again. Do not delete transients at random, and do not use this to force an unapproved release.

### Safe update routine

1. Confirm the approved version, source, reason and any database or manual steps.
2. Back up database and files, including uploads. Card PNGs are in protected uploads storage, not the Media Library.
3. Record plugin and database versions and key CEAM counts.
4. Test on a clone where available: login, profile, registration, admin, mail test and changed features.
5. Update live in an agreed window, away from registration peaks.
6. Recheck **Settings**. If database version says **Not ready**, stop data changes and investigate.
7. Spot-check counts, one event, one member, Reports and **Send test email**. Never use a broadcast as a smoke test.

CEAM provides no backup or restore button. Deactivating CEAM preserves plugin data and options, stops its daily auto-archive job and flushes rewrite rules, but member pages and shortcodes will not work normally while it is off. Deactivation is not a tidy-up method.

### Permissions and personal data

CEAM admin screens and destructive handlers require `manage_options`, in practice a WordPress administrator. There is no reports-only, mail-only or events-only CEAM role. There is no smaller enquiry-only capability in 0.54.0 either, so every administrator can read every private enquiry, internal note and organiser contact detail. Give administrator access only to people trusted with members, history contacts, enquiries, exports, mail and deletion; use named accounts and remove access promptly. Never share a login so somebody can “just download a report”. Keep CSVs, card ZIPs and backups off public links, and delete working copies when finished.

### Test and demo data

Prefer a cloned test site. On live, label unavoidable tests, keep them unavailable where possible, use controlled accounts and record what was created.

**Catalogue tools**, **Demo dataset**, **Create demo dataset** creates an open **CEAM Demonstration Event**, three activities and up to 20 test characters. It will not duplicate the demo slug or change identical active characters. Do not press it on live for curiosity. There is no one-click demo removal, and deleting the event need not remove demo characters or claims. Never test broadcasts or invitations on real audiences.

## 4.9 Deletion and reset dangers

CEAM has no recycle bin or undo for these actions. Two-step confirmation is not a backup. Read the row, event and counts again before the second click.

| Action | Exact scope | What survives or blocks it |
|---|---|---|
| **Delete** one event, on **Events** | Deletes question responses, daily allocations, legacy allocations for its registrations, attendance rows, registrations, activity character rules, activities, event questions, interest votes, event-file records and view logs, gallery records, character-card rows and generated card files, custom information values, then the event. This is one transaction, with card files removed after commit. | Refused if the event has any imported history. An archived event without history can be deleted after the stronger confirmation, even if frozen. Catalogue, proposals, member claims, mail log, shared information-field definitions and Media Library attachments survive, and an enquiry converted into the event is unlinked in the same transaction and kept with its notes and personal data. Event mailshot option data is not cleaned by this cascade. |
| **Delete** or **Delete selected**, on **Event enquiries** | After a preview, one transaction per enquiry deletes internal notes and the shared conversation, every token, activity, inbound duplicate references and their possible duplicate flag, then the enquiry. | A non zero converted event link blocks it. Event, organiser and venue records, members, mail queue and mail log survive, orphan records are left, and no tombstone is kept. Nothing is deleted automatically by retention. |
| **Delete registration permanently** | Deletes that registration, question responses, legacy allocations, attendance rows and daily character allocations in one transaction. | Refused for a frozen archived event. Member and event survive. The cascade does not delete character-card rows or files, so do not use it as a card clean-up tool without technical advice. Prefer withdrawal for a real registration. |
| Ordinary character **Delete** | Deletes the catalogue row only when nothing refers to it. | Blocked by legacy or daily allocations, activity rules, approved proposals, member claims or history. Archive instead in normal use. |
| Character **Cleanup delete** | For an archived character, deletes inactive daily allocations, activity rules, member claims including personal character details, proposals approved into it, and the character. Deleted proposal IDs are also removed from the hidden list. | Refused for active characters, active or unrecognised daily allocations, or any legacy allocation. Imported history stays with its character text but is unlinked. Users, profiles and media survive. The cascade does not mention character-card rows, so avoid it where cards may refer to the character until checked. |
| **Delete entry** on history | Deletes one imported history row. | Other years, account, event and catalogue character survive. No CEAM undo. |
| **Reset all event data**, on the Settings Advanced tab | Runs the single-event cascade for every unprotected event. That includes their registrations, activities, questions, votes, file and gallery records, cards and information values. The result counts deleted and skipped events. | Skips every event with imported history and every frozen archived event. If the freeze is off, an archived event without history is not protected by that test. Catalogue, proposals, members, claims, settings, templates, FAQs, history and mail log are not cleared, and neither are event enquiries, organisers or venues: converted enquiries are unlinked and kept, so enquiry personal data remains after a reset. Media attachments survive. This is not a factory reset and must not be run on live as routine tidy-up. |

The overview reset button and registration delete button may show the generic **Click again to confirm** after the first click. Treat that second click as final.

Before any destructive work: take a database and uploads backup, note IDs and counts, confirm you are on the intended site, and have another administrator check high-impact actions. If the aim is only to hide, close, archive or withdraw, use that reversible or record-preserving route.

## 4.10 Routine workflows and checklists

These checklists bring the sections together. Follow the detailed screen sections for field-by-field choices.

### New member

- [ ] Open **Member onboarding**, **Pending approvals**. Verify the person, then **Approve** or **Decline** once.
- [ ] Check **Mail log** if the decision email matters.
- [ ] Search **History entries** by name and email; assign past rows individually.
- [ ] Check **Members**, without inventing profile details. Point them to Member Help, profile completion and character claims.
- [ ] Handle character proposals separately.

### New appearance enquiry

- [ ] Open **Event enquiries**. Read the status counts, any retention review warning, and the **New** and **Overdue** rows first.
- [ ] Check a **possible duplicate** warning before replying twice. Assign the enquiry, set **Next action** and **Reply by**, and work the advisory checklist in facts, not labels.
- [ ] Link a suggested organiser or venue record only when it really is the same one. Nothing merges automatically, and there is no merge tool in 0.54.0.
- [ ] Write the **Member-safe summary** yourself: no contact details, private address, negotiation or internal notes. Put the proposed exact date in it if members are to vote.
- [ ] Convert through the review screen, choosing draft dated, draft planned or planned open. Check the postcode tick. Nobody is emailed by conversion.
- [ ] If a vote is wanted, read the exact preview and recipient count, send the admin-only test, then tick the confirmation and send once. A second send is a deliberate reminder.
- [ ] Member interest informs the decision; it never accepts the appearance. Record the decision, and send the declined email by hand only if that is the decision.

### New event

- [ ] Decide whether it is new or a duplicate, planned or unplanned, and who may see it.
- [ ] Create it on **Events** in an appropriate non-public state. Check dates, location, registration window, status and **Character cards**.
- [ ] Add activities, rules, registration questions, information, files and gallery as needed.
- [ ] Test with a controlled account: register, amend and withdraw if appropriate. Clear test records by the agreed method.
- [ ] Open registration when ready. Use **Test mailshot**, inspect it, then **Mailshot** once if wanted. Check **Mail log**.

### Event week

- [ ] Check **Event report**: confirmed, pending, withdrawn, per day and per activity.
- [ ] Clear pending registrations and proposals affecting the event. Check duplicates, staff and essential answers on **Registrations**.
- [ ] Download **Download registrations CSV** only if needed; decide whether emails are truly required.
- [ ] Remember announcements go to all CA Members, not just registrants.
- [ ] Freeze card changes at the print deadline. Back up before bulk corrections; avoid updates and imports unless severe.

### After an event

- [ ] Record attendance notes elsewhere; CEAM does not know who attended.
- [ ] Correct genuine errors before auto-archive where possible, without rewriting figures.
- [ ] Store any final CSVs securely. Check the event appears in **Previous events** after auto-archive.
- [ ] Review mail failures, pending proposals and test data. Keep the event and registrations as the record.

### Character cards print run

Cards are off per event by default and support only a Sunday start ending the following Monday.

- [ ] Confirm **Character cards** is on and registrations are confirmed. Staff, pending and withdrawn registrations have no active card.
- [ ] On **Character cards**, choose **Event** and **Show**. Read ready, low-resolution, missing-photo and generated counts; chase missing or too-small real photos.
- [ ] Choose **Generate next 20 cards** until no photo-ready card says **Not generated**.
- [ ] Inspect every card and warning. Adjust **Focal X %**, **Focal Y %** and **Zoom %**, then **Save crop and regenerate** where needed.
- [ ] Recheck after any registration, character or photo change.
- [ ] Choose **Download active ZIP and manifest**. Ungenerated photo-ready cards block it, but missing-photo cards may be manifest rows without PNGs.
- [ ] Reconcile `manifest.csv` with file count, days and warnings. Check sample PNGs, printer specification and card back separately. Keep the exact ZIP sent to print.

### Monthly tidy

- [ ] Confirm backups and restore testing. Record plugin and database versions; check only for an approved main update.
- [ ] Review pending members, proposals and registrations, wanted characters, mail failures and template changes.
- [ ] Send one **Send test email** if mail changed. Review Member Help wording.
- [ ] Remove unneeded administrator access and old CSV, ZIP and screenshot copies.
- [ ] Log minor issues for the batch; escalate severe security, data-loss or registration-blocking issues immediately.
- [ ] Do not run demo data, historical reimport, cleanup delete or reset as housekeeping.

## 4.11 Dashboard feed

Since 0.59.0 CEAM can answer one private question without anybody logging in to the website: how are signups and the coming events doing? **Event Attendees > Settings > Dashboard feed** controls it, and a dashboard outside WordPress - a Muse Space first - reads `GET /wp-json/ceam/v1/dashboard` with the key in an `Authorization: Bearer` header. There is nothing to visit in a browser and no shortcode.

**Off by default, and the key is shown once.** No key exists until an administrator presses **Generate key**. The key appears in that one answer, with **Copy key**, and only a hash of it is kept, so nobody - including CEAM - can show it again. Put it straight into the dashboard's secure key store, never in a page, a chat, an email, a screenshot or the feed address itself. A lost or possibly-seen key is dealt with by **Regenerate key**, which stops the old one at once; **Disable feed** deletes it altogether. Both ask for a second click. Refreshing the page that showed a key changes nothing, deliberately. The screen says when the key was generated and last used, to the nearest few minutes, and stores no address for either.

**Counts only.** The feed carries the site name and address, the time it was generated, member and signup totals, and for each coming event its title, status, dates or planned month, location, votes and counts. No name, username, email address, user ID, profile detail, registration note, question answer or enquiry is in it, and it can change nothing: it is read-only, and approving people stays on **Member onboarding**. Anyone holding the key can still read draft and planned event titles and how many people are waiting, so treat the key like a password.

**What the numbers mean.** They are the admin's own definitions, not new ones:

- **CA Members**, active and inactive, and **members with a CEAM profile** are the Overview figures. **Pending approval** is Member onboarding's pending list, with the age in whole days of the oldest wait and nobody named. **New users** counts WordPress accounts made today, in the last 7 calendar days including today, and in the last 30 including today, in the site timezone.
- **Coming events** are draft, open and closed, never archived. A dated event drops out by the public pages' past rule, a planned month before this month drops out too, and an undated event stays, because that is what members are voting on. Imported history is never in the feed.
- Registrations are split confirmed, pending approval and withdrawn, and again into character and staff, never lumped together. A **character place** is one confirmed character on one day - the public event page's confirmed-characters row exactly - so the same member on both carnival days is two places, one character member, and one distinct character if they wore the same costume. **Per-date** figures include active activity dates nobody has chosen yet, as zeroes; confirmed staff are counted once on a date however many of that day's activities they chose.

**When it refuses.** Disabled, missing, malformed and wrong keys all get the same generic refusal, `[CEAM-API-001]`, so the feed never says whether a key exists. More than 30 failed keys in 15 minutes from one address makes further failures `[CEAM-API-002]`; the correct key is checked first and is never locked out. Nothing is cached. If a dashboard that worked stops, check whether the key was regenerated first, then whether the host has started stripping the Authorization header, which looks exactly like a wrong key.


## 4.12 Display dashboards

Jarvis, **R.E.G.G.I.E.**, is a public animated console for a browser, television or wall screen. It shows live clock and core animation, three event targets at a time, selected event intel and countdown, the four agreed counts, corrected group history, parade growth, a system feed and Sir Reginald's character file. Controls wake the core, pause or resume auto cycle and animation, switch sound on where allowed, and enter fullscreen. Reduced motion starts with animation and auto cycle paused. Sound never starts by itself.

Since 0.62.1 the console uses the prototype type, Orbitron for display, Rajdhani for body text and Share Tech Mono for console labels, loaded from Google Fonts. That is its one external dependency: the visitor's browser contacts fonts.googleapis.com and fonts.gstatic.com, so Google receives the usual request data such as IP address and user agent. The console Referrer-Policy is same-origin, so the referring page is withheld cross origin, and the API is unauthenticated and sets no cookies. The families are open source under the SIL Open Font License. The crude bundled raptor drawing is gone. Upload the approved cyan holographic Sir Reginald blueprint to the Media Library and paste its address into **Jarvis Sir Reginald image URL** in Settings; an empty setting shows the character file without an image.

Since 0.63.0 the second skin is a **Star Wars inspired** targeting computer and radar at `/dashboards/star-wars/`, over exactly the same shared contract and the same server gated members panel, with no events or counts query of its own. A starfield and trench run floor sit behind a radar scope carrying large moving, blinking and labelled twin panel and four wing fighter silhouettes, original outlines drawn in canvas code for CEAM. **Rebel orange** and **Imperial red** restyle and relabel the console without changing a fact, **Punch it** stretches the starfield into a lightspeed jump, and a droid comments beside the mission clock and droid feed. The emblems are original inline SVG, an orange chevron ring and a red hexagon ring. No official Imperial or Resistance logo, still, artwork or traced asset is used, and the footer says it is a fan made inspired display, not an official Star Wars product. Sound starts off and is created only after a visitor switches it on, animation can be paused, reduced motion starts paused, and the controls are real buttons with visible focus.

Star Wars type keeps the facts readable. Rajdhani and Share Tech Mono from Google Fonts carry every event name, date and venue, with the same external request and Referrer-Policy position as Jarvis above. Star Jedi and Aurebesh Bold are embedded in the console stylesheet as base64 WOFF2 webfonts, converted from the files Simon provided, because the snapshot workflow carries UTF-8 only. Star Jedi is headings only, shown in its cleaner lowercase letterforms because its capitals interlock and an O can look near an N, while the readable words stay in the document. Aurebesh is decorative labelling only, hidden from screen readers beside plain text headings. Licences, plainly: Aurebesh is a Pixel Sagas font by Neale Davidson, free for personal non-commercial use, web embedding allowed, commercial use needs a modest fee, and it must not be offered for direct download. The Star Jedi font guides call that font freeware. Cosplay Allstars is a self-funded volunteer non-commercial group, and CEAM offers no direct font download beyond normal webfont loading. If the group ever uses these fonts commercially, check the licences again first, Aurebesh in particular.

The Mr No Stripe hologram is a binary image, so like Sir Reginald it belongs in the Media Library: upload the approved hologram and paste its address into **Star Wars Mr No Stripe hologram image URL** in Settings. An empty setting shows the hologram character file without an image, never a substitute drawing.

Since 0.64.0 the third skin is a **Toy Story inspired** child's room at `/dashboards/toy-story/`, over exactly the same shared contract and the same server gated members panel, with no events or counts query of its own and no count hard coded in the skin. Blue cloud wallpaper sits behind a working claw machine: a numbered capsule for each event on the page, the chosen capsule ringed in the lights, a question mark on an unconfirmed capsule, and **Drop the Claw**, which sends the claw down to close around the chosen capsule, lift it into the lights and put it back gently. Selecting an event, paging and auto cycle all move the claw to the new capsule. Since 0.64.1 a double tap or double click on the machine itself drops the claw too, with a small hint under the machine, because on a phone the button is a long scroll away and the grab was over by the time a visitor scrolled back; the **Drop the Claw** button stays where it was, neither moved nor duplicated, one tap does nothing, a scroll, drag or pinch never fires it, and a grab already running, a paused console and reduced motion behave exactly as they do from the button. Around it are a generic drawing tablet carrying the selected event and countdown, a toy order menu with the four agreed counts and a boot marked Cosplay Allstars, building block parade growth, a generic spelling toy feed, the live clock and Sir Reginald's wind-up character file. **Cowboy** and **Space ranger** restyle and relabel the console without changing a fact, and UNCONFIRMED stays UNCONFIRMED. The wallpaper, claw machine, tablet, menu, spelling toy, blocks and boot are original CEAM code, the drawing tablet and spelling toy carry no brand, and no official logo, still, character artwork or traced asset is used. The footer says it is a fan made inspired display, not an official Toy Story product. Sound starts off and is created only after a visitor switches it on, animation can be paused, reduced motion starts with animation and auto cycle paused and the chosen capsule ringed steady, and the controls are real buttons with visible focus. Below desktop the header is a clean centred stack from the start, brand, then motto, then the online badge, and the clock sits below the machine in its own space, so a phone or tablet header cannot collide the way the Star Wars one did before 0.63.1.

Toy Story type keeps the facts readable. Fredoka 500, 600 and 700, Nunito 400, 600, 700 and 800, and Space Mono 400 and 700 are loaded from Google Fonts: Fredoka for the toy headings and numbers, Nunito for every event name, date and venue, and Space Mono for the spelling toy screen and small labels. All three families are open source under the SIL Open Font License. Google Fonts is the console's one external dependency, with the same position as Jarvis above: the visitor's browser contacts fonts.googleapis.com and fonts.gstatic.com, so Google receives the usual request data such as IP address and user agent, the console Referrer-Policy is same-origin so the referring page is withheld cross origin, and the API is unauthenticated and sets no cookies. Because CEAM serves the document without wp_head, theme or consent plugin scripts do not manage this request.

The Sir Reginald wind-up toy is a binary image, so like the other character files it belongs in the Media Library: upload the approved wind-up toy and paste its address into **Toy Story Sir Reginald wind-up toy image URL** in Settings. An empty setting shows the wind-up character file without an image, never a substitute drawing.

Since 0.65.0 the fourth skin is a **Ghostbusters inspired** firehouse containment console at `/dashboards/ghostbusters/`, over exactly the same shared contract and the same server gated members panel, with no events or counts query of its own and no count hard coded in the skin. Night brickwork sits behind a riveted containment unit: a swirling bolted porthole, gauges, a valve wheel, hazard stripes, a numbered canister for each event on the page with the spectre over the chosen canister and a question mark on an unconfirmed one, and a decorative spectral meter whose sensor wings, needle and lamps react to the chosen call, confirmed steadier and higher, unconfirmed lower and restless. The meter measures nothing real and says so in the legend. **Start the Containment Stream** sits directly under the unit, following the claw lesson, so on a phone the button and the animation are on screen together: the chosen canister opens, an amber stream with blue arcs takes hold of the spectre, draws it down into the canister and the doors close, then the display spectre fades back. A double tap or double click on the unit starts the same stream, one tap does nothing, a scroll, drag or pinch never fires it, and the button remains the primary control. Around it are the call log and case file, a containment countdown timer, station inventory with the four agreed counts, glass tube parade growth, a dispatch log, the live clock and Sir Reginald's containment character file. **Containment** and **Alarm** restyle and relabel the console without changing a fact, and UNCONFIRMED stays UNCONFIRMED. The unit, meter, canisters, spectre and stream are original CEAM code with a generic meter name, and no official logo, still, character artwork, traced asset or film catchphrase is used. The footer says it is a fan made inspired display, not an official Ghostbusters product. Sound starts off and is created only after a visitor switches it on, animation can be paused, reduced motion starts with animation and auto cycle paused and the chosen canister ringed steady, and the controls are real buttons with visible focus. Below desktop the header is a clean centred stack from the start, brand, then motto, then the online badge, and the clock sits below the unit in its own space.

Ghostbusters type keeps the facts readable, and the supplied display font was checked first: it is free for personal use only, so it is not used, embedded or copied anywhere in CEAM. Black Ops One, Barlow 400, 500, 600 and 700, and Share Tech Mono are loaded from Google Fonts instead: Black Ops One for the stencilled station headings, Barlow for every event name, date and venue, and Share Tech Mono for the dispatch log and small labels. All three families are open source under the SIL Open Font License. Google Fonts is the console's one external dependency, with the same position as Jarvis above: the visitor's browser contacts fonts.googleapis.com and fonts.gstatic.com, so Google receives the usual request data such as IP address and user agent, the console Referrer-Policy is same-origin so the referring page is withheld cross origin, and the API is unauthenticated and sets no cookies. Because CEAM serves the document without wp_head, theme or consent plugin scripts do not manage this request.

The Sir Reginald containment picture is a binary image, so like the other character files it belongs in the Media Library: upload the approved containment picture and paste its address into **Ghostbusters Sir Reginald containment image URL** in Settings. An empty setting shows the containment character file without an image, never a substitute drawing.

Since 0.66.0 the fifth skin is a **Back to the Future inspired** time circuit console at `/dashboards/back-to-the-future/`, over exactly the same shared contract and the same server gated members panel, with no events or counts query of its own and no count hard coded in the skin. Three LED circuits sit over an original steel dashboard: a speedometer with a red test band, a glass time field coil, tell tale lamps and switches, a numbered destination plate for each event on the page with the chosen plate ringed in the lights and a question mark on an unconfirmed one, and a night town square over the cowl with shops, lamps, wet pavement and a stone clock tower whose hands show the visitor live time. Beside it are the destination list and a plain generic town almanac entry, the countdown, the dashboard record with the four agreed counts and the corrected history, lit road parade growth, the console log, Sir Reginald's timekeeper character file and the members spotlight where authorised. **Run the Speed Test to 88** sits directly under the dashboard, following the claw lesson, so on a phone the button and the animation are on screen together; the needle climbs to 88, holds while the time field flares and light trails run, then settles. It is a display test only and sets no date. A double tap or double click on the dashboard starts the same test, with no single tap handler, and the button stays the primary control. **1985 Dashboard** and **Lightning Night** restyle and relabel the console, storm clouds, rain and lightning included, without changing a fact. The circuits, dashboard, speedometer, time field, clock tower, town square and plates are original CEAM code, the almanac has no official cover, and no official logo, still, car artwork, character artwork, traced asset, branded name or film catchphrase is used. The footer says it is a fan made inspired display, not an official Back to the Future product.

The circuits are held to the contract, and this is worth knowing before anyone asks for a fuller display. **Destination time** is a confirmed event start date exactly, or a planned month and year with dashes for the day and **UNCONFIRMED**, never the first of the month, and dashes throughout where no month is set. The contract carries no event clock time, so the destination row shows its state where a time would sit rather than an invented hour, and the countdown stays words only for an unconfirmed event. **Present time** is the visitor browser live clock, date and time. The contract carries no past event date either, so **Last time departed** shows only the earliest parade growth year, labelled as the first Worthing Carnival year, with dashes for month and day. Mr No Stripe started in 2018, the first Worthing Carnival. Cosplay Allstars started in June 2024.

Back to the Future type keeps the facts readable and no personal use font is used. Audiowide, Barlow 400, 500, 600 and 700, and Share Tech Mono are loaded from Google Fonts: Audiowide for the dashboard headings, Barlow for every event name, date and venue, and Share Tech Mono for the circuits, console log and small labels. All three families are open source under the SIL Open Font License. Google Fonts is the console's one external dependency, with the same position as Jarvis above: the visitor's browser contacts fonts.googleapis.com and fonts.gstatic.com, so Google receives the usual request data such as IP address and user agent, the console Referrer-Policy is same-origin so the referring page is withheld cross origin, and the API is unauthenticated and sets no cookies. Because CEAM serves the document without wp_head, theme or consent plugin scripts do not manage this request.

The Sir Reginald time console picture is a binary image, so like the other character files it belongs in the Media Library: upload the approved time console picture and paste its address into **Back to the Future Sir Reginald time console image URL** in Settings. An empty setting shows the timekeeper character file without an image, never a substitute drawing.

Since 0.67.0 the sixth skin is a **Doctor Who inspired** console room at `/dashboards/doctor-who/`, over exactly the same shared contract and the same server gated members panel, with no events or counts query of its own and no count hard coded in the skin. An original copper and teal room carries a moving glass central column and rotor rings, roundels, scanner screens, a hexagonal console with levers, dials and lamps, a generic pocket scanner, a plain blue panelled door with no signage, and a numbered coordinate orb for each event on the page with the chosen orb ringed and a question mark on an unconfirmed one. Beside it are scanner coordinates and file, the countdown, the console record with the four agreed counts and corrected history, glass tube parade growth, the pocket scanner feed, Sir Reginald's console keeper character file and the members spotlight where authorised. **Take a Vortex Flight** sits directly under the visual, following the claw lesson, so on a phone the button and animation are on screen together; the rotor rises, the vortex swirls, then all settles. It changes no date, and UNCONFIRMED stays UNCONFIRMED with a planned month only and no countdown. A guarded double tap or double click starts the same flight, with no single tap handler, and the button stays primary. **Console Room** and **Vortex Flight** restyle and relabel without changing a fact. No official logo, still, broadcaster artwork, traced ship, police box signage text, character artwork or catchphrase is used. The footer says it is a fan made inspired display, not an official Doctor Who product. Mr No Stripe started in 2018, the first Worthing Carnival. Cosplay Allstars started in June 2024. Members privacy is unchanged: Public and Members only only, Private, missing and unknown excluded, no member data logged out.

Doctor Who type keeps the facts readable. Cinzel 600 and 700, Barlow 400, 500, 600 and 700, and Share Tech Mono are loaded from Google Fonts: Cinzel for headings, Barlow for every event name, date and venue, and Share Tech Mono for the pocket scanner feed and small labels. All three families are open source under the SIL Open Font License. Google Fonts is the console's one external dependency: the visitor's browser contacts fonts.googleapis.com and fonts.gstatic.com, so Google receives the usual request data such as IP address and user agent, the console Referrer-Policy is same-origin so the referring page is withheld cross origin, and the API is unauthenticated and sets no cookies. Because CEAM serves the document without wp_head, theme or consent plugin scripts do not manage this request.

The Sir Reginald console room picture is a binary image, so like the other character files it belongs in the Media Library: upload the approved console room picture and paste its address into **Doctor Who Sir Reginald console room image URL** in Settings. An empty setting shows the character file without an image, never a substitute drawing.

Up to 12 events can be carried. **Previous events** and **More events** page through them three at a time, each event can be selected, and auto cycle moves the selection and page together. A planned event reads **UNCONFIRMED** and, where a month is set, for example Planned July 2027. Its exact dates and countdown target are null in the data contract, so a theme cannot count down to the first of the month. Broadwater therefore stays unconfirmed until exact dates are entered. A planned month that has passed is omitted from the public console, while the members month view is unchanged.

The shared contract is the point. Star Wars, Toy Story, Ghostbusters, Back to the Future and Doctor Who do, and later skins must use the same public events, counts and group facts rather than querying their own copies. It contains no private dashboard key or aggregate, no enquiry data, no registration list and no member data. The members spotlight is separate server-gated data for active members and administrators only.

Since 0.70.0 `/for-fun/` is the **For Fun hub**, served by CEAM without the theme, the parent page above the dashboards index so a FOR FUN menu entry and its Dashboards child do not land on the same page. It is in the same clean full screen family as the index, warmer, plum and amber where the index is blue, so it reads as the page above it. One card for each child page that exists and is switched on, today **Dashboards** alone, with an original inline SVG preview scene drawn for CEAM, a display screen in a warm room rather than one console so it stays true whichever consoles are switched on, a short plain description and a clear link to the index address from its own address rules. Nothing unbuilt is listed, named or promised, and there is no coming soon card. A later For Fun feature joins as one more card guarded by its own switch, with no rewrite of the page. No official logo, still, character artwork or traced asset is used, and no binary screenshot can go stale.

The hub is settings only. It does not call the public data contract or the members panel and runs no CEAM table query for its cards, the visit counter below apart, so there is no member, event or count data on it at all. It has no JavaScript, no sound and nothing that moves by itself, stacks to one clean column on a phone, keeps visible keyboard focus, and reduced motion takes away even the small pointer lift on a card. The **Dashboards** card is absent while the index is switched off, where it would link to a plain not available page, and while every console is switched off, where it would link to an empty index; the hub then answers with an honest empty state in words rather than a 404. Plain permalinks use `?ceam_display=for-fun`, the same query var as the index and every console. A genuine WordPress page at `for-fun` wins that address and Settings then links to the query form, and the rewrite check heals the hub, the index and the six consoles together, every pattern anchored, removing a known rule that is no longer expected. CEAM does not change any menu by itself: point FOR FUN at the hub address shown in **Event Attendees > Settings > Display dashboards** and leave its Dashboards child on the index address. Rajdhani and Barlow are loaded from Google Fonts: Rajdhani for headings and Barlow for every description and link. Both families are open source under the SIL Open Font License. Google Fonts is the page's one external dependency: the visitor's browser contacts fonts.googleapis.com and fonts.gstatic.com, so Google receives the usual request data such as IP address and user agent. The page Referrer-Policy is same-origin, so the referring page is withheld cross origin, and the API is unauthenticated and sets no cookies. Because CEAM serves the document without wp_head, theme or consent plugin scripts do not manage this request.

Since 0.68.0 `/dashboards/` is the **dashboards index page**, served by CEAM without the theme, showing the different dashboard types with links to the pages. One card for each switched on console, Jarvis, Star Wars inspired, Toy Story inspired, Ghostbusters inspired, Back to the Future inspired and Doctor Who inspired, each with an original inline SVG preview scene drawn for CEAM, the Jarvis core, a radar scope, the claw machine, the containment unit, the clock tower and dashboard, and the console room, a short plain description and a clear link. No official logo, still, character artwork or traced asset is used, and no binary screenshot can go stale. The configured character image addresses are deliberately not used on the index: any of them may be empty, six large Media Library pictures would be loaded to decorate a menu, and a portrait would not show what a console looks like. A switched off console is not listed, so its name, preview and address never reach the page. Each link comes from that console's own address rules, so pretty permalinks, plain permalinks and a genuine page at one console address are all answered correctly.

The index is settings only. It does not call the public data contract or the members panel and runs no CEAM table query for its cards, the 0.69.0 visit counter below apart, so there is no member data on it at all and no second copy of an event or count to drift. It has no JavaScript, no sound and nothing that moves by itself, stacks to one clean column on a phone, keeps visible keyboard focus, and reduced motion takes away even the small pointer lift on a card. Where every console is switched off it answers with an honest empty state in words rather than a 404, and the automatic Member Feature Notice stays hidden then, as it does while the index switch is off. Rajdhani and Barlow are loaded from Google Fonts: Rajdhani for headings and Barlow for every description and link. Both families are open source under the SIL Open Font License. Google Fonts is the page's one external dependency: the visitor's browser contacts fonts.googleapis.com and fonts.gstatic.com, so Google receives the usual request data such as IP address and user agent. The page Referrer-Policy is same-origin, so the referring page is withheld cross origin, and the API is unauthenticated and sets no cookies. Because CEAM serves the document without wp_head, theme or consent plugin scripts do not manage this request.

Since 0.72.0 each console ends with **Previous dashboard** and **Next dashboard** links, so a visitor can keep scrolling between the dashboards without going back to the index. They are built from the same list the index uses, so the order is always Jarvis, Star Wars inspired, Toy Story inspired, Ghostbusters inspired, Back to the Future inspired and Doctor Who inspired, with the names, switches and addresses the index would show, and the ends wrap: Doctor Who's next link is Jarvis and Jarvis's previous link is Doctor Who. A switched off console is skipped in both directions. One switched on console shows no links, because a link to the page a visitor is already on is pointless, and two switched on consoles show one link, **The other dashboard**, because previous and next would both be the same address. Each link follows that console's own address rules, so plain permalinks give the query form and a genuine WordPress page at one console address gives the query form for that console only, and the links still work where the index page itself is switched off. They are dressed in the console they sit on, cyan Jarvis glass, a targeting computer plate, a cream toy room card in a wooden frame, a steel containment plate with a hazard stripe, a brushed dashboard plate with a lit strip, and copper and teal roundels, in the type that console already loads and following its mode colours, so Imperial red or alarm orange takes the links with it. Plain CSS only, with no picture, font file, official logo or JavaScript. The whole card is the link, the direction is in words beside the full dashboard name, they sit in normal flow below the console footer so nothing overlaps a panel or clock, a phone gets one full width column, keyboard focus is visible and reduced motion is respected. Settings only, with no member, event or count data and no click tracking: following a link is an ordinary page load, counted by the visit counter below when the destination is served. **Previous and next dashboard links** in Settings switches them off for a wall screen. No new fault code and no Member Feature Notice change, because the combined For Fun notice should not be replaced for a pair of navigation links.

Linking to it is a site decision, not something CEAM does by itself. Add a custom menu link to the index address shown in **Event Attendees > Settings > Display dashboards**, `/dashboards/` on pretty permalinks with no page there, or link to that same address from any WordPress page. Warning: making a genuine WordPress page at `dashboards` gives that address to the page, not to CEAM, and the plugin index is then only at `?ceam_display=index` unless the index switch is off. A page that should introduce the dashboards in the site theme is therefore better given a different slug and linked onward, or used knowingly in place of the plugin index.

If the hub, the index or a console is switched off, or the theme is unknown, CEAM returns a plain not available page with no fault code, because that is a normal state. If the database is not ready, it returns CEAM-GEN-003, hub and index included, because every card would otherwise link to a console that cannot answer. If a genuine WordPress page already lives at `dashboards`, `dashboards/jarvis`, `dashboards/star-wars`, `dashboards/toy-story`, `dashboards/ghostbusters`, `dashboards/back-to-the-future` or `dashboards/doctor-who`, CEAM does not hijack it, and that page takes nothing away from the index or the other consoles beyond its own address; Settings links to the query form for the affected page or console instead. Plain permalinks also use the query form, `?ceam_display=index` for the index and the theme name for a console, for example `?ceam_display=doctor-who`. The rewrite check heals all seven rules together, the index and the six consoles, every pattern anchored so the index can never swallow a console address, and removes a known rule that is no longer expected, including a stale index rule after a genuine dashboards page is made, retrying a filtered out rule at most once an hour.

Since 0.69.0 CEAM counts dashboard visits itself, because these pages are served without `wp_head` and site analytics probably never see them. The For Fun hub, the index and each console keep one count per day in the site timezone in `ceam_dashboard_visits`, database 1.10.0: a dashboard key, a date and a count, and nothing else. No cookies, no IP addresses, no user agents, no referrers, no user IDs, no sessions, no fingerprinting, no row per visit and no JavaScript beacon, so there is no consent banner fight and nothing to join back to a person. The figures are visits or page loads, never unique visitors. Counting happens once in the shared gate, after a page is known, switched on and the database is ready, and only for a GET, so a 404, a switched off console, a database not ready answer and a HEAD check never count. Obvious bots and health checks are skipped transiently, logged in administrators are not counted by default, and **Count dashboard visits** and **Count logged in administrators too** in **Settings**, **Display dashboards** are the two switches. **Reports**, **Dashboard visits** is the administrators only view, with the leading console, today, last 7 days, last 30 days, all time, visits by day and a CSV; section 4.6 has the limits, including bots that still count and loads a cache may answer first.

The counter is built to lose. One atomic insert starts a day or adds to it, a missing table or a failed write is swallowed with no error shown to a visitor, and the visits table is not one of the tables the database upgrade refuses to finish without, so it can never take the site or a wall screen down. An administrator opening Reports retries a missing table once and is told plainly, with CEAM-GEN-003, if it is still not there. No new fault code was added for it, and the Member Feature Notice was not changed either: this is an administrator feature, members gain nothing to hear about, and the dashboards page notice stays until a feature members should hear about replaces it. The shared public contract and the members panel are byte for byte as they were, and no visit figure is sent to a console or to any public page.

## 4.13 For Fun pages and Our Allstars

Since 0.71.0 the For Fun hub has a finished card for **Dashboards** and for each switched on For Fun page: **Random Cosplay Challenge**, **Which Allstar Are You?**, **Carnival Bingo**, **Character Memory Game**, **Reggie Says**, **Cosplay Name Generator**, **Countdown Share Cards** and **Our Allstars**, at `/for-fun/random-cosplay-challenge/`, `/for-fun/which-allstar-are-you/`, `/for-fun/carnival-bingo/`, `/for-fun/character-memory-game/`, `/for-fun/reggie-says/`, `/for-fun/cosplay-name-generator/`, `/for-fun/countdown-share-cards/` and `/for-fun/our-allstars/`. Plain permalinks use the same query var as everything else, for example `?ceam_display=carnival-bingo`. A genuine WordPress page at one of those addresses wins its own address only, and **Event Attendees > Settings > For Fun pages** always shows the address CEAM is actually using. Each page has its own switch there, on by default. Untick one and its hub card goes and its address returns the plain not available page. The rewrite check heals the hub, the eight pages, the index and the six consoles together, every pattern anchored.

Every plugin served page now carries breadcrumb links near the top, because these pages sit outside Astra: Home then For Fun on the hub, Home, For Fun and the page on a For Fun page, Home, For Fun and Dashboards on the index, and Home, For Fun, Dashboards and the console on each console. Home is the main homepage and every other link follows its own pretty or query form rules. A switched off parent keeps its name as plain text rather than linking to a not available page. The trail is in normal flow above the page, never fixed, so a console starts below it and nothing can overlap a header or clock.

The games and generators work logged out, need no account, have no sound and store nothing on the server. The challenge wheel spins for an active master catalogue character, its franchise, a budget and a twist, with copy and a downloaded card. The quiz ends in a character type, never a real member and with no score or ranking. Bingo is four by four so the words stay readable and every square stays a proper tap target on a phone, it prints as a clean card, and it alone keeps its card and taps in the visitor's own browser local storage so they survive a refresh on parade day. That is said on the page, there is no cookie, nothing is sent to the site, and **Reset card** clears it. The memory game uses active master catalogue pictures only, one card per picture, never a member or a personal photo, and says plainly where the catalogue has fewer than four pictured characters rather than inventing anybody. Reggie Says and the name generator are coded words with copy and downloaded cards. Since 0.73.0 Countdown Share Cards let anyone choose any dated public upcoming event, in date order, open or closed with a real exact date and not finished, an event underway today included, with the next Worthing Carnival through the same choice as the consoles selected first where there is one. Four coded styles at 1080 by 1080, real title, dates and location, and days to go in the site timezone. A planned or undated event has no exact date and is never offered, so no countdown is invented. Drafts are not public and finished or archived events are never offered either. An event converted from a private appearance enquiry appears only once an administrator has deliberately made it a public dated event, exactly as on the consoles and its own public page, and only its public title, dates and location travel, with no postcode, description or member field. Where CEAM has no dated upcoming event the page says so. Every downloadable card, challenge, quiz, Reggie Says, name generator and countdown, ends in a pale brand plate with the real site logo, Cosplay Allstars, the website and the motto, and the printed bingo card carries the same. The logo is never redrawn: **Downloadable cards logo URL** in Settings where one is pasted, then the WordPress site logo, then the theme custom logo, then the site icon, fitted without stretching. A download waits for the logo attempt, a logo on another origin is asked for with CORS so the canvas can never refuse its download, and no logo or a failed load still downloads clean words, the website and the motto. Every copy button adds the website once. Settings shows the logo the cards will use now, so check that picture after installing and paste a Media Library address only where a different version sits better on a pale card.

**Our Allstars** is the thank you page: the group story, **Where it began: our founding members**, **The unsung heroes: our spotters**, then **Everyone who makes it happen**, every included member once alphabetically with the same size card. Mr No Stripe started in 2018, the first Worthing Carnival. Cosplay Allstars started in June 2024. Founding members and spotters come from their award keys, never hard coded names, and the Spotter award is the only reliable spotter record, so a staff registration is never guessed into a spotter. Long Service is a badge on the card. Profile visibility always wins and no setting can change that: Public profiles in public, Members only only to a logged in active CEAM member or administrator, and Private, missing, unknown, inactive and opted out members never, whatever awards they hold. There is no admin override. Members can untick **Show me on Our Allstars** on My Profile, which starts ticked. Since 0.73.0 **Use my profile photo on Our Allstars** sits beside it, off unless the member ticks it, so adding it changed nobody's card. Ticked, that member's card uses their profile photo instead of their personal cosplay photo. An administrator can set or clear the same **Use profile photo on Our Allstars** choice on the existing CEAM member edit screen, under **Our Allstars photo**, through that screen's usual capability and nonce checks. Either route writes one user meta flag only: the personal character photo, favourite cosplay, profile photo and global photo preference do not change, and nobody else is affected. With no profile photo the card falls back to the existing global rule rather than going blank. Inclusion is settled first, so Private, missing, unknown, inactive and opted out members stay off the page whatever the photo flag says. Cards carry display name, one local supplied photo or a neutral initial, the profile headline character, Member since, award labels, carnival count, approved group names and the profile link. No email, town, postcode, biography, private history, registration, future attendance or text only history name, no catalogue image presented as a member, and no ranking. The page is sent no-cache, so a logged in answer cannot be handed to a visitor. **Settings**, **Member homage** holds the story, founding, spotters, Member since, awards and groups switches, the photo preference and the three wording fields, each defaulting to the agreed recommendation. Before linking the page widely, check that founding members and known spotters hold their awards.

Each For Fun page is counted by the privacy light visit counter under the same rules as the hub, one count per page per day and nothing else, and **Reports**, **Dashboard visits** shows them in the totals, the daily table and the CSV. The leading console still names one of the six consoles only, never the hub, the index or a game. Database stays 1.10.0: settings live in options, the member tick boxes in user meta and every visit key fits the counter table that is already there. The page artwork is original coded SVG or canvas code, with no franchise logo, still or character artwork and no binary picture to upload. The one real logo is the site's own, read from WordPress for the downloadable and printed cards. Rajdhani and Barlow are loaded from Google Fonts, both SIL Open Font License, Rajdhani for headings and Barlow for every word that matters. Google Fonts is the pages' one external dependency: the visitor's browser contacts fonts.googleapis.com and fonts.gstatic.com, so Google receives the usual request data such as IP address and user agent. The Referrer-Policy is same-origin, so the referring page is withheld cross origin, and the API is unauthenticated and sets no cookies. Because CEAM serves the documents without wp_head, theme or consent plugin scripts do not manage this request. One combined Member Feature Notice announces the release and names the member tick box. No new fault code: a switched off page, an empty catalogue and no dated upcoming event are normal uncoded states, and a database that is not ready keeps CEAM-GEN-003.

# 5. Fault Codes and Message Index

Every failure, refusal and warning in CEAM gets a fault code, the way production software does it. A member or administrator reads the code off the screen, and this chapter says exactly what condition produced it and what to do about it.

**Status:** CEAM displays these codes at the end of the messages they belong to. The register below was extracted from the 0.52.2 code, which did not show them, with the 0.53.0 Admin Help messages and the 0.54.0 enquiry and voting messages added from their own code, so a message reported from 0.52.2 has to be matched to this chapter by its wording. From 0.53.0, match by code, which stays right even if the wording is later improved: search Admin Help for the code, or select the code in the message itself where it is shown as a link. Since 0.54.1, normal prompts carry no code: a login prompt, an empty or not-open state, or a standing status line shown when a page loads is not a fault, so it reads as plain wording with nothing in square brackets after it. The codes stay on real failures, warnings and refusals, including the same condition refused when an action is attempted, and a register row whose message is now only ever a normal prompt is retired, never deleted or reused.

The same register ships in machine-usable form beside this file in the plugin: `ceam-fault-codes.csv` and `ceam-fault-codes.json`, with the fields code, area, severity, audience, message, condition, source_file, why, fix and status. The JSON is the copy Admin Help reads for its search and fault-code pages, so the guide and the lookup can never drift apart quietly.

## The scheme

**Format.** `CEAM-AREA-NNN`, for example `CEAM-EVENT-014`. The area is a short fixed prefix, the number is three digits, zero padded, and there is nothing else in the code. No version, no date, no severity letter.

**Areas.** GEN (general, security, database, reorder), MEMBER, CHAR (characters and proposals), EVENT (events, activities, questions, information), REG (registrations and voting), CARD, MAIL, HIST (history and imports), FILE (event files and galleries), AWARD, GROUP, HELP, ENQ (event appearance enquiries, added in 0.54.0) and API (the dashboard feed, added in 0.59.0). A new area is added only for a genuinely new module, as ENQ was, never to tidy up existing codes.

**Numbering rules.**

1. Numbers are allocated in order within an area, starting at 001, and the register is the only place a number is allocated.
2. A code is never reused and never renumbered. Not for tidiness, not because a screen moved, not because the message was reworded.
3. One code per distinct condition. Wording variants of the same condition share a code: every "database is not ready" surface is CEAM-GEN-003, and the member and admin postcode wordings share one code. Distinct conditions get distinct codes even when the wording is nearly identical: the three CSV imports each have their own "larger than the 5 MB import limit" code, because the fix starts on a different screen.
4. Variable parts do not make new codes. Row numbers, names, counts, dates and question labels are shown in [brackets] in this register and filled in at runtime under the one code.
5. A condition that splits later keeps its code for the original branch and takes fresh numbers for the new branches. A condition that merges keeps the surviving code and retires the other.

**Retired codes.** When a condition stops existing, its row stays in the register for ever with status changed from active to retired, plus the version it retired in and, where there is one, the code that replaced it. Old screenshots, old emails and old forum posts must still be look-up-able. Retired numbers are never handed out again.

**Severity is not in the code.** Severity lives in the register as Info, Warning, Blocked or Serious. Baking it into the code would force a renumber the first time a warning turns out to matter more than expected, and renumbering is the one thing this scheme forbids. In short: Info needs no action, Warning means something was skipped or needs attention, Blocked means the action was refused and nothing changed, Serious means a database, mail or file operation failed and the error log is worth reading.

**How it is displayed.** The message stays plain English first, with the code after it in square brackets: "The event dates were not changed because one or more activities would fall outside the new date range. Edit those activities first, then update the event dates. [CEAM-EVENT-005]". Same position everywhere: admin notices, member notices, wp_die screens, AJAX and JSON error messages, the browser alerts, import report lines, mail log details and card warnings. The central AJAX nonce refusal also carries the code as its own field beside the message; other JSON errors carry it in the message the script already shows.

**Members and administrators see the same codes.** There is no member-only renumbering and no hiding of codes from members. The whole point is that a member can quote CEAM-REG-017 and an administrator can look it straight up. The audience column says who normally meets the message, not who is allowed to know the code; since 0.54.0 that includes the public, because an organiser using the enquiry form is neither a member nor an administrator, and a logged-in user for the planned-event voting refusal.

**Security codes stay generic on purpose.** Every permission failure shown is CEAM-GEN-001 and every nonce failure shown is CEAM-GEN-002, whichever screen or check produced it. Two nonce paths have nowhere to show a message and keep their old behaviour: a stale profile-prompt dismissal link is simply ignored, and a stale member account-closure form redirects home without closing anything. A missing, superseded, switched-off or someone else's card is one code too. The public enquiry form follows the same rule: honeypot, timing, link and rate failures are all CEAM-ENQ-003, and an unknown, expired, revoked or already-used verification link is all CEAM-ENQ-005, so neither says which check tripped or whether an email, reference or token exists. The dashboard feed is the same: disabled, missing, malformed and wrong keys are all CEAM-API-001. Codes must never become an oracle that tells a prober which check they passed.

**What does not get a code.** Pure success messages ("Event saved."), ordinary empty states ("No groups are listed yet."), status labels such as Taken and Full in the character directory, and the two-step confirm labels on buttons ("Confirm delete?", "Click again to send the invitations"). The two-step labels are a deliberate CEAM pattern in place of browser confirm boxes: the first click arms the button and renames it, the second click does it, and clicking anywhere else or reloading disarms it. Since 0.54.1 that also covers normal page-load prompts that were coded at first: the login prompts, the not-a-member-yet prompts, no events open and the registration window lines, no activities yet, the enquiry form not open, the full-gallery note, the member self-close confirmation warning, the member add-a-photo card hint and the standing withdraw-closed line. Administrator destructive warning screens and sections still get codes, because people ask about them. If a success message carries a part people query, such as the protected events skipped by the reset, that part is coded.

**Reading the tables.** Message is the wording in the code - extracted from 0.52.2 for the original areas, and from their own release for Admin Help and enquiries - with variable parts in [brackets] and close variants noted after the main wording; where a code is shown on screen, it follows the wording in square brackets. Condition is the trigger in code terms, Source is where it is raised, and Why and How to fix are written for the administrator holding the report. Every row's status was active in 0.54.0; a row is still active unless its Status line says otherwise, and the rows 0.54.1 touched say exactly where the code is still shown, or that it is retired and not displayed.

## The register

Counts: GEN 16, MEMBER 28, CHAR 33, EVENT 46, REG 52, CARD 10, MAIL 14, HIST 41, FILE 16, AWARD 16, GROUP 5, HELP 10, ENQ 29, API 3. Total 319 codes.

### GEN: General, security, database and reorder

#### CEAM-GEN-001 - Blocked - both

**Message:** You do not have permission to access this page. / You do not have permission to perform this action. / Permission denied. (and the per-screen 'manage ...' variants)

- **When:** current_user_can('manage_options') fails on an admin screen, handler or reorder AJAX call; also the geocode-cache clear
- **Why:** The logged-in account is not an administrator, or the session has changed
- **How to fix:** Log in as an administrator; do not widen roles to work around it. One code for every variant so it leaks nothing about which check failed
- **Source:** includes/most class-ceam-*.php access() guards; class-ceam-reorder.php

#### CEAM-GEN-002 - Blocked - both

**Message:** Your session or this form has expired, so nothing was saved. Reload the page, log in again if needed, and try again.

- **When:** The central admin/AJAX nonce helpers fail, or wp_verify_nonce fails in a member handler with a notice mechanism (proposal, profile, vote, registration, withdrawal, group suggestion, gallery, and since 0.54.0 the public enquiry form). Two no-notice paths show nothing: a stale profile-prompt dismissal link is ignored, and a stale member account-closure form redirects home without closing anything
- **Why:** Stale page, expired session, a copied old link, or a form left open too long
- **How to fix:** Reload the page, log in again if needed, and repeat the action. 0.53.0 shows this one generic message for admin, AJAX and member nonce failures that have somewhere to show it, instead of the WordPress expired-link screen or silence; the profile-prompt dismissal and member account-closure paths above still show no message and change nothing, so reload and use a fresh link or form
- **Source:** includes/class-ceam-public.php; class-ceam-member-portal.php; class-ceam-character-proposals.php; class-ceam-groups.php; class-ceam-event-gallery.php; class-ceam-registration-views.php; class-ceam-enquiries.php

#### CEAM-GEN-003 - Serious - both

**Message:** The database is not ready. (variants: The plugin database is not ready. / The CEAM database is not ready. / ... is temporarily unavailable because the database is not ready. / Registration data is unavailable. / Event files are unavailable. / The event gallery photo order could not be set up, so the database upgrade was not finished. / The event gallery photo credit could not be set up, so the database upgrade was not finished.)

- **When:** Stored ceam_db_version does not equal CEAM_DB_VERSION, so screens, handlers and shortcodes refuse to run; also stored as ceam_db_error where the 1.15.0 gallery order backfill or the 1.16.0 gallery credit column check fails, leaving the old schema stamped
- **Why:** The schema upgrade has not completed, usually just after an update, a failed upgrade, or a database user or host refusing a schema change
- **How to fix:** Open the Event Attendees dashboard to see the stored database error, check the PHP error log, reload; do not edit the version option by hand
- **Source:** includes/class-ceam-database.php and the guard in most other classes

#### CEAM-GEN-004 - Serious - admin

**Message:** The following plugin tables could not be created: [table names]

- **When:** After dbDelta, SHOW TABLES does not find one or more CEAM tables; stored as ceam_db_error and shown on the dashboard
- **Why:** Database user lacks CREATE/ALTER rights, or the host blocked the schema change
- **How to fix:** Check database privileges and the error log with the host, then reload so the upgrade retries
- **Source:** includes/class-ceam-database.php (install/upgrade)

#### CEAM-GEN-005 - Serious - admin

**Message:** An event with no web address (slug) could not be given one, so the database upgrade was not finished. Check the error log and reload.

- **When:** Slug backfill during upgrade returns false; old schema version stays stamped
- **Why:** A database write failed while giving a slugless event a unique slug
- **How to fix:** Check the error log and reload; the upgrade retries rather than running half done
- **Source:** includes/class-ceam-database.php (backfill_event_slugs)

#### CEAM-GEN-006 - Blocked - member

**Message:** Please log in to [view your member profile / register for events / view your registrations / view the character directory / propose a character / see upcoming events / view this list / open event files / access the member area].

- **When:** Logged-out visitor hits a member-only shortcode or the event-file endpoint
- **Why:** No logged-in session
- **How to fix:** Log in; the shared login box returns the member to the same page
- **Source:** includes/class-ceam-login-box.php and shortcode callers
- **Status:** active: normal login prompts are uncoded since 0.54.1; the code is shown only on the protected event-file endpoint refusal for a logged-out visitor

#### CEAM-GEN-007 - Blocked - admin

**Message:** The order could not be saved.

- **When:** Reorder AJAX or move handler database write fails for event questions or event information fields
- **Why:** Database error while renumbering the list
- **How to fix:** Reload, check the current order, try again; check the error log if it repeats
- **Source:** includes/class-ceam-event-fields-admin.php; class-ceam-event-info.php

#### CEAM-GEN-008 - Warning - admin

**Message:** The order could not be saved. The previous order has been restored.

- **When:** Drag-and-drop reorder request fails in the browser with no usable server message (localised JS fallback)
- **Why:** Network, session or server failure during the drag save
- **How to fix:** Reload the page and reorder again; the on-screen order was already put back
- **Source:** includes/class-ceam-reorder.php (ceamReorderL10n); assets/js/ceam-reorder.js

#### CEAM-GEN-009 - Blocked - admin

**Message:** Please specify an event ID in the shortcode.

- **When:** Event characters shortcode used without an event ID
- **Why:** Page setup error, not a member error
- **How to fix:** Edit the page and add the event ID to the shortcode
- **Source:** includes/class-ceam-registration-views.php

#### CEAM-GEN-010 - Warning - admin

**Message:** The map could not be loaded. Check the plugin files are complete and that this site can reach tile.openstreetmap.org. (CDN variant names unpkg.com as well)

- **When:** Leaflet object undefined when the member finder map initialises
- **Why:** Bundled Leaflet file missing, or the CDN or tile host is unreachable or blocked
- **How to fix:** Check plugin files are complete and the site and browser can reach the named hosts; the table below the map still works
- **Source:** includes/class-ceam-member-portal.php (finder)

#### CEAM-GEN-011 - Warning - admin

**Message:** [n] member(s) could not be plotted ([Postcodes.io could not be reached for n member(s); n postcode area(s) could not be located; n town(s) could not be located]).

- **When:** Postcodes.io lookup fails or returns no result, and Show geocoding failures is on
- **Why:** Lookup service unreachable, or a postcode area or town name it cannot place
- **How to fix:** Retry later for service failures; correct odd town spellings or postcode areas on profiles; clear cached locations if a stale failure persists
- **Source:** includes/class-ceam-member-portal.php (finder)

#### CEAM-GEN-012 - Info - admin

**Message:** [n] member(s) has/have no town or postcode and cannot be plotted.

- **When:** Finder results include members with neither town nor postcode area
- **Why:** Profile location fields are empty
- **How to fix:** Ask the members to add a town or outward postcode; nothing is broken
- **Source:** includes/class-ceam-member-portal.php (finder)

#### CEAM-GEN-013 - Warning - admin

**Message:** Choose two different events to compare.

- **When:** Reports comparison submitted with the same event twice
- **Why:** Both pickers hold the same event
- **How to fix:** Pick two different events
- **Source:** includes/class-ceam-reports.php

#### CEAM-GEN-014 - Warning - admin

**Message:** Event data reset complete: [n] event(s) deleted. [n] protected event(s) were skipped - events with imported history entries, and frozen archived events, are never touched by the reset.

- **When:** Reset all event data finishes; coded because the skipped count is the part admins query
- **Why:** Protected events are deliberately never deleted by the reset
- **How to fix:** No fix needed. Never run the reset on live to chase the skipped events; remove history entries individually only if truly intended
- **Source:** includes/class-ceam-admin.php

#### CEAM-GEN-015 - Warning - admin

**Message:** Delete ALL event data - every event, activity, registration and question - and start from new, for example after testing. The character catalogue, character proposals, members and their claimed characters, settings and the sent-mail log are NOT cleared. Event enquiries, organisers and venues are NOT deleted either: a converted enquiry is unlinked and kept, so enquiry personal data remains after a reset. Events with imported history entries, and frozen archived events, are protected and skipped: the imported history is never deleted.

- **When:** Reset event data section on the dashboard
- **Why:** Whole-site event wipe behind a two-step button; reworded in 0.54.0 so it says enquiries, organisers and venues survive and converted enquiries are unlinked and kept
- **How to fix:** Do not run on live; it is a test-site tool, and it is never an enquiry tidy-up or erasure tool
- **Source:** includes/class-ceam-admin.php

#### CEAM-GEN-016 - Blocked - admin

**Message:** This has already been dealt with, or it has changed or gone since Overview was loaded. Nothing was changed. Reload Overview and check the item as it is now. / That quick action is switched off in Settings, Advanced, so nothing was changed. The full screen still works. / That quick action must be sent from its button in Overview, so nothing was changed. Reload Overview and try again from the item there.

- **When:** An Overview Needs doing quick action is refused because the item is missing, changed or no longer in the expected queue state when re-read (already dealt with), because that queue's quick actions toggle in Settings, Advanced is off, or because the request was not a POST from its Overview button (405)
- **Why:** A stale Overview tab, another administrator acting first, a queue switched off after the page loaded, or a copied or hand made address; zero rows changed is never reported as success
- **How to fix:** Nothing was changed. Reload Overview and check the item as it is now, use its full screen, or switch that queue back on in Settings, Advanced if the buttons are wanted
- **Source:** includes/class-ceam-needs-doing.php

### MEMBER: Members, profiles and onboarding

#### CEAM-MEMBER-001 - Blocked - admin

**Message:** That member could not be approved. They may already have been decided.

- **When:** Approve handler finds no pending decision to apply
- **Why:** Another admin decided first, or the page is stale
- **How to fix:** Reload Member onboarding and check the member's current state
- **Source:** includes/class-ceam-onboarding.php (message)

#### CEAM-MEMBER-002 - Blocked - admin

**Message:** That member could not be declined. They may already have been decided.

- **When:** Decline handler finds no pending decision to apply
- **Why:** Another admin decided first, or the page is stale
- **How to fix:** Reload and check the current state; declining never deletes the account
- **Source:** includes/class-ceam-onboarding.php

#### CEAM-MEMBER-003 - Blocked - admin

**Message:** That member could not be moved back to pending.

- **When:** Reopen handler cannot apply the change
- **Why:** The member is not in a state that can be reopened, or the write failed
- **How to fix:** Reload and check status; check the error log if it repeats
- **Source:** includes/class-ceam-onboarding.php

#### CEAM-MEMBER-004 - Warning - admin

**Message:** New User Default Role is currently CA Member, so new accounts already hold the member role before they are approved here. Set Settings → General → New User Default Role to Subscriber if approval should gate membership.

- **When:** Standing warning when the WordPress default role is the CA Member role
- **Why:** Approval is not actually gating membership
- **How to fix:** Set the default role to Subscriber in WordPress Settings, General
- **Source:** includes/class-ceam-onboarding.php

#### CEAM-MEMBER-005 - Blocked - admin

**Message:** That user is not a CA Member. (screen variant: This user does not hold the CA Member role, so member actions (edit, status, closure) are not available here.)

- **When:** Member action attempted on a user without the CA Member role
- **Why:** Subscriber, declined or never approved account
- **How to fix:** Approve them on Member onboarding first if they should be a member
- **Source:** includes/class-ceam-members.php

#### CEAM-MEMBER-006 - Blocked - admin

**Message:** Member not found.

- **When:** Members screen given a member ID with no matching user
- **Why:** Deleted account or a stale link
- **How to fix:** Go back to the members list
- **Source:** includes/class-ceam-members.php

#### CEAM-MEMBER-007 - Blocked - member

**Message:** Member profile not found. / This member profile is not available to you.

- **When:** Directory profile URL does not resolve to a visible profile
- **Why:** Wrong address, deleted account, or a profile the viewer may not see
- **How to fix:** Use the directory link; check the member's visibility before sharing a profile address
- **Source:** includes/class-ceam-member-portal.php

#### CEAM-MEMBER-008 - Blocked - admin

**Message:** That member profile could not be saved. Please try again.

- **When:** Admin profile edit write fails
- **Why:** Database or record error
- **How to fix:** Reload the member, re-enter the change, check the error log if it repeats
- **Source:** includes/class-ceam-members.php

#### CEAM-MEMBER-009 - Blocked - both

**Message:** The postcode area was not recognised, so nothing was saved. Enter the outward code only, for example BN11. (member wording: The postcode area you entered was not recognised, so your profile was not saved. ...)

- **When:** Postcode area fails outward-code validation on admin or member profile save
- **Why:** Full postcode, spaces in the wrong place, or an unreal outward code
- **How to fix:** Enter the outward code only, for example BN11
- **Source:** includes/class-ceam-members.php; includes/class-ceam-member-portal.php

#### CEAM-MEMBER-010 - Blocked - both

**Message:** The birthdate was not recognised, so nothing was saved. Enter a real date in the past. (member wording adds 'you entered' and 'your profile was not saved')

- **When:** Birthdate cannot be parsed as a real date
- **Why:** Impossible or malformed date
- **How to fix:** Enter a real date, or leave it empty
- **Source:** includes/class-ceam-members.php; includes/class-ceam-member-portal.php

#### CEAM-MEMBER-011 - Blocked - member

**Message:** The birthdate you entered is in the future, so your profile was not saved. Enter a real date in the past.

- **When:** Parsed birthdate is after today
- **Why:** Year typed wrongly, usually
- **How to fix:** Correct the date
- **Source:** includes/class-ceam-member-portal.php

#### CEAM-MEMBER-012 - Blocked - member

**Message:** Your profile was not saved. The following fields are required: [field names]

- **When:** A field ticked as required in Settings is empty
- **Why:** Admin-chosen mandatory fields are incomplete
- **How to fix:** Fill in the named fields, or untick the requirement in Settings if it should not be mandatory
- **Source:** includes/class-ceam-member-portal.php

#### CEAM-MEMBER-013 - Blocked - member

**Message:** The [network] address you entered was not recognised, so your profile was not saved. Enter the full web address of your page, for example https://www.facebook.com/yourpage.

- **When:** Social link is not a recognisable full web address
- **Why:** Handle or bare domain typed instead of the full address
- **How to fix:** Paste the full https address of the page
- **Source:** includes/class-ceam-member-portal.php

#### CEAM-MEMBER-014 - Warning - member

**Message:** Your profile details were saved, but the character list could not be updated. Please try again.

- **When:** Profile save succeeds but the character-claim update reports failure (generic ceam_profile_error)
- **Why:** Partial save; details are in, character choices may not be
- **How to fix:** Reload Edit profile, check the ticked characters, save again
- **Source:** includes/class-ceam-member-portal.php

#### CEAM-MEMBER-015 - Blocked - member

**Message:** The profile image could not be uploaded. Use a JPG, PNG or WebP image no larger than 5 MB.

- **When:** Profile image upload rejected for type, size or upload failure
- **Why:** Wrong file type, over 5 MB, or the upload itself failed
- **How to fix:** Resize or convert the image and upload again
- **Source:** includes/class-ceam-member-portal.php

#### CEAM-MEMBER-016 - Warning - member

**Message:** A character photo could not be uploaded. Use a JPG, PNG or WebP image no larger than 5 MB. Your other changes were saved.

- **When:** Personal character photo rejected (WP_Error ceam_character_upload: upload failed, too large, or wrong type)
- **Why:** One character photo broke the image rules; the rest saved
- **How to fix:** Fix that one photo and save again
- **Source:** includes/class-ceam-member-portal.php

#### CEAM-MEMBER-017 - Warning - member

**Message:** A gallery photo could not be added. Gallery photos must be JPG, PNG or WebP images no larger than 5 MB each, and a gallery holds no more than 12 photos. Your other changes were saved.

- **When:** Profile gallery photo rejected for type, size or the 12-photo cap
- **Why:** Image rules or a full gallery
- **How to fix:** Resize the photo, or remove a gallery photo first
- **Source:** includes/class-ceam-member-portal.php

#### CEAM-MEMBER-018 - Info - member

**Message:** Your gallery is full - it holds 12 photos. Tick Remove on a photo and save to make room for another.

- **When:** Standing note when the profile gallery already holds 12
- **Why:** Cap reached
- **How to fix:** Remove a photo before adding another
- **Source:** includes/class-ceam-member-portal.php
- **Status:** retired in 0.54.1: not displayed; the normal message is shown without a fault code, and the number is never reused

#### CEAM-MEMBER-019 - Blocked - admin

**Message:** That member status could not be changed.

- **When:** Active or inactive status write fails
- **Why:** Database or record error
- **How to fix:** Reload the member and try again; check the error log if it repeats
- **Source:** includes/class-ceam-members.php

#### CEAM-MEMBER-020 - Blocked - admin

**Message:** You cannot change your own member status here. Ask another administrator. (screen variant: You cannot change your own member status or close your own account from here.)

- **When:** Admin targets their own account on the Members screen
- **Why:** Self-protection guard
- **How to fix:** Ask another administrator
- **Source:** includes/class-ceam-members.php

#### CEAM-MEMBER-021 - Blocked - admin

**Message:** That account could not be closed.

- **When:** Account closure routine fails
- **Why:** Database or record error part way through closure
- **How to fix:** Check the error log before retrying; verify what personal data remains
- **Source:** includes/class-ceam-members.php

#### CEAM-MEMBER-022 - Blocked - admin

**Message:** Administrators cannot be closed from the Members screen. Use Users in the WordPress admin.

- **When:** Closure attempted on an administrator
- **Why:** Deliberate guard so CEAM cannot remove site admins
- **How to fix:** Use WordPress Users, after removing admin rights if appropriate
- **Source:** includes/class-ceam-members.php

#### CEAM-MEMBER-023 - Info - admin

**Message:** The Peepso member table was not found, so there is nothing to import. (screen variant adds 'in this database')

- **When:** Peepso port run or screen with no Peepso members table
- **Why:** Peepso was never installed here, or its tables were removed
- **How to fix:** Nothing to do on a site with no Peepso data
- **Source:** includes/class-ceam-onboarding.php

#### CEAM-MEMBER-024 - Info - admin

**Message:** No PeepSo record / PeepSo status: [status] / Already ported on [date] / Already has a CEAM profile

- **When:** Per-member skip reason in the Peepso port preview and log
- **Why:** Member is ineligible or already done; the port is safe to re-run
- **How to fix:** No action, unless the status shown is wrong in Peepso itself
- **Source:** includes/class-ceam-onboarding.php

#### CEAM-MEMBER-025 - Warning - admin

**Message:** Birthdate unreadable - skipped / Birthdate is in the future - skipped

- **When:** Peepso birthdate cannot be parsed, or is in the future; profile still imports
- **Why:** Bad source data
- **How to fix:** Ask the member to set their birthdate on My Profile
- **Source:** includes/class-ceam-onboarding.php (parse_peepso_birthdate)

#### CEAM-MEMBER-026 - Warning - admin

**Message:** Avatar not migrated: [reason] (reasons include: Avatar marked custom but no file hash found; Avatar file is not a JPEG; Avatar file not found in the PeepSo uploads folder; Could not copy the PeepSo avatar file.)

- **When:** Peepso avatar missing, not a JPEG, or the copy into the Media Library fails
- **Why:** Source file problem; the profile still imports
- **How to fix:** Member uploads a fresh profile image; only chase the file if many members are affected
- **Source:** includes/class-ceam-onboarding.php

#### CEAM-MEMBER-027 - Info - admin

**Message:** There are no ported members to email. (screen variant: No members have been ported yet, so there is nobody to email.)

- **When:** Ported-members email pressed with no ported members
- **Why:** The port has not run, or imported nobody
- **How to fix:** Run or check the port first
- **Source:** includes/class-ceam-onboarding.php

#### CEAM-MEMBER-028 - Warning - both

**Message:** Closing [your / name's] account cannot be undone. [Your / Their] profile, [your / their] personal information and [your / their] character choices will be deleted. (with the kept-registrations and kept-characters lines)

- **When:** Account closure confirmation, member self-close and admin close
- **Why:** Irreversible personal-data deletion; registrations stay unlinked
- **How to fix:** Stop unless certain; there is no undo and no export step in the plugin
- **Source:** includes/class-ceam-member-portal.php; includes/class-ceam-members.php
- **Status:** active: the member self-close confirmation warning is uncoded since 0.54.1; the code is shown only on the administrator account-closure confirmation

### CHAR: Characters, proposals and catalogue tools

#### CEAM-CHAR-001 - Blocked - admin

**Message:** The active character-entry limit for this name and franchise has been reached. Increase the cap or archive an existing entry before adding another.

- **When:** Saving would exceed the active-entry cap for that name and franchise
- **Why:** Too many active duplicates of one character
- **How to fix:** Archive an existing entry, or raise the cap if the duplicates are intended
- **Source:** includes/class-ceam-character-admin.php (render_notice)

#### CEAM-CHAR-002 - Blocked - admin

**Message:** This character cannot be deleted because allocations, slot rules, member claims or approved proposals refer to it. Archive it instead.

- **When:** Ordinary delete finds referencing records
- **Why:** Deleting would orphan allocations, rules, claims or proposals
- **How to fix:** Archive it; use cleanup delete only when it qualifies
- **Source:** includes/class-ceam-character-admin.php

#### CEAM-CHAR-003 - Blocked - admin

**Message:** Cleanup delete was refused and nothing was changed. It is available only for an archived character with no live, legacy or unrecognised-status allocations.

- **When:** Cleanup delete guard fails
- **Why:** Character is not archived, or allocations of some status remain
- **How to fix:** Archive first and resolve the allocations; see the cleanup-unavailable counts on the row
- **Source:** includes/class-ceam-character-admin.php

#### CEAM-CHAR-004 - Info - admin

**Message:** Cleanup unavailable: [n] live allocation(s), [n] legacy allocation(s) and [n] allocation(s) with an unrecognised status.

- **When:** Standing row note explaining why cleanup delete is not offered
- **Why:** Allocations still reference the character
- **How to fix:** Read the counts; live allocations mean real registrations, so leave it archived
- **Source:** includes/class-ceam-character-admin.php

#### CEAM-CHAR-005 - Blocked - admin

**Message:** The character could not be saved or deleted. Check the details and try again.

- **When:** Character save, archive or delete write fails, or details are invalid
- **Why:** Missing name, invalid rule values, or a database error
- **How to fix:** Check the form, reload, and check the error log if it repeats
- **Source:** includes/class-ceam-character-admin.php

#### CEAM-CHAR-006 - Blocked - admin

**Message:** The activity character rule could not be saved or reset. Check the selected event, slot and character.

- **When:** Slot rule save, reset or event-wide action fails
- **Why:** Stale event, activity or character selection, or a database error
- **How to fix:** Reload the rules screen, reselect, try again
- **Source:** includes/class-ceam-slot-character-rule-admin.php

#### CEAM-CHAR-007 - Blocked - admin

**Message:** This event is archived and frozen, so its activity rules cannot be changed. Un-archive it first (Events screen), or turn off "Freeze archived events" in Settings.

- **When:** Rule change attempted on a frozen archived event
- **Why:** Freeze guard, rules wording
- **How to fix:** Un-archive the event, or turn the freeze setting off deliberately
- **Source:** includes/class-ceam-slot-character-rule-admin.php

#### CEAM-CHAR-008 - Blocked - member

**Message:** Character proposals are for Cosplay Allstars members. Your account does not hold the CA Member role yet. (form variant adds that approval will unlock it)

- **When:** Logged-in non-member opens or submits the proposal form while the members-only gate is on
- **Why:** Account not approved yet
- **How to fix:** Approve the member on Member onboarding, or explain the wait
- **Source:** includes/class-ceam-character-proposals.php
- **Status:** active: the normal page-load prompt for an account without the CA Member role yet is uncoded since 0.54.1; the code is shown only when a character proposal submission is refused

#### CEAM-CHAR-009 - Blocked - member

**Message:** Enter a character name.

- **When:** Proposal submitted with an empty name
- **Why:** Required field empty
- **How to fix:** Type the character name
- **Source:** includes/class-ceam-character-proposals.php

#### CEAM-CHAR-010 - Blocked - member

**Message:** This character already appears in the active catalogue. Contact an administrator if you believe a separate entry is required.

- **When:** Name and franchise match an active, non-reserved catalogue entry
- **Why:** Duplicate proposal
- **How to fix:** Point the member at the existing entry; add a separate entry in admin only if genuinely needed
- **Source:** includes/class-ceam-character-proposals.php

#### CEAM-CHAR-011 - Blocked - member

**Message:** This character has already been proposed and is awaiting administrator review.

- **When:** Name and franchise match a pending proposal
- **Why:** Someone proposed it first
- **How to fix:** Moderate the pending proposal
- **Source:** includes/class-ceam-character-proposals.php

#### CEAM-CHAR-012 - Warning - admin

**Message:** This proposal matches a Reserved character. It is allowed (the admin decides here), but the reservation still applies: approving it does not give the proposer the character unless they are the assigned member.

- **When:** Moderation flag when a proposal names a Reserved character
- **Why:** Reserved duplicates are allowed through and flagged, by decision
- **How to fix:** Decide on the merits; remember approval does not hand over a reserved character
- **Source:** includes/class-ceam-character-proposals.php

#### CEAM-CHAR-013 - Warning - admin

**Message:** This proposal looks like a character already in the catalogue. If you approve, which should happen?

- **When:** Moderation duplicate prompt
- **Why:** Near match in the catalogue
- **How to fix:** Choose merge with the existing character, or a separate entry, deliberately
- **Source:** includes/class-ceam-character-proposals.php

#### CEAM-CHAR-014 - Blocked - member

**Message:** The character image could not be uploaded. Use a JPG, PNG or WebP image no larger than 5 MB.

- **When:** Proposal image over 5 MB, wrong type, or upload failure
- **Why:** Image rules
- **How to fix:** Resize or convert and resubmit; the proposal was not saved
- **Source:** includes/class-ceam-character-proposals.php

#### CEAM-CHAR-015 - Blocked - member

**Message:** The proposal could not be saved. Please try again.

- **When:** Proposal insert fails
- **Why:** Database error
- **How to fix:** Try again; check the error log if members report it repeatedly
- **Source:** includes/class-ceam-character-proposals.php

#### CEAM-CHAR-016 - Blocked - admin

**Message:** Proposal not found. / Pending proposal not found.

- **When:** Delete or moderation handler cannot find the proposal, or it is no longer pending
- **Why:** Deleted already, or decided by another admin
- **How to fix:** Reload the proposals list
- **Source:** includes/class-ceam-character-proposals.php

#### CEAM-CHAR-017 - Blocked - admin

**Message:** Only an approved or rejected proposal can be revoked.

- **When:** Revoke attempted on a pending or missing proposal
- **Why:** Nothing to revoke
- **How to fix:** Reload; moderate the pending proposal instead
- **Source:** includes/class-ceam-character-proposals.php

#### CEAM-CHAR-018 - Blocked - admin

**Message:** Only actioned proposals can be hidden.

- **When:** Hide attempted on a pending proposal
- **Why:** Pending work cannot be hidden away
- **How to fix:** Decide it first, then hide it
- **Source:** includes/class-ceam-character-proposals.php

#### CEAM-CHAR-019 - Blocked - admin

**Message:** Invalid decision

- **When:** Moderation decision is not approve, merge or reject
- **Why:** Tampered or broken form submission
- **How to fix:** Reload the moderation screen and decide again
- **Source:** includes/class-ceam-character-proposals.php

#### CEAM-CHAR-020 - Blocked - admin

**Message:** Character name is required.

- **When:** Approving with the name cleared
- **Why:** Empty name
- **How to fix:** Restore the name and approve again
- **Source:** includes/class-ceam-character-proposals.php

#### CEAM-CHAR-021 - Blocked - admin

**Message:** A matching active catalogue entry already exists. Use the existing character instead.

- **When:** Approval would create an active duplicate
- **Why:** Catalogue changed since the proposal arrived
- **How to fix:** Merge with the existing character instead
- **Source:** includes/class-ceam-character-proposals.php

#### CEAM-CHAR-022 - Blocked - admin

**Message:** Select a valid existing character to merge with.

- **When:** Merge chosen with no, or a missing, target character
- **Why:** Picker left empty or stale
- **How to fix:** Choose the catalogue character to merge into
- **Source:** includes/class-ceam-character-proposals.php

#### CEAM-CHAR-023 - Blocked - admin

**Message:** Could not create the catalogue character.

- **When:** Catalogue insert fails during approval
- **Why:** Database error
- **How to fix:** Check the error log, then moderate again; the proposal is still pending
- **Source:** includes/class-ceam-character-proposals.php

#### CEAM-CHAR-024 - Blocked - admin

**Message:** Moderation update failed.

- **When:** Proposal row update fails after the decision work
- **Why:** Database error; a catalogue character may already have been created
- **How to fix:** Check the catalogue for a new entry before retrying, and check the error log
- **Source:** includes/class-ceam-character-proposals.php

#### CEAM-CHAR-025 - Blocked - admin

**Message:** The decision could not be revoked because the catalogue character could not be removed. The proposal is unchanged - please check the error log and try again.

- **When:** Revoke cannot remove or archive the approved catalogue character
- **Why:** Database error in the removal step
- **How to fix:** Check the error log and try again; nothing changed
- **Source:** includes/class-ceam-character-proposals.php

#### CEAM-CHAR-026 - Blocked - admin

**Message:** The proposal could not be deleted because the catalogue character could not be removed. The proposal is unchanged - please check the error log and try again.

- **When:** Single delete cannot remove the catalogue character
- **Why:** Database error in the removal step
- **How to fix:** Check the error log and try again
- **Source:** includes/class-ceam-character-proposals.php

#### CEAM-CHAR-027 - Warning - admin

**Message:** The bulk action could not be completed for [n] proposal(s) because their catalogue characters could not be removed. Those proposals are unchanged - please check the error log and try again.

- **When:** Bulk hide, revoke or delete partly fails
- **Why:** Some catalogue removals failed; the rest applied
- **How to fix:** Check the error log, then retry just the unchanged proposals
- **Source:** includes/class-ceam-character-proposals.php

#### CEAM-CHAR-028 - Info - admin

**Message:** The catalogue character was in use, so it was archived instead of removed. / Its catalogue character was kept because it is in use. / A catalogue character was kept because it is in use.

- **When:** Revoke or delete succeeds but the character has references
- **Why:** In-use characters are never hard removed by proposal actions
- **How to fix:** No action; archive or keep is the safe outcome
- **Source:** includes/class-ceam-character-proposals.php

#### CEAM-CHAR-029 - Blocked - admin

**Message:** CSV file could not be read or its headers were invalid.

- **When:** Catalogue CSV import cannot read the file or match headers
- **Why:** Wrong file, wrong headers, or an unreadable upload
- **How to fix:** Export the catalogue first and copy its header row exactly
- **Source:** includes/class-ceam-catalogue-tools.php

#### CEAM-CHAR-030 - Blocked - admin

**Message:** The CSV file is larger than the 5 MB import limit. No records were imported.

- **When:** Catalogue CSV over 5 MB (same wording is used by the history import, which has its own code)
- **Why:** File too large
- **How to fix:** Split the file
- **Source:** includes/class-ceam-catalogue-tools.php

#### CEAM-CHAR-031 - Warning - admin

**Message:** Import results: [n] added, [n] updated, [n] skipped. The file had more than 5,000 rows; rows past the limit were counted as skipped and not imported.

- **When:** Catalogue import report when the 5,000-row cap bites
- **Why:** Rows past the cap were not read
- **How to fix:** Split the file and import the remainder
- **Source:** includes/class-ceam-catalogue-tools.php

#### CEAM-CHAR-032 - Info - admin

**Message:** The demo event already exists. No duplicate event was created.

- **When:** Demo creation finds the existing demo event
- **Why:** Demo creation is idempotent
- **How to fix:** Use the existing demo event
- **Source:** includes/class-ceam-catalogue-tools.php

#### CEAM-CHAR-033 - Warning - admin

**Message:** Permanently removes this archived character, [n] member claim(s) including personal character details, [n] slot rule(s), [n] inactive allocation(s) and [n] linked proposal(s). [n] imported history entr(ies) stay, unlinked from the character. Members and media are not deleted.

- **When:** Standing cleanup-delete warning on an archived character row with associations and no blocking allocations
- **Why:** Cleanup delete is permanent and removes more than the catalogue row
- **How to fix:** Read the counts before the two-step button; leave the character archived unless every association listed may go
- **Source:** includes/class-ceam-character-admin.php

### EVENT: Events, activities, questions and information

#### CEAM-EVENT-001 - Blocked - admin

**Message:** This event is archived and frozen, so it cannot be changed. Un-archive it first (Events screen - saving it with a different status), or turn off "Freeze archived events" in Settings.

- **When:** Shared frozen_message() refused a change to an archived event, its activities, questions, information, files, gallery or registrations
- **Why:** Freeze archived events is on
- **How to fix:** Un-archive by saving a different status, or turn the setting off deliberately; re-archive afterwards
- **Source:** includes/class-ceam-archive.php (frozen_message)

#### CEAM-EVENT-002 - Warning - admin

**Message:** This event is archived and frozen. The only change that can be saved is a different status, which un-archives it and unfreezes it.

- **When:** Standing warning on the frozen event edit screen
- **Why:** Same freeze, shown before you try
- **How to fix:** Change only the status if you mean to unfreeze it
- **Source:** includes/class-ceam-event-admin.php

#### CEAM-EVENT-003 - Blocked - admin

**Message:** The event could not be deleted because it has imported history entries attached. Imported history is never deleted by the event tools - individual entries can be removed on the History entries screen.

- **When:** Event delete finds history entries
- **Why:** History protection
- **How to fix:** Leave it, or remove entries one by one on History entries if truly intended
- **Source:** includes/class-ceam-event-admin.php

#### CEAM-EVENT-004 - Blocked - admin

**Message:** The event could not be deleted. Nothing was changed - please check the error log and try again.

- **When:** Event delete transaction fails
- **Why:** Database error
- **How to fix:** Check the error log and try again
- **Source:** includes/class-ceam-event-admin.php

#### CEAM-EVENT-005 - Blocked - admin

**Message:** The event dates were not changed because one or more activities would fall outside the new date range. Edit those activities first, then update the event dates.

- **When:** New event dates would strand activities
- **Why:** Activities must sit inside the event dates
- **How to fix:** Move or delete those activities first
- **Source:** includes/class-ceam-event-admin.php

#### CEAM-EVENT-006 - Blocked - admin

**Message:** The event was not changed to planned dates because it still has activities. Remove those activities first, then save the event again.

- **When:** Exact dates unknown ticked while activities exist
- **Why:** Planned events have no dates for activities to sit on
- **How to fix:** Remove the activities, or keep exact dates
- **Source:** includes/class-ceam-event-admin.php

#### CEAM-EVENT-007 - Blocked - admin

**Message:** The event was not changed to planned dates because it still has registrations or character allocations. Remove those records first, then save the event again.

- **When:** Planned conversion finds registrations or allocations
- **Why:** Real bookings would lose their dates
- **How to fix:** Keep the dates, or remove the records deliberately first
- **Source:** includes/class-ceam-event-admin.php

#### CEAM-EVENT-008 - Blocked - admin

**Message:** The event was not changed to planned dates because it has imported history entries attached. Imported history keeps its dated event.

- **When:** Planned conversion finds history
- **Why:** History keeps its dated event
- **How to fix:** No workaround in the event tools; leave it dated
- **Source:** includes/class-ceam-event-admin.php

#### CEAM-EVENT-009 - Blocked - admin

**Message:** The planned month was not a real month. Nothing was changed - choose a month and year, or leave it empty.

- **When:** Planned month fails validation on event save
- **Why:** Malformed month value
- **How to fix:** Pick a real month and year, or clear it
- **Source:** includes/class-ceam-event-admin.php

#### CEAM-EVENT-010 - Blocked - admin

**Message:** Character cards were not switched on: they only support an event starting on a Sunday and ending the following Monday, because the card IDs are defined for those days. Nothing was changed.

- **When:** Cards ticked on an event of the wrong shape
- **Why:** Card IDs are defined for Sunday and Monday only
- **How to fix:** Fix the dates if the event really is Sunday to Monday; otherwise cards cannot be used
- **Source:** includes/class-ceam-event-admin.php

#### CEAM-EVENT-011 - Blocked - admin

**Message:** The event could not be saved. Check the details and try again.

- **When:** Event save validation or write failure
- **Why:** Missing or invalid details, or a database error
- **How to fix:** Check name, dates and status; check the error log if it repeats
- **Source:** includes/class-ceam-event-admin.php

#### CEAM-EVENT-012 - Blocked - both

**Message:** Event not found. / Invalid event.

- **When:** Event ID or slug does not resolve, in admin handlers, reports export, or the public event page
- **Why:** Deleted event, stale link, or an event not visible to the viewer (planned and draft events are never public)
- **How to fix:** Check the event still exists and its status; do not share planned-event addresses publicly
- **Source:** includes/class-ceam-event-admin.php; includes/class-ceam-public.php; class-ceam-reports.php; class-ceam-event-files.php; class-ceam-event-gallery.php; class-ceam-event-info.php; class-ceam-event-fields-admin.php

#### CEAM-EVENT-013 - Blocked - admin

**Message:** That event could not be found, so there is nothing to duplicate.

- **When:** Duplicate screen given a missing source event
- **Why:** Source deleted or stale link
- **How to fix:** Start again from the events list
- **Source:** includes/class-ceam-event-admin.php (duplicate)

#### CEAM-EVENT-014 - Blocked - admin

**Message:** Give the copy an event name of no more than 200 characters. Nothing was copied.

- **When:** Duplicate name empty or over 200 characters
- **Why:** Name validation
- **How to fix:** Shorten the name
- **Source:** includes/class-ceam-event-admin.php

#### CEAM-EVENT-015 - Blocked - admin

**Message:** Choose a real new start date for the copy. Nothing was copied.

- **When:** Duplicate start date missing or unreal
- **Why:** Date validation
- **How to fix:** Pick a real start date
- **Source:** includes/class-ceam-event-admin.php

#### CEAM-EVENT-016 - Blocked - admin

**Message:** The planned month was not a real month. Nothing was copied - choose a month and year, or leave it empty.

- **When:** Planned month invalid on duplicate
- **Why:** Malformed month
- **How to fix:** Pick a real month or clear it
- **Source:** includes/class-ceam-event-admin.php

#### CEAM-EVENT-017 - Blocked - admin

**Message:** The source event carries a date or linked record the plugin cannot copy safely, for example an activity outside the event dates or a rule pointing at a character that no longer exists. Nothing was copied - check the source event and its activities, then try again.

- **When:** Duplicate pre-flight finds unsafe source data
- **Why:** Copying would carry broken links or impossible dates
- **How to fix:** Fix the source activities and rules, then duplicate again
- **Source:** includes/class-ceam-event-admin.php

#### CEAM-EVENT-018 - Blocked - admin

**Message:** The event could not be duplicated. Nothing was copied - please check the error log and try again.

- **When:** Duplicate transaction fails
- **Why:** Database error
- **How to fix:** Check the error log; nothing was copied, so retrying is safe
- **Source:** includes/class-ceam-event-admin.php

#### CEAM-EVENT-019 - Warning - admin

**Message:** This event has no dates yet. Activities need a date, so set the event dates before adding activities.

- **When:** Standing warning on the activities screen for a planned event
- **Why:** Planned event
- **How to fix:** Set exact dates first
- **Source:** includes/class-ceam-slot-admin.php

#### CEAM-EVENT-020 - Blocked - admin

**Message:** The activity was not saved: this event has no dates yet. Set the event dates first, then add activities.

- **When:** Activity save on an undated event
- **Why:** Planned event
- **How to fix:** Set exact dates first
- **Source:** includes/class-ceam-slot-admin.php

#### CEAM-EVENT-021 - Blocked - admin

**Message:** Enter an activity name.

- **When:** Activity name empty
- **Why:** Required field
- **How to fix:** Name the activity
- **Source:** includes/class-ceam-slot-admin.php

#### CEAM-EVENT-022 - Blocked - admin

**Message:** Enter a valid activity date. Use the date picker, or type the date as day-month-year, for example 29-08-2027.

- **When:** Activity date unparseable
- **Why:** Typed date in the wrong shape
- **How to fix:** Use the picker or DD-MM-YYYY
- **Source:** includes/class-ceam-slot-admin.php

#### CEAM-EVENT-023 - Blocked - admin

**Message:** The activity date must fall within the event start and end dates.

- **When:** Activity date outside the event
- **Why:** Date range guard
- **How to fix:** Move the activity or widen the event dates
- **Source:** includes/class-ceam-slot-admin.php

#### CEAM-EVENT-024 - Blocked - admin

**Message:** Check the activity start and end times. Use the 24-hour clock, for example 09:00, or leave both blank.

- **When:** Activity times malformed or half given
- **Why:** Time validation
- **How to fix:** Use 24-hour HH:MM for both, or neither
- **Source:** includes/class-ceam-slot-admin.php

#### CEAM-EVENT-025 - Blocked - admin

**Message:** The activity end time must be later than its start time.

- **When:** End time at or before start
- **Why:** Time order guard
- **How to fix:** Correct the times
- **Source:** includes/class-ceam-slot-admin.php

#### CEAM-EVENT-026 - Blocked - admin

**Message:** Choose a valid activity status.

- **When:** Status not in the allowed list
- **Why:** Tampered or stale form
- **How to fix:** Reload and pick a status
- **Source:** includes/class-ceam-slot-admin.php

#### CEAM-EVENT-027 - Blocked - admin

**Message:** The date was not changed. At least one member already has a different character allocated on the new date. Resolve those registrations first, then retry.

- **When:** Moving an activity date would clash with daily character allocations
- **Why:** One character per member per date
- **How to fix:** Resolve those registrations first, then move the activity
- **Source:** includes/class-ceam-slot-admin.php

#### CEAM-EVENT-028 - Blocked - admin

**Message:** The activity could not be saved or deleted because of a database or record error.

- **When:** Activity save or delete write fails
- **Why:** Database or missing record
- **How to fix:** Reload; check the error log if it repeats
- **Source:** includes/class-ceam-slot-admin.php

#### CEAM-EVENT-029 - Blocked - admin

**Message:** The activity order was not changed because this date has changed since the page was loaded. The activities below show the current order; please try again. (AJAX variant ends: Reload the page and try again.)

- **When:** Reorder fingerprint for that date no longer matches
- **Why:** Another admin, or another tab, changed the list
- **How to fix:** Reload and reorder from the current list
- **Source:** includes/class-ceam-slot-admin.php

#### CEAM-EVENT-030 - Blocked - admin

**Message:** The activity order was not changed: this event has no dates yet. Set the event dates first.

- **When:** Reorder on an undated event
- **Why:** Planned event
- **How to fix:** Set dates first
- **Source:** includes/class-ceam-slot-admin.php

#### CEAM-EVENT-031 - Blocked - admin

**Message:** The activity order was not changed because the event or activity list could not be verified, or because of a database error. (shorter variant omits the database clause)

- **When:** Reorder scope cannot be verified, or the write fails
- **Why:** Stale or tampered list, or a database error
- **How to fix:** Reload the activities screen and try again
- **Source:** includes/class-ceam-slot-admin.php

#### CEAM-EVENT-032 - Blocked - admin

**Message:** Enter a valid question and answer type.

- **When:** Registration question label empty or type invalid
- **Why:** Validation
- **How to fix:** Give the question a label and a real answer type
- **Source:** includes/class-ceam-event-fields-admin.php

#### CEAM-EVENT-033 - Blocked - admin

**Message:** Add at least one dropdown option.

- **When:** Dropdown question saved with no options
- **Why:** Empty options box
- **How to fix:** Enter one option per line
- **Source:** includes/class-ceam-event-fields-admin.php

#### CEAM-EVENT-034 - Blocked - admin

**Message:** Question not found for this event.

- **When:** Question ID does not belong to the event
- **Why:** Deleted, or the event picker changed
- **How to fix:** Reload the questions screen for the right event
- **Source:** includes/class-ceam-event-fields-admin.php

#### CEAM-EVENT-035 - Blocked - admin

**Message:** The question could not be saved.

- **When:** Question write fails
- **Why:** Database error
- **How to fix:** Check the error log and try again
- **Source:** includes/class-ceam-event-fields-admin.php

#### CEAM-EVENT-036 - Blocked - admin

**Message:** The question was not deleted and nothing was changed. Only an inactive question on an event that is not archived or frozen can be deleted.

- **When:** Question delete guard fails
- **Why:** Question still active, or the event is archived or frozen
- **How to fix:** Deactivate it first; archived events keep their questions
- **Source:** includes/class-ceam-event-fields-admin.php

#### CEAM-EVENT-037 - Blocked - admin

**Message:** The question could not be deleted. Nothing was changed.

- **When:** Question delete transaction fails
- **Why:** Database error
- **How to fix:** Check the error log and try again
- **Source:** includes/class-ceam-event-fields-admin.php

#### CEAM-EVENT-038 - Blocked - admin

**Message:** The questions for this event have changed since this page was loaded, so the order was not saved. Reload the page and try again.

- **When:** Question reorder fingerprint mismatch
- **Why:** List changed under you
- **How to fix:** Reload and reorder again
- **Source:** includes/class-ceam-event-fields-admin.php (stale_message)

#### CEAM-EVENT-039 - Blocked - admin

**Message:** Enter a label and choose a valid type and default access. Nothing was changed.

- **When:** Information field validation fails
- **Why:** Empty label or invalid type or access
- **How to fix:** Complete the field properly
- **Source:** includes/class-ceam-event-info.php

#### CEAM-EVENT-040 - Blocked - admin

**Message:** That information field no longer exists. Nothing was changed.

- **When:** Information field deleted before the save
- **Why:** Stale page
- **How to fix:** Reload Event information
- **Source:** includes/class-ceam-event-info.php

#### CEAM-EVENT-041 - Blocked - admin

**Message:** The field type cannot be changed while events already have values for it. Nothing was changed - clear those values first, or add a new field. (standing variant: Events already have [n] value(s) for this field, so its type cannot be changed.)

- **When:** Type change attempted with values stored
- **Why:** Existing values would not fit the new type
- **How to fix:** Clear the values, or add a new field and retire the old one
- **Source:** includes/class-ceam-event-info.php

#### CEAM-EVENT-042 - Blocked - admin

**Message:** The field was not deleted and nothing was changed. Only an inactive field can be deleted.

- **When:** Information field delete guard
- **Why:** Field still active
- **How to fix:** Deactivate it first
- **Source:** includes/class-ceam-event-info.php

#### CEAM-EVENT-043 - Blocked - admin

**Message:** A time was not a real time. Nothing was changed - enter times as HH:MM, or leave them empty.

- **When:** Time information value invalid
- **Why:** Malformed time
- **How to fix:** Use HH:MM or leave empty
- **Source:** includes/class-ceam-event-info.php

#### CEAM-EVENT-044 - Blocked - admin

**Message:** The information fields have changed since this page was loaded, so the order was not saved. Reload the page and try again.

- **When:** Information field reorder fingerprint mismatch
- **Why:** List changed under you
- **How to fix:** Reload and reorder again
- **Source:** includes/class-ceam-event-info.php (stale_message)

#### CEAM-EVENT-045 - Blocked - admin

**Message:** The change could not be saved. Nothing was changed - please check the error log and try again.

- **When:** Event information field or values write fails
- **Why:** Database error
- **How to fix:** Check the error log and try again
- **Source:** includes/class-ceam-event-info.php

#### CEAM-EVENT-046 - Blocked - admin

**Message:** The character choices lock was not saved. It must be a real date and time, after registration opens and no later than registration closes where those times are set. Nothing was changed.

- **When:** Character choices lock is not a real datetime, is at or before registration opens, or is after registration closes on a dated event save (0.74.0)
- **Why:** A lock at or before opening leaves no interval to choose in, and one after closing would never be reached by the member form
- **How to fix:** Leave it empty to lock at registration close, or set a real time after opening and no later than closing. A past lock inside that window is allowed and locks choices now
- **Source:** includes/class-ceam-event-admin.php

### REG: Registrations, withdrawal and voting

#### CEAM-REG-001 - Blocked - member

**Message:** Your membership is currently inactive, so you cannot register for events. Please contact an administrator if this is wrong. (submit variant: Your membership is currently inactive, so this registration was not saved.)

- **When:** Inactive member opens or submits registration
- **Why:** Admin marked the member inactive
- **How to fix:** Mark them active on the Members screen if that was wrong
- **Source:** includes/class-ceam-public.php

#### CEAM-REG-002 - Blocked - member

**Message:** Event registration is for Cosplay Allstars members. Your account does not hold the CA Member role yet - once an administrator has approved your membership you will be able to register for events here. (submit variant ends: so this registration was not saved.)

- **When:** Logged-in non-member registers
- **Why:** Not approved yet
- **How to fix:** Approve them on Member onboarding
- **Source:** includes/class-ceam-public.php
- **Status:** active: the normal page-load prompt for an account without the CA Member role yet is uncoded since 0.54.1; the code is shown only when a registration submission is refused

#### CEAM-REG-003 - Info - member

**Message:** There are no events currently open for registration. / Registration opens on [date]. / Registration closed on [date]. / Registration is not currently open for this event.

- **When:** No open events, the registration window has not opened yet, or the event window or status is closed
- **Why:** Dates, status or registration window
- **How to fix:** Check the event status and registration opening and closing dates
- **Source:** includes/class-ceam-public.php
- **Status:** retired in 0.54.1: not displayed; the normal message is shown without a fault code, and the number is never reused

#### CEAM-REG-004 - Warning - member

**Message:** No activities have been published for this event yet, so registration is not available.

- **When:** Open event with no active activities
- **Why:** Admin opened the event before adding activities
- **How to fix:** Add active activities, or close the event until they exist
- **Source:** includes/class-ceam-public.php
- **Status:** retired in 0.54.1: not displayed; the normal message is shown without a fault code, and the number is never reused

#### CEAM-REG-005 - Blocked - member

**Message:** Select at least one event before saving.

- **When:** Registration submitted with no event selected
- **Why:** Empty submission
- **How to fix:** Tick an event
- **Source:** includes/class-ceam-public.php

#### CEAM-REG-006 - Blocked - member

**Message:** One of the selected events is no longer open for registration. No changes have been saved.

- **When:** Event closed or changed status between page load and save
- **Why:** Stale page or a just-closed event
- **How to fix:** Reload; reopen the event only if registrations should still be taken
- **Source:** includes/class-ceam-public.php

#### CEAM-REG-007 - Blocked - member

**Message:** One of the selected events has no dates yet, so registration is not open for it. No changes have been saved.

- **When:** Undated planned event submitted
- **Why:** Planned events take votes, not registrations
- **How to fix:** Set exact dates when known; until then members vote
- **Source:** includes/class-ceam-public.php

#### CEAM-REG-008 - Blocked - member

**Message:** Select at least one attendance activity for each event you selected.

- **When:** Event selected with no activity
- **Why:** Incomplete form
- **How to fix:** Tick at least one activity per event
- **Source:** includes/class-ceam-public.php

#### CEAM-REG-009 - Blocked - member

**Message:** One or more selected attendance activities are no longer available. No changes have been saved.

- **When:** Activity deleted or deactivated since page load
- **Why:** Stale page
- **How to fix:** Reload and choose from the current activities
- **Source:** includes/class-ceam-public.php

#### CEAM-REG-010 - Blocked - member

**Message:** Please answer the required question: [question]

- **When:** Required registration question empty, or a required tick box unticked
- **Why:** Mandatory question
- **How to fix:** Answer it; admins can un-require it on the questions screen
- **Source:** includes/class-ceam-public.php

#### CEAM-REG-011 - Blocked - member

**Message:** Invalid event question answer.

- **When:** Dropdown or yes/no answer not among the allowed values
- **Why:** Options changed since page load, or a tampered form
- **How to fix:** Reload the form and answer again
- **Source:** includes/class-ceam-public.php

#### CEAM-REG-012 - Blocked - member

**Message:** Choose one character for every date on which you are attending.

- **When:** Character missing for an attended date (staff registrations are exempt)
- **Why:** Incomplete form
- **How to fix:** Choose a character per date, or register as staff
- **Source:** includes/class-ceam-public.php

#### CEAM-REG-013 - Blocked - member

**Message:** One of the selected characters is no longer available. No changes have been saved.

- **When:** Character archived or deleted since page load
- **Why:** Stale page
- **How to fix:** Reload and choose an active character
- **Source:** includes/class-ceam-public.php

#### CEAM-REG-014 - Blocked - member

**Message:** One of the selected characters is reserved for another member. Choose another character. No changes have been saved.

- **When:** Reserved character submitted by someone other than the assigned member
- **Why:** Reservation guard; existing claims are untouched
- **How to fix:** Choose another character; admins can still allocate manually or change the assignment
- **Source:** includes/class-ceam-public.php

#### CEAM-REG-015 - Blocked - member

**Message:** The selected character is not available for one of the activities you selected. Review your character and activities.

- **When:** Slot rule hides the character for a selected activity
- **Why:** Hidden rule
- **How to fix:** Change character or activities; check the activity rules if the hiding was unintended
- **Source:** includes/class-ceam-public.php

#### CEAM-REG-016 - Serious - member

**Message:** A character allocation rule is incorrectly configured. Please contact an administrator.

- **When:** Capped rule resolves to a limit below 1
- **Why:** Broken catalogue or slot rule data
- **How to fix:** Fix the cap in the catalogue or the activity rule; this one is always an admin job
- **Source:** includes/class-ceam-public.php

#### CEAM-REG-017 - Blocked - member

**Message:** That character has reached its allocation limit for one of the activities you selected. Choose another character or change your activities.

- **When:** Single or capped limit already filled for an activity
- **Why:** Someone else took the last place
- **How to fix:** Choose another character, or an admin raises the cap or adds an entry
- **Source:** includes/class-ceam-public.php

#### CEAM-REG-018 - Blocked - member

**Message:** A costume photo could not be uploaded. Use a JPG, PNG or WebP image no larger than 5 MB. No changes have been saved.

- **When:** Costume photo rejected (WP_Error ceam_costume_upload); whole save refused
- **Why:** Image rules; note nothing at all saved
- **How to fix:** Fix the photo and submit the whole registration again
- **Source:** includes/class-ceam-public.php

#### CEAM-REG-019 - Serious - member

**Message:** The registration could not be created. No changes have been saved.

- **When:** Registration insert fails inside the transaction
- **Why:** Database error
- **How to fix:** Try again; check the error log if it repeats
- **Source:** includes/class-ceam-public.php

#### CEAM-REG-020 - Serious - member

**Message:** Event question responses could not be saved.

- **When:** Field response write fails
- **Why:** Database error
- **How to fix:** Check the error log; have the member resubmit
- **Source:** includes/class-ceam-public.php

#### CEAM-REG-021 - Serious - member

**Message:** Attendance activities could not be saved. No changes have been saved.

- **When:** Registration slot write fails
- **Why:** Database error
- **How to fix:** Check the error log; resubmit
- **Source:** includes/class-ceam-public.php

#### CEAM-REG-022 - Serious - member

**Message:** Daily character allocations could not be saved. No changes have been saved.

- **When:** Daily allocation write fails
- **Why:** Database error
- **How to fix:** Check the error log; resubmit
- **Source:** includes/class-ceam-public.php

#### CEAM-REG-023 - Blocked - member

**Message:** The registration could not be processed.

- **When:** AJAX registration request rejected before handling, or the JS fallback when no server message arrives
- **Why:** Bad request, logged out mid-save, or a broken response
- **How to fix:** Reload, check the member is still logged in, submit again
- **Source:** includes/class-ceam-public.php; assets/js/ceam-public.js

#### CEAM-REG-024 - Blocked - member

**Message:** The registration request failed. Please try again. (browser alert)

- **When:** Registration fetch itself fails: network or server error with no JSON
- **Why:** Connection dropped or a server 500
- **How to fix:** Check whether the registration actually saved before resubmitting; check the error log for a 500
- **Source:** assets/js/ceam-public.js

#### CEAM-REG-025 - Blocked - member

**Message:** This event has started, so you can no longer withdraw online. Please contact an administrator if you need to withdraw.

- **When:** Withdrawal attempted or offered after the event start
- **Why:** Online withdrawal closes at the start
- **How to fix:** Admin withdraws them on the Registrations screen
- **Source:** includes/class-ceam-registration-views.php
- **Status:** active: the standing withdraw-closed line on My Event Registrations is uncoded since 0.54.1; the code is shown only when a withdrawal attempt is refused as too late

#### CEAM-REG-026 - Blocked - member

**Message:** Your withdrawal could not be completed. Please try again or contact an administrator.

- **When:** Member withdrawal write fails
- **Why:** Database error
- **How to fix:** Admin checks the registration and the error log
- **Source:** includes/class-ceam-registration-views.php

#### CEAM-REG-027 - Blocked - member

**Message:** Voting is unavailable at the moment. Please try again later.

- **When:** Vote handler cannot run, database not ready included
- **Why:** Site or database problem
- **How to fix:** Check the dashboard database state
- **Source:** includes/class-ceam-public.php

#### CEAM-REG-028 - Blocked - member

**Message:** That event cannot be voted on - voting is only open while an event has no dates.

- **When:** Vote on a dated or missing event
- **Why:** Dates were set since the page loaded
- **How to fix:** Members register instead, once it opens
- **Source:** includes/class-ceam-public.php

#### CEAM-REG-029 - Info - member

**Message:** You have already said you would come to this event.

- **When:** Second vote from the same member
- **Why:** One vote per member
- **How to fix:** Nothing to do
- **Source:** includes/class-ceam-public.php

#### CEAM-REG-030 - Blocked - member

**Message:** That vote did not look right. Please try again. / Your vote could not be saved. Please try again.

- **When:** Vote value invalid, or the vote write fails
- **Why:** Stale or tampered form, or a database error
- **How to fix:** Reload and vote again
- **Source:** includes/class-ceam-public.php

#### CEAM-REG-031 - Blocked - admin

**Message:** That registration is not awaiting approval.

- **When:** Approve pressed on a registration not pending
- **Why:** Already decided or stale page
- **How to fix:** Reload the registrations list
- **Source:** includes/class-ceam-registration-admin.php

#### CEAM-REG-032 - Blocked - admin

**Message:** That registration has no attendance activities to approve. Open it and add some first.

- **When:** Pending registration with no activities
- **Why:** Incomplete record
- **How to fix:** Open it and add activities, then approve
- **Source:** includes/class-ceam-registration-admin.php

#### CEAM-REG-033 - Blocked - admin

**Message:** That registration has no character selected for every date. Open it and choose characters before approving.

- **When:** Pending character registration missing a daily character
- **Why:** Incomplete record
- **How to fix:** Choose characters, or make it staff
- **Source:** includes/class-ceam-registration-admin.php

#### CEAM-REG-034 - Blocked - admin

**Message:** That registration could not be approved because a character has reached its allocation limit for an activity. Open it and change the character or activities first.

- **When:** Capacity filled while the registration waited
- **Why:** First come, first served at approval
- **How to fix:** Change the character or activities, or raise the cap deliberately
- **Source:** includes/class-ceam-registration-admin.php

#### CEAM-REG-035 - Blocked - admin

**Message:** That registration belongs to an archived event, which is frozen. Un-archive the event before changing its registrations. (delete variant: ... before deleting its registrations.)

- **When:** Approve or delete on a frozen event
- **Why:** Freeze guard, registration wording
- **How to fix:** Un-archive the event first
- **Source:** includes/class-ceam-registration-admin.php

#### CEAM-REG-036 - Blocked - admin

**Message:** That registration could not be approved.

- **When:** Approval fails for a reason with no specific key
- **Why:** Database error, most likely
- **How to fix:** Check the error log and the registration itself
- **Source:** includes/class-ceam-registration-admin.php

#### CEAM-REG-037 - Blocked - admin

**Message:** The registration could not be deleted. Nothing was changed - please check the error log and try again.

- **When:** Registration delete transaction fails
- **Why:** Database error
- **How to fix:** Check the error log and try again
- **Source:** includes/class-ceam-registration-admin.php

#### CEAM-REG-038 - Blocked - admin

**Message:** Registration not found.

- **When:** Registration ID does not resolve
- **Why:** Deleted or stale link
- **How to fix:** Return to the registrations list
- **Source:** includes/class-ceam-registration-admin.php

#### CEAM-REG-039 - Blocked - admin

**Message:** Select a valid member and event.

- **When:** Admin registration save with a missing user, event or registration
- **Why:** Picker left empty or records deleted
- **How to fix:** Reselect member and event
- **Source:** includes/class-ceam-registration-admin.php

#### CEAM-REG-040 - Blocked - admin

**Message:** This member already has a registration for that event.

- **When:** Admin add duplicates an existing registration
- **Why:** One registration per member per event
- **How to fix:** Edit the existing registration
- **Source:** includes/class-ceam-registration-admin.php

#### CEAM-REG-041 - Blocked - admin

**Message:** Invalid activity selection.

- **When:** Submitted activity IDs do not all belong to the event
- **Why:** Typed IDs wrong on the add form, or activities deleted
- **How to fix:** Check the activity IDs against the event
- **Source:** includes/class-ceam-registration-admin.php

#### CEAM-REG-042 - Blocked - admin

**Message:** An inactive activity cannot be selected.

- **When:** Admin save includes an inactive activity
- **Why:** Activity deactivated
- **How to fix:** Reactivate it or drop it from the registration
- **Source:** includes/class-ceam-registration-admin.php

#### CEAM-REG-043 - Blocked - admin

**Message:** A confirmed registration must include at least one active activity. (form variant: Select at least one activity.)

- **When:** Confirmed admin registration with no activities
- **Why:** Incomplete record
- **How to fix:** Add an active activity, or change the status
- **Source:** includes/class-ceam-registration-admin.php

#### CEAM-REG-044 - Blocked - admin

**Message:** Choose an active character for every selected date.

- **When:** Admin allocation check finds a missing or inactive character
- **Why:** Character archived or not chosen
- **How to fix:** Pick an active character per date
- **Source:** includes/class-ceam-registration-admin.php (check_character_allocations)

#### CEAM-REG-045 - Blocked - admin

**Message:** That character is hidden for a selected activity.

- **When:** Hidden slot rule in the admin allocation check
- **Why:** Rule hides the character there
- **How to fix:** Change character, activities or the rule
- **Source:** includes/class-ceam-registration-admin.php

#### CEAM-REG-046 - Blocked - admin

**Message:** Character capacity has been reached for an activity.

- **When:** Admin allocation check finds the cap filled
- **Why:** Cap filled by other registrations
- **How to fix:** Change character or raise the cap deliberately
- **Source:** includes/class-ceam-registration-admin.php

#### CEAM-REG-047 - Serious - admin

**Message:** Could not create registration.

- **When:** Admin registration insert fails
- **Why:** Database error
- **How to fix:** Check the error log
- **Source:** includes/class-ceam-registration-admin.php

#### CEAM-REG-048 - Serious - admin

**Message:** Withdrawal failed.

- **When:** Admin withdrawal transaction fails and rolls back
- **Why:** Database error
- **How to fix:** Check the error log; the registration is unchanged
- **Source:** includes/class-ceam-registration-admin.php

#### CEAM-REG-049 - Warning - admin

**Message:** Permanently delete this registration, together with its activity attendance, character allocations and question responses. The member and the event are not affected. This cannot be undone.

- **When:** Registration delete section on the admin registration screen
- **Why:** Hard delete, unlike withdrawal
- **How to fix:** Withdraw instead if the record may ever be needed
- **Source:** includes/class-ceam-registration-admin.php

#### CEAM-REG-050 - Blocked - logged-in user

**Message:** Planned events and voting are for active CA Members only.

- **When:** A vote is posted by a logged-in account that CEAM_Public::user_can_register() refuses: not an administrator, and either without the CA Member role or marked inactive (0.54.0)
- **Why:** Planned events can carry the member-safe summary of a private appearance enquiry, so voting is no longer open to any logged-in account
- **How to fix:** Nothing was saved and the message names no event. Approve the member, or mark them active, if they should be voting; dated events are unchanged and still visible to any logged-in account
- **Source:** includes/class-ceam-public.php

#### CEAM-REG-051 - Blocked - member

**Message:** Character choices locked at [date and time], so that change cannot be made online. No changes have been saved. Contact an administrator if your character must change.

- **When:** A non-administrator saves at or after the effective character lock and a live registration changes role, or a live character registration changes its still-active activities or its character for an attended date (0.74.0)
- **Why:** Allocation is per activity, so a late role, activity or character change could grab or free a Single or Capped place
- **How to fix:** Nothing was saved. The member can still update questions, notes and costume photos with the saved choice, withdraw before the event starts, or ask an administrator to override the lock
- **Source:** includes/class-ceam-public.php

#### CEAM-REG-052 - Blocked - member

**Message:** Character choices locked at [date and time], so a character registration cannot be started or restarted online. You can still register as staff while registration is open, or contact an administrator. No changes have been saved.

- **When:** A non-administrator with no live registration, a withdrawn registration included, tries to save as a character at or after the effective character lock (0.74.0)
- **Why:** A late new request could take a place freed by a withdrawal, and withdrawal followed by re-registering must not change character
- **How to fix:** Nothing was saved. Register as staff while registration is open, or an administrator can add or restore a character registration deliberately
- **Source:** includes/class-ceam-public.php

### CARD: Character cards

#### CEAM-CARD-001 - Info - admin

**Message:** No event has character cards switched on. Tick Character cards on a Sunday to Monday event first.

- **When:** Cards screen with no enabled event
- **Why:** Cards are off per event by default
- **How to fix:** Tick Character cards on the Sunday to Monday event
- **Source:** includes/class-ceam-character-cards.php

#### CEAM-CARD-002 - Blocked - admin

**Message:** Character cards only support an event starting on a Sunday and ending the following Monday.

- **When:** Enabled event no longer has the Sunday to Monday shape
- **Why:** Dates changed after cards were switched on
- **How to fix:** Restore the dates or switch cards off
- **Source:** includes/class-ceam-character-cards.php

#### CEAM-CARD-003 - Warning - both

**Message:** No real member photo yet. (card tile: Missing photo; member variant: (add a costume or personal character photo to make this card))

- **When:** No usable costume photo for the date and no personal character photo
- **Why:** Catalogue and awaiting images never count for print
- **How to fix:** Member adds a costume photo to the registration or a personal character photo
- **Source:** includes/class-ceam-character-cards.php
- **Status:** active: the member add-a-photo hint is uncoded since 0.54.1; the code is shown only on the administrator missing-photo warnings (the stored card warning also reaches the export manifest)

#### CEAM-CARD-004 - Warning - admin

**Message:** Photo is too small to print.

- **When:** Photo would need scaling beyond 3.5 times to fill the 654 by 482 frame; treated as missing
- **Why:** Tiny source image
- **How to fix:** Get a larger original from the member
- **Source:** includes/class-ceam-character-cards.php

#### CEAM-CARD-005 - Warning - admin

**Message:** Low resolution for the card frame; it will print, but a larger photo would be sharper.

- **When:** Photo must be scaled up, but within the allowed factor
- **Why:** Small but usable photo
- **How to fix:** Accept it, or ask for a larger photo before printing
- **Source:** includes/class-ceam-character-cards.php

#### CEAM-CARD-006 - Warning - admin

**Message:** Character name is very long and was shrunk below the design size.

- **When:** Fitted name size falls below the design minimum during rendering
- **Why:** Very long character or personal name
- **How to fix:** Shorten the personal character name if it looks poor on the proof
- **Source:** includes/class-ceam-character-cards.php

#### CEAM-CARD-007 - Info - admin

**Message:** Not generated / [n] active cards: [n] ready, [n] low resolution, [n] missing a usable photo, [n] generated and current. Staff, pending and withdrawn registrations have no active card.

- **When:** Card not yet rendered or no longer current after data, photo or crop changes
- **Why:** Fingerprint changed or batch not run
- **How to fix:** Generate the next batch, repeatedly, until none say Not generated
- **Source:** includes/class-ceam-character-cards.php

#### CEAM-CARD-008 - Blocked - admin

**Message:** The ZIP was not made because photo-ready cards still need generating. Generate every batch first, so an incomplete print set can never look complete.

- **When:** Export while a photo-ready card is not current
- **Why:** Deliberate completeness guard; missing-photo cards go in the manifest only
- **How to fix:** Generate every batch, then export again
- **Source:** includes/class-ceam-character-cards.php

#### CEAM-CARD-009 - Serious - admin

**Message:** That card action could not be completed. Check GD, the photo and the error log.

- **When:** Batch render, crop regenerate or ZIP export fails (GD, assets, photo, storage or ZIP)
- **Why:** Host image library, unreadable photo, or unwritable storage
- **How to fix:** Check GD and the error log, test one card, check uploads permissions
- **Source:** includes/class-ceam-character-cards.php

#### CEAM-CARD-010 - Blocked - both

**Message:** Card not found.

- **When:** Crop on a missing or inactive card; file request for a missing, superseded, switched-off, missing-photo or someone else's card (404)
- **Why:** Old link, changed character, cards switched off, or not the owner; one code so it leaks nothing
- **How to fix:** Go through the current cards screen or My Event Registrations link
- **Source:** includes/class-ceam-character-cards.php (save_crop, serve_file)

### MAIL: Email and the mail log

#### CEAM-MAIL-001 - Serious - admin

**Message:** The test email could not be sent - wp_mail() reported failure. Check the Mail log for the entry, and the site's mail setup.

- **When:** Settings test email: wp_mail() returns false
- **Why:** Site mail transport, not CEAM wording or lists
- **How to fix:** Check the Mail log entry, then the SMTP or host mail setup
- **Source:** includes/class-ceam-admin.php

#### CEAM-MAIL-002 - Serious - admin

**Message:** wp_mail() returned false - WordPress could not hand the message to the mail system.

- **When:** Mail log detail on any failed send
- **Why:** Transport refused the message
- **How to fix:** Fix mail transport first; resend manually where the screen allows it
- **Source:** includes/class-ceam-mail.php (send)

#### CEAM-MAIL-003 - Warning - admin

**Message:** No valid recipient email address.

- **When:** Mail log skipped entry: address empty or invalid
- **Why:** Bad account or history email
- **How to fix:** Correct the address; the send was skipped, not attempted
- **Source:** includes/class-ceam-mail.php (send)

#### CEAM-MAIL-004 - Warning - admin

**Message:** Recipient account no longer exists.

- **When:** Mail log skipped entry: user ID has no account
- **Why:** Registration outlived its member
- **How to fix:** No resend possible; tidy the orphan record if appropriate
- **Source:** includes/class-ceam-mail.php (send_to_user)

#### CEAM-MAIL-005 - Blocked - admin

**Message:** The mailshot was not sent: there are no CA Members to send it to (there are no CA Members yet, or every member has opted out of announcement emails). Nothing was sent.

- **When:** Event mailshot recipient list empty
- **Why:** No members, or all opted out
- **How to fix:** Check membership and opt-outs; never override opt-outs
- **Source:** includes/class-ceam-event-admin.php

#### CEAM-MAIL-006 - Blocked - admin

**Message:** The mailshot could not be sent because the event could not be found. Nothing was sent.

- **When:** Mailshot event deleted before sending
- **Why:** Stale events list
- **How to fix:** Reload the events list
- **Source:** includes/class-ceam-event-admin.php

#### CEAM-MAIL-007 - Serious - admin

**Message:** The test mailshot could not be sent - wp_mail() reported failure. Check the Mail log for the entry, and the site's mail setup.

- **When:** Test mailshot to the admin recipient fails
- **Why:** Mail transport
- **How to fix:** Fix transport before any real mailshot
- **Source:** includes/class-ceam-event-admin.php

#### CEAM-MAIL-008 - Blocked - admin

**Message:** The announcement was not sent. Enter a subject and a message, and check that announcement emails are switched on in Settings.

- **When:** Announcement subject or body empty, or announcements off
- **Why:** Incomplete form or setting off
- **How to fix:** Complete both fields and check Settings, Notifications
- **Source:** includes/class-ceam-mail.php

#### CEAM-MAIL-009 - Warning - admin

**Message:** Announcement emails are switched off in Settings (Notifications), so this form cannot send. Turn them on there first.

- **When:** Standing warning on the announcements screen
- **Why:** Setting off
- **How to fix:** Turn announcements on in Settings if intended
- **Source:** includes/class-ceam-mail.php

#### CEAM-MAIL-010 - Blocked - admin

**Message:** That template could not be found, so nothing was changed.

- **When:** Email template save or reset with an unknown template key
- **Why:** Stale or tampered template picker
- **How to fix:** Reload Email templates and pick again
- **Source:** includes/class-ceam-mail.php

#### CEAM-MAIL-011 - Info - admin

**Message:** Nobody is waiting for an invitation: everyone in the history with an email address already has an account, or has no email address stored. An email address can be added to an entry on the History entries screen.

- **When:** Past-participant recipient list empty
- **Why:** Everyone matched, or no stored emails
- **How to fix:** Add emails on History entries only where you legitimately hold them
- **Source:** includes/class-ceam-mail.php

#### CEAM-MAIL-012 - Serious - admin

**Message:** The bulk email could not be queued, so nothing was sent. CEAM never falls back to sending a list all at once. Check the database and the error log, then try again.

- **When:** A bulk campaign or its queue rows could not be written, or the queue tables are not ready
- **Why:** Database upgrade unfinished or a database failure
- **How to fix:** Check the Event Attendees dashboard database state and the PHP error log, then start the bulk send again. Nothing was emailed and no half campaign was kept
- **Source:** includes/class-ceam-mail.php (queue_campaign)

#### CEAM-MAIL-013 - Blocked - admin

**Message:** That rejected list is too large to check safely: at most 500 addresses and 20,000 characters at a time. Nothing was changed or emailed. Split the list and preview each part.

- **When:** Rejected past participant paste over 500 addresses or 20,000 characters
- **Why:** A whole mailbox export pasted at once
- **How to fix:** Split the host list, preview each part and read the matched counts before confirming
- **Source:** includes/class-ceam-mail.php

#### CEAM-MAIL-014 - Blocked - admin

**Message:** That mail queue change could not be made. The campaign or row may have moved on since this screen was loaded, so reload and read its state again.

- **When:** Pause, resume, cancel, delete or a stuck row decision no longer matches the stored state
- **Why:** Stale Mail queue screen, or a batch ran in between
- **How to fix:** Reload the Mail queue and act on the state shown now. A sending row cannot be called back
- **Source:** includes/class-ceam-mail.php

### HIST: History and the historical import

#### CEAM-HIST-001 - Blocked - admin

**Message:** An account with that email address already exists. Use the assign control on the entry instead.

- **When:** Create account from a history entry whose email has an account
- **Why:** Duplicate account guard
- **How to fix:** Assign the entry to the existing account
- **Source:** includes/class-ceam-archive.php

#### CEAM-HIST-002 - Blocked - admin

**Message:** That entry has no usable email address, so no account can be created from it.

- **When:** Create account with no valid stored email
- **Why:** Text-only entry without an email
- **How to fix:** Set a legitimate email on the entry first
- **Source:** includes/class-ceam-archive.php

#### CEAM-HIST-003 - Serious - admin

**Message:** The account could not be created. The entry is unchanged - please check the error log and try again.

- **When:** WordPress user creation fails
- **Why:** Database or user-creation error
- **How to fix:** Check the error log and try again
- **Source:** includes/class-ceam-archive.php

#### CEAM-HIST-004 - Blocked - admin

**Message:** That is not a valid email address, so the entry is unchanged.

- **When:** Set-email control given an invalid address
- **Why:** Typing error
- **How to fix:** Correct the address
- **Source:** includes/class-ceam-archive.php

#### CEAM-HIST-005 - Blocked - admin

**Message:** The CSV file could not be read, or its headers do not match the expected format. No records were imported.

- **When:** Historical CSV unreadable or headers wrong
- **Why:** Wrong file or changed merged format
- **How to fix:** Use the expected merged format with its exact headers
- **Source:** includes/class-ceam-archive.php

#### CEAM-HIST-006 - Blocked - admin

**Message:** The CSV file is larger than the 5 MB import limit. No records were imported.

- **When:** Historical CSV over 5 MB
- **Why:** File too large
- **How to fix:** Split or trim the file
- **Source:** includes/class-ceam-archive.php

#### CEAM-HIST-007 - Warning - admin

**Message:** Import limit: only the first 10,000 rows were read; the rest of the file was counted as skipped.

- **When:** Historical import row cap
- **Why:** Over 10,000 rows
- **How to fix:** Split the file; re-running updates rather than duplicates
- **Source:** includes/class-ceam-archive.php

#### CEAM-HIST-008 - Warning - admin

**Message:** Row [n]: skipped - no name recorded.

- **When:** Import report line: blank name
- **Why:** Source row incomplete
- **How to fix:** Fix the row and re-import
- **Source:** includes/class-ceam-archive.php

#### CEAM-HIST-009 - Warning - admin

**Message:** Row [n] ([name]): skipped - no Years value.

- **When:** Import report line: Years empty
- **Why:** No participation years
- **How to fix:** Fill in Years and re-import
- **Source:** includes/class-ceam-archive.php

#### CEAM-HIST-010 - Warning - admin

**Message:** Row [n] ([name]): skipped - no year in 2024–2026 (Years: "[value]").

- **When:** Import report line: no usable year
- **Why:** Typo or years outside the import range
- **How to fix:** Correct the years; years outside 2024 to 2026 are not imported by this tool
- **Source:** includes/class-ceam-archive.php

#### CEAM-HIST-011 - Warning - admin

**Message:** Row [n] ([name]): imported [years]; ignored year token(s): [tokens].

- **When:** Import report line: some years usable, some not
- **Why:** Mixed good and bad year tokens
- **How to fix:** Check the ignored tokens; the good years are already in
- **Source:** includes/class-ceam-archive.php

#### CEAM-HIST-012 - Serious - admin

**Message:** Row [n] ([name]): skipped for [year] - the historical event could not be created.

- **When:** Historical event creation fails during import
- **Why:** Database error
- **How to fix:** Check the error log, then re-import
- **Source:** includes/class-ceam-archive.php

#### CEAM-HIST-013 - Serious - admin

**Message:** Row [n] ([name]): skipped for [year] - the entry could not be saved.

- **When:** History entry write fails
- **Why:** Database error
- **How to fix:** Check the error log, then re-import
- **Source:** includes/class-ceam-archive.php

#### CEAM-HIST-014 - Info - admin

**Message:** Historical import results: [n] added, [n] updated, [n] skipped, [n] row(s) with flagged year tokens. / …and [n] more row(s) not listed.

- **When:** Import report summary; detail lines are capped
- **Why:** Report truncation
- **How to fix:** Fix the listed rows first, re-import, and the next batch of problems will list
- **Source:** includes/class-ceam-archive.php

#### CEAM-HIST-015 - Warning - admin

**Message:** Row [n]: skipped - wrong number of columns.

- **When:** A historical-import CSV row does not have the same number of columns as the header row
- **Why:** A stray or missing comma, or an unquoted field containing a comma, shifted that row
- **How to fix:** Fix that row in the spreadsheet, export again and re-import; the rest of the file was still processed
- **Source:** includes/class-ceam-archive.php

#### CEAM-HIST-016 - Blocked - admin

**Message:** The history CSV could not be read, or its headers are not the exported history columns. Nothing was changed.

- **When:** All-history CSV upload missing, unreadable, or its headers missing, renamed, duplicated or carrying an extra column (the three reference columns may be absent, and order may change)
- **Why:** Wrong file, a MERGED-format file, or a spreadsheet that renamed or added a column
- **How to fix:** Start from a fresh Download all history records CSV export and keep its headers; use the MERGED form above for a MERGED file
- **Source:** includes/class-ceam-archive.php

#### CEAM-HIST-017 - Blocked - admin

**Message:** The history CSV has more than 10,000 rows, so it was refused whole rather than read in part. Nothing was changed.

- **When:** All-history CSV over 10,000 non-blank rows; unlike the other importers it is refused whole, never truncated
- **Why:** A file far larger than the archive, or stray spreadsheet rows
- **How to fix:** Check the file for stray rows; if the archive really has grown past 10,000 entries, the limit needs a code change before this tool can take the whole file
- **Source:** includes/class-ceam-archive.php

#### CEAM-HIST-018 - Blocked - admin

**Message:** Row [n]: [every problem on that row].

- **When:** All-history CSV report line: wrong number of columns, an id that is not blank or an existing entry, a duplicated id, a missing or unknown event_id, entry_year outside 1900 to 2100, an unknown user_id or character_id, a value longer than its column, no person_name, an invalid email, or a source that is not a lower-case token
- **Why:** A typing error, a shifted row, an event, account or character that does not exist yet, or a value the column cannot hold
- **How to fix:** Fix every listed row in the spreadsheet and dry run again. Create a missing archived event first and use its ID from the Events screen. Nothing is applied while any error row remains
- **Source:** includes/class-ceam-archive.php

#### CEAM-HIST-019 - Warning - admin

**Message:** Row [n]: warning - a new entry that looks like one already recorded (same event, year, person, character and franchise), or like an earlier new row in this file. It will still be added. / Row [n]: warning - event_id [n] is not an archived event.

- **When:** All-history CSV report warning: a blank-id row matching an existing or earlier new entry, or a new or moved entry pointed at an event that is not archived. Warnings never block an apply
- **Why:** The same file applied twice, a row copied instead of edited, or the wrong event ID
- **How to fix:** Check the row before applying. A genuine second entry is fine; a file applied twice adds its blank-id rows again, so download a fresh export after applying
- **Source:** includes/class-ceam-archive.php

#### CEAM-HIST-020 - Blocked - admin

**Message:** The history CSV was not applied, because the confirmation box was not ticked. Run the dry run, review its report, then tick the box and apply.

- **When:** Apply history CSV pressed without the confirmation tick; the file is not read
- **Why:** The tick is the deliberate second step after the dry run
- **How to fix:** Dry run first, read the report, then choose the same file again, tick the box and apply
- **Source:** includes/class-ceam-archive.php

#### CEAM-HIST-021 - Serious - admin

**Message:** The history CSV could not be applied and nothing was changed. Please check the error log and try again.

- **When:** The all-history CSV transaction could not start, a write failed or changed other than exactly one entry, or the commit failed; the transaction is rolled back
- **Why:** Database error, or an entry deleted while the file was being applied
- **How to fix:** Check the error log, download a fresh export to see the archive as it stands, then dry run again
- **Source:** includes/class-ceam-archive.php

#### CEAM-HIST-022 - Info - admin

**Message:** History CSV dry run on [date] (nothing was changed): [n] update(s), [n] new, [n] unchanged, [n] error row(s), [n] warning(s). / History CSV not applied on [date] (nothing was changed - fix every error row and try again): [the same counts]. / History CSV applied on [date]: [the same counts]. / …and [n] more line(s) not listed.

- **When:** All-history CSV report summary, stored on the Historical import screen; error lines list first, then warnings, then update and new rows, capped at 50 lines
- **Why:** The record of what a dry run found or an apply did, with report truncation
- **How to fix:** Read the counts before applying. If lines are not listed, fix the listed error rows first and dry run again; the next batch will list
- **Source:** includes/class-ceam-archive.php

#### CEAM-HIST-023 - Serious - admin

**Message:** The history records could not be read, so no export file was produced.

- **When:** The all-history export's first database read fails, before any download headers are sent
- **Why:** Database error
- **How to fix:** Check the error log and the database version on the Overview, then try again
- **Source:** includes/class-ceam-archive.php

#### CEAM-HIST-024 - Blocked - admin

**Message:** The attendance CSV could not be read, or its headers are not user_id, person_name, event_id and character_name. Nothing was changed.

- **When:** Attendance CSV upload missing, unreadable, or its headers missing, renamed, duplicated or carrying an extra column (the order of the four may change)
- **Why:** Wrong file, a MERGED or all-history file, or a spreadsheet that renamed or added a column
- **How to fix:** Start from Download attendance sample CSV and keep its four headers; use the other forms on the screen for a MERGED or all-history file
- **Source:** includes/class-ceam-archive.php

#### CEAM-HIST-025 - Blocked - admin

**Message:** The attendance CSV has more than 10,000 rows, so it was refused whole rather than read in part. Nothing was changed.

- **When:** Attendance CSV over 10,000 non-blank rows; like the all-history CSV it is refused whole, never truncated
- **Why:** A file far larger than an attendance list, or stray spreadsheet rows
- **How to fix:** Check the file for stray rows, or split a genuinely larger list by event and apply the parts one at a time
- **Source:** includes/class-ceam-archive.php

#### CEAM-HIST-026 - Blocked - admin

**Message:** Row [n]: [every problem on that row].

- **When:** Attendance CSV report line: wrong number of columns, a user_id that is not blank, 0 or an existing account, no usable person_name, a person_name or character_name longer than 200 characters, a missing or unknown event_id, an event with no start date or an unusable date, or an event that has not ended yet
- **Why:** A typing error, a shifted row, an event or account that does not exist yet, an undated or planned-month event, or an event still running or in the future
- **How to fix:** Fix every listed row in the spreadsheet and dry run again. Create a missing archived event first, with its real dates, and use its ID from the Events screen. Nothing is applied while any error row remains
- **Source:** includes/class-ceam-archive.php

#### CEAM-HIST-027 - Info - admin

**Message:** Row [n]: duplicate skipped - the same user_id at event_id [n] as an entry already recorded or an earlier row in this file; nothing was overwritten. / Row [n]: duplicate skipped - the same person_name at event_id [n] as an entry already recorded or an earlier row in this file; nothing was overwritten.

- **When:** Attendance CSV report line: the person is already recorded at that event, by account ID, or by normalised name where either side is text-only, in the archive or on an earlier usable row of the same file. A duplicate is skipped, never an error, and the entry already there is left exactly as it is
- **Why:** The same file applied again, a person already in the archive from the MERGED or all-history route, or the same person listed twice
- **How to fix:** Nothing, if the entry already there is right: this is what makes a second apply add nothing. To link a text-only entry to an account, or correct a character, use History entries or the all-history CSV, because this tool never overwrites
- **Source:** includes/class-ceam-archive.php

#### CEAM-HIST-028 - Warning - admin

**Message:** Row [n]: warning - event_id [n] has ended but is not an archived event; the entry is still added and the event is left as it is. / Row [n]: warning - character_name matches more than one catalogue character, so it stays text only.

- **When:** Attendance CSV report warning: a new entry pointed at a past event that is not archived, or a character name behind which more than one catalogue character stands. Warnings never block an apply
- **Why:** An event with no end date, which is never auto-archived, one an administrator un-archived, the wrong event ID, or two same-named characters in different franchises
- **How to fix:** Check the event ID before applying, and archive the event yourself if it should be archived. A text-only character is fine as history; link it afterwards in the all-history CSV if the right catalogue character matters
- **Source:** includes/class-ceam-archive.php

#### CEAM-HIST-029 - Blocked - admin

**Message:** The attendance CSV was not applied, because the confirmation box was not ticked. Run the dry run, review its report, then tick the box and apply.

- **When:** Apply attendance CSV pressed without the confirmation tick; the file is not read
- **Why:** The tick is the deliberate second step after the dry run
- **How to fix:** Dry run first, read the report, then choose the same file again, tick the box and apply
- **Source:** includes/class-ceam-archive.php

#### CEAM-HIST-030 - Serious - admin

**Message:** The attendance CSV could not be applied and nothing was changed. Please check the error log and try again.

- **When:** The attendance CSV transaction could not start, a write failed, or the commit failed; the transaction is rolled back
- **Why:** Database error
- **How to fix:** Check the error log, then dry run the file again to see the archive as it stands
- **Source:** includes/class-ceam-archive.php

#### CEAM-HIST-031 - Info - admin

**Message:** Attendance CSV dry run on [date] (nothing was changed): [n] new, [n] duplicate(s) skipped, [n] error row(s), [n] warning(s). / Attendance CSV not applied on [date] (nothing was changed - fix every error row and try again): [the same counts]. / Attendance CSV applied on [date]: [the same counts]. / …and [n] more line(s) not listed.

- **When:** Attendance CSV report summary, stored on the Historical import screen; error lines list first, then warnings, duplicates skipped and new rows, capped at 50 lines, with row numbers, IDs and counts only and never a name
- **Why:** The record of what a dry run found or an apply did, with report truncation
- **How to fix:** Read the counts before applying. If lines are not listed, fix the listed error rows first and dry run again; the next batch will list
- **Source:** includes/class-ceam-archive.php

#### CEAM-HIST-032 - Blocked - member

**Message:** That history query could not be accepted. Check the type, year, finished event and message, keep the text within the limits shown, and try again. Nothing was saved.

- **When:** A history query or follow-up has an unknown type, a year outside 1900 to this year, a draft, undated, unusable, unfinished or wrong-year event, an empty message, text over its limit, or a follow-up on a query that is not the member's own needs-info query (0.76.0)
- **Why:** History must name a real past year and, where an event is chosen, the finished event it should be; text is refused over its limit rather than cut
- **How to fix:** Choose the event it should be so the years match, or leave it not listed and explain in the message, then send it again
- **Source:** includes/class-ceam-history-queries.php

#### CEAM-HIST-033 - Blocked - member

**Message:** That history query was not accepted, because new queries are closed, the same query is already open, or a member limit has been reached. Nothing was saved.

- **When:** New history queries are switched off, the same type, year and event, or type, year and character where no event is known, is already open for the member, or the open or site-local daily limit is reached (0.76.0)
- **Why:** One open query per question and small member limits keep the inbox a record, not a spam box
- **How to fix:** Read the open query already on My Profile, wait for a decision or tomorrow, or check the history query settings. A member asked for more information can still answer
- **Source:** includes/class-ceam-history-queries.php

#### CEAM-HIST-034 - Blocked - admin

**Message:** That history query decision was not made. The query may be closed or gone, the account, entry or finished event may no longer fit, or a required note or field may be missing. Nothing was changed.

- **When:** An administrator opens a gone query or posts an unknown, closed, stale or incomplete decision: no account for a history change, an entry no longer text-only or not this member's, a link that is not an exact name or email match, a draft or unfinished target, the same event for a move, or a missing required note or field (0.76.0)
- **Why:** Every decision is read again under lock when it saves, so a stale page cannot act on records that have moved
- **How to fix:** Reload the query and check the account, linked history and matches as they stand. Assign an entry under another spelling on History entries, then mark the query sorted
- **Source:** includes/class-ceam-history-queries.php

#### CEAM-HIST-035 - Blocked - admin

**Message:** History already covers this member and event, or a same-event text-only entry shares the account email and was not ticked as checked. Link or correct the entry that is there instead. Nothing was changed.

- **When:** Linking, adding or moving would meet a confirmed registration, a linked entry or a same-name text-only entry at the target event, or adding meets a text-only entry sharing only the account email without the checked tick (0.76.0)
- **Why:** One attendance per person per event, as the attendance CSV rules it, and a shared family email is a check, never an identity
- **How to fix:** Link or correct the entry that is there. Tick the shared email box only where none of those matches is this member. A genuine second character belongs in the all-history CSV
- **Source:** includes/class-ceam-history-queries.php

#### CEAM-HIST-036 - Serious - both

**Message:** The history query change could not be saved and nothing was changed. Please try again, and check the error log if it happens again.

- **When:** A history query submission, follow-up, decision or retention purge transaction cannot start, a write fails, or the commit fails; the transaction is rolled back (0.76.0)
- **Why:** Database error
- **How to fix:** Check the error log, reload the query to see the records as they stand, then try the one decision again
- **Source:** includes/class-ceam-history-queries.php

#### CEAM-HIST-037 - Warning - admin

**Message:** [n] closed history queries are past the retention period. Nothing is deleted automatically; review the count and tick the box to delete those queries and their logs. / Closed history queries are past the retention period. Nothing is deleted automatically; review the count and tick the box to delete those queries and their logs.

- **When:** Sorted or not changed queries were closed before the retention cutoff, or the manual delete was pressed without its tick (0.76.0)
- **Why:** Private queries should not sit for ever, and should not vanish silently either
- **How to fix:** Review the count, tick the box and delete by hand where the period is right, or change the retention setting. Open queries are never in the count
- **Source:** includes/class-ceam-history-queries.php

#### CEAM-HIST-038 - Serious - admin

**Message:** The history query decision was saved, but the member email could not be sent. Check the Mail log and the site mail setup.

- **When:** A history query decision commits and its switched-on member outcome email is refused by wp_mail() or has no usable recipient (0.76.0)
- **Why:** The site mail transport, after the record was safely saved
- **How to fix:** Check the Mail log and mail setup. The member can already read the decision on My Profile; do not make the decision again
- **Source:** includes/class-ceam-history-queries.php

#### CEAM-HIST-039 - Blocked - admin

**Message:** That history entry could not be edited. It may be gone, or the event, year or text may not fit the history limits. Nothing was changed.

- **When:** History Edit names a missing or malformed entry, is not posted, or refuses a different event that has gone or is not finished, a year outside 1900 to 2100, a missing person, or person, character or franchise over 200 characters (0.87.0). Specific validation lines may follow
- **Why:** An old link, an entry deleted by another administrator, a hand made form, or text and dates outside the all-history CSV limits. Overlong text is refused rather than cut down
- **How to fix:** Return to History entries or the history query and open the entry as it stands. Keep the stored event where it has gone, or choose a finished event, and fit the year and text to the limits shown
- **Source:** includes/class-ceam-archive.php

#### CEAM-HIST-040 - Blocked - admin

**Message:** That history entry changed since the edit form was loaded, so nothing was changed. Check the current entry below and make the correction again if it is still needed.

- **When:** The signed fingerprint of the editable fields, catalogue link and account no longer matches the exact history entry re-read under lock (0.87.0)
- **Why:** Another administrator, a history query decision or a CSV corrected the entry while the form was open
- **How to fix:** Read the current entry shown and make the correction again only where it is still needed. The stale form never overwrites the newer record
- **Source:** includes/class-ceam-archive.php

#### CEAM-HIST-041 - Serious - admin

**Message:** The history entry could not be saved and nothing was changed. Please try again, and check the error log if it happens again.

- **When:** A History Edit transaction fails to start, update exactly one entry, or commit (0.87.0)
- **Why:** A database failure or a missing or damaged history table
- **How to fix:** Check the Event Attendees dashboard database version and the PHP error log, reload the entry and try the correction again
- **Source:** includes/class-ceam-archive.php

### FILE: Event files and galleries

#### CEAM-FILE-001 - Blocked - member

**Message:** That file could not be found.

- **When:** Event file ID does not resolve
- **Why:** Removed file or old link
- **How to fix:** Use the current Event files list
- **Source:** includes/class-ceam-event-files.php

#### CEAM-FILE-002 - Blocked - member

**Message:** You do not have access to this file. Event files are available to members registered for the event, unless a file is marked as available to all members.

- **When:** Member not registered for the event and file not all-members
- **Why:** Access rule, working as intended
- **How to fix:** Register the member, or tick all-members on the file if intended
- **Source:** includes/class-ceam-event-files.php

#### CEAM-FILE-003 - Blocked - member

**Message:** That file is no longer available. Please contact an administrator.

- **When:** Attachment or its disk file missing
- **Why:** Media Library item deleted behind CEAM
- **How to fix:** Re-upload and reattach the file in admin
- **Source:** includes/class-ceam-event-files.php

#### CEAM-FILE-004 - Blocked - admin

**Message:** The file could not be saved. Choose a file from the Media Library and try again.

- **When:** Event file save with no valid attachment, or write failure
- **Why:** Picker left empty or database error
- **How to fix:** Choose the file again and save
- **Source:** includes/class-ceam-event-files.php

#### CEAM-FILE-005 - Blocked - admin

**Message:** File not found for this event.

- **When:** File ID does not belong to the event
- **Why:** Stale page or wrong event
- **How to fix:** Reload Event files for the right event
- **Source:** includes/class-ceam-event-files.php

#### CEAM-FILE-006 - Blocked - member

**Message:** Photo uploads are unavailable at the moment. Please try again later.

- **When:** Gallery submission cannot run, database not ready included
- **Why:** Site or database problem
- **How to fix:** Check the dashboard database state
- **Source:** includes/class-ceam-event-gallery.php

#### CEAM-FILE-007 - Blocked - member

**Message:** That event could not be found, so your photo was not added.

- **When:** Gallery event deleted before submission
- **Why:** Stale page
- **How to fix:** Reload the event page
- **Source:** includes/class-ceam-event-gallery.php

#### CEAM-FILE-008 - Blocked - member

**Message:** Only members registered for this event can add photos to its gallery.

- **When:** Unregistered member submits a gallery photo
- **Why:** Gallery rule
- **How to fix:** Register them for the event if they attended, or an admin adds the photo
- **Source:** includes/class-ceam-event-gallery.php

#### CEAM-FILE-009 - Blocked - both

**Message:** Choose a photo to upload first.

- **When:** Gallery upload with no file (WP_Error ceam_gallery_no_file)
- **Why:** Empty file box
- **How to fix:** Choose a photo
- **Source:** includes/class-ceam-event-gallery.php

#### CEAM-FILE-010 - Blocked - both

**Message:** The photo upload failed. Please try again. / Reasons: [n] could not be uploaded (0.58.0 batch report)

- **When:** PHP or WordPress upload failure, or a malformed file slot, for one file of a gallery batch (WP_Error ceam_gallery_upload_failed); the usable rest of the batch are kept
- **Why:** Interrupted upload, host limits or permissions
- **How to fix:** Retry the refused photos smaller or in a smaller batch; check host upload limits and the error log if it repeats
- **Source:** includes/class-ceam-event-gallery.php

#### CEAM-FILE-011 - Blocked - both

**Message:** That photo is too large: photos must be no larger than 8 MB. Please resize it first - longest side 1920 px or less, JPG, roughly 300-600 KB - and try again. / Reasons: [n] over 8 MB (please resize first: longest side 1920 px or less, JPG, roughly 300-600 KB) (0.58.0 batch report)

- **When:** A gallery file over 8 MB (ceam_gallery_too_large), refused before it is stored; since 0.58.0 checked file by file, so the usable rest of the batch are kept
- **Why:** Camera original
- **How to fix:** Resize to 1920 px or less, JPG
- **Source:** includes/class-ceam-event-gallery.php

#### CEAM-FILE-012 - Blocked - both

**Message:** That file is not a photo we can use. Please choose a JPG, PNG or WebP image. / Reasons: [n] not a JPG, PNG or WebP image / [n] not an image (0.58.0 batch report, the second for a Media Library attachment)

- **When:** An uploaded gallery file of the wrong type (ceam_gallery_not_image, deleted again), or a Media Library attachment that is not an image; the usable rest of the batch are kept
- **Why:** HEIC, PDF or similar
- **How to fix:** Convert to JPG, PNG or WebP
- **Source:** includes/class-ceam-event-gallery.php

#### CEAM-FILE-013 - Blocked - member

**Message:** Reasons: [n] could not be saved (0.58.0 member batch report; before 0.58.0: Your photo could not be saved. Please try again.)

- **When:** A member gallery row insert fails after upload; that new attachment is deleted again and the usable rest of the batch are kept
- **Why:** Database error
- **How to fix:** Retry; check the error log if it repeats
- **Source:** includes/class-ceam-event-gallery.php

#### CEAM-FILE-014 - Blocked - admin

**Message:** The photo could not be added. Choose a photo and try again. / The gallery result is no longer available. Check the photos in this gallery before adding or changing them again. / Reasons: [n] not a valid Media Library photo / [n] could not be saved (0.58.0 batch report) / The credit chosen is not No credit, Photographer credited in image or a user on this site. Nothing was added. / The photo credits were not saved because this gallery has changed since the page was loaded. / The photo credits were not saved because a credit chosen is not No credit, Photographer credited in image or a user on this site. / The photo credits were not saved because this gallery has no photos. / The photo credits could not be saved because of a database error.

- **When:** Admin gallery approve or delete failure key, a picker submission with nothing chosen, a gallery result no longer in its five-minute transient, an attachment ID that is not an attachment, an admin gallery row insert failure (a newly uploaded attachment is deleted again), an invalid add-form credit, or a per-photo or Update all and save credit change refused whole for a changed photo set or stored credits, a missing or extra photo, an unknown or newly chosen deleted account, an empty gallery, or a database failure rolled back whole
- **Why:** No valid photo or credit chosen, a stale or hand-made submission, another administrator changing the gallery, a slow redirect, or a database error
- **How to fix:** Reload the gallery, check the photo and credit state before trying again, and check the error log if a database error repeats
- **Source:** includes/class-ceam-event-gallery.php

#### CEAM-FILE-015 - Blocked - both

**Message:** That is too many photos for one submission: choose no more than [n] at a time. Nothing was added. / Your previous selection has not been changed. (the Media Library picker variant)

- **When:** 0.58.0: more than 100 Media Library photos, 20 administrator uploads or 10 member uploads in one submission, counted as sent, repeats included, and refused whole before any file is stored or row written; the picker and file boxes also say it in the browser and set or send nothing
- **Why:** A whole shoot chosen at once
- **How to fix:** Send the photos in smaller batches. Nothing from the refused submission was added, so there is no part-batch to tidy
- **Source:** includes/class-ceam-event-gallery.php; assets/js/ceam-public.js

#### CEAM-FILE-016 - Warning - both

**Message:** Reasons: [n] already in this gallery or repeated in the selection (0.58.0 batch report)

- **When:** 0.58.0: a photo already in the event gallery, or repeated in the same selection, is skipped rather than added twice; the check and insert run with the event row locked, and rows a gallery already held twice before 0.58.0 are left as they are
- **Why:** The same selection sent again, or overlapping selections
- **How to fix:** Nothing, if the photo already there is right: check the gallery list before sending it again
- **Source:** includes/class-ceam-event-gallery.php

### AWARD: Awards

#### CEAM-AWARD-001 - Blocked - admin

**Message:** That award type could not be saved. An award type needs a name.

- **When:** Award type name empty
- **Why:** Required field
- **How to fix:** Name the award type
- **Source:** includes/class-ceam-awards.php

#### CEAM-AWARD-002 - Blocked - admin

**Message:** That award type no longer exists.

- **When:** Award type deleted before the action
- **Why:** Stale page
- **How to fix:** Reload Awards
- **Source:** includes/class-ceam-awards.php

#### CEAM-AWARD-003 - Blocked - admin

**Message:** The CSV file could not be read or its headers were invalid. Nothing was imported.

- **When:** Awards CSV unreadable or headers wrong
- **Why:** Headers must be Name, Email, Founding, Long Service, Carnivals
- **How to fix:** Fix the header row exactly
- **Source:** includes/class-ceam-awards.php

#### CEAM-AWARD-004 - Blocked - admin

**Message:** The CSV file is larger than the 5 MB import limit. Nothing was imported.

- **When:** Awards CSV over 5 MB
- **Why:** File too large
- **How to fix:** Split the file
- **Source:** includes/class-ceam-awards.php

#### CEAM-AWARD-005 - Blocked - admin

**Message:** The award types have changed since this page was loaded, so the order was not changed. Please try again. (AJAX variant: Reload the page and try again.)

- **When:** Award reorder fingerprint mismatch
- **Why:** List changed under you
- **How to fix:** Reload and reorder again
- **Source:** includes/class-ceam-awards.php

#### CEAM-AWARD-006 - Blocked - admin

**Message:** The award type order does not match the current award types, so the order was not changed. Reload the page and try again.

- **When:** Submitted order is not the current set of types
- **Why:** Stale or tampered list
- **How to fix:** Reload and reorder again
- **Source:** includes/class-ceam-awards.php

#### CEAM-AWARD-007 - Warning - admin

**Message:** Import limit: only the first 10,000 rows were read; the rest of the file was not imported.

- **When:** Awards import row cap
- **Why:** Over 10,000 rows
- **How to fix:** Split the file
- **Source:** includes/class-ceam-awards.php

#### CEAM-AWARD-008 - Warning - admin

**Message:** Row [n]: skipped - no name or email recorded.

- **When:** Awards report line: nothing to match on
- **Why:** Blank identity columns
- **How to fix:** Fill in name or email and re-import
- **Source:** includes/class-ceam-awards.php

#### CEAM-AWARD-009 - Warning - admin

**Message:** No single account matched: [name] ([email or 'no email given']) - the name matches more than one account.

- **When:** Name match is ambiguous
- **Why:** Two members share a name
- **How to fix:** Add the email address to the row; email matches first
- **Source:** includes/class-ceam-awards.php

#### CEAM-AWARD-010 - Warning - admin

**Message:** No account matched: [name] ([email or 'no email given']).

- **When:** Neither email nor name matches an account
- **Why:** Person has no account, or details differ
- **How to fix:** Create or approve the account, or correct the row
- **Source:** includes/class-ceam-awards.php

#### CEAM-AWARD-011 - Warning - admin

**Message:** Row [n] ([name]): Carnivals value "[value]" is not a number - the count was left unchanged.

- **When:** Carnivals cell non-numeric
- **Why:** Text in a number column
- **How to fix:** Put a plain number in, or leave blank to keep the count
- **Source:** includes/class-ceam-awards.php

#### CEAM-AWARD-012 - Warning - admin

**Message:** Deleting the [name] award type cannot be undone. It will be removed from the [n] member(s) who hold it.

- **When:** Award type delete confirmation screen; coded as the destructive warning
- **Why:** Permanent delete, members lose the award
- **How to fix:** Cancel unless the type is truly finished; renaming keeps members' awards
- **Source:** includes/class-ceam-awards.php

#### CEAM-AWARD-013 - Warning - admin

**Message:** Row [n]: skipped - wrong number of columns.

- **When:** An awards-import CSV row does not have the same number of columns as the header row
- **Why:** A stray or missing comma, or an unquoted field containing a comma, shifted that row
- **How to fix:** Fix that row in the spreadsheet, export again and re-import; the rest of the file was still processed
- **Source:** includes/class-ceam-awards.php

#### CEAM-AWARD-014 - Info - admin

**Message:** Awards import results: [n] rows processed, [n] members updated, [n] rows matched nobody. / ...and [n] more row(s) not listed.

- **When:** Awards import report summary; detail lines are capped
- **Why:** Report summary and truncation; coded like the historical import summary because the unmatched and unlisted counts are what admins query
- **How to fix:** Fix the listed rows first, re-import, and the next batch of problems will list
- **Source:** includes/class-ceam-awards.php

#### CEAM-AWARD-015 - Blocked - admin

**Message:** The award types, or a member you changed, have changed since this page was loaded, so nothing was saved. Reload the award matrix, check the current awards and try again.

- **When:** Award matrix types fingerprint mismatch, or a changed member no longer holds the CA Member role or the stored manual awards and carnival count they were loaded with
- **Why:** Types or a changed member changed under you
- **How to fix:** Reload the award matrix, check the current awards and make the changes again
- **Source:** includes/class-ceam-awards.php

#### CEAM-AWARD-016 - Blocked - admin

**Message:** The award matrix could not be saved because the submitted rows were incomplete or not valid, so nothing was saved. Reload the award matrix and try again.

- **When:** Award matrix baseline token, expected row count, member, complete marker, exact currently awarding keys, explicit 0 or 1 values or whole carnival count check failed
- **Why:** Incomplete, truncated, stale or tampered matrix submit
- **How to fix:** Reload the award matrix and try again; do not edit hidden fields
- **Source:** includes/class-ceam-awards.php

### GROUP: Groups

#### CEAM-GROUP-001 - Blocked - admin

**Message:** The group could not be saved or changed. Check the details - a group name is required, and any web addresses must be real addresses - and try again.

- **When:** Group save, approve, reject or delete failure; name or URL validation included
- **Why:** Empty name, unreal web address, or a database error
- **How to fix:** Check the name and every web address, then save again
- **Source:** includes/class-ceam-groups.php

#### CEAM-GROUP-002 - Blocked - member

**Message:** Group suggestions are unavailable at the moment. Please try again later.

- **When:** Suggestion handler cannot run, database not ready included
- **Why:** Site or database problem
- **How to fix:** Check the dashboard database state
- **Source:** includes/class-ceam-groups.php

#### CEAM-GROUP-003 - Blocked - member

**Message:** Enter the group name.

- **When:** Suggestion name empty
- **Why:** Required field
- **How to fix:** Name the group
- **Source:** includes/class-ceam-groups.php

#### CEAM-GROUP-004 - Blocked - member

**Message:** One of the web addresses does not look right. Check them and try again.

- **When:** Suggestion URL invalid
- **Why:** Handle instead of a full address
- **How to fix:** Paste full https addresses, or leave them empty
- **Source:** includes/class-ceam-groups.php

#### CEAM-GROUP-005 - Blocked - member

**Message:** Your suggestion could not be saved. Please try again.

- **When:** Suggestion insert fails
- **Why:** Database error
- **How to fix:** Retry; check the error log if it repeats
- **Source:** includes/class-ceam-groups.php

### HELP: Member Help FAQs and Admin Help

#### CEAM-HELP-001 - Blocked - admin

**Message:** That question could not be saved. A question needs both a question and an answer.

- **When:** FAQ question or answer empty
- **Why:** Incomplete FAQ
- **How to fix:** Complete both boxes
- **Source:** includes/class-ceam-help.php

#### CEAM-HELP-002 - Blocked - admin

**Message:** That question no longer exists.

- **When:** FAQ deleted before the action
- **Why:** Stale page
- **How to fix:** Reload Member Help admin
- **Source:** includes/class-ceam-help.php

#### CEAM-HELP-003 - Blocked - admin

**Message:** The questions have changed since this page was loaded, so nothing was changed. Please check the current list and try again.

- **When:** FAQ edit or move against a changed list
- **Why:** Another admin edited the list
- **How to fix:** Reload and redo the change on the current list
- **Source:** includes/class-ceam-help.php

#### CEAM-HELP-004 - Blocked - admin

**Message:** The questions have changed since this page was loaded, so the order was not changed. Please reload the page and try again.

- **When:** FAQ reorder fingerprint mismatch
- **Why:** List changed under you
- **How to fix:** Reload and reorder again
- **Source:** includes/class-ceam-help.php

#### CEAM-HELP-005 - Blocked - admin

**Message:** That question order does not match the current list, so the order was not changed. Please reload the page and try again.

- **When:** Submitted FAQ order is not the current set
- **Why:** Stale or tampered list
- **How to fix:** Reload and reorder again
- **Source:** includes/class-ceam-help.php

#### CEAM-HELP-006 - Warning - admin

**Message:** Deleting the question "[question]" cannot be undone. It will no longer appear on the Member Help page.

- **When:** FAQ delete confirmation screen
- **Why:** Permanent delete of that question
- **How to fix:** Cancel unless sure; resetting FAQs restores the built-in list, not your edits
- **Source:** includes/class-ceam-help.php

#### CEAM-HELP-007 - Serious - admin

**Message:** The admin guide bundled with the plugin could not be read, so Admin Help has nothing to show. Check that the plugin files are complete, in particular docs/admin-help/admin-guide.md, and reinstall the plugin if they are not. No data has been changed.

- **When:** Admin Help cannot read docs/admin-help/admin-guide.md, or it contains no sections
- **Why:** Incomplete or damaged plugin files, or file permissions
- **How to fix:** Check the plugin files are complete and reinstall the same version if they are not; no data has been changed
- **Source:** includes/class-ceam-admin-help.php

#### CEAM-HELP-008 - Warning - admin

**Message:** That guide section was not found, so the introduction is shown instead. Use the contents or the search above.

- **When:** The ceam_help_section address does not match a section in the bundled guide
- **Why:** An old, mistyped or hand-edited Admin Help address
- **How to fix:** Use the contents or the search; nothing has been changed
- **Source:** includes/class-ceam-admin-help.php

#### CEAM-HELP-009 - Warning - admin

**Message:** There is no fault code [code] in the register bundled with this version. Check the code against the message it came from, or search above for words from the message instead.

- **When:** The ceam_help_code address is not a code in the bundled register
- **Why:** A mistyped code, or a code from a different plugin version
- **How to fix:** Check the code against the original message, or search for words from the message
- **Source:** includes/class-ceam-admin-help.php

#### CEAM-HELP-010 - Serious - admin

**Message:** The fault-code register bundled with the plugin could not be read at all, which points at incomplete plugin files rather than a wrong code: check docs/admin-help/ceam-fault-codes.json.

- **When:** A fault-code lookup fails and the bundled register JSON is unreadable, malformed or empty
- **Why:** Incomplete or damaged plugin files, or file permissions
- **How to fix:** Check docs/admin-help/ceam-fault-codes.json and reinstall the same version if the plugin files are incomplete; messages still carry their codes
- **Source:** includes/class-ceam-admin-help.php; includes/class-ceam-faults.php

### ENQ: Event appearance enquiries

#### CEAM-ENQ-001 - Info - public

**Message:** The event enquiry form is not open at the moment. Please contact Cosplay Allstars another way.

- **When:** The [ceam_appearance_enquiry] shortcode renders while ceam_enquiry_form_enabled is not 'yes', which is the default
- **Why:** The public form has not been opened, or has been switched off again
- **How to fix:** Expected until the page and privacy wording are ready. Switch on Public enquiry form enabled in Settings > Event appearance enquiries only as a deliberate decision; manual enquiries in the admin work either way
- **Source:** includes/class-ceam-enquiries.php
- **Status:** retired in 0.54.1: not displayed; the normal message is shown without a fault code, and the number is never reused

#### CEAM-ENQ-002 - Blocked - public and admin

**Message:** Some answers need attention - they are marked under the questions below. Nothing has been sent yet. / Some answers need attention - they are marked under the questions below. Nothing has been saved yet.

- **When:** Field validation fails on the public form (first wording, including the privacy tick box) or on a manual entry (second wording); the individual errors are shown under the questions
- **Why:** A required answer is missing or inconsistent: on the public form, for example no venue and no venue-not-confirmed tick, fixed dates with no start date, a past start date, a charity fundraiser with no charity, or a school or youth event without responsible adults confirmed; manually, no event name, or neither a contact name nor an organisation
- **How to fix:** Read the error under each question and correct it. The answers stay on the page, and nothing was sent or saved
- **Source:** includes/class-ceam-enquiries.php

#### CEAM-ENQ-003 - Blocked - public

**Message:** We could not accept that enquiry just now. Please wait a little, check the form and try again.

- **When:** The one generic public refusal: the honeypot was filled, the signed form time or token is missing, altered, under 3 seconds old or over a day old, more than 3 links appear across the free-text boxes, or a daily rate limit on accepted enquiries by hashed network address or by email address is reached
- **Why:** A bot, a stale or edited form, a link-heavy submission, or too many accepted enquiries in a day from one address or email
- **How to fix:** Wait a little, reload the form and try again with fewer links. One code for every check on purpose, so it never says which check tripped or whether an email or reference already exists; do not tell a submitter which one it was. The rate limits are in Settings
- **Source:** includes/class-ceam-enquiries.php

#### CEAM-ENQ-004 - Serious - public and admin

**Message:** Your enquiry could not be saved. Please try again, or contact Cosplay Allstars another way. / The enquiry could not be saved. Check the error log and try again. / The review could not be saved. Check the error log and try again. / A status change could not be saved for an enquiry, so that enquiry was left unchanged. Check the error log and try again.

- **When:** The database insert fails for a public submission (first wording) or a manual entry (second), or the review update returns false (third), or a confirmed 0.86.0 bulk status transaction fails to start, update exactly one row, revoke tokens, write checked activity or commit (fourth wording, that enquiry rolled back)
- **Why:** A database failure, a missing or damaged enquiry table, or an incomplete schema upgrade
- **How to fix:** Check the Event Attendees dashboard database version and the PHP error log, then try again. A refused manual entry comes back with its answers; a public submitter should be asked to send it again or contact Cosplay Allstars another way
- **Source:** includes/class-ceam-enquiries.php

#### CEAM-ENQ-005 - Blocked - public

**Message:** That verification link is not valid any more. Please contact Cosplay Allstars if you still need to confirm an enquiry.

- **When:** The verification endpoint is given a token that is unknown, expired, revoked or already used, whose conditional claim loses a race, or whose enquiry no longer exists; answered with no caching and no indexing
- **Why:** An old, copied, resent-over or already-clicked link, or a guess
- **How to fix:** If the enquiry is real and still unverified, use Resend verification email on it, which revokes the old link. One code for every case, so it never confirms whether a token or enquiry exists
- **Source:** includes/class-ceam-enquiries.php

#### CEAM-ENQ-006 - Serious - public and admin

**Message:** We could not send the verification email just now. Your enquiry is saved; please contact Cosplay Allstars and quote your reference. / The verification email could not be sent. Check the Mail log and the site mail setup.

- **When:** Sending the verification email fails after a public submission (first wording) or on Resend verification email (second): no valid email address, the token row could not be stored, or wp_mail() refused it; the resend wording also covers an enquiry that is no longer unverified
- **Why:** The site mail transport, an unusable address, or a database failure
- **How to fix:** The enquiry is saved either way and no admin alert has gone out. Check the Mail log and the site mail setup, fix the address if that is the cause, then resend from the enquiry
- **Source:** includes/class-ceam-enquiries.php

#### CEAM-ENQ-007 - Blocked - admin

**Message:** That enquiry could not be found. / That enquiry action was not recognised.

- **When:** An enquiry ID in the address or in a posted admin action has no row, the row has gone by the time conversion locks it, or the posted operation is not one CEAM knows (second wording)
- **Why:** A stale link or tab, a mistyped address, or a form from another version
- **How to fix:** Go back to Event enquiries and open the enquiry from the inbox. Nothing was changed
- **Source:** includes/class-ceam-enquiries.php

#### CEAM-ENQ-008 - Blocked - admin

**Message:** That status change is not allowed from the current status. Closed enquiries can be reopened to Reviewing, and nothing goes back to Unverified. Nothing was saved.

- **When:** A review save posts a status outside the moves allowed from the current one: unverified may only stay unverified or become new, duplicate, spam or archived; declined, withdrawn, duplicate, spam and archived may only be reopened to reviewing or archived; nothing returns to unverified
- **Why:** A stale tab saved after another administrator changed the status, or a hand-edited form
- **How to fix:** Reload the enquiry, read its current status, and make an allowed move. The whole review save was refused, so re-enter any other changes
- **Source:** includes/class-ceam-enquiries.php

#### CEAM-ENQ-009 - Warning - admin

**Message:** Possible duplicate: an earlier enquiry has the same email address and event name or start date. Check before replying twice.

- **When:** Shown on an enquiry flagged at public submission because an earlier enquiry, not spam or duplicate, has the same contact email and the same event name or start date; the earlier enquiry is linked where known
- **Why:** The organiser sent it twice, or is asking about two events on one date
- **How to fix:** Open the earlier enquiry and compare them before replying. Nothing is refused, merged or closed for you, and the submitter was never told; set the status yourself
- **Source:** includes/class-ceam-enquiries.php

#### CEAM-ENQ-010 - Blocked - admin

**Message:** There is no name on this enquiry to create a record from. Nothing was linked. / The record could not be created. Nothing was linked. / That organiser or venue record could not be found. Nothing was linked.

- **When:** Linking an organiser or venue record: creating one from an enquiry with no organisation, contact or venue name; the record insert failing; or the chosen record not existing as an active record
- **Why:** A sparse manual entry, a database failure, or a stale dropdown
- **How to fix:** Reload the enquiry and choose again, or leave it unlinked. Check the error log where the record could not be created. There is no merge tool in 0.54.0, so link to the right record rather than making another
- **Source:** includes/class-ceam-enquiries.php

#### CEAM-ENQ-011 - Blocked - admin

**Message:** Conversion needs a live enquiry, a mode, an event title and a member-safe summary. Nothing was created. / A dated event needs both exact dates, with the end on or after the start. Nothing was created.

- **When:** Conversion is posted for an unverified, spam, duplicate, declined, withdrawn or archived enquiry, with no recognised mode, an empty title or an empty member-safe summary; or the draft dated mode has a missing date or an end before the start
- **Why:** The summary has not been written, the enquiry was closed in another tab, or half a date was entered
- **How to fix:** Write the member-safe summary yourself - never paste the raw submission in to get past this - reopen the enquiry to Reviewing if it really is live, and give both dates or neither
- **Source:** includes/class-ceam-enquiries.php

#### CEAM-ENQ-012 - Blocked - admin

**Message:** This enquiry has already been converted, so no second event was created.

- **When:** Conversion locks the enquiry row and finds a converted event that still exists
- **Why:** A double click, a stale tab, or two administrators converting at once
- **How to fix:** Open the converted event from the enquiry and work on that. One enquiry makes one event; a genuinely second appearance needs its own enquiry or a duplicated event
- **Source:** includes/class-ceam-enquiries.php

#### CEAM-ENQ-013 - Blocked - admin

**Message:** Past-dated conversion is refused: a past event is auto-archived and can become public as Past. Historical enquiries stay enquiries. Nothing was created. / That planned month has already passed. Choose a current or future month, or leave it empty. Nothing was created.

- **When:** The draft dated mode starts before today, or a planned mode carries a planned month earlier than the current month
- **Why:** A historical enquiry, a date that has slipped past, or a mistyped year
- **How to fix:** Correct the date or month if it is a mistake. A genuinely past enquiry stays an enquiry: auto-archiving would make it a public Past event, which is exactly what this refuses
- **Source:** includes/class-ceam-enquiries.php

#### CEAM-ENQ-014 - Serious - admin

**Message:** The event could not be created. Nothing was converted - check the error log and try again.

- **When:** Inside the conversion transaction the event insert fails for a reason other than a slug race, or linking the enquiry to the new event fails; the transaction is rolled back
- **Why:** A database failure or a damaged events or enquiries table
- **How to fix:** Nothing was converted and no half-made event is left. Check the PHP error log and the database version, then convert again
- **Source:** includes/class-ceam-enquiries.php

#### CEAM-ENQ-015 - Warning - admin

**Message:** The converted event no longer exists. The enquiry is kept; converting again will clear the old link first.

- **When:** Shown on an enquiry whose converted event ID has no event row, which means the event went outside the CEAM deletion cascade that unlinks it
- **Why:** A database edit, a restore, or a deletion from before the unlink existed
- **How to fix:** The enquiry, notes and personal data are intact. Convert again if an event is still wanted, and the old link is cleared first; otherwise leave it as the record
- **Source:** includes/class-ceam-enquiries.php

#### CEAM-ENQ-016 - Blocked - admin

**Message:** A vote email needs a converted event that is undated, open and carrying a member-safe summary. Nothing has been sent.

- **When:** The member vote email screen or send finds no converted event, or one that is dated, not open, or has an empty description
- **Why:** The event has been given its dates, closed or archived, deleted, or its description emptied
- **How to fix:** Voting only works while an event is undated, so a dated event is announced with the ordinary event mailshot instead. Otherwise open the event and restore the member-safe summary as its description
- **Source:** includes/class-ceam-enquiries.php

#### CEAM-ENQ-017 - Blocked - admin

**Message:** There are no active CA Members to email once opt-outs are respected. Nothing has been sent.

- **When:** The vote email recipient list is empty: CA Members minus announcement opt-outs, narrowed to active members
- **Why:** No active members, or every one of them opted out of announcement emails
- **How to fix:** Check membership and inactive flags. Do not work around an opt-out with an announcement or a personal mailing list
- **Source:** includes/class-ceam-enquiries.php

#### CEAM-ENQ-018 - Blocked - admin

**Message:** Tick the confirmation box to send the vote email. Nothing has been sent.

- **When:** Send vote email is pressed without the confirmation tick naming how many active CA Members would be emailed
- **Why:** A hurried click, which is what the tick is there for
- **How to fix:** Read the preview and the recipient count, send the admin-only test first, then tick and send once
- **Source:** includes/class-ceam-enquiries.php

#### CEAM-ENQ-019 - Serious - admin

**Message:** A declined email needs a declined enquiry with an email address. Nothing has been sent. / The email could not be sent. Check the Mail log and the site mail setup.

- **When:** The declined email is posted for an enquiry that is not declined or has no valid email address (first wording), or wp_mail() refuses the declined email or the vote test (second)
- **Why:** A status changed in another tab, a manual enquiry with no email address, or the site mail transport
- **How to fix:** Nothing has been sent. Check the status and address, or the Mail log and the site mail setup, then send by hand again. Status changes never email the organiser by themselves
- **Source:** includes/class-ceam-enquiries.php

#### CEAM-ENQ-020 - Blocked - admin

**Message:** The internal note was empty or could not be saved.

- **When:** Save internal note is pressed with an empty note, or the note insert fails
- **Why:** An empty box, or a database failure
- **How to fix:** Type the note and save again; check the error log if a real note keeps failing. Internal notes are never sent anywhere
- **Source:** includes/class-ceam-enquiries.php

#### CEAM-ENQ-021 - Warning - admin

**Message:** Retention review due: [retention counts]. Nothing is deleted automatically - review these enquiries and use Delete on this list only where deletion is the decision. Converted enquiries are blocked.

- **When:** The inbox finds spam, declined or withdrawn, or confirmed or archived enquiries past the retention periods in Settings, and names the counts
- **Why:** Enquiries have been kept longer than the agreed schedule
- **How to fix:** A review prompt, not an automatic tool: nothing is deleted or anonymised automatically. Since 0.86.0 a person can preview and confirm Delete on the enquiry list, converted enquiries blocked, mail log kept and no tombstone. Review them and keep what there is a reason to keep
- **Source:** includes/class-ceam-enquiries.php

#### CEAM-ENQ-022 - Blocked - public

**Message:** That secure link is not valid any more. Please contact Cosplay Allstars if you still need to discuss an enquiry.

- **When:** The one generic secure link refusal (0.75.0): database not ready, hourly hashed address limit, conversation switched off, or a thread or email confirmation token that is malformed, unknown, expired, revoked, used, orphaned, for an unreadable enquiry, or posted with an invalid, expired or replayed token bound form
- **Why:** One answer for every case, so the endpoint never confirms whether a token or enquiry exists or which check tripped
- **How to fix:** Do not tell the visitor which case it was. Check the enquiry, switch and settings in the admin, then email a new link if the enquiry is real and readable
- **Source:** includes/class-ceam-enquiries.php

#### CEAM-ENQ-023 - Blocked - public

**Message:** That could not be saved. Check the form, or contact Cosplay Allstars if this enquiry is closed or you have already made many changes today. Nothing was changed.

- **When:** A valid organiser link posts to a closed enquiry, reaches the daily organiser change limit, sends an empty or link heavy message, removes the only contact name, omits the withdrawal tick, or the write fails (0.75.0)
- **Why:** The token was valid, so the page can say the action was refused, without separating the reasons into an oracle
- **How to fix:** Nothing was changed. Check the form and try again, wait until tomorrow where the daily limit was reached, or contact Cosplay Allstars another way
- **Source:** includes/class-ceam-enquiries.php

#### CEAM-ENQ-024 - Blocked - admin

**Message:** A shared conversation needs the conversation switched on, a readable enquiry, a confirmed email address with no change pending, and, for a reply, an open enquiry and a message. Nothing was sent or saved.

- **When:** An administrator issues a link or posts a shared reply while the conversation is off, the enquiry is unreadable or closed for a reply, the email is missing or a change is pending, the reply is empty, or the message insert fails (0.75.0)
- **Why:** A manual enquiry with no confirmed email has no safe place to send a private link, and closed enquiries are read only
- **How to fix:** Check Settings, the status and the email state on the enquiry. Supply and confirm an address first where there is none
- **Source:** includes/class-ceam-enquiries.php

#### CEAM-ENQ-025 - Serious - admin

**Message:** The conversation email could not be sent. Check the Mail log and the site mail setup. A saved message stays saved.

- **When:** A secure link, conversation notification or email confirmation token cannot be stored or wp_mail() refuses the email (0.75.0). A failed thread email revokes its new token and leaves an earlier link alone; an email change stays pending with earlier links already revoked
- **Why:** The site mail transport or a database failure
- **How to fix:** Check the Mail log, which never holds the link, and the site mail setup, then send a new link or request the email confirmation again
- **Source:** includes/class-ceam-enquiries.php

#### CEAM-ENQ-026 - Blocked - admin

**Message:** An email change needs a readable enquiry, a different valid address and the checked tick. Nothing was changed or sent.

- **When:** The administrator email change route is posted for an unreadable enquiry, with an invalid or unchanged address, or without the checked tick (0.75.0)
- **Why:** Changing where a private link goes must be a checked human decision, and the new address must still confirm itself
- **How to fix:** Check the address with the organiser, tick the box and request confirmation again. The old links stop working as soon as a valid request is made
- **Source:** includes/class-ceam-enquiries.php

#### CEAM-ENQ-027 - Blocked - admin

**Message:** Delete blocked: an event is linked. / Delete blocked: an event is linked. A converted enquiry cannot be deleted while its converted event link is present, so it will be kept. / Converted enquiries were blocked and kept while an event link is present. / Nothing in this preview can be confirmed, so nothing was changed. Go back to the list and check the enquiries as they are now.

- **When:** An enquiry with a non zero converted_event_id is shown in the list, previewed for single or bulk delete, or confirmed unchanged (0.86.0). The link blocks delete even where the event row has gone by another route
- **Why:** The enquiry may be keeping an undated converted event off public display and queued vote mail follows the event, so deleting the enquiry could publish or strand real event data
- **How to fix:** Keep the enquiry, or delete the event through the event cascade where that is really the decision: that unlinks and keeps the enquiry, which can then be previewed for deletion again. Never clear the link by hand
- **Source:** includes/class-ceam-enquiries.php

#### CEAM-ENQ-028 - Blocked - admin

**Message:** That enquiry list action could not be previewed or confirmed as posted. Choose at least one visible enquiry, no more than 100, and a status other than Unverified where one is needed. Nothing was changed. / Some enquiries were skipped because they had changed, gone, were already that status, or could not move to that status. The result lists each one. / Nothing in this preview can be confirmed, so nothing was changed. Go back to the list and check the enquiries as they are now.

- **When:** A list preview or confirmation has no valid enquiry, over 100 unique IDs, an unknown action, a missing, unknown or unverified target status, or nothing ready; or confirmed rows are skipped because they changed status or converted event link since preview, have gone, are already the target status, or the move is not allowed (0.86.0)
- **Why:** A stale list or preview, another administrator acting first, a mixed selection, or a hand made form. Each row has its own fingerprint, so unchanged rows still proceed
- **How to fix:** Read the row reasons, go back to Event enquiries and preview the enquiries as they are now. Skipped rows were not coerced and same status rows got no activity or token revocation
- **Source:** includes/class-ceam-enquiries.php

#### CEAM-ENQ-029 - Serious - admin

**Message:** An enquiry could not be deleted, so that enquiry was left unchanged. Check the error log and try again.

- **When:** A confirmed single or bulk enquiry delete transaction fails to start, delete messages, tokens or activity, clear inbound duplicate references, delete exactly one enquiry row, or commit (0.86.0)
- **Why:** A database failure or a missing or damaged enquiry table. One transaction per enquiry means that row is rolled back and honest successes are kept
- **How to fix:** Check the Event Attendees dashboard database version and the PHP error log, reload the list and preview that enquiry again before retrying
- **Source:** includes/class-ceam-enquiries.php

### API: Dashboard feed

#### CEAM-API-001 - Blocked - admin

**Message:** The dashboard feed is not available with that key.

- **When:** GET /wp-json/ceam/v1/dashboard with the feed disabled, or a missing, malformed or wrong Bearer key; one generic 401 for all of them
- **Why:** No key has been generated, the feed was disabled or regenerated, or the dashboard is sending the wrong key or no Authorization header
- **How to fix:** Check Event Attendees > Settings > Dashboard feed. Generate a key if it is off, or regenerate and put the new key into the dashboard's secure store; the old key cannot be shown again. Some hosts strip the Authorization header before WordPress, which looks exactly like a wrong key
- **Source:** includes/class-ceam-dashboard-api.php

#### CEAM-API-002 - Warning - admin

**Message:** Too many failed dashboard requests. Try again later.

- **When:** More than 30 failed dashboard keys in 15 minutes from one hashed network address; a 429. A correct key is checked first and is never refused by this counter
- **Why:** A dashboard retrying on an old key, or somebody guessing
- **How to fix:** Fix the key in the dashboard rather than letting it retry. The counter clears by itself within 15 minutes and never locks out the correct key
- **Source:** includes/class-ceam-dashboard-api.php

#### CEAM-API-003 - Blocked - admin

**Message:** That dashboard key form has already been used or has expired, so nothing was changed. Use the form below. / A dashboard key could not be saved, so the feed was not changed.

- **When:** The one-time Settings form token was already consumed or expired, the action was not generate or disable, randomness failed, or the hashed key option could not be saved
- **Why:** A refreshed or stale Settings page, another tab, or a database failure
- **How to fix:** Use the fresh form on the page. Refreshing after a key was shown deliberately changes nothing, so a key is never quietly replaced. Check the error log if saving keeps failing
- **Source:** includes/class-ceam-dashboard-api.php

## How the codes are implemented

The codes arrived in 0.53.0, built and tested away from live first. Adding a code does not change what an action does: the same actions are refused, saved or skipped as before, and pure success messages stay uncoded.

1. **One central register.** `docs/admin-help/ceam-fault-codes.json` in the plugin holds every code with its area, severity, audience, message, condition, source, why, fix and status, and this chapter and the CSV beside it carry the same register. Admin Help reads the JSON, so its search and fault-code pages always match the bundled guide.
2. **One helper.** `CEAM_Faults::tag()` appends the code in square brackets to a message, once, however many times it is asked. Messages stay where they are in the code, in their existing translation calls, so this was not a wording rewrite. The central AJAX nonce refusal also carries the code as its own field beside the message.
3. **One generic security pair.** Every permission failure shown is CEAM-GEN-001 and every nonce failure shown is CEAM-GEN-002, whichever screen or check produced it. Admin and AJAX nonce checks go through central helpers that verify exactly what WordPress core verifies, fire the same core actions, and then refuse with the coded generic message rather than the core expired-link screen. Member forms with a notice mechanism that used to return silently on a nonce failure now show that message, and still save nothing. The two exceptions are named in Known gaps below: the profile-prompt dismissal link and the member account-closure form show no message on a stale nonce and change nothing.
4. **Admin Help.** The guide and register are bundled with the plugin and shown under **Event Attendees > Admin Help**, one section at a time, with a search that covers the whole guide and register and a page per fault code. Every CEAM admin screen links to its own section, and a code in a message on a CEAM admin screen links to its register entry when JavaScript is available.
5. **Keeping code and register in step.** A new message allocates its number in the register first, in the same change as the code, with condition, source, why and fix filled in, and the guide, CSV and JSON are updated together. Codes are never reused or renumbered; a condition that stops existing keeps its row with status retired.
6. **Status.** Every code in this register was active in 0.54.0. 0.54.0 added the ENQ area, CEAM-ENQ-001 to CEAM-ENQ-021, plus CEAM-REG-050 for the tightened planned-event vote, and reworded CEAM-GEN-015 so the reset warning says enquiries survive; no code was reused or renumbered. 0.54.1 uncoded the normal login, empty, status and not-open page-load prompts: CEAM-REG-003, CEAM-REG-004, CEAM-MEMBER-018 and CEAM-ENQ-001 are retired and not displayed, and CEAM-GEN-006, CEAM-REG-002, CEAM-CHAR-008, CEAM-MEMBER-028, CEAM-REG-025 and CEAM-CARD-003 stay active only on the refusal or administrator path named in their Status line. 0.55.0 added CEAM-HIST-016 to CEAM-HIST-023 for the all-history CSV export, dry run and apply, taking the register to 279 codes, with nothing deleted, reused or renumbered. 0.55.1 adds no message and no code, so the register stays at 279. 0.56.0 added CEAM-HIST-024 to CEAM-HIST-031 for the simple historical attendance CSV, taking the register to 287 codes, with nothing deleted, reused or renumbered and the 5 MB refusal reusing CEAM-HIST-006. 0.57.0 adds no coded message - no upcoming events is a normal state and a database that is not ready reuses CEAM-GEN-003 - so the register stays at 287. 0.57.1 changes only how event covers are displayed and adds no message, so the register stays at 287. 0.58.0 added CEAM-FILE-015 for a gallery batch over its limit and CEAM-FILE-016 for duplicates skipped, taking the register to 289 codes, with the older gallery codes carrying their counted batch-report reasons and nothing deleted, reused or renumbered. Anything that cannot be implemented in a later release stays in the register and is named in the release notes, not quietly dropped.

## Known gaps found while extracting

These were found while extracting the register from 0.52.2. Silent member nonce failures are fixed in 0.53.0 wherever the form has a notice mechanism (CEAM-GEN-002 above); the two paths without one, and the rest, are recorded here rather than changed quietly, because 0.53.0 adds codes and Admin Help without changing behaviour.

- Two nonce paths still show nothing, because neither has a notice to show it in: a stale profile-prompt dismissal link is ignored (the prompt simply stays), and a stale member account-closure form redirects to the home page without closing the account. Reloading and using a fresh link or form is the fix in both cases.

- The GitHub updater reports nothing to the administrator when a check fails, so there is no message to code yet. It should stay quiet for members but record a coded admin-visible note when a check fails, which needs a fresh GEN number allocated in the register first.
- Settings have no error messages at all: there is not one add_settings_error call in the plugin, and the sanitisers clamp or discard bad values quietly. An administrator who types a nonsense radius, rate limit or retention period is never told. Worth coded settings notices in a later release; 0.53.0 deliberately leaves the clamps exactly as they were.
- A few generic keys cover more than one real condition in the code, notably the admin gallery photo_error key (add, approve and delete) and the character and group save-or-delete errors. They are one code each here because the code cannot tell them apart; splitting them later, with fresh numbers, would be a genuine improvement.
- Browser and WordPress core messages are out of scope: required-field bubbles, the login form's own errors, Media Library upload errors and core screens keep their core wording.
