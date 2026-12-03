# 09 — Decisions and Open Questions

### D-071 — Automatic cron without migration reloads

**Decision:** The browser bootstrap installer keeps the original single-request migration command. After migrations and database verification, it installs and reads back its five-minute crontab entry before marking bootstrap complete and opening the existing ministry wizard. It does not wait for the first heartbeat or expose a separate plain progress page. Host restrictions appear as errors within the styled database setup page. Retries keep the existing application encryption key and replace only the installer's marked cron entry.

**Reason:** User clarified on 2026-12-03 that automatic cron setup is required for new installations; the rejected behavior was the 108 browser reloads and detached progress page, not cron provisioning.

**Status:** Implemented in source. Fresh shared-host installation, cron entry verification, and first-heartbeat delivery still require live verification.

### D-070 — Browser push test errors identify the failing stage

**Decision:** A member's test push uses the subscription just saved for that browser without another registration write. The test endpoint returns safe codes for a missing or unreadable server subscription and provider rejection. When the push provider returns `404` or `410`, the member page removes that expired browser capability, registers a new endpoint, and retries the test once. A second expired response removes the replacement and reports that browser push could not be verified. The profile reports session expiry, throttling, the provider code, or the HTTP status of a non-JSON host response, while keeping the subscription endpoint and keys private.

**Reason:** A member reported a generic browser-notification save error after successfully turning notifications off and on before pressing the test button, 2026-12-03. The live log identified `push_rejected_410`, a push-provider response that treats the saved endpoint as expired.

**Status:** Source recovery and focused browser tests added. End-to-end push receipt after deployment remains unverified.

### D-069 — Expose program reminders for live delivery testing

**Decision:** The Programs reminder control is enabled by default for future scheduled or ready programs when installation email delivery is active. It stays absent for live or started programs. Members can create a real subscription and compare scheduler scans with email and browser delivery. Scheduler heartbeat alone does not prove delivery.

**Reason:** User direction, 2026-12-03, after the live installation displayed a recent host scheduler heartbeat and reminder scan with zero active requests. This supersedes the hidden-control portions of D-062, D-064, and D-066.

**Status:** Enabled in source with focused contract and browser-route coverage. Deployed end-to-end delivery remains to be verified.

### D-068 — Browser permission and email failure states

**Decision:** Browser staff permission denials render the branded 403 page and offer a safe dashboard link; API/JSON denials keep their structured error. Email connection and template test failures stay on the Email workspace with safe validation feedback. Staff verification send failures stay on Security with a clear notice and an Email settings link for authorized administrators. Provider exception messages are not returned to users or written to public-facing status fields.

**Reason:** User-reported blank technical permission response and 500-style email failure experience, 2026-12-03.

**Status:** Implemented in source with focused feature coverage; database-backed and deployed browser verification remain release gates.

### D-061 — Durable permission-scoped notification delivery

**Decision:** Transactional and operational notifications use an installation-local database outbox and delivery history. Events have idempotency keys; per-recipient template variables are encrypted; permission audiences resolve from current active grants and exact resource scope; recipients are deduplicated by normalized address. Important failures retain bounded safe codes, exponential retry timing, and a staff-visible manual retry. Delivery failure never rolls back or discards the originating user submission. Host cron plus the database remains the portable baseline, with a bounded immediate attempt permitted for time-sensitive reminders.

**Reason:** Explicit user direction, 2026-12-02. Direct controller mail calls and silent template/SMTP failures do not provide reliable recovery, scoped routing, or shared-hosting observability.

**Status:** Core outbox, email and Web Push delivery processors, encrypted per-browser subscription lifecycle, permission recipient resolver, staff history/retry, timezone-safe service reminders, transactional templates, event lifecycle notices, privacy-safe request routing, assignment/escalation, account security, school, and operational failure alerts are implemented in source. Email remains the mandatory fallback and database-backed reliability verification remains a production release gate.

### D-047 - Domain-neutral, brief-driven AI page design

Accepted by user direction, 2026-11-16. Full-page AI design is not restricted to ministry-specific page types, templates, or visual patterns. It may design any legitimate public page described by authorized staff, including business, product, event, campaign, portfolio, publication, directory, service, community, documentation, and experimental pages. The model derives the visitor journey and section composition from the brief while retaining factual accuracy, approved-media boundaries, sandbox restrictions, responsive requirements, staff review, and separate save/publish actions. Content depth guides completeness without selecting a template: concise normally produces 3-6 sections, balanced 5-10, and detailed 7-12, with an explicit single-section brief permitted. Planning may use up to 6,000 output tokens and each generated or revised visual section up to 12,000 when the configured model supports it. Editor document limits and authenticated generation advancement are sized for those richer proposals.

**Status:** Implemented in source. Real-provider, browser visual, accessibility, aggregate performance, and database-backed release verification remain required.

### D-046 - Section-based AI HTML and CSS canvas

Accepted by user direction, 2026-11-14. AI page design no longer composes the registered native-element schema. It plans a visitor journey, then produces independently editable sections containing semantic HTML, self-contained responsive CSS, a plain-text fallback, and no executable JavaScript. Generated text nodes expose stable editable markers, and optional media placeholders expose typed slots that staff fill only through the installation media library; raw HTML and CSS remain available as an advanced escape hatch. Every section is validated separately, rendered in an opaque sandbox, inherits the installation theme through an explicit token bridge, reports its bounded height to the parent page, and remains independently reorderable, duplicable, removable, manually editable, or AI-revisable. The manual native-element builder and its existing element-level AI revision remain available but are not full-page AI generation constraints. Arbitrary AI JavaScript, remote resources, forms, embedded frames, and inline event handlers are excluded from the initial release.

**Status:** Implemented in source. Real-provider generation, browser visual review, accessibility review, and public navigation behavior remain release gates.

### D-045 - Provider connection and model capability are separate checks

