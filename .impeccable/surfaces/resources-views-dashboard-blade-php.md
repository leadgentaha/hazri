---
version: 1
slug: "resources-views-dashboard-blade-php"
primary_target: "resources/views/dashboard.blade.php"
related_targets: ["resources/views/layouts/app.blade.php","resources/views/approvals/index.blade.php"]
---

Scope: whole authenticated app shell plus Dashboard and Approvals first; every other screen inherits the tokens and components.
Mode: Operate. Audience: HR/admin staff on office PCs and branch managers on phones, equally.
Job: see what is waiting on me and act; read today's attendance at a glance.
Constraints: English UI; standard web controls; fast on shared hosting; nothing flashy; no hard-to-find controls; readable on phones.

## Direction contract
THESIS: Hazri's status is shown in Lahore kashi tile colours: one glazed tile per person per day, so attendance is read as a mosaic, refusing the white-card KPI dashboard.
OWN-WORLD: Lapis rail (#14306b) over a cool lime-plaster ground (#f4f5f2); tile hues turquoise present, saffron late/pending, leaf green leave/approved, brick absent/returned, plaster grey not marked; Schibsted Grotesk, tight 1.125 scale, rank by weight; states stamped as bordered caps marks that persist with who and when; each nav area owns one tile hue.
STORY: The user lands, sees "Waiting on you" with direct actions, reads each branch's tile strip for today, acts, and moves on.
FIRST VIEWPORT: Lapis rail left (logo of four tiles, groups with hue tiles, Approvals count). Main: greeting and date, two buttons top right (Mark attendance, Open approvals). Left column "Waiting on you" list with buttons; right column "Today's attendance" tile strips per branch, legend, five counts.
FORM: candidate 4 of 7 (Wazir Khan kashi tilework), seed:2aa4c29335c9910a
FINISH: "unreviewed and undocumented is unfinished; this build ends with the finish review, the verdict, DESIGN.md, and every shipping raster carrying its provenance"
