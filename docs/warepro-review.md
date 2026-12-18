# WarePro WMS plan review

Dec 18, 2026 · @Jc

Review of the WarePro WMS Master Details Baseline dated December 17, 2026.

## Decision: prove it with Rudy Project first, SaaS later

WarePro will be built and proven as a single-client system for Rudy Project at 88 Prestige Brands, decided on December 18, 2026. SaaS work starts only after the pilot meets its success criteria (see Pilot scope and success criteria below).

This is the right order. One real customer will finish the parts the baseline still marks as open: the approval matrix, count targets, dispatch flow and returns rules. Building sign-up, billing and plan tiers before that would spend months on features no one is paying for yet.

The one trap to avoid is a pilot built so tightly around Rudy Project that the SaaS phase becomes a rewrite. A few low-cost choices now prevent that:

| Build now (cheap, avoids a rewrite) | Why |
| --- | --- |
| A `customer_id` column on every business table, applied by one global query scope | Costs hours now; adding it to a live stock ledger later costs weeks and risks data errors |
| Rudy Project’s rules kept in settings tables, not code: approval thresholds, roles, financial visibility, count targets, labels | The baseline already requires this; it is what lets customer two be a setup job |
| One codebase with no Rudy-only branch or forked files | A fork is the usual way a single-client build stops being reusable |
| MariaDB as the database | The team already runs it; customer isolation comes from one application-level scope, backed by leak tests |
| Append-only stock movement ledger and audit log | Needed for the pilot’s own controls, and the hardest thing to retrofit |

Everything else that only matters for many customers (self-serve sign-up, billing, plan tiers, tenant isolation enforcement, provisioning tools) is moved to a later SaaS phase, listed under Later SaaS phase below.

## Strengths of the plan

The baseline is stronger on controls than most early WMS plans, and that is a real selling point in the Philippine mid-market.

- **Configurable from the start.** The rule not to hardcode Rudy Project, plus configurable locations, roles, approvals and financial visibility, is the right foundation for more customers.
- **Inventory changes only on physical confirmation.** “No approval, no movement instruction. No physical confirmation, no inventory update” prevents the phantom-stock problem that kills trust in most WMS rollouts.
- **Segregation of duties is explicit.** No self-approval, independent checkers on receiving and packing, blind counts and reserved Warehouse Manager approvals map well to audit and loss-prevention needs of brand owners and distributors.
- **Financial visibility is separate from transaction authority.** Protecting cost and price at the API and data layer, with logged exports, is the correct design and rare in local competitors.
- **Dispatch is not delivery.** Separate Scanned, Loaded, Dispatched and delivered-with-POD states, with package-level contents, fit store replenishment and B2B distribution well.
- **Master-data governance is mature.** Validation preview, duplicate checks, barcodes stored as text, and audited, time-limited provider access are exactly what onboarding at scale needs.
- **Honest status tracking.** The plan separates planned, developed, tested and released, and states the prototype’s limits plainly. The “no audit, no release” rule is a good habit to keep.

## Gaps and risks in scope and workflows

The biggest risk is not a missing feature: it is that the approval chain is built for a large, well-staffed warehouse, while the first site uses small shelving and likely a small team. The rest are gaps a real WMS needs before go-live or before the second customer.

### Approval weight on a small warehouse

A single bin transfer passes five people or steps (Staff Request, Team Leader Review, Warehouse Manager Approval, instruction, physical move, confirmation). Packing has two independent checks before sealing. With 3 to 6 staff, the Warehouse Manager becomes a queue, and staff will work around the system on paper.

- Make every approval step a configurable rule with an **auto-approve path** (for example, same-zone transfers under a quantity or value threshold, or matched receipts within tolerance).
- Allow **role collapse with audit**: one person may hold Team Leader and checker roles, while the engine still blocks approving one’s own transaction.
- Add **SLA timers and escalation** on pending approvals, and a dashboard of approval wait time, so the cost of control is visible.
- Keep the strict path as the default for Enterprise, and a lighter default for Basic.