Accepted by user direction, 2026-11-14. AI route verification first checks each configured provider credential once through its lightweight model-list endpoint, then tests every selected model independently with a compact page-composition contract. The probe permits up to 8,192 combined reasoning and visible-output tokens so reasoning-capable models are not falsely rejected at the former 1,600-token cutoff. A model is tested with strict JSON Schema first and one bounded JSON-object fallback when the provider rejects or cannot honor that schema mode. OpenRouter upstream fallbacks are disabled during verification and generation so the configured model is the model actually used; its response-healing plugin may repair JSON syntax, after which the same authoritative local schema/compiler validation still runs. Provider authentication, transport, model capability, and internal response-processing failures remain distinct; an internal application parsing failure does not mark a model incompatible or erase prior compatibility evidence. Runtime structured generation uses the same response extraction and fallback policy as verification.

**Status:** Implemented in source. Live provider checks and release-browser verification remain required.

### D-043 - Page AI transport and route verification upgrade

Accepted by user direction, 2026-11-13. This supersedes the all-models-must-pass route activation rule in older AI documentation. Test each configured provider/model independently with a bounded nested composition probe. A passing primary may activate a degraded route when a fallback fails. Runtime readiness failures advance through configured fallbacks inside the attempt boundary; disappearance of one model must not disable usable alternatives. Persist per-model probe version, outcome, timestamp, and safe failure code. Gemini catalog discovery alone is not evidence of structured-output support; unverified text candidates remain selectable for testing.

The requested compact composition compiler, two-stage workflow, durable generation jobs, approved media context, and proposal-review upgrades are subsequent work. This decision does not claim those upgrades are implemented. Staff application, save, and publication remain separate explicit actions.

### D-044 - Section-sized durable AI page composition

Accepted by user direction, 2026-11-13. Full-page AI composition must not depend on one deeply nested provider response. The approved architecture is composed one planned section at a time; each section is validated immediately through the same compiler boundary, completed sections are retained across retryable failures, and the final proposal is assembled only after every section passes. Polling may expose bounded progress and safe failure diagnostics but never prompts, generated content, credentials, or raw provider errors. This keeps the shared-hosting scheduler model and existing version-2 page document while creating the boundary needed for later render-and-repair tools.

**Status:** Living record. This file distinguishes user-set direction from working assumptions and implementation choices awaiting validation.

## 1. Confirmed product direction

| ID | Decision | Reason/source |
| --- | --- | --- |
| P-001 | The finished code must be independently hostable by any ministry. | User requirement. |
| P-002 | Digital church, including a live homepage state and complete video meeting experience, is central to the product. | User requirement. |
| P-003 | The homepage shows live video during a service and a content/media carousel otherwise. | User requirement. |
| P-004 | People participation, attendance, follow-up needs, and birthday celebration are core concerns. | User requirement. |
| P-005 | Do not impose a product-level cap on live audience size. | User requirement. Each deployment still needs adequate infrastructure and a tested capacity target. |
| P-006 | Produce a documentation suite comparable in structure and usefulness to Ondred's before development. | User requirement. |
| P-007 | Each installation uses a feature-aware homepage composition. Activated modules determine which approved sections and navigation options are available; ministries choose a suitable homepage preset and arrange its enabled sections without code edits. | User requirement, 2026-10-03. |
| P-008 | The distributable product is Laravel-first and must be hostable as one PHP application on ordinary shared hosting. Blade, Livewire, Alpine.js, and Tailwind replace the separate Next.js production interface. Node.js, Docker, Redis, persistent workers, and self-hosted realtime are optional enhancement profiles. | User direction, 2026-10-14. |
| P-009 | Department teams are independently scoped rosters. A person may serve in more than one department; department coordinators manage only their own roster, while ministry administrators appoint department coordinators and executives. | User direction, 2026-10-15. |
| P-010 | Each installation has a Super Administrator role. The initial setup administrator receives it; it is not a routine invitation role and remains subject to verified-email and MFA gates on elevated actions. | User direction, 2026-10-15. |
| P-011 | Ministry staff should be able to use AI assistance to draft public pages through an installation-configured provider and model. AI output remains a draft for staff review and never publishes itself. | User direction, 2026-10-21. |
| P-012 | The interface should feel like one responsive application: routine saves should update in place when safe, and success, warning, and error feedback should appear in a shared viewport notification that follows the active light/dark theme. Migrate this behavior across workflows incrementally and retain server-rendered fallbacks. | User direction, 2026-10-21. |
| P-013 | Ministry administrators can choose destinations, order, and icons independently for staff and member sidebars/mobile footers, and choose public sidebar/mobile links through the public navigation editor. Published custom pages can be selected. Configuration never overrides route permissions, module state, or publication status. | User direction, 2026-10-21. |

## 2. Working architecture decisions

These are recommendations recorded for coherent planning. Validate in a proof of concept before treating exact products or providers as permanent.

| ID | Working choice | Validation needed |
| --- | --- | --- |
| A-001 | One ministry per installation, with multiple branches/campuses. | Confirm network/denomination deployment needs. |
| A-002 | Large services use broadcast distribution; small interactive gatherings use interactive conferencing. | Prototype UX and load profiles. |
| A-003 | Laravel Blade + Livewire + Alpine.js web/application, MySQL/MariaDB baseline with PostgreSQL support, host cron and database queue baseline. | Confirm supported PHP/database version matrix and shared-host limits. |
| A-004 | Zoom Video SDK interactive media; HLS-based broadcast delivery; provider adapters. | Prototype Zoom Video SDK meeting, recording, latency, cost, and host controls. |
| A-005 | Docker Compose is an optional local-development and enhanced-server profile; a Laravel shared-host deployment is the baseline package. | Test on target shared hosting environments and upgrade path. |
| A-006 | No central ministry account or data service. | Validate license/distribution and support model separately. |

The existing Phase 0 scaffold uses Laravel 13 and a legacy Next.js 16 transition interface. The Laravel version and eventual Livewire/Alpine asset versions are implementation choices, not a claim that the full architecture or media stack has passed its proof of concept.

## 3. Open questions that affect build scope

