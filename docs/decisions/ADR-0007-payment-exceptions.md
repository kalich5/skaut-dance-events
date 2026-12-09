# ADR-0007 — Payment Exceptions

## Status
Accepted

## Context
Requirements did not define handling of payments that arrive after cancellation,
overpayments or underpayments. Refunds are a future extension.

## Decision
Only an exact, unambiguous match (one order by variable symbol, same currency,
amount equal to outstanding, order Pending Payment or Overdue) is applied
automatically. Late, over-, under- and duplicate payments and unknown symbols are
flagged **Needs Review** without changing order state. A Payment Manager resolves
them manually; money returned outside the plugin is recorded as a note.

## Alternatives
Treating overpayment as paid, or restoring cancelled orders on late payment.
Rejected for the MVP: both can change order state or inventory without a human
decision.

## Consequences
Payment administration needs a review queue and resolution actions with audit
notes.

## Related Requirements
08, 11

## Related Phases
20, 22