### Inventory data model

| Gap | Why it matters | Recommendation |
| --- | --- | --- |
| Inventory ledger design is not stated | Balances that are edited in place cannot be audited or rebuilt | Use an append-only stock movement ledger (one row per move, signed quantity, from/to bin, status, reference document). Balances are derived or cached views. Posted rows are never updated; corrections are reversing entries. |
| Stock states | Accepted, quarantined, reserved, picked, packed, in transit and damaged stock must not mix | Model inventory status as a dimension on the ledger (available, quarantine, reserved, allocated, in-transit, damaged, hold) |
| Lot, serial and expiry | Eyewear and helmets may need serial or batch tracking for warranty; other customers (food, cosmetics, pharma) will need lot and expiry with FEFO | Add optional lot, serial and expiry per SKU, switched on by tenant config. Design the column now even if the pilot does not use it. |
| Units of measure and pack conversions | Brands receive in cartons and issue in pieces | Base UoM per SKU plus conversion table (piece, inner, carton), with barcodes per pack level |
| Reservation and allocation rules | The plan reserves stock on approval but does not say from which bin | Define allocation strategy per tenant: FIFO, FEFO, fixed pick face, least-moves, and partial-allocation behaviour |
| Concurrency on stock moves | Two pickers or a scan plus an import can double-allocate the same unit | Row-level locking or optimistic versioning on bin-SKU balances, idempotency keys on every scan and API call |
| Cancellations and short picks | Not covered | Define cancel-before-pick, cancel-after-pick, short-pick and backorder flows |
| Replenishment | Not covered | Min/max per pick bin, replenishment tasks from reserve storage (needed once racking is used) |
| Costing method | Valuation reports are listed, but no method | Pick weighted average or FIFO per tenant; keep valuation consistent with the customer’s accounting system |

### Floor operations

- **Scanner and mobile use is deferred, but it decides adoption.** Staff cannot type SKU codes at a bin all day. A mobile web picker with camera or Bluetooth scanner support should be in the pilot, not Priority 5.
- **Offline tolerance.** Philippine warehouses lose Wi-Fi and power. Plan a short offline queue on the handheld with server-side validation on sync, or at minimum safe retry with idempotency keys.
- **Label printing.** Bin labels, SKU labels and package ID labels need thermal printer output (ZPL or a print-to-PDF fallback sized for 4x6 and 2x1 labels).
- **Task management.** Receiving, put-away, pick and count should be assignable tasks with status and timestamps; this also feeds the productivity reports.
- **Store-side receiving.** POD requires the store to confirm contents. Decide whether stores log in to WarePro, use a light receiving screen, or confirm through an integration.

### Open business rules

- The full approval matrix, daily cycle count targets, and the reconciliation of Operations Manager (return authorization) versus Warehouse Manager (disposition) are still open. Close these with 88 Prestige before building Priority 2.
- Over-receipt tolerance, partial receipts against a purchase order, and receiving without a purchase order need explicit rules.
- Approval rules that change while requests are pending are handled well in the plan; apply the same versioning to role and permission changes.

## Stack and hosting trade-offs

WarePro is built with Laravel, Vue 3 with Vuetify, and MariaDB, and ships as an installable PWA, decided on December 18, 2026. Laravel is the team’s own stack and MariaDB is what it already runs. The table records the trade-offs weighed before that choice.