| ID | Question | Default until decided | Decision deadline |
| --- | --- | --- | --- |
| O-001 | Must interactive meetings ship in the first public release? | Phase 4, but architectural proof in Phase 1. | Before Phase 1 scope freeze. |
| O-002 | Which countries and languages are the initial examples? | Country-neutral core with one English default locale; no hardcoded payment provider. | Before provider and localization implementation. |
| O-003 | Are denominational networks expected to share administration across ministries? | No; independent installations. | Before identity/data implementation. |
| O-004 | What privacy/retention defaults should ship? | Conservative configurable defaults, reviewed for initial jurisdictions. | Before sensitive-data release. |
| O-005 | Should youth/children check-in be included? | Excluded until safeguarding specification. | Before any youth module. |
| O-006 | Which media providers and self-hosting profiles are supported in v1? | Prove one self-hosted path and one adapter interface; do not advertise untested alternatives. | Before media release. |
| O-007 | What exact audience load should release testing demonstrate? | Each deployment declares its own peak and headroom; reference tests should cover several scales. | Before production capacity gate. |
| O-008 | Which contact and giving workflows are needed for the first launch ministry? | General intake and configurable funds; provider chosen later. | Before Phase 2/4 implementation. |

## 4. How to record decisions

When a question is resolved, record date, decision maker, evidence, alternatives considered, and consequences. Update the owning specification in the same change and mark the open question closed here. If a prototype overturns a working architecture choice, change the relevant documents together; do not let implementation silently become the only source of truth.

### D-024 — Public page video embedding

**Decision:** The visual page editor accepts only YouTube and Vimeo video URLs, normalizes them to responsive public embeds, and never stores arbitrary iframe HTML.

**Reason:** This gives ministries the video capability they expect while preventing script injection and provider markup from becoming executable page content. The validated block document remains portable across shared-hosting installations.

**Status:** Accepted.

### D-025 — Interactive meeting product shape

**Decision:** Deliver a ministry-branded interactive-meetings module as a separate, feature-gated product area. Laravel owns policy, room access, stage state, attendance, care handoff, and audit. Zoom Video SDK carries camera, microphone, screen sharing, and room controls. Google Meet remains an external-link compatibility option only.

**Reason:** This supports Zoom-style participant video and host control while preserving the required distinction between a small interactive gathering and a potentially large public broadcast. It also keeps provider accounts, cost, and media credentials owned by the installing ministry.

**Status:** Superseded and made concrete by D-026.


### D-026 — Zoom Video SDK is the sole in-product meetings provider

**Decision:** Zoom Video SDK is the only supported provider for the ministry-branded interactive-meetings module. LiveKit Cloud and self-hosted LiveKit are removed from the product scope and documentation. A ministry owns and configures its Zoom Video SDK account. The application stores credentials encrypted, issues short-lived SDK JWTs only after its own authorization checks, and keeps Laravel as the authority for meeting policy, attendance, care, stage state, and audit.

**Reason:** User direction, 2026-10-17. A single provider avoids a confusing provider-selection experience and concentrates implementation, documentation, and support on a familiar Zoom-style feature set.

**Status:** Accepted. A Zoom credential/configuration and browser/provider proof of concept is still required before the feature can be released.

### D-061 — External Zoom links for live service entry

**Decision:** A service producer may attach a public HTTPS Zoom join link to a service occurrence. During its scheduled start-to-end window, the public programs page labels it live and offers the external join action instead of a reminder; this display label does not mutate operational lifecycle state. For broadcast and hybrid services, the existing in-product Join live action remains alongside the Zoom action when that in-product room is actually live. This is a link to a provider-hosted meeting, not an in-product meeting session; it creates no attendance record, access token, or meeting permissions inside ONE-MINISTRY. The ministry controls Zoom meeting security and admission. Zoom Video SDK remains the sole provider for the distinct in-product interactive-meetings module under D-026.

**Reason:** User direction, 2026-12-02. Ministries commonly operate an existing Zoom meeting and need a straightforward way to invite visitors without configuring the in-product SDK.

**Status:** Accepted for the service desk and public programs experience.

### D-027 — Signed release package manifest

**Decision:** Tag builds publish a shared-hosting package, a JSON manifest containing the package SHA-256 and signing-key identifier, and a detached RSA/SHA-256 signature. Stable tags have no prerelease suffix; tags containing a prerelease suffix publish to the Preview channel. The release job reads the private key only from the repository Actions secret `RELEASE_SIGNING_PRIVATE_KEY_PEM`; the matching key identifier is stored as the `RELEASE_SIGNING_KEY_ID` Actions variable.

**Reason:** Ministries need a versioned package that does not require GitHub credentials, `git pull`, or a Node.js runtime on their host. Detached signatures allow an installation to verify package metadata before any update operation. Signing-key rotation and the installation-side public-key trust store remain part of the updater work.

**Status:** Accepted for release packaging. The self-hosted update feed and installation update/rollback workflow remain pending.

### D-028 — Platform presets and ministry-owned chrome

**Decision:** The application ships with three fixed platform-owned theme presets: Neutral, Slate, and Warm. Each preset defines all light/dark page surfaces, text, borders, focus treatment, status colours, and primary actions across staff, member, public, worship, and meeting interfaces. Ministries select one preset and cannot alter individual page, panel, canvas, or action colours. They may either use the preset navigation treatment or provide one custom chrome colour shared by the header, sidebar, and sticky mobile footer. The application derives readable text and icon colour for custom chrome.

**Reason:** Ministries need recognisable navigation branding without being able to fragment the application into inconsistent or inaccessible page-level colour systems.

**Status:** Replaced by user direction, 2026-10-23. The previous per-surface colour controls are removed before launch.

### D-030 — Structured responsive page documents

**Decision:** The central page editor uses a versioned page document containing sections/containers, columns, and child elements. Sections own full-width/background/spacing settings; columns own responsive width, stacking, alignment, and gap behavior; elements own content and element-specific settings. Responsive overrides are explicit for desktop, tablet, and mobile, with safe defaults when an override is absent. Version 2 is the only supported pre-release page-document format; flat-document conversion and compatibility readers are intentionally removed.

