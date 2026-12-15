<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="assets/aigis-github-header-hdmi.png">
    <source media="(prefers-color-scheme: light)" srcset="assets/aigis-github-header-hdmi-lm.png">
    <img src="assets/aigis-github-header-hdmi-lm.png" alt="AIGIS for WordPress: The AI governance control plane for your team's agents, data, and spend." width="100%">
  </picture>
</p>

# AIGIS

**More than an audit log, it's the AI governance control plane for your team's agents, policies, and spend.**

AIGIS (AI Governance & Infrastructure Suite) is an open-source, self-hosted AI governance platform built for **WordPress**. It gives organizations a single place to register AI agents, enforce PII and DLP guardrails, set monthly budgets, manage approved prompts and skills, track incidents, and maintain an immutable audit trail. Run it standalone in WP Admin, or pair it with **[ReAtrium](https://github.com/Jason-Gunn/ReAtrium)** to unlock a native 3-column governance workspace inside your team's intranet.

> **Beta Notice:** AIGIS is in active beta. APIs, database schemas, and UI layouts may evolve between releases. Feedback, bug reports, and pull requests are welcome.

---

## Why AIGIS?

Teams are adopting AI faster than ever: internal assistants, automated helpdesk triage, custom scripts, and WordPress 7+ Abilities are showing up across every department. The risk isn't using AI, it's losing visibility into which agents are running, what data they can touch, and how much they cost.

Enterprise governance suites are built for Fortune 500 budgets and per-seat contracts. Small and mid-sized teams still need real guardrails, kill-switches, and auditability without bolting on another expensive SaaS vendor.

**AIGIS puts real AI governance directly inside WordPress so your team can ship AI workflows with confidence.**

- **Control Every Agent in One Place:** Register internal, public, and hybrid AI agents, toggle instant kill-switches, restrict which WordPress 7+ Abilities each agent can invoke, and cap monthly USD spend.
- **Stop Leaks Before They Happen:** Scan prompts in real time for PII, secrets, and prompt-injection patterns with configurable `redact`, `block`, or `warn` policies, plus strict public vs. confidential zone enforcement.
- **Standalone or ReAtrium-Native:** Works out of the box on any WordPress site, and automatically becomes a first-class 3-column module inside [ReAtrium](https://github.com/Jason-Gunn/ReAtrium) when both plugins are active.

---

## What AIGIS Gives Your Team

AIGIS ships with a complete governance toolkit covering runtime controls, lifecycle management, and observability:

| Capability | What It Gives Your Team |
| :--- | :--- |
| 🤖 **Agent Control Plane** | Central registry of AI agents with instant Pause/Resume kill-switches, zone boundaries (`intranet`, `public`, `hybrid`), allowed/blocked WP 7+ Abilities, and monthly spend caps. |
| 🛡️ **Guardrails & DLP** | Real-time PII and secret scanning, prompt-injection detection, zone boundary enforcement, and a dedicated guardrail trigger log. |
| 🧩 **Skills Repository** | Governed agent skills with structured specifications, readiness scoring, lifecycle review (*Draft* → *Review* → *Staging* → *Production*), and Markdown import/export. |
| 📝 **Prompt Library** | Version-controlled prompt templates with live sandbox testing and one-click environment promotion. |
| 📜 **Policies & Incidents** | Formal AI-use policies with approval workflows and expiry alerts, paired with incident tracking, severity levels, and postmortems. |
| 📊 **Analytics, Cost & Budgets** | 30-day session volume, token usage, latency, model/module spend breakdowns, and per-scope budget alerts at 80% and 100%. |
| 🧪 **Evaluation & Stress Tests** | Automated and human-reviewed output quality scoring alongside stress-test variation runs. |
| 🔀 **Workflow Designer** | Visual Mermaid-powered diagrams for documenting and reviewing multi-step AI workflows. |
| 🗄️ **AI Inventory & Embedding Hub** | Central registry of AI models, vendors, and connectors, plus an optional OpenAI/Ollama embedding hub for RAG pipelines. |
| 🔒 **Immutable Audit Trail** | Append-only log of agent actions, WordPress 7+ Ability executions, guardrail blocks, and governance changes. |

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="assets/aigis-dashboard-dark.png">
    <source media="(prefers-color-scheme: light)" srcset="assets/aigis-dashboard-light.png">
    <img src="assets/aigis-dashboard-light.png" alt="AIGIS WordPress Admin Dashboard showing 30-day session volume, model usage breakdown, MTD spend, open incidents, active AI models, evaluation pass rate, and expiring policies." width="100%">
  </picture>
  <br>
  <sub><em>The AIGIS Dashboard in WordPress Admin: 30-day session volume, model usage breakdown, MTD cost, open incidents, evaluation pass rate, and policies expiring soon.</em></sub>
</p>

---

## Dual-Mode: Standalone or Paired with ReAtrium

AIGIS is a single plugin that adapts automatically to your WordPress stack with zero hard dependencies:

- **Standalone Mode:** Manage everything from **WP Admin → AIGIS** with full dashboards, charts, CPT editors, and REST API access.
- **Paired with [ReAtrium](https://github.com/Jason-Gunn/ReAtrium):** When ReAtrium is active on the same site, AIGIS automatically registers itself via `reatrium_register_modules` and unlocks:
  - A **3-column AI Governance portal** at `/intranet/aigis/` with ReAtrium's left navigation rail, stretching center workspace, borderless right-rail stats, and native incident-reporting modal.
  - **Shared Theming:** Both `/intranet/aigis/` and AIGIS's WP Admin pages automatically inherit the user's active ReAtrium theme preset (*Midnight*, *Daylight*, *Nordic Slate*, *Evergreen*, *Warm Paper*, *High Contrast*, or custom brand themes) via `--ra-*` CSS variables.
  - **Active Module Telemetry:** Live introspection of every enabled ReAtrium core and community module, including CPT record counts, registered WP 7+ Abilities, declared agents, and 30-day AI usage/spend.
  - **Whole-Intranet Alerts & Search:** Open incidents, 24-hour guardrail hits, paused agents, and over-budget warnings appear in ReAtrium's top-right notification bell, while agents and governance assets are searchable from the global `Ctrl K` bar.

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="assets/aigis-agents-dark.png">
    <source media="(prefers-color-scheme: light)" srcset="assets/aigis-agents-light.png">
    <img src="assets/aigis-agents-light.png" alt="AIGIS Registered AI Agents view inside ReAtrium's 3-column portal showing module zones, DLP policies, monthly budgets, instant Pause kill-switches, and right-rail governance stats." width="100%">
  </picture>
  <br>
  <sub><em>Registered AI Agents inside ReAtrium's 3-column portal at <code>/intranet/aigis/</code>: module zones, DLP policies, monthly budgets, and one-click kill-switches.</em></sub>
</p>

---

## REST API & WordPress 7+ Abilities

AIGIS exposes both an authenticated REST API under `/wp-json/ai-governance/v1/` and native WordPress 7+ Abilities (`aigis/check-guardrail`, `aigis/list-approved-skills`, `aigis/report-incident`) along with in-process governance hooks (`aigis_before_ai_call`, `aigis_after_ai_call`, `aigis_can_agent_execute_ability`, `aigis_register_agent_if_missing`).

External integrations should authenticate with the plugin-managed `X-AIGIS-API-Key` header. WordPress-authenticated requests (cookie or Application Password) are also supported when the caller holds the specific AIGIS capability required by the endpoint.

| Method | Endpoint | Description |
| :--- | :--- | :--- |
| `POST` | `/log` | Record an AI usage event (tokens, latency, cost, status) |
| `GET` | `/routing` | Fetch model routing rules |
| `GET` | `/skills` | List production-approved skills for runtime use |
| `GET` | `/skills/{slug-or-id}` | Fetch a single approved skill with relationships and Markdown export |
| `POST` | `/guardrail/check` | Scan prompt text for PII, secrets, and policy violations |
| `POST` | `/eval` | Submit an evaluation result |

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="assets/aigis-audit-dark.png">
    <source media="(prefers-color-scheme: light)" srcset="assets/aigis-audit-light.png">
    <img src="assets/aigis-audit-light.png" alt="AIGIS Append-Only Audit Trail showing immutable governance events, target objects, summaries, and UTC timestamps inside the portal." width="100%">
  </picture>
  <br>
  <sub><em>Append-only audit trail recording every agent action, WordPress 7+ Ability execution, guardrail block, and governance event.</em></sub>
</p>

---

## Quick Start

1. **Install & Activate** AIGIS in `wp-content/plugins/ai-governance-suite/` on WordPress 6.4+ (WordPress 7.0+ recommended for native AI & Abilities).
2. **Copy Your API Key:** On first activation, a REST API key is generated and shown once in the admin notice. Copy and store it safely.
3. **Explore or Seed Mock Data:** Open **WP Admin → AIGIS → Settings → Developer Tools** to optionally generate mock data across every governance section, chart, and graph.
4. **Pair with ReAtrium (Optional):** If [ReAtrium](https://github.com/Jason-Gunn/ReAtrium) is active, visit **`/intranet/aigis/`** and click **Sync module agents** to import agents from all enabled intranet modules.

---

## Roles & Capabilities

AIGIS registers granular capabilities on activation and assigns sensible defaults to WordPress roles:

| Capability | Administrator | Editor |
| :--- | :---: | :---: |
| `aigis_view_ai_inventory` / `aigis_view_analytics` / `aigis_view_skills` / `aigis_view_eval` | ✅ | ✅ |
| `aigis_manage_workflows` / `aigis_manage_incidents` | ✅ | ✅ |
| `aigis_manage_ai_inventory` / `aigis_manage_policies` / `aigis_manage_eval` | ✅ | No |
| `aigis_view_costs` / `aigis_manage_budgets` | ✅ | No |
| `aigis_manage_skills` / `aigis_approve_skills` / `aigis_use_skills` | ✅ | No |
| `aigis_manage_api_keys` / `aigis_manage_settings` | ✅ | No |

---

## Documentation

- **User & Administrator Manual:** [docs/USER-GUIDE.md](docs/USER-GUIDE.md) (also available in-plugin under **WP Admin → AIGIS → User Manual**)
- **ReAtrium Integration Spec:** [ReAtrium AIGIS Integration Guide](https://github.com/Jason-Gunn/ReAtrium/blob/main/docs/AIGIS-INTEGRATION.md)

---

## Requirements

- **WordPress** 6.4+ (WordPress 7.0+ for native AI Client & Abilities API)
- **PHP** 8.1+
- **MySQL** 5.7+ / **MariaDB** 10.4+
- **Optional:** [ReAtrium](https://github.com/Jason-Gunn/ReAtrium) for the integrated 3-column intranet workspace and shared theming
- **Optional local vendor assets:** Chart.js 4.x UMD (`admin/js/vendor/chart.umd.min.js`, falls back to jsDelivr CDN if absent) and Mermaid.js 10.x (`admin/js/vendor/mermaid.min.js`) for workflow diagrams

## License

MIT License. See [LICENSE](LICENSE).