| Factor | React + FastAPI + PostgreSQL (proposed) | Laravel + Vue/Nuxt (your usual stack) |
| --- | --- | --- |
| Team speed | Slower if your developers mainly write Laravel; Python skills must be hired or learned | Fastest for your team; existing patterns for auth, queues, Excel and PDF |
| Batteries included | FastAPI is lean: auth, migrations (Alembic), background jobs (Celery or similar), admin screens and file exports are assembled from separate libraries | Built in or first-party: auth, policies, migrations, queues with Horizon, scheduler, mail, notifications; mature Excel import/export libraries |
| Typed API contract | Strong: Pydantic models and an auto-generated OpenAPI spec, useful for future scanner apps and integrations | Good with API Resources and form requests; an OpenAPI spec needs an add-on |
| Frontend | React has the largest pool of developers and component libraries | Vue/Nuxt is what your team already ships; fine for dashboards and a mobile web scanner screen |
| Data and AI work later | Python is better for forecasting, slotting optimisation and AI features | Possible, usually through a separate Python service |
| Who maintains it | Matters if the baseline’s author or 88 Prestige expects a Python codebase | Matters if your team carries support and SLAs long term |

### Database

- **MariaDB** (chosen) handles concurrent stock moves with InnoDB row locks (`SELECT … FOR UPDATE`) and per-tenant settings in JSON columns, and the team already operates it.
- It has no row-level security, so customer isolation rests on the application: every customer-owned model uses one `customer_id` scope that refuses to run without a customer set. Automated tests fail if a model skips the scope or a query returns another customer’s rows.
- The leak tests run on every change, and join the release audit before the SaaS phase holds several companies’ inventory.

### Hosting

- **Replit** is a quick place to build and demo, which suits Phase 1 and 2. For production, a WMS needs control over backups and point-in-time recovery, region, uptime, direct database access for support, and predictable cost per tenant. Check each of these against Replit’s current terms before committing; the baseline itself notes Replit is not yet a WarePro deployment.
- **A VPS you run** (your current practice) gives full control and low cost, but you carry patching, monitoring, backups and on-call duty. For a paid SLA, pair it with managed MariaDB or a tested backup and restore runbook.
- **Managed cloud** (managed MariaDB plus containers in a Singapore region) costs more per month but removes most of the database operations burden; worth it once there are several paying tenants.

### Floor devices

Build the scanner screens as a mobile web app (PWA) that works with phone cameras and Bluetooth or Android handheld scanners in keyboard mode. This avoids a separate native app for the pilot, whichever backend you choose.

Open question: who will own and maintain the code. The baseline proposed React and FastAPI, so confirm with 88 Prestige that no one expects a Python codebase.

## Roadmap order

The baseline puts users, roles, the approval engine and the audit trail in Priority 4, yet receiving and transfers in Priority 2 cannot run without them. XLSX import (Priority 5) is also needed before go-live to load Rudy Project’s master data and opening balances. Priorities 1 to 4 below make up the pilot; Priority 5 follows once the pilot is live, and the SaaS phase comes last.

| Order | Current baseline | Recommended |
| --- | --- | --- |
| 1 | Hosting, database, auth, product master, SKUs, barcodes, warehouse and bins | Foundation: auth, users, roles and permissions, audit log, stock movement ledger, product/SKU/barcode, locations, XLSX import for master data and opening balances, label printing, `customer_id` on every table |
| 2 | Receiving/QC, put-away, bin transfer, consolidation, inventory controls, stock request and reservation | Inbound: receiving and QC with approval rules (role plus quantity or value threshold), quarantine, put-away, mobile scan screens |
| 3 | Picking, verification, packing, package IDs, dispatch, POD | Outbound: stock request, reservation and allocation, pick, verify, pack with package IDs, dispatch release, POD |
| 4 | Users/roles, approval configuration, returns, cycle counting, reconciliation, audit trail | Control: blind cycle count and variance approval, inventory adjustments, returns and disposition, bin transfer |
| 5 | Dashboards, reports, Excel import/export, scheduled reports, APIs | After go-live: dashboards, scheduled reports, consolidation, financial valuation, approval matrix configuration screens, integrations |
| Later | Not in the baseline | SaaS phase: tenant isolation, provisioning, plan tiers, billing (see Later SaaS phase) |

## Pilot scope and success criteria