**Reason:** A flat list cannot express reusable parent containers, multiple elements in one column, nested layout, or breakpoint-specific behavior. The structured model is required for an Elementor-style editor while preserving the shared-hosting renderer, approved element allowlist, module gates, and draft-first publication workflow.

**Status:** Updated by user direction and implemented without legacy compatibility, 2026-11-03.

### D-029 — Bounded AI page-editor provider configuration

**Decision:** Amend the first-release AI exclusion in `01-architecture.md` to allow a feature-gated AI page-editor assistant. The first supported provider connections are Google Gemini directly and OpenRouter. Each installation owns and configures its credentials. The staff AI settings page maintains a provider-neutral model catalog and an ordered model route for page drafting. Catalog discovery does not activate a model: an administrator must select a route, run a structured-output compatibility check, and explicitly activate it. Enabled model catalogs refresh daily and on demand. Removed or incompatible models make the route unavailable and require review; the system does not silently replace the selected primary model. Generated page copy is validated and placed in the existing visual editor; it is persisted as a draft revision only when staff explicitly save it, then goes through the existing publishing review. The assistant receives only the staff-entered brief, title, and optional public details; it does not read pastoral-care, giving, attendance, or children's records.

**Reason:** User direction, 2026-10-21. The AI page editor is a bounded public-content authoring aid, not general access to ministry records. Direct Gemini and OpenRouter provide initial choice while a provider adapter boundary allows future model/API changes without tying page content to a vendor format.

**Status:** Accepted for implementation behind the `ai_page_editor` feature flag, default off. Shared-host portability, provider credential encryption, model capability validation, audit, operator guidance, and a manual staff review remain required. This resolves the earlier general-purpose AI exclusion narrowly; it does not approve AI use for pastoral, children's, attendance, or giving decisions.

### D-030 — AI provider settings do not require MFA enrollment

**Decision:** Saving or managing installation-owned AI provider credentials, refreshing provider catalogs, and configuring or checking the page-editor model route require the `ai.manage` permission and a verified staff email, and are audited. These configuration actions do not require MFA enrollment or a recent MFA challenge. Provider credentials remain encrypted at rest and write-only in the interface. Existing MFA requirements for elevated role management, security administration, restricted care and finance access, exports, publication, and meeting controls remain in force.

**Reason:** User direction, 2026-10-21. Requiring MFA setup before an authorized ministry administrator can configure an AI provider creates an unexpected onboarding barrier. Permission checks, verified email, encryption, rate limits, and audit preserve safeguards while ministries can configure the provider. MFA remains appropriate for the separately defined higher-risk actions.

**Status:** Accepted by user direction, 2026-10-21. The permissions matrix, systems rules, API contract, and AI settings routes must reflect this exception.

### D-031 — AI page composition and section-scoped editing

**Decision:** The AI page editor may propose a complete version-2 page document or a complete replacement for one selected section, column, or element. A scoped request receives the ordered public draft for coherence but can affect only the selected object. Within that object it may choose approved native elements, arrange permitted children, and configure content, layout, style, spacing, typography, responsive settings, and bounded custom code. Native elements are preferred; `custom_code` is used only when no native element can express the design and remains isolated in the documented sandbox. Media URLs and destinations are never invented. Every proposal is server-normalized, staged for review, applied explicitly as one undoable editor action, and remains unsaved and unpublished until the normal staff workflows run. No private member, attendance, care, children's, or giving records are included, and prompts or generated content are not retained in logs or audits.

**Reason:** Staff need local control over each page section without losing tone and continuity across the page. Sending page context helps the selected section fit its neighbors; constraining the returned change to one section protects all other edits.

**Status:** Superseded and expanded by user direction, 2026-11-03. Source now uses a section/column/element replacement contract rather than copy-field patches. Browser/provider and full release checks remain pending.

### D-032 — Ministry-controlled display terminology

**Decision:** Ministries may override singular and plural labels for supported interface concepts. Overrides affect human-facing display copy only; stable routes, permissions, stored domain values, and API identifiers remain unchanged. Broadcast services and interactive meetings remain distinct concepts with separate labels.

**Reason:** Ministries use different words for their gatherings and community structure, and those words should appear consistently without changing application behavior or creating a separate codebase.

**Status:** Accepted by user direction, 2026-10-21. Terminology configuration is implemented for service, meeting, location, department, and member labels. Department community behavior is governed by D-040.

### D-033 — Public navigation sections and inline presentation controls

**Decision:** Public menu rows use the same compact checkbox, label, order, section, and icon controls as Staff and Member navigation. The checkbox includes or excludes a configured link from public rendering without deleting its saved configuration; permanent deletion remains in Manage link details. Inline selection, order, section, and icon values save together. Public sidebar entries are grouped by the selected section. The initial controlled sections are Main, Connect, Resources, About, and Member area. Label, URL, device visibility, module requirement, parent link, open-new-tab behavior, and permanent removal remain in a separate Manage link details area.

**Reason:** User direction, 2026-10-21. The Public menu should follow the same direct row pattern as Staff and Member navigation, while preserving the existing public-link management capabilities.

**Status:** Accepted and implemented with additive section and menu-selection migrations. Existing links default to Main and remain selected. Both migrations are applied in the local Compose database; the compact responsive Public rows and selection interaction were reviewed in the local browser.

### D-034 — Unified application-experience and performance contract

**Decision:** The product uses one explicit cross-cutting contract for the application experience: neutral defaults; ministry-owned branding, terminology, navigation, and sidebar treatment; semantic tokens; accent-derived primary action foregrounds; theme-aware overlays and notifications; scoped, app-like navigation and saves; and measured performance rules. The contract is consolidated into `07-design.md` and is read with the Product Master before feature design.

**Reason:** Design and performance decisions had accumulated across an audit, implementation notes, and individual feature discussions. A dedicated contract prevents future features from reintroducing inconsistent styling, full-page saves, clipping overlays, duplicate navigation behavior, or deployment assumptions that break shared-host portability.

**Status:** Accepted by user direction, 2026-10-22. It formalizes existing accepted directions and does not claim unverified implementation work as complete.

