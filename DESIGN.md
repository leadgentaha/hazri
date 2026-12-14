---
name: Hazri
description: Attendance, leave and payroll for every branch, in one register.
colors:
  lapis-rail: "#14306b"
  lapis: "#1b3c7e"
  lapis-bright: "#22478f"
  lapis-wash: "#edf1fa"
  ink: "#14213d"
  ink-soft: "#4f5a73"
  plaster: "#f4f5f2"
  rule: "#dde2ea"
  tile-present: "#2a8f8c"
  tile-late: "#d99a2b"
  tile-leave: "#3d7a4c"
  tile-absent: "#b4502e"
  tile-empty: "#e3e6ea"
  saffron-wash: "#fcf2dc"
  saffron-deep: "#6e4500"
typography:
  heading:
    fontFamily: "Schibsted Grotesk, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1.5rem"
    fontWeight: 700
    lineHeight: 1.2
    letterSpacing: "-0.01em"
  section:
    fontFamily: "Schibsted Grotesk, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1rem"
    fontWeight: 700
    lineHeight: 1.5
  body:
    fontFamily: "Schibsted Grotesk, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 400
    lineHeight: 1.43
  stamp:
    fontFamily: "Schibsted Grotesk, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.6875rem"
    fontWeight: 700
    lineHeight: 1.6
    letterSpacing: "0.05em"
rounded:
  tile: "3px"
  stamp: "4px"
  control: "8px"
  panel: "12px"
spacing:
  tile-gap: "4px"
  panel-x: "20px"
  panel-y: "16px"
  section: "24px"
components:
  button-primary:
    backgroundColor: "{colors.lapis}"
    textColor: "#ffffff"
    rounded: "{rounded.control}"
    padding: "0.55rem 0.9rem"
  button-primary-hover:
    backgroundColor: "{colors.lapis-rail}"
  button-quiet:
    backgroundColor: "#ffffff"
    textColor: "{colors.ink}"
    rounded: "{rounded.control}"
    padding: "0.55rem 0.9rem"
  button-quiet-hover:
    backgroundColor: "{colors.lapis-wash}"
  stamp-waiting:
    backgroundColor: "{colors.saffron-wash}"
    textColor: "{colors.saffron-deep}"
    typography: "{typography.stamp}"
    rounded: "{rounded.stamp}"
  nav-count:
    backgroundColor: "{colors.tile-late}"
    textColor: "#2b1b00"
    rounded: "999px"
  panel:
    backgroundColor: "#ffffff"
    rounded: "{rounded.panel}"
    padding: "16px 20px"
---

# Design System: Hazri

## Overview

**North star: the Wazir Khan register.** Hazri borrows from the kashi tilework of Lahore's Wazir Khan mosque: a deep lapis frame and glazed tiles laid in rows. Each tile is one person on one day, so a branch's day reads as a strip of colour before any number is read. The ground is cool lime plaster and the type is a plain grotesk. The ornament stays in the rail and the tiles, never in the work area.

Key characteristics:
- A lapis navigation rail with a faint girih lattice at its foot. Nav groups are marked by the tile hue of their domain.
- Tile strips: one glazed square per person. The colour carries status, and a count line sits beside it.
- Workflow states are stamped onto records (ENTERED, SUBMITTED, APPROVED) and stay there; they are not toasts.
- Calm white panels on plaster, with weight (not size) carrying rank.

## Colors

### Primary
- **Lapis rail** (#14306b): the navigation rail and the hover state of primary actions.
- **Lapis** (#1b3c7e): primary buttons and links.

### Status tiles
- **Turquoise** (#2a8f8c) present, **saffron** (#d99a2b) late or waiting, **leaf** (#3d7a4c, striped) leave, **brick** (#b4502e) absent or returned, **plaster grey** (#e3e6ea) not marked.

### Neutral
- **Plaster** (#f4f5f2) page ground, **ink** (#14213d) text, **ink soft** (#4f5a73) secondary text, **rule** (#dde2ea) borders.

**The Live Colour Rule.** A tile hue appears only where it reports a real status or count. No tile colour is decoration in the work area.

**The Honest Legend Rule.** A legend lists only the statuses present in the data on screen, using the branch's own configured labels.

## Typography

Schibsted Grotesk, self-hosted (latin and latin-ext, 400–700). The scale is tight: page greeting 1.5rem/700, panel titles 1rem/700, body 0.875rem. Rank is carried by weight. Counts use tabular figures.

**The Weight Not Size Rule.** Distinguish levels with weight and colour before adding a larger size.

## Layout

The sidebar is 16rem on desktop and slides in as a drawer on phones. Content runs to a 7xl maximum, with 24px between sections. The dashboard puts what needs a decision ("Waiting on you") beside today's tiles on desktop; on phones, today's tiles come first and each waiting item stacks its title, stamp and button. Table columns are fixed and do not reflow into cards.

## Elevation & Depth

The pages are flat: panels separate by a 1px rule on plaster, never by shadow. The only depth is the glaze on tiles: an inset 2px shade at the bottom and a 1px highlight at the top.

## Shapes

Tiles 3px, stamps 4px, controls 8px, panels 12px. Stamps have a 1.5px border in their text colour.

## Components

- **Tile** (`.tile`, `.tile-present|late|leave|absent|other`): one person-day, with a `title` and screen-reader text giving the name and the status label.
- **Stamp** (`<x-stamp :status>`): maps workflow values to waiting, done, moving, stopped or neutral.
- **Nav count** (`.nav-count`): a saffron count of pending work on the Approvals item.
- **Buttons** (`.btn-primary`, `.btn-quiet`): one primary per view.
- **Panel**: white, 1px rule border, 12px radius, 16/20px padding.

## Do's and Don'ts

- Do give every person a tile in a strip, including people not yet marked.
- Do put the next action as a labelled button on each waiting item ("Submit day", "Approve").
- Do keep stamps on the record after the action; the state is history, not a notification.
- Don't use tile hues for decoration, charts or section accents in the work area.
- Don't add shadows to panels or use gradient text.
- Don't hardcode status names in legends; read them from the branch's configuration.
