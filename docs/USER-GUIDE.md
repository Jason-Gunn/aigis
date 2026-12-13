# AIGIS User & Administrator Manual

**AI Governance & Infrastructure Suite (AIGIS)** is a self-hosted AI governance control plane for WordPress. It lets teams register and govern AI agents, enforce real-time PII and prompt-injection guardrails, track token spend alongside fixed SaaS subscriptions, manage approved prompts and agent skills, handle safety incidents, and maintain an append-only audit trail.

AIGIS runs as a **single dual-mode plugin**:
- **Standalone Mode:** Manage everything from **WP Admin → AI Governance** on any WordPress 6.4+ site.
- **ReAtrium Mode:** When paired with **[ReAtrium](https://github.com/Jason-Gunn/ReAtrium)** on WordPress 7.0+, AIGIS automatically plugs into the `/intranet/aigis/` 3-column portal, inherits your active ReAtrium theme preset, monitors all active intranet modules, and feeds live alerts into the topbar bell and global `Ctrl K` search.

---

## Table of Contents

1. [Getting Started](#1-getting-started)
2. [Dashboard Overview](#2-dashboard-overview)
3. [AI Agents Control Plane](#3-ai-agents-control-plane)
4. [ReAtrium Intranet Integration](#4-reatrium-intranet-integration)
5. [AI Inventory](#5-ai-inventory)
6. [Prompt Library](#6-prompt-library)
7. [Agent Skills Repository](#7-agent-skills-repository)
8. [Policies & Incident Management](#8-policies--incident-management)
9. [Workflow Designer](#9-workflow-designer)
10. [Analytics, Cost, Subscriptions & Budgets](#10-analytics-cost-subscriptions--budgets)
11. [Guardrails, Stress Tests & Evaluation](#11-guardrails-stress-tests--evaluation)
12. [Immutable Audit Log](#12-immutable-audit-log)
13. [REST API & WordPress 7+ Abilities](#13-rest-api--wordpress-7-abilities)
14. [Roles & Capabilities](#14-roles--capabilities)
15. [Settings, Developer Tools & Maintenance](#15-settings-developer-tools--maintenance)

---

## 1. Getting Started

### Requirements

- **WordPress:** 6.4+ (WordPress 7.0+ recommended for native AI Client and Abilities API support)
- **PHP:** 8.1+
- **MySQL / MariaDB:** MySQL 5.7+ or MariaDB 10.4+
- **Optional:** [ReAtrium](https://github.com/Jason-Gunn/ReAtrium) for the 3-column intranet portal and shared theming
- **Optional Local Vendor Assets:**
  - `admin/js/vendor/chart.umd.min.js` (Chart.js 4.x UMD build; falls back to jsDelivr CDN if absent)
  - `admin/js/vendor/mermaid.min.js` (Mermaid.js 10.x IIFE build for workflow diagrams)

### Installation & First Activation

1. Upload or clone the plugin into `wp-content/plugins/ai-governance-suite/`.
2. Open **WP Admin → Plugins** and activate **AI Governance & Infrastructure Suite**.
3. **Copy your REST API Key:** On first activation, AIGIS displays a one-time notice with a newly generated `X-AIGIS-API-Key`. Click **Copy** and store it in your password manager. (You can rotate it later under **AI Governance → Settings**.)
4. On activation, AIGIS automatically:
   - Creates 10 dedicated database tables (`aigis_agents`, `aigis_ai_inventory`, `aigis_usage_logs`, `aigis_audit_trail`, `aigis_cost_budgets`, `aigis_subscriptions`, `aigis_stress_test_variations`, `aigis_stress_test_runs`, `aigis_eval_results`, `aigis_guardrail_triggers`).
   - Registers 5 Custom Post Types (`aigis_prompt`, `aigis_skill`, `aigis_policy`, `aigis_workflow`, `aigis_incident`).
   - Creates 4 custom roles and assigns granular capabilities.
   - Schedules background WP-Cron jobs for budget alerts, policy expiry checks, log retention pruning, and evaluation sampling.

### Exploring with Sample Data

To explore the plugin before connecting live workflows:
1. Go to **AI Governance → Settings → Developer Tools**.
2. Click **Generate Test Data** to populate realistic sample records across every section.
3. Click **Remove Test Data** when ready to clean up. Tracked test records are removed without touching real production data.

---

## 2. Dashboard Overview

**WP Admin → AI Governance → Dashboard** provides an executive snapshot of your AI operations:

- **30-Day KPIs:** Session volume, total tokens consumed, Month-to-Date (MTD) total cost (combining variable API spend and active fixed subscriptions), open incidents, active AI models, and evaluation pass rate.
- **Session Volume & Model Breakdown Charts:** 30-day usage trends and token distribution by model.
- **Open Incidents & Expiring Policies:** Quick queues linking straight to items that need review.
- **ReAtrium Shortcut:** When ReAtrium is active, an **Open in ReAtrium Portal** button appears in the dashboard header to jump directly to `/intranet/aigis/`.

---

## 3. AI Agents Control Plane

**WP Admin → AI Governance → Agents** (and `/intranet/aigis/?section=agents` in ReAtrium) is the central registry for every AI agent operating in your environment.

### What Each Agent Record Controls

| Field | Purpose |
| :--- | :--- |
| **Slug & Name** | Unique identifier (e.g., `reatrium-assistant`, `support-triage`) used in runtime governance hooks and usage logs. |
| **Status (Kill-Switch)** | `active`, `paused`, or `disabled`. Switching an agent to `paused` or `disabled` immediately blocks all pre-flight AI calls for that agent and records a high-severity guardrail trigger. |
| **Operating Zone** | `intranet`, `public`, or `hybrid`. Public-zone agents are automatically blocked from processing `confidential` payloads and strictly enforce prompt-injection blocking. |
| **PII / DLP Policy** | `redact` (replaces detected PII/secrets before the prompt is sent), `block` (rejects the call), `warn` (logs the trigger without modifying the prompt), or `allow` (disables DLP scanning for that agent). |
| **Monthly Budget (USD)** | Hard monthly spend cap for that agent. Once reached, subsequent calls are blocked automatically until the next calendar month or until the cap is raised. |
| **Allowed / Blocked Abilities** | Lists of WordPress 7+ Ability names (supporting trailing wildcards like `reatrium/*`). Blocked patterns always override allowed patterns. |
| **Source Module** | Records which ReAtrium module or external system owns the agent. |

### Optional Embedding Hub

On the **Agents** page, admins can configure an optional embedding provider (**OpenAI** `/v1/embeddings` or local **Ollama** `/api/embeddings`). When configured, AIGIS automatically hooks `reatrium_generate_embedding` to upgrade ReAtrium's Knowledge Base from lexical search to dense vector RAG.

---

## 4. ReAtrium Intranet Integration

When **[ReAtrium](https://github.com/Jason-Gunn/ReAtrium)** is active on the same WordPress site, AIGIS registers itself automatically via `reatrium_register_modules`. No separate connector plugin is required.

### 3-Column Governance Workspace (`/intranet/aigis/`)

Users with `aigis_view_ai_inventory` or `manage_options` see **AI Governance** in ReAtrium's main sidebar:

- **Left Rail (Navigation):** Grouped sub-navigation with live counts (*Overview*, *Active Modules*, *AI Agents*, *Guardrails & DLP*, *Incidents*, *Policies & Prompts*, *Skills & Workflows*, *Cost & Usage*, *Audit Log*), plus a shortcut to WP Admin Settings. Automatically collapses into a mobile dropdown below `820px`.
- **Center Stage:** Interactive governance views including inline **Pause / Resume** agent kill-switches, active module telemetry, guardrail logs, and cost breakdowns.
- **Right Rail (Borderless Tools & Modals):**
  - Top primary action button (**Sync module agents** for governance admins) aligned with the left rail.
  - **At a glance** stat list (Active agents, Open incidents, Guardrails 30d, MTD spend).
  - **Report an AI incident** button opening a native `<dialog>` modal to log incidents directly from the portal.
  - Quick links to deeper WP Admin tools (*AI Inventory*, *Analytics Charts*, *Evaluations*, *Stress Tests*).

### Live Integration Across Active Modules

- **Active Module Introspection:** AIGIS dynamically inspects every enabled ReAtrium core and community add-on module via `ReAtrium_Module_Registry`, displaying each module's zone, live CPT record counts, registered WP 7+ Abilities, declared agents, and 30-day AI calls and spend.
- **Topbar Status Pill & Alerts Bell:** A compact AIGIS status pill appears in the top-right utility tray, and live alerts (open incidents, 24-hour guardrail triggers, paused agents, and over-budget agents) surface in ReAtrium's notification bell.
- **Global `Ctrl K` Search:** Registered AI agents and AIGIS governance CPTs (policies, prompts, skills, incidents, workflows) appear in ReAtrium's global search results for authorized users.
- **Shared Theming:** Both `/intranet/aigis/` and AIGIS's WP Admin pages automatically inherit the user's active ReAtrium theme preset (*Midnight*, *Daylight*, *Nordic Slate*, *Evergreen*, *Warm Paper*, *High Contrast*, or custom themes) via `--ra-*` CSS custom properties.
- **Automatic Privacy Isolation:** All 5 AIGIS CPTs are declared to `ReAtrium_Isolation` so they stay hidden from public site search, RSS feeds, XML sitemaps, and unauthenticated REST endpoints.

---

## 5. AI Inventory

**WP Admin → AI Governance → AI Inventory** is your organization's catalog of every AI model, vendor, and integration in use.

Key fields:
- **Vendor Name, Model Name, and Version:** Identifies the exact model checkpoint (e.g., OpenAI / GPT-4o, Anthropic / Claude, Meta / Llama 3).
- **Agent Identifier:** Unique slug used to correlate usage logs, evaluations, and inventory records.
- **Integration Type:** `API Model` (cloud API), `Custom Agent` (internal orchestration), or `On-Premises` (self-hosted such as Ollama or vLLM).
- **Data Categories & Risk Level:** Categorizes what data the model processes and assigns `Low`, `Medium`, or `High` risk.
- **Status:** `Active`, `Under Review`, or `Deprecated` (deprecated records stay in the table to preserve historical audit and log links).

---

## 6. Prompt Library

**WP Admin → AI Governance → Prompts** manages reusable, version-controlled prompts as a dedicated Custom Post Type (`aigis_prompt`):

- **Settings Metabox:** Define the system prompt, linked AI Inventory model, temperature, max tokens, and owning department.
- **Live Sandbox Metabox:** Test prompts directly from WP Admin against your configured provider (OpenAI, Anthropic, Ollama, or WordPress Core AI) before publishing.
- **Environment Promotion:** Move prompts through `Development → Staging → Production` with capability checks (`aigis_approve_prompts`) and audit logging on every promotion.

---

## 7. Agent Skills Repository

**WP Admin → AI Governance → Agent Skills** (`aigis_skill`) stores structured, reusable instruction bundles for AI agents:

- **Specification Fields:** Description, trigger phrases, output contract, edge cases, examples, owning team, and output format.
- **Readiness Validation:** Automated checklist scoring that highlights missing specification fields before a skill is approved for production.
- **Lifecycle Review:** Transitions across `Draft → Pending Review → Staging → Production` with optional transition notes and status history.
- **Relationships:** Link skills to related prompts, workflows, policies, incidents, and AI Inventory models.
- **Markdown Import / Export:** Export approved skills as clean Markdown for external review or version control, and import Markdown skill files back into AIGIS.
- **Runtime Discovery:** Production-approved skills are exposed via `GET /wp-json/ai-governance/v1/skills` and the `aigis/list-approved-skills` WordPress 7+ Ability.

---

## 8. Policies & Incident Management

### Policies (`aigis_policy`)

Create formal AI-use policies, assign an approval status, and set an **expiry / review date** (`_aigis_policy_expiry_date`). AIGIS's scheduled cron job checks upcoming expirations and raises inbox notifications before a policy lapses.

### Incidents (`aigis_incident`)

Track AI safety, privacy, bias, or policy incidents from report to resolution:
- Log incidents from WP Admin, from the **Report an AI incident** modal inside ReAtrium's `/intranet/aigis/` portal, or programmatically via the `aigis/report-incident` WP 7+ Ability.
- Assign severity (`low`, `medium`, `high`, `critical`), link affected policies or models, document investigation notes, and record postmortems before marking an incident resolved.

---

## 9. Workflow Designer

**WP Admin → AI Governance → Workflows** (`aigis_workflow`) documents multi-step AI pipelines with live **Mermaid.js** flowcharts. Define nodes, handoffs, human-in-the-loop checkpoints, and guardrails in the workflow editor and preview the rendered diagram side by side.

---

## 10. Analytics, Cost, Subscriptions & Budgets

AIGIS gives SMBs a complete view of both **variable token spend** and **fixed monthly AI subscriptions**.

### Analytics (**WP Admin → AI Governance → Analytics**)

Filter across **7, 30, or 90 days** to inspect:
- Total calls, total tokens, average latency, unique users, and total variable cost.
- Daily session and token trends.
- Model breakdown (calls and tokens per inventory model).
- Spend by department and top-used prompts.

### Cost, Subscriptions & Budgets (**WP Admin → AI Governance → Cost & Budgets**)

The top KPI strip displays **MTD Variable API Spend + Active Fixed Subscriptions = Total Monthly AI Cost**.

1. **Budgets:**
   - Create monthly or custom USD budgets scoped to **Global**, **Department**, or **Project** (`project_tag`).
   - Budget utilization automatically combines variable API spend from `aigis_usage_logs` with active fixed subscriptions matching that scope.
   - Scheduled cron alerts fire at **80%** and **100%** utilization.
2. **Fixed AI Subscriptions & Seat Licenses:**
   - Track recurring plans that don't bill per token:
     - **Per-seat monthly:** e.g., ChatGPT Team (12 seats × \$25/mo = \$300/mo), Claude Team, GitHub Copilot, Microsoft 365 Copilot.
     - **Flat monthly fee:** fixed SaaS AI tools.
     - **Local / GPU amortized:** estimated monthly hardware or power cost for self-hosted Ollama / vLLM servers.
   - Assign optional Department or Project tags so fixed costs roll into the right departmental or global budgets.
3. **Import External Usage & Billing CSV:**
   - Upload CSV usage or billing exports from **OpenAI**, **Anthropic**, **LiteLLM**, or external AI harnesses directly into `aigis_usage_logs`.
   - Recognized headers include `date` / `timestamp` / `logged_at`, `agent_id` / `model`, `department` / `workspace`, `project_tag` / `project`, `input_tokens` / `prompt_tokens`, `output_tokens` / `completion_tokens`, `total_tokens`, and `cost_usd` / `cost` / `amount`.
   - **Security & Safety:** Files are parsed in memory (never written to `wp-content/uploads/`), limited to 2 MB and 5,000 rows per import, stripped of spreadsheet formula prefixes, deduplicated via deterministic SHA-256 hashes, and logged in the audit trail.

---

## 11. Guardrails, Stress Tests & Evaluation

### Real-Time Guardrails & DLP

AIGIS inspects prompts through both the in-process bridge (`aigis_before_ai_call` / `reatrium_before_ai_call`) and the REST endpoint (`POST /wp-json/ai-governance/v1/guardrail/check`):
- **PII & Secrets Detection:** Scans for sensitive identifiers and secrets, redacting or blocking based on agent policy.
- **Prompt-Injection Detection:** Flags injection heuristics on intranet agents and blocks them on public-zone agents.
- **Zone & Sensitivity Enforcement:** Blocks `confidential` payloads routed to `public`-zone agents.
- Every trigger is recorded in `aigis_guardrail_triggers` with severity and matched rule metadata.

### Stress Tests & Evaluation

- **Stress Tests (**WP Admin → AI Governance → Stress Tests**):** Run controlled prompt variations against your prompts to test robustness, safety boundaries, and consistency.
- **Evaluation (**WP Admin → AI Governance → Evaluation**):** Review automated and human-scored AI outputs (`pass`, `fail`, `pending-review`) and flag false negatives for continuous quality improvement.

---

## 12. Immutable Audit Log

**WP Admin → AI Governance → Audit Log** displays the append-only `aigis_audit_trail` table. Records cannot be edited or deleted through the UI or DB layer (only pruned by the configured retention cron job). Logged events include:
- User logins and settings changes
- Agent status (kill-switch) changes
- Guardrail blocks and prompt-injection detections
- WordPress 7+ Ability executions (`aigis/*` and `reatrium/*`)
- Incident reports, subscription edits, and CSV usage imports

---

## 13. REST API & WordPress 7+ Abilities

### REST API Endpoints

Base URL: `/wp-json/ai-governance/v1/`

Authenticate external callers with the `X-AIGIS-API-Key` header. WordPress cookie or Application Password authentication is also supported when the user holds the required AIGIS capability.

| Method | Endpoint | Purpose |
| :--- | :--- | :--- |
| `POST` | `/log` | Push single or batched (up to 100) AI usage events from external apps, proxies, or local models |
| `GET` | `/routing` | Retrieve model routing rules |
| `GET` | `/skills` | List production-approved agent skills |
| `GET` | `/skills/{slug-or-id}` | Fetch a single approved skill with relationships and Markdown export |
| `POST` | `/guardrail/check` | Scan text for PII, secrets, and guardrail violations |
| `POST` | `/eval` | Submit an evaluation result |

#### Example: Pushing External or Local-Model Token Usage (`POST /log`)

Single event:
```json
{
  "agent_id": "local-ollama-coder",
  "department": "Engineering",
  "project_tag": "code-review",
  "input_tokens": 1450,
  "output_tokens": 420,
  "latency_ms": 810,
  "cost_usd": 0.0,
  "status": "success"
}
```

Batched events (up to 100 per request):
```json
{
  "entries": [
    {
      "agent_id": "claude-sonnet-harness",
      "department": "Operations",
      "project_tag": "daily-triage",
      "input_tokens": 2200,
      "output_tokens": 600,
      "cost_usd": 0.0156,
      "logged_at": "2026-12-13 14:30:00"
    }
  ]
}
```

### WordPress 7+ Abilities & In-Process Hooks

AIGIS registers three native WordPress 7+ Abilities under the `aigis-governance` category:
- `aigis/check-guardrail`
- `aigis/list-approved-skills`
- `aigis/report-incident`

Paired WordPress plugins can also hook in-process governance directly:
- `aigis_before_ai_call` / `reatrium_before_ai_call` (filter)
- `aigis_after_ai_call` / `reatrium_after_ai_call` (action)
- `aigis_can_agent_execute_ability` / `reatrium_can_agent_execute_ability` (filter)
- `aigis_register_agent_if_missing` (action)

---

## 14. Roles & Capabilities

AIGIS creates 4 custom roles (`aigis_super_admin`, `aigis_ai_manager`, `aigis_ai_developer`, `aigis_ai_reviewer`) and assigns capabilities to WordPress **Administrator** and **Editor** roles on activation:

| Capability Group | Capabilities |
| :--- | :--- |
| **Inventory & Agents** | `aigis_view_ai_inventory`, `aigis_manage_ai_inventory` |
| **Prompts** | `aigis_manage_prompts`, `aigis_approve_prompts`, `aigis_use_prompts` |
| **Skills** | `aigis_view_skills`, `aigis_manage_skills`, `aigis_approve_skills`, `aigis_use_skills` |
| **Policies & Incidents** | `aigis_view_policies`, `aigis_manage_policies`, `aigis_approve_policies`, `aigis_view_incidents`, `aigis_manage_incidents` |
| **Workflows** | `aigis_view_workflows`, `aigis_manage_workflows` |
| **Analytics, Costs & Eval** | `aigis_view_analytics`, `aigis_view_costs`, `aigis_manage_budgets`, `aigis_view_eval`, `aigis_manage_eval`, `aigis_run_stress_tests`, `aigis_export_data` |
| **Admin & Audit** | `aigis_view_audit_log`, `aigis_manage_api_keys`, `aigis_manage_settings` |

---

## 15. Settings, Developer Tools & Maintenance

Under **WP Admin → AI Governance → Settings**:
- **General & Providers:** Configure OpenAI, Anthropic, and Ollama credentials for sandbox testing, toggle global PII detection, set audit/usage retention days, and configure the blended fallback token rate (`aigis_blended_cost_per_1k_tokens`).
- **API Keys:** Rotate your `X-AIGIS-API-Key` at any time (old keys are invalidated immediately).
- **Alerts & Notifications:** Configure policy expiry warning windows and review unread governance notifications.
- **Developer Tools:** Generate or purge tracked sample data, or run a full **Factory Reset** (requires double confirmation and resets all AIGIS CPTs, custom tables, options, and defaults).
- **Clean Uninstall:** Deleting the plugin via **WP Admin → Plugins** runs `uninstall.php`, cleanly removing all AIGIS custom tables, options, transients, custom roles, and added capabilities.