### D-035 — Consolidated installation roles and contextual assignments

**Decision:** The installation role catalog is limited to Ministry Administrator, Content & Media Editor, Ministry Operations Coordinator, Care Staff, Finance Staff, Service & Production Team, Children’s Team, Security Administrator, and Super Administrator. Member is ordinary account access, not a staff role. Department member/coordinator/executive and meeting participant/host/moderator remain contextual assignments rather than installation-wide roles. Care, finance, security, and children permissions stay separate. Service & Production and Operations are granted only through a scoped assignment workflow, never routine installation-wide invitations. Children’s Team receives no data permissions until the safeguarding specification resolves O-005.

**Reason:** User direction, 2026-10-26 and 2026-11-04. A smaller role set is easier for ministries to understand while contextual assignments preserve least privilege for department, service, and meeting work.

**Status:** Accepted. Legacy site editor, content editor, finance user, and school manager assignments are consolidated by migration. Scope-management screens and child safeguarding remain separate implementation work.

### D-039 — Simplify people and Next Step follow-up

**Decision:** `visitor` and `volunteer` are removed as persisted person statuses and from the installation role vocabulary. Public browsing remains anonymous. Public contact intake may create a consented person record, but that record uses the standard `member` status and a `contact_follow_up` task; account signup also creates or links a Member person. Every selectable Next Step, including Serve, creates the same consented `next_step` follow-up task. There is no serving or volunteer product, schedule, roster, team, assignment, or separate member workflow.

**Reason:** User direction, 2026-11-04. The installation needs one understandable people model and one staff-owned response path for every member expression of interest.

**Status:** Accepted for the pre-launch baseline. The initial schema and installation flow create only Member people; no compatibility migration is required.

### D-036 — Advanced page-editor code and embed elements

**Decision:** Accepted. The page editor includes a bounded `custom_code` element with raw HTML, CSS, JavaScript, and accessible fallback fields. It is available through normal page editing and to AI planning only when an approved native element cannot meet the requested design. The custom code never enters the ministry application document: public output runs in an opaque-origin sandboxed iframe with a restrictive CSP. It cannot access the parent document, staff session, forms, navigation, popups, or network connections. Custom code remains forbidden in all other document fields.

**Reason:** User direction, 2026-10-26. Advanced escape hatches can be useful for expert page authors and AI-assisted composition, but unrestricted code would bypass the current portable renderer, semantic theme tokens, privacy controls, and page-document validation.

**Status:** Accepted by user direction, 2026-10-27. The document validator limits the fields, AI proposals remain reviewable and unsaved until staff apply them, and ordinary page draft and publishing gates continue to apply.

### D-037 — Ministry administrator installation-wide access

**Decision:** The Ministry Administrator and Super Administrator roles have installation-wide access to all available permission checks. This includes Giving configuration and finance workflows. The permission checker remains the single enforcement point so new permission keys are covered automatically.

**Reason:** User direction, 2026-10-29. The ministry administrator is the installation owner and must be able to operate any ministry role without being blocked by role-specific navigation or permission gates.

**Status:** Accepted and implemented. Sensitive actions remain audited by their owning workflows.

### D-048 — Durable prayer triage and Super Administrator escalation

**Decision:** Every submitted prayer request remains in a restricted active queue until care work explicitly advances or closes it; an empty Care Staff roster never discards or hides it. Care Staff can see the full active prayer queue and claim an unassigned request, but cannot take another worker's assignment. The Super Administrator is the sole installation-wide escalation role: it bypasses ordinary permission-bundle checks, can view restricted care and other platform domains, and can assign or reassign any active prayer request to an active Care Staff member. Ministry Administrator remains broad nonrestricted administration and does not implicitly gain private-care reading rights. Restricted queue reads and assignment changes are audited without writing prayer plaintext into audit records.

**Reason:** User direction, 2026-11-16. A request for prayer needs a durable staff-owned destination even before a care roster exists, while the installation owner needs an explicit, accountable escalation path.

**Status:** Accepted and implemented for prayer triage. This supersedes the Ministry Administrator portion of D-037; Super Administrator retains the all-platform access portion.

### D-049 — Custom ministry colour generates a complete accessible palette

**Decision:** A ministry may choose either a platform preset or one custom ministry colour. When custom is selected, that stored seed generates the complete shared light/dark semantic palette: canvas, surfaces, text, muted text, borders, focus, selected state, action, action foreground, and navigation chrome. The selected seed remains the action and active-state accent; navigation chrome is a darker generated variation of the same hue. The generator selects or adjusts foregrounds to meet contrast targets. Success, warning, and danger remain platform-owned semantic colours and are not recoloured from the ministry seed. Individual colour pickers remain excluded.

**Reason:** User direction, 2026-11-16. A ministry needs a coherent branded system rather than a custom navigation colour beside unrelated preset surfaces, without permitting inaccessible per-page colour fragmentation.

**Status:** Accepted and implemented in the theme-token generator. This supersedes the custom-chrome portion of D-028.

### D-040 — Departments own the community domain

**Decision:** The separate community-space product is removed as an active product concept. Departments own public discovery, member join requests, administrator/coordinator approval, scoped membership roles, department gatherings, and attendance. Department chat and message moderation are excluded. Ministry administrators create departments, change public availability, and appoint coordinators or executives. Coordinators and executives manage ordinary members and join requests only inside their assigned departments. Care, finance, children, and giving records remain separate permission domains and are never exposed through department membership.

**Reason:** User direction, 2026-11-05. A separate community-space product duplicated the useful community behavior expected from Departments and made ministry configuration harder to understand.

**Status:** Superseded in part by user direction on 2026-11-16. The fresh-install baseline retains department discovery, join requests, review, membership roles, gatherings, and attendance while removing department chat, message-read tracking, moderation routes, and discussion configuration. No compatibility migration is retained because the project remains pre-release. Database, browser, accessibility, and deployment verification are part of the current release gate.

### D-038 — Installation-owned email workspace and bounded templates

