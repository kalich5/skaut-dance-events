# Skaut Dance Events — Master Specification

## Purpose
This is the authoritative navigation and control document. Detailed requirements
and implementation phases are split into focused Markdown files so Claude Code
loads only the context needed for the current task.

## Identity
- Plugin: Skaut Dance Events
- Slug: `skaut-dance-events`
- Namespace: `SkautDance\Events`
- Text domain: `skaut-dance-events`
- DB suffix: `sd_`
- Default currency: CZK
- Temporary reservation: 15 minutes
- Payment due: 3 days
- Grace period: 24 hours
- Variable symbol: `YYYY` + 6 digits, shared across all events in a site/year,
  never reused.

## Current phase
**Phase 01 — Architecture Bootstrap**
Status: READY (phase file awaiting user approval)
File: `docs/phases/01-architecture-bootstrap.md`

## Supported Platform and Compatibility

The plugin is explicitly written and tested for:

- WordPress 7.0 and newer
- PHP 8.3 and newer

Every phase that adds executable behavior must include appropriate automated tests.
CI must validate at least WordPress 7.x with PHP 8.3 and should additionally test
newer supported versions where practical.

When designing tests, Claude Code should inspect the existing **Skaut Documents**
repository/tests, if available, and use it as a reference for WordPress test
bootstrap, fixtures, factories, integration tests, Multisite setup and CI. This is
reference-only; it is not a runtime dependency.

## Documentation model
- WHAT: `docs/requirements/`
- WHEN/HOW: `docs/phases/`
- WHY: `docs/decisions/`
- STATUS: `docs/IMPLEMENTATION-STATUS.md`

## Requirement index
1. Project scope
2. Domain model
3. Events
4. Halls and layout
5. Ticket types and pricing
6. Orders and checkout
7. Reservations
8. Payments
9. Emails
10. Check-in
11. Reports and exports
12. Security and GDPR
13. Accessibility and performance
14. Testing and compatibility

See `docs/requirements/README.md`.

## Phase roadmap
00 Repository Audit
01 Architecture Bootstrap
02 Database Foundation
03 Domain Foundation
04 Admin Framework
05 Events
06 Hall Templates
07 Hall Editor
08 Event Hall Snapshot
09 Ticket Types and Pricing
10 Public Hall Map
11 REST API
12 Reservation Engine
13 Cart and Selection
14 Checkout
15 Order Engine
16 Variable Symbols
17 Payment and QR
18 Email System
19 CSV Payment Import
20 Payment Matching
21 Order Administration
22 Payment Administration
23 Dashboard
24 Reports
25 Exports
26 Check-in Foundation
27 Accessibility
28 Responsive UX
29 Security Audit
30 GDPR Review
31 Performance Audit
32 Load and Database Testing
33 Full Automated Test Suite
34 CI/CD Completion
35 Documentation Completion
36 Demo Data
37 Real-world Test
38 Admin UAT
39 Production Configuration
40 Backup and Recovery
41 Release Candidate
42 Production Release
43 First Event Preparation
44 Sales Monitoring
45 Event Closure
46 Event Day
47 Post-event
48 New Event / New Year
49 Maintenance
50 Future Extensions

## Development contract
Every phase must implement only its scope, preserve previous functionality, include
tests, pass static analysis, receive a diff/security review, update documentation
and status, and leave a coherent repository.

## Definition of Done
Implementation complete; tests passing; PHPStan and PHPCS/WPCS passing; JS checks
passing where relevant; security and Multisite reviewed; docs/ADRs updated; safe
migrations; no unrelated changes; diff reviewed; status updated; next phase identified.

## Annual workflow
Create Event → choose Hall Template → snapshot → adjust layout → configure
seats/tables → ticket types → prices → sales period → payment → open sales →
monitor → reconcile → close → check-in → archive → new event/year.

## Core business rules
- Multiple events may exist in the same year.
- Hall templates are reusable and event halls are independent snapshots.
- Individual seats and whole-table purchases are supported.
- Whole-table purchase is atomic.
- Guest checkout; no WP account required.
- Server is authoritative.
- Reservations last 15 minutes.
- Orders are due after 3 days; 24-hour grace follows; then unpaid orders are
  cancelled automatically (can be disabled per event).
- Order statuses: Pending Payment, Overdue, Paid, Cancelled.
- Variable symbols are unique per site/year (year of order creation) and never
  reused.
- Ambiguous payments are not auto-marked paid; late, over- and underpayments are
  flagged for manual review.
- Attendee names per ticket are optional.
- Bank CSV import: Fio preset plus generic saved column mapping.
- Personal data is anonymized manually by an admin; financial records are kept.
- Network activation provisions tables for all existing and new sites.
- Each phase file is completed and approved before the phase starts.

## Future extensions
Bank APIs (incl. Fio API), PDF/QR tickets, waiting lists, promo codes, invoices,
multilingual admin UI, refunds, SMS, advanced analytics, automatic data retention
and advanced hall editor features (multi-select, z-order, locking, touch editing)
are future architecture targets, not MVP requirements.
