# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users
- **HR and admin staff** at office PCs: long sessions entering attendance, managing employee records, running payroll and issuing letters.
- **Branch managers** on phones as much as desktops: quick checks of today's attendance, approving leave and reviewing submitted days on the move.
- Also payroll officers, attendance operators and read-only auditors, each limited by role and branch.
Desktop and phone matter equally (confirmed 2026-12-14).

## Product Purpose
Hazri (Urdu: حاضری, "attendance") is a multi-branch HR system for a Pakistani organization: employee records, manual attendance with review, leave, holidays, salary advances, payroll with four-eyes approval, hiring and HR letters. Success: daily attendance and approvals take minutes, payroll is correct and auditable, and nobody has to guess what to do next.

## Positioning
Built around one organization's confirmed rules (30-day salary month with 4 allowed off days, 3 lates = 1 day, branch-scoped access, four-eyes payroll) rather than a generic HR template. Everything is recorded and auditable; nothing is inferred silently.

## Operating Context
Branches (e.g. Lahore head office, Karachi). Work happens daily (attendance, approvals), monthly (payroll, reports, prints) and occasionally (hiring, letters, imports). Printed reports and PDF salary slips leave the system. Hosted on shared hosting (StackCP); PKR currency; Asia/Karachi time.

## Capabilities and Constraints
- Laravel 13 Blade views with Tailwind CSS v4 and Vite; no front-end framework. Server-rendered forms; minimal JavaScript.
- Roles and permissions decide which navigation and actions appear; screens must work for users who see only part of the app.
- Payroll, leave-balance, overtime and tax rules must never be invented in the UI.
- Interface language: English only (confirmed). The Urdu name حاضری may appear as part of the identity.

## Brand Commitments
- Name: Hazri, with حاضری. Nothing else is fixed: colours, type and look are open (confirmed 2026-12-14).

## Evidence on Hand
Demo data via `DemoDataSeeder`; no real screenshots, testimonials or marketing assets. Do not fabricate any.

## Product Principles
1. The next action is always obvious: what is waiting on me, and what do I press.
2. Trust through visible history: states, who did what and when are always shown.
3. Fast on a phone, thorough on a desktop.
4. Calm, dense where needed, never decorative at the cost of speed.

## Accessibility & Inclusion
Keyboard navigable with visible focus, skip link, WCAG AA contrast; many users may be non-native English readers, so plain labels matter.