**Decision:** Email delivery configuration moves from general Appearance settings into a dedicated staff Email workspace. The installation owns its SMTP or hosting-mail connection, encrypted credentials, sender identity, and editable event templates. Staff edit subject and plain-text body copy using an event-specific placeholder allowlist; the platform owns the responsive HTML shell and security action buttons. Connection and template test sends use safe operator-selected recipients and sample data.

**Reason:** Delivery credentials, operational verification, and message content form one supportable workflow but do not belong to visual appearance settings. Bounded templates preserve ministry voice without allowing arbitrary HTML, broken security links, or provider-specific content storage.

**Status:** Accepted by user direction, 2026-10-29. Initial wiring covers staff verification, password recovery, and staff invitations; other catalog templates are available for subsequent workflow integration.

### D-041 — Attendance is unreleased and disabled by default

**Decision:** Core service attendance is an unreleased optional feature. Every fresh installation creates it disabled. When disabled, the application hides member Participation navigation and attendance metrics, omits attendance data from member and staff-person responses, and rejects attendance routes and mutations server-side. Existing attendance tables and historical records remain intact. Playback diagnostics remain available as a separate operational media-health capability and must not be presented as attendance. Department gathering attendance remains part of the Department domain and is not changed by this decision.

**Reason:** User direction, 2026-11-11. The current service-attendance workflow is not ready for deployers, so it must not appear in the product until its end-to-end experience and release checks are complete.

**Status:** Accepted for the pre-release baseline. Re-enabling Attendance requires the outstanding workflow, authorization, browser, and data-verification gates to be completed.

### D-042 — Campaign email belongs in the Email workspace

**Decision:** The Email workspace owns installation delivery configuration, transactional templates, and custom ministry email campaigns. Campaigns may target only people with a valid email address who have opted in to optional ministry email. Campaigns are saved as drafts, explicitly scheduled, then sent in bounded, restart-safe scheduler batches. Delivery rechecks consent immediately before each send and records sent, failed, or skipped results. The separate Communications campaign surface and its incomplete legacy tables are removed from the fresh-install baseline.

**Reason:** One Email workspace gives staff a coherent delivery and campaign workflow while preserving consent, shared-hosting operation, and clear separation from transactional system messages.

**Status:** Accepted and implemented for the fresh-install baseline, 2026-11-11. SMS remains outside this implementation step.

### D-050 — Default birthday behavior and prayer-team routing

**Decision:** Storing a birthday month/day enables public recognition and advance staff reminders by default; the member interface has no separate reminder or recognition opt-ins. Reminders use ministry-local dates, contain no age, require `birthdays.read`, and deduplicate by person, recipient, birthday year, and reminder type. Prayer submission no longer offers assigned care staff. All requests route to the restricted prayer workspace for Prayer Team, appropriate Ministry Administrators, and Super Administrators through `prayer.read`; prayer reads are audited and pastoral care-case assignment remains a separate domain.

**Reason:** Explicit user direction, 2026-11-20. The previous three-preference birthday model and assigned-care prayer routing conflict with the required member experience and staff operating model.

**Status:** Accepted. This supersedes the birthday preference language in D-006/product documents and the prayer-assignment portions of D-048. Legacy database columns remain temporarily for non-destructive upgrade compatibility but are not read or written by current behavior.

### D-051 — Staff-controlled media URLs across the page editor

**Decision:** Every staff-editable page-media position, including media markers inside an AI canvas section, accepts either a validated installation-local path beginning with `/` or a complete HTTP(S) URL. The Media Library remains the preferred convenience path but is not mandatory. AI providers still cannot invent remote media sources; a staff member must explicitly choose or enter them. Applying media is an undoable draft edit. A missing or stale canvas marker is an explicit recoverable error and never closes the picker or reports a successful change. Sandboxed custom sections retain their authored grid or flex display while the renderer enforces a full-width, non-overflowing root.

**Reason:** User direction, 2026-11-21. Native page fields already accepted internal and external media, but AI canvas markers exposed only the Media Library and could silently fail, leaving intended visual regions blank and making responsive sections appear left-aligned.

**Status:** Accepted for implementation. This expands the media policy in D-031 and supersedes the YouTube/Vimeo-only wording previously present in `07-design.md`; protocol allowlisting, sandbox isolation, draft review, and publication controls remain unchanged.

### D-052 — Existing-account role management in Staff Access

**Decision:** Staff Access manages roles for existing user accounts as well as invitations. Each account appears in one row with one multi-select control representing its complete active installation-role set. An actor with `roles.manage`, verified email, and a current MFA-verified session saves that set atomically: newly selected roles create assignments and deselected roles revoke their assignments without deleting history. Super Administrator and Security Administrator may be granted only to a target with verified email and enabled MFA. Every mutation is audited, and the final active Super Administrator cannot be removed. Department, service, and meeting object assignments remain in their owning workspaces.

**Reason:** Explicit user direction, 2026-11-21. Invitation-only access administration cannot correct or expand an existing account's responsibility and prevents a ministry from deliberately appointing another Super Administrator.

**Status:** Updated by user direction, 2026-11-21, to replace assignment-per-row editing with one account row and an atomic multi-role selector. This resolves the earlier `05-systems.md` wording that excluded a separate MFA challenge from every staff workflow and clarifies that the routine invitation allowlist does not limit existing-account role management.

### D-053 — Guest email is a CRM filing key, not authentication

**Decision:** Public testimony, prayer, next-step, event-registration, and live-service response forms normalize a supplied email and file the record under the matching installation-local person/account when one exists. A registered account without a person row receives one using the account's stored identity. Typed email never populates an authenticated actor/submitted-by field, never exposes account existence, and cannot change a registered person's general contact-consent preference.

**Reason:** Explicit user direction, 2026-11-21. Separate guest records for a known email fragment one person's ministry history, while treating typed email as authentication would create impersonation and privacy risks.

**Status:** Accepted for implementation. Restricted data remains governed by its existing domain permissions.

### D-054 — Searchable IANA city time zones

**Decision:** Setup and Appearance settings store canonical IANA city time-zone identifiers and present them as a searchable region list with human-readable city names and current UTC offsets. UTC is retained as the universal option. Manual fixed-offset choices are not offered because they do not track daylight-saving changes.

