# ADR-0002 — Custom Database Tables

## Status
Accepted

## Decision
Core transactional data uses custom relational tables instead of posts/postmeta.

## Rationale
Reservations, payment matching, reporting, indexes and concurrency require
predictable relational storage.