The pilot is proven when one warehouse runs on WarePro alone for 4 straight weeks and meets the targets below. Agree the exact figures with 88 Prestige before build starts, and measure the current accuracy at the opening count so the improvement can be shown.

### In scope

1. One Rudy Project warehouse with its shelving, layers and bins.
2. Roles: Warehouse Manager, Team Leader, Warehouse Staff, and read-only Requestor.
3. Product, SKU variant and barcode master loaded by XLSX import, with opening balances per bin from a blind count.
4. Receiving with independent check, quarantine for rejects, and Warehouse Manager handling of discrepancies.
5. Put-away with scan-to-confirm on a phone or handheld.
6. Stock request, approval, reservation, pick, verify, pack with package ID labels, dispatch release and POD confirmation.
7. Blind cycle count with recount and Warehouse Manager-approved adjustment.
8. Returns into quarantine with Warehouse Manager disposition.
9. Reports: stock on hand by SKU and bin, movement history per SKU, pending approvals, and discrepancies, with Excel export.

### Out of scope for the pilot

Consolidation, scheduled reports, executive and accounting dashboards, financial valuation (unless 88 Prestige requires it), integrations with ERP or ecommerce, automation hardware, and anything in the Later SaaS phase.

### Success criteria (proposed)

| Measure | Proposed target | How it is measured |
| --- | --- | --- |
| Paper side-ledger | None for 4 consecutive weeks | Every receipt, move, pick and count recorded in WarePro |
| Inventory accuracy | 99% or better at SKU and bin level | Blind cycle counts over the 4 weeks, compared with system balances |
| Dispatch accuracy | 99.5% or better of packages with correct contents | POD confirmations and store discrepancy reports |
| Approval wait | Median under 4 working hours; none older than 1 working day | Approval timestamps in the audit log |
| Receiving speed | Accepted goods available to pick the same working day | Receipt-to-put-away timestamps |
| Reliability | No data loss; system available during operating hours at least 99% of the time; one restore tested | Uptime monitoring and the restore test record |
| Open defects | No open critical defects at the end of the 4 weeks | Defect log |
| Customer sign-off | 88 Prestige accepts the system and agrees to continue on a paid basis | Signed acceptance |
| Reusable build | No Rudy-specific code; a second, fictional customer can be set up from settings alone in under one day | A dry run using the existing dummy dataset |

The last row is the bridge to SaaS: if it passes, the pilot has also proven that WarePro can take a second customer without redevelopment.

### Release control

Keep “no audit, no release”, but split the 20 levels: automate the repeatable ones (validation, duplicate prevention, permissions, calculation accuracy) as tests that run on every change, and keep the full manual audit for pilot go-live and major releases. Otherwise the gate will slow every small fix during the pilot.

## Later SaaS phase (deferred until the pilot is proven)

None of this is built for the pilot. It starts only after Rudy Project meets the success criteria, and the cheap choices under the Decision section keep it from becoming a rewrite.

| Area | Pilot (now) | SaaS phase (later) |
| --- | --- | --- |
| Tenancy | One customer, `customer_id` on every table, one global query scope | MariaDB with the same customer scope, automated cross-customer leak tests added to the release audit |
| Hosting | One instance dedicated to 88 Prestige | Shared multi-customer platform; dedicated instance only as an Enterprise option |
| Sign-up and onboarding | Your team sets up the customer and loads data by XLSX import | Provisioning screen or script: new customer, default roles, approval templates, import workspace in under a day |
| Billing | A normal contract and invoice | Usage counters (warehouses, users, SKUs, transactions), plan pricing, billing system |
| Plan tiers | Not built | Basic, Advanced and Enterprise enforced by a plan-features table at the API layer |
| Configuration vs customization | All Rudy rules in settings; no Rudy-only code | Written rule in contracts: settings are included, anything else goes into the shared product or is refused |
| Support access | Your developers support one customer directly, with access logged | Platform-admin role, time-boxed and customer-approved support sessions |
| SLA | Support hours and response times agreed in the pilot contract | Published SLA tiers and maintenance windows |
| Backups | Daily backup, off-site copy, one tested restore before go-live | Point-in-time recovery and per-customer export and restore |
| Market reach | Store-replenishment warehouse like Rudy Project | 3PL multi-client stock, lot and expiry for food and pharma, marketplace integrations |