**Reason:** The unformatted hundreds-item identifier list is difficult to scan. WordPress provides useful precedent by grouping PHP/IANA identifiers by continent and showing UTC choices, but the ministry platform prioritizes schedule correctness over compatibility-oriented manual offsets.

**Status:** Accepted for implementation, 2026-11-21.

### D-055 — Structured portable location addresses

**Decision:** Setup and staff location editing use the same bundled CLDR/Google-derived country and first-level subdivision catalog. Country and supported state/province/region fields are searchable selectors that persist stable codes plus display names. City/locality remains an explicit text field because a complete worldwide city selector requires an external geocoding provider. Structured components are authoritative; the existing multiline `locations.address` remains a generated compatibility field for public rendering and export. The primary location address mirrors the installation public address.

**Reason:** Explicit user direction, 2026-11-21. Free-typed country and region values drift, cannot drive dependent choices, and made setup inconsistent with later location editing.

**Status:** Implemented in source. Existing legacy formatted addresses remain visible until staff save structured replacements; database migration and browser verification remain release-gate work.

### D-056 — Broad AI page design inside an isolated execution boundary

**Decision:** AI page composition accepts broad semantic HTML, embedded style blocks, inert form layout, ordinary CSS, modern media-query range syntax, and container queries. Harmless Markdown code fences around HTML or CSS are normalized before validation. The compiler must not reject a design merely because it uses a newer responsive syntax or a concise valid stylesheet. Generated executable HTML, inline event handlers, unsafe URL schemes, external resource loaders, and active form submission remain excluded from AI output until the iframe runtime provides a verified no-egress policy. AI-authored calls to action are non-navigating visual placeholders until staff assigns a real destination; the compiler and renderer remove model-created `href` values so a fragment cannot recursively load the public page inside its own sandbox. AI-authored palette variables remain part of the design and are not replaced by installation theme-switcher tokens at publish time. A locally rejected section receives one bounded same-model correction request before configured fallback handling. Compatibility checks preserve the canonical rejection code rather than reporting every semantic failure as malformed structured output.

**Reason:** Explicit user direction, 2026-11-21. The page designer must be able to create varied, modern layouts without syntactic false negatives, while generated content remains untrusted even when a model is not expected to act maliciously. The existing opaque-origin iframe still permits external image/media/frame requests and user-activated top navigation, so removing all executable-content controls would expose visitor input and navigation to generated code.

**Status:** Implemented in the composition validator and page-generation repair path. No Docker or production asset build was run per user direction; focused provider, compiler, frontend, and browser validation remain release gates.

### D-057 — Three-slide editable homepage baseline

**Decision:** The default editable homepage opens with a three-slide, photographic carousel. Its primary actions lead to programs, events, and About Us rather than an unfinished worship experience. The supporting page uses native page-editor elements for one each of prayer, testimony, contact, departments, events, locations, and feature-gated giving; the events-and-locations “Gather, grow, and serve” section intentionally excludes departments, and the ministry-story call to action leads to About Us. Module-backed elements are included only when their module is enabled. Static photography is installation-local, supporting copy does not invent schedules or ministry records, and the visual system uses semantic canvas, surface, action, brand, ink, muted, and line tokens so light and dark themes remain coherent. A fixed light foreground is permitted only where required for contrast over photographic overlays.

**Reason:** Explicit user direction, 2026-11-22. The worship experience is not complete enough to be the default homepage action, while programs and the existing public connection pathways are usable now.

**Status:** Implemented in the homepage starter, fresh-install default, existing-installation migration, and the revision-preserving “Apply revised homepage design” action. This replaces the former programs-first baseline without preventing a future, readiness-gated live-service state.

### D-058 — About Us begins as a factual editable default

**Decision:** The proposed About Us design is installed as a published, native page-editor default and is available through an idempotent Pages-workspace action. It provides an editable photographic introduction, origin-story prompt, milestone framework, values, community-service feature, live department and location data, and a programs call to action. The starter does not fabricate leaders, dates, statistics, quotations, achievements, or ministry history. Staff must replace the explicit story prompts and review the proposed values after installation.

**Reason:** Explicit user direction, 2026-11-22. The visual mockup should guide a real editable About page, but a reusable installation starter cannot truthfully invent local ministry facts or leadership details.

**Status:** Implemented for fresh installations through the current default-page starter and exposed through `starterDocument('about')`. Repeated creation opens the existing page instead of creating duplicates. No data-rewrite migration is required before launch.

### D-059 — Page-editor saves remain available and revision-preserving

**Decision:** A valid page-editor save is serialized against the page row and always becomes the next immutable content revision, even when the submitted editor version is older than the current page version. The previous revision remains recoverable, and the audit event records the submitted version, prior server version, and whether the save followed newer work. The server returns the authoritative normalized document and new version for the active editor to adopt. Publishing permissions, validation, and review rules remain unchanged.

**Reason:** Explicit user direction, 2026-11-27. Blocking an active editor with a mandatory reload can discard unsaved work. Revision preservation provides recovery and provenance without making saving unavailable.

**Status:** Implemented in the browser page-editor save path. Database-backed concurrency and browser multi-session verification remain release-gate work.

### D-060 — Sidebar navigation uses a bounded hierarchy

**Decision:** Public, member, and staff sidebars support collapsible parent, child, and grandchild destinations configured from Staff Navigation. Parent chains must reference a selected destination on the same surface, cannot contain cycles, and stop at three levels. The active destination opens and marks its ancestor chain; a nested parent retains an Overview route when it has a real destination. A public custom destination of `#` is an explicit group-only parent: its summary expands children, it has no Overview link or new-tab behavior, and it is excluded from the flat mobile footer. Permission, module, feature, and publication filtering still runs before rendering, and an unavailable parent promotes its otherwise valid children to the root rather than hiding them. Mobile footers remain flat, direct, and limited to five destinations; the mobile drawer exposes the complete hierarchy.

