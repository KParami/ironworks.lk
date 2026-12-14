# Domain modules (ADR-001, docs/planning/04 §2)

Each business area lives in its own folder and owns its tables, rules and permissions:

```
app/Domain/<Module>/
  Models/      Eloquent models (no business rules in controllers)
  Services/    state changes, transactions, row locks, idempotency
  Policies/    who may do what (deny by default)
  Events/      domain events written to the outbox
  Http/        request validation + response resources (public vs private projections)
```

Modules: Identity, Verification, Catalogue, Geo, Providers, Requests, Quotes, Projects,
Messaging, Notifications, Trust, Localization, Config, Privacy, Revenue, Property,
Rental, Labour, Materials, Employment, Payments, Audit, Portal (seller portal read models). A folder is created by the ticket
that first implements the module. Modules call each other through services/events,
never by writing to another module's tables.
