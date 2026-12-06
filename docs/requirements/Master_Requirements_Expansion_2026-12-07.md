# IRONWORKS.LK — Master Requirements Expansion
## Central Business Administration, Revenue Management, Customer Support and Platform Operations

### 1. Product Vision

IRONWORKS.LK must be developed as a complete, commercially operable, scalable construction marketplace ecosystem, rather than merely a mobile application or listing website.

The approved architecture remains:

- One Flutter mobile application with distinct Customer Mode and Service Provider Mode.
- One public website.
- One centralized web-based administration and business management system.
- One Laravel backend.
- One PostgreSQL database.
- Shared authentication, authorization and security infrastructure.
- Sinhala, Tamil and English language support.

The platform owner must be able to manage daily business operations without depending on a developer for routine configuration and content changes.

### 2. Requirements Gap Assessment

Before implementation, review all existing:

- Master SRS documents.
- Architecture Decision Records.
- Requirements Traceability Matrix.
- Implementation addendums.
- Progress trackers.
- Owner Decision Register.
- Existing database schemas.
- API contracts.
- GitHub branches and pull requests.
- Completed and planned work packages.

Identify which requirements below are already implemented, partially implemented, planned, missing or blocked.

Do not duplicate existing functionality or create conflicting implementations.

### 3. Customer Support and Help Centre

Implement a centralized customer support system accessible from the mobile application, website and admin dashboard.

Include:

- Support ticket creation.
- Unique ticket reference numbers.
- Customer and provider support categories.
- Ticket priorities and statuses.
- Secure screenshot and document attachments.
- Staff assignment and reassignment.
- Ticket escalation.
- Internal staff notes.
- Customer-visible conversations.
- Live support chat and asynchronous messaging.
- Ticket history.
- Ticket reopening.
- Response and resolution SLA tracking.
- Email, push and in-app notifications.
- Customer satisfaction ratings.
- Configurable FAQs and knowledge base.
- Complaint management.
- Feature suggestions and bug reports.
- Support analytics.
- Staff availability and business hours.

Protect user privacy and maintain complete access-control and audit requirements.

### 4. Central CMS and Remote Configuration

The admin dashboard must centrally manage configurable website and mobile application content.

Include:

- Homepage content.
- Promotional banners.
- Advertisement placements.
- Service categories and subcategories.
- Service locations.
- Static pages.
- FAQs.
- Blog and news content.
- Contact information.
- Navigation configuration using supported components.
- App onboarding content.
- Translations.
- SEO metadata.
- Terms and privacy policy versions.
- Feature flags.
- Maintenance mode.
- Minimum supported application versions.
- Optional and mandatory update notifications.
- Scheduled publishing.
- Draft and published states.
- Preview functionality.
- Content version history.
- Rollback.
- Cache invalidation.

Support separate website and app placements where required.

Remote configuration must use validated and versioned schemas, safe defaults, and compatibility controls. Do not implement arbitrary remote code execution or bypass app-store update requirements.

### 5. Advertisement Management

Implement a complete self-service and staff-managed advertisement platform.

Support:

- Homepage banners.
- Sponsored business profiles.
- Featured service providers.
- Promoted marketplace listings.
- Warehouse listing promotions.
- Product advertisements.
- Supplier advertisements.
- Corporate advertising packages.
- District and category targeting.
- Campaign start and end dates.
- Advertisement inventory.
- Configurable placement pricing.
- Advertisement artwork submissions.
- Approval and rejection workflows.
- Advertisement scheduling.
- Automatic expiry.
- Renewals.
- Campaign pause and resume.
- Payment and invoice integration.
- Advertiser dashboards.
- Impressions and clicks.
- Attributable inquiries.
- Campaign performance reports.
- Abuse and invalid-traffic prevention.
- Clear sponsored-content labeling.

Advertisements must not be activated before required approval and verified payment, except for explicitly authorized free promotional campaigns.

### 6. Subscription and Entitlement Management

Implement configurable subscription packages.

Include:

- Free and paid plans.
- Monthly and annual billing options.
- Individual and business packages.
- Feature entitlements.
- Usage limits.
- Promotional pricing.
- Free trials.
- Discount codes.
- Subscription upgrades and downgrades.
- Renewals and cancellations.
- Expiry notifications.
- Grace periods.
- Subscription history.
- Failed payment handling.
- Revenue and churn reporting.

Enforce entitlements server-side.

Do not hardcode commercial prices, tax rules or final package benefits.

Review applicable Google Play billing and payment policies before production activation.

### 7. Finance and Revenue Management

Implement a centralized platform finance and operational accounting module.

Support:

- Income categories.
- Expense categories.
- Revenue tracking.
- Payment transactions.
- Pending payments.
- Bank transfer verification.
- Configurable payment gateway adapters.
- Payment reconciliation.
- Outstanding balances.
- Invoices.
- Payment receipts.
- Credit notes.
- Refunds.
- Discounts.
- Tax configuration.
- Financial adjustments.
- Daily, monthly and annual reports.
- Revenue by product, subscription and advertisement.
- Expense reporting.
- Cash flow reporting.
- Net operational income reporting.
- PDF, Excel and CSV exports.
- Finance staff permissions.
- Configurable approval thresholds.
- Financial audit records.

Use exact decimal monetary calculations and an auditable ledger model.

Posted financial records must not be silently edited or deleted. Corrections must use authorized reversal or adjustment workflows.

Verify payment gateway webhooks, enforce idempotency, prevent duplicate charges and reconcile provider records.

Distinguish invoices, payment receipts, collected cash, platform revenue, liabilities and refunds.

Do not introduce customer-fund custody, escrow, stored-value wallets, lending or provider payouts without separate approved requirements and legal review.

### 8. Invoice and Billing System

Implement professional automated billing documents.

Include:

- Unique invoice numbering.
- Configurable legal entity details.
- Customer and business billing profiles.
- Itemized invoices.
- Taxes where applicable.
- Discounts.
- Payment references.
- Due dates.
- Payment statuses.
- PDF generation.
- Email delivery.
- In-app invoice access.
- Payment receipt generation.
- Credit notes.
- Refund records.
- Resending and downloading invoices.
- Invoice audit history.

Maintain separation between platform billing and quotations or invoices issued by independent service providers.

Final invoice formats and tax requirements remain subject to the approved legal entity and applicable law.

### 9. User and Business Management

Provide authorized administrators with centralized management of:

- Customer accounts.
- Individual service providers.
- Contractors.
- Businesses.
- Suppliers.
- Warehouse owners.
- User profiles.
- Business memberships.
- Verification status.
- Account status.
- Subscription history.
- Advertisement history.
- Marketplace activity.
- Payment history.
- Complaints.
- Reviews.
- Support tickets.
- Suspensions and appeals.
- Account deletion requests.
- Data export requests.
- Security session management.

Implement role-scoped access, data minimization and access logging.

Administrators must not be able to view plaintext passwords, OTP secrets, authentication tokens or unrestricted private user conversations.

### 10. Staff Management and Access Control

Implement configurable staff roles and granular permissions.

Support Super Admin, Operations, Finance, Customer Support, Advertisement Management, Content Management, Verification, Moderation, Marketing, Security and Auditor roles.

Include:

- Custom roles.
- Staff onboarding and offboarding.
- Mandatory staff MFA.
- Least-privilege access.
- Staff activity history.
- Assignment queues.
- Sensitive-action approvals.
- Segregation of financial duties.
- Session revocation.
- Audit logs.

Prevent unauthorized privilege escalation and cross-business data access.

### 11. Marketing and Notification Centre

Support push notifications, email, SMS and in-app notifications through configurable adapters.

Include:

- User segmentation.
- District targeting.
- Service-category targeting.
- Customer and provider targeting.
- Subscription-based targeting.
- Scheduled campaigns.
- Multilingual templates.
- Delivery monitoring.
- Campaign performance.
- User preferences.
- Consent management.
- Unsubscribe controls.
- Rate limits.
- Notification budgets.
- Transactional and marketing notification separation.