**Reason:** Explicit user direction, 2026-11-27. Flat sidebars become difficult to scan as the platform grows, while deeply recursive or nested bottom navigation would reduce usability and accessibility.

**Status:** Implemented in the navigation service, all three sidebar renderers, the Staff Navigation editor, hierarchy validation, active-state behavior, and focused tree tests. Browser and assistive-technology verification remain release-gate work.

### D-061 — Programs is the public schedule name

**Decision:** A fresh installation presents the public roster as Programs at `/programs`. Public navigation, starter pages, editor elements, homepage sections, reminder links, and email action labels use that name. The underlying service schedules, occurrences, and reminder records retain their service-domain names because they describe the operational model rather than the public destination.

**Reason:** Explicit user direction, 2026-12-02. Programs is a neutral name for worship services and other ministry gatherings, and this release is intended for fresh installation.

**Status:** Implemented in source and contracts; deployment and browser verification remain release-gate work.

### D-062 — Hide the public reminder control pending delivery verification

**Decision:** The Programs page keeps its reminder control implementation behind a disabled configuration flag. While disabled, the page does not query reminder availability or member subscriptions and does not show reminder or sign-in actions. Existing subscriptions, delivery records, and scheduler behavior remain intact. Restore the public control only after end-to-end email and browser delivery are verified on the installation.

**Reason:** Explicit user direction, 2026-12-02, after a reminder failed to arrive in a live trial.

**Status:** Superseded by user direction on 2026-12-03 to expose the control for end-to-end testing. The control is visible only for future programs when email delivery is active. Delivery verification remains outstanding.

### D-063 — Staff ministry gatherings use Programs

**Decision:** The staff scheduling page and its detail desk use Programs for ministry gatherings. Their browser URLs begin with `/staff/programs`, and the companion admin workspace uses `/admin/programs`. The public sidebar's inactive worship destination says Programs and links to `/programs`. The default ministry gathering term is Program. Internal service record names, permissions, API endpoints, and reminder identifiers remain stable because they represent the existing operational contract.

**Reason:** Explicit user direction, 2026-12-03. The public and staff workspaces should use the same neutral name.

**Status:** Implemented in source; deployment and browser verification remain release-gate work.

### D-064 — Reminder scans and browser push need separate checks

**Decision:** Staff Email history shows when the scheduler and program reminder discovery last ran, with safe totals for the most recent scan. Members may send a rate-limited, immediate test Web Push only to their own active browser subscription. The interface distinguishes provider acceptance from receipt by the open browser. Each ordinary push uses a content-derived notification tag so distinct notifications do not silently replace each other. The public reminder control remains hidden until live end-to-end delivery is verified.

**Reason:** User-reported missed reminder and uncertainty about general browser Web Push delivery, 2026-12-03.

**Status:** Source implementation added; the Programs reminder control was re-enabled for testing on 2026-12-03. Live installation delivery and browser verification remain outstanding.

### D-065 — Five-minute shared-host scheduling and early program reminders

**Decision:** The shared-host baseline uses a five-minute host cron. Reminder discovery looks six minutes ahead of the requested lead time, allowing one minute for cron start drift, and attempts both email and opted-in Web Push in that run. A later retry expires after the requested lead time instead of sending a stale reminder. Health freshness allows two missed five-minute runs before reporting a stale scheduler. Provider delivery time remains outside the scheduler's guarantee.

**Reason:** User direction, 2026-12-03: common shared hosting supports five-minute cron, and an early reminder is preferable to a late one.

**Status:** Source and documentation updated; live host cron and end-to-end delivery verification remain outstanding.

### D-066 — Installation-owned scheduler activation and visit fallback

**Decision:** The shared-host browser bootstrap installer provisions a five-minute crontab entry when the hosting account permits CLI process and crontab access, verifies that entry, and waits for a real post-install scheduler heartbeat before unlocking ministry setup. It does not mark bootstrap complete when provisioning or verification fails. The website also performs bounded notification work after a visit when the host scheduler heartbeat is stale. Visit-triggered work is explicitly labeled as a fallback and never establishes timely-reminder readiness because an idle website cannot wake itself. The public reminder control stays hidden until a live installation verifies host heartbeats and end-to-end delivery. No vendor-run central scheduler is required.

**Reason:** User direction, 2026-12-03: installation should activate scheduling without a separate technical step, while shared-host limitations and WordPress-style visit scheduling must be represented honestly.

**Status:** Superseded in part by D-071. Automatic cron provisioning is restored after the original single-request migration flow; the heartbeat wait and plain progress page remain removed. The visit fallback remains in source.

### D-067 — Resumable shared-host bootstrap migrations

**Decision:** The browser bootstrap installer applies one migration per request, persists private progress between requests, preserves an existing installation key on retry, and displays a resumable failure page. A partially applied MySQL brand-profile migration adds only missing columns. Scheduler provisioning remains a later separate step, after migrations have completed. The installer keeps the application locked until a real host scheduler heartbeat is observed.

**Reason:** A reported host 503 interrupted first-run migration before cron provisioning; retry then encountered an already-added `logo_path` column without a completed migration record, 2026-12-03.

**Status:** One-migration-per-browser-request flow reverted by user direction on 2026-12-03. The original single-request migration flow is restored. The idempotent brand-profile migration repair remains in source; recovery on the affected MySQL database still needs verification.

### D-072 — Automatic program reminders for member accounts

**Decision:** A member account receives email reminders for every eligible future program at both one day and one hour before its canonical UTC start, without requesting each reminder on the public Programs page. Profile provides a global switch, separate one-day and one-hour switches, and a switch for each upcoming occurrence. An opted-out program or account is checked again immediately before delivery, including retries and Web Push. Existing browser subscriptions receive the same reminders; the member home offers a one-click browser permission action where Push is not yet enabled. Browser permission cannot be granted by account creation. Anonymous contacts and staff-only accounts do not become automatic member recipients. The earlier public reminder picker remains hidden. This supersedes D-069's public-control decision.

**Reason:** User direction, 2026-12-03, after live email and browser reminder delivery succeeded. Members should not need to request each program reminder individually.