### Data Privacy Act: applies to the pilot too

The pilot already holds personal data: staff accounts, driver and helper names, vehicle plates and store contacts. The Data Privacy Act of 2012 (RA 10173) applies from day one, not only in the SaaS phase.

- **Roles.** 88 Prestige is the personal information controller; you are the personal information processor. Sign a data processing agreement as part of the pilot contract.
- **Breach notice.** The controller must notify the National Privacy Commission and affected people within 72 hours of knowing of a notifiable breach, and should require the processor by contract to report promptly ([Baker McKenzie summary](https://resourcehub.bakermckenzie.com/en/resources/global-data-and-cyber-handbook/asia-pacific/philippines/topics/security-requirements-and-breach-notification)). Agree an incident process with 88 Prestige.
- **Registration and DPO.** Check registration and Data Protection Officer duties under [NPC Circular 2022-04](https://privacy.gov.ph/wp-content/uploads/2023/05/Circular-2022-04.pdf) with a privacy lawyer.
- **Controls.** Collect only what dispatch needs, encrypt in transit and at rest, keep the planned access logs, and agree how data is returned or deleted at contract end.

## Market: who serves this space and where WarePro can win

This section is for the later SaaS phase. The Philippine market is crowded at the ecommerce and enterprise ends, but thin for an affordable, control-first WMS for mid-size brand owners and distributors that supply their own stores. That is where the Rudy Project pilot sits, and it is WarePro’s best opening.

### Demand

Warehousing is still leasing well in 2026: Luzon requirements reached 292,000 sqm in Q3, more than double a year earlier, with transport and storage firms taking about 47% and wholesale and retail about 19%, according to Lobien Realty Group estimates in the [Manila Bulletin, Nov 18, 2026](https://mb.com.ph/2026/11/18/ph-warehousing-holds-its-ground-as-the-economy-slows). The same piece puts Luzon occupancy near 95%, so operators are under pressure to use existing space better, which is a WMS argument.

### Competitors

| Vendor | Segment | Model and price | Relevant strengths |
| --- | --- | --- | --- |
| [Anchanto](https://explore.anchanto.com/en-ph/?p=133954) | 3PLs, distributors, multi-brand operators | Demo and quote; no public price | Makati team with on-site visits, batch/serial/expiry, multi-client billing and client portal, 200+ integrations, ISO 27001 |
| [HashMicro WMS](https://hashmicro.com/ph/warehouse-management-system) | SME to enterprise, part of its ERP | Custom quote by warehouses, users, modules, devices and migration | Lot, serial and expiry, FIFO/FEFO, camera scanning cycle counts, BIR-related inventory records, AI features |
| [Unicommerce](https://unicommerce.com/blog/wms-philippines) | Ecommerce and D2C sellers | Cloud; price not published | 280+ integrations, FIFO/FEFO, bin management |
| [Zoho Inventory](https://www.zoho.com/en-sg/inventory/pricing-comparison/?src=footer) | Small businesses | US$29 to US$249 a month billed annually, 1 to 10 locations, up to 10 users | Cheap, self-serve, multi-location stock |
| SiteGiant, Focus WMS, AC2 WAVE, Solomon, 3MWorks | Ecommerce sellers and SME to mid-size distributors | Mostly quote-based | Listed among PH options by [Unicommerce’s 2026 roundup](https://unicommerce.com/blog/wms-philippines) |
| Blue Yonder, Oracle NetSuite | Large enterprises | Described as expensive or high cost in the same roundup | Forecasting, labour management, robotics, full ERP |

### Where WarePro can win

- **Control-first positioning.** Segregation of duties, blind counts, independent checks, financial-field protection and package-level dispatch records are WarePro’s differentiators. Competitors lead with integrations and AI; few lead with audit and loss prevention. Sell to brand owners and distributors that lose stock to shrinkage and store disputes.
- **Small-shelving, store-replenishment warehouses.** Bin-level control for fashion, eyewear, sporting goods and electronics accessories with size and colour variants, shipping to own stores and mall concessions. This is a narrower and less contested segment than marketplace fulfilment.
- **Local delivery model.** Peso pricing, Philippine-based onboarding, master-data migration done for the customer, and Filipino-language training. The baseline’s provider-assisted setup already fits this.
- **Price between Zoho and the quote-only vendors.** A one-time setup fee plus a monthly fee per warehouse with user bands is a reasonable hypothesis to test with the pilot; set figures after measuring your onboarding and support hours.

### Where not to compete yet

- **Marketplace ecommerce fulfilment** (Shopee, Lazada, TikTok Shop order sync), where Anchanto and Unicommerce have hundreds of integrations.
- **3PL multi-client operations**, the largest leasing group, until WarePro has a stock-owner dimension, client portal and storage and handling billing.
- **Cold chain and pharma**, until lot, expiry and FEFO are built and proven.

## Recommended next steps

Settle the choices that shape the database before any more screens are built; the prototype’s visual work can carry over, but its local-storage data model cannot.

For the pilot:

- [ ] Decide who owns and maintains the code, then pick the framework (FastAPI or Laravel) on that basis.
- [ ] Use MariaDB with `customer_id` on every table from the first migration.
- [ ] Write the stock movement ledger design: statuses, reversing entries, locking, idempotency, and where lot, serial, expiry and units of measure fit.
- [ ] Finish the approval matrix with 88 Prestige, including automatic approval below set limits and which roles one person may hold.
- [ ] Agree the pilot scope and the success criteria targets with 88 Prestige.
- [ ] Re-order the roadmap so roles, audit log, ledger and XLSX import come first.
- [ ] Choose pilot hosting with daily backups and a tested restore; keep Replit for prototyping if useful.
- [ ] Include a data processing agreement and incident process in the pilot contract; confirm NPC registration duties with counsel.

After the pilot is proven:

- [ ] Review the success criteria results and the hours spent on onboarding and support.
- [ ] Start the Later SaaS phase: tenant isolation, provisioning, plan tiers and billing, priced from those measured hours.

## Sources

- [Manila Bulletin: PH warehousing holds its ground as the economy slows (Nov 18, 2026)](https://mb.com.ph/2026/11/18/ph-warehousing-holds-its-ground-as-the-economy-slows)
- [Unicommerce: Top 10 cloud-based WMS in the Philippines (2026)](https://unicommerce.com/blog/wms-philippines)
- [Anchanto: WMS for the Philippines](https://explore.anchanto.com/en-ph/?p=133954)
- [HashMicro: Warehouse Management System, Philippines](https://hashmicro.com/ph/warehouse-management-system)
- [Zoho Inventory pricing comparison](https://www.zoho.com/en-sg/inventory/pricing-comparison/?src=footer)
- [HashMicro: Warehouse management system cost in Singapore (Oct 2026)](https://www.hashmicro.com/blog/warehouse-management-system-cost/)
- [Baker McKenzie: Philippines security requirements and breach notification](https://resourcehub.bakermckenzie.com/en/resources/global-data-and-cyber-handbook/asia-pacific/philippines/topics/security-requirements-and-breach-notification)
- [National Privacy Commission Circular 2022-04](https://privacy.gov.ph/wp-content/uploads/2023/05/Circular-2022-04.pdf)

Prices and vendor details as read on these pages on December 18, 2026.