### 12. Marketplace Trust and Safety

Include:

- Fake profile reporting.
- Duplicate listing detection.
- Scam and fraud reporting.
- User blocking.
- Listing moderation.
- Review moderation.
- Complaint escalation.
- Customer-provider dispute management.
- Secure evidence attachments.
- Appeals.
- Moderation history.
- Suspicious activity alerts.
- Transparent verification status.

Do not represent platform verification as a guarantee of professional competence or project quality.

### 13. Analytics and Business Intelligence

Provide central reporting for:

- User growth.
- Daily and monthly active users.
- District performance.
- Service-category demand.
- Provider activity.
- Customer requirements.
- Quotations.
- Marketplace conversions.
- Advertisement performance.
- Revenue.
- Expenses.
- Subscriptions.
- Churn.
- Support performance.
- Moderation.
- Fraud indicators.
- Application performance.
- API errors.

Define each metric clearly and distinguish observed data from estimates.

Maintain privacy-preserving analytics and avoid unnecessary location tracking.

### 14. System Operations and Maintenance

Implement appropriate operational controls for:

- API health monitoring.
- Database health monitoring.
- Background job monitoring.
- Queue failures.
- Storage capacity.
- Email and SMS delivery status.
- Error logs.
- Application crash reporting.
- Backup monitoring.
- Restore testing.
- Security alerts.
- Audit verification.
- Maintenance mode.
- Feature flags.
- Data retention.
- Scheduled cleanup.
- Environment configuration.
- Incident management.

Secrets and production infrastructure credentials must remain securely managed outside ordinary CMS configuration.

### 15. Admin Dashboard UX

The admin interface must be professional, responsive, modular and suitable for daily commercial operations.

Include:

- Central dashboard.
- Role-based navigation.
- Global authorized search.
- Filters.
- Pagination.
- Sorting.
- Date-range selection.
- Export options.
- Staff task queues.
- Notifications.
- Approval queues.
- Financial summaries.
- Operational alerts.
- Empty, loading and error states.
- Accessible forms and tables.
- Clear audit history.

Avoid creating non-functional menu items, placeholder dashboards or misleading sample reports in production.

### 16. Engineering and Testing Requirements

For every module:

- Define functional and non-functional requirements.
- Define acceptance criteria.
- Update database and API contracts.
- Implement server-side authorization.
- Preserve privacy and security.
- Implement appropriate automated tests.
- Include negative and abuse-case tests.
- Include multilingual testing.
- Include mobile and web integration tests where applicable.
- Include local manual QA instructions.
- Update the Requirements Traceability Matrix.
- Maintain documented GitHub pull requests.
- Update the progress tracker with actual verification evidence.

### 17. Owner Decisions and External Dependencies

Keep the existing unresolved Owner Decisions open, including hosting, production SMS, malware scanning, independent security review, branding, legal entity, pilot districts and data retention.

Continue independent development with secure local mocks and fail-closed defaults where appropriate.

Do not purchase external services, activate unapproved payments, expose unscanned files or bypass security requirements.

### 18. Required Deliverables

First provide a comprehensive gap assessment containing:

1. Existing coverage against this addendum.
2. Missing or incomplete requirements.
3. Architecture and database impacts.
4. API and mobile application impacts.
5. Admin dashboard impacts.
6. Security and compliance dependencies.
7. Updated requirements traceability.
8. Proposed work-package IDs.
9. Development order and dependencies.
10. Acceptance criteria and testing strategy.
11. Impact on existing branches and pull requests.
12. Production launch blockers.

Update the master specification and roadmap without reducing any existing approved requirements.

Preserve existing working implementations and continue through the approved incremental PR workflow.

Do not perform an unnecessary architecture rewrite, merge without authorization, force-push or deploy to production.

The final objective is a complete, maintainable and commercially operable IRONWORKS.LK platform with centralized business control.