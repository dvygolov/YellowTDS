# Safe Flows

## Purpose

A Safe Flow defines the action for traffic that must not enter the offer funnel. The separate **Safe Page** section and its enable/disable switch have been removed: safe routes are configured under **Flows**.

A campaign without Safe Flows sends traffic directly to JS Checks and offer flows. The **Traffic Back** system campaign does not support Safe Flows.

See [Filter Value Format](black-settings-and-flows.md#filter-value-format) for the complete filter reference.

## Routing Order

Campaign routing runs in this order:

1. Safe Flows from top to bottom.
2. JS Checks when enabled.
3. Offer flows from top to bottom.
4. **Traffic Back** when no offer flow matches.

The first flow with matching filters wins. Empty filters are a catch-all, so an unfiltered Safe Flow captures every visitor that reaches it.

**Add Safe Flow** inserts a flow at the end of the safe group. Safe Flows can be reordered only within that group; the JS gate and offer flows remain below it. A shield icon identifies Safe Flows in both the overview and the sidebar.

The **Add JS Checks** button next to **Add Safe Flow** and **Add Flow** inserts the fixed gate: a **JS Checks** row appears in the flow list between Safe Flows and offer flows, and its sidebar entry appears at the flow-row level. There is only one gate, so the button becomes disabled once it exists; the gate comes back only after you remove it with the trash button in its row. That section configures timeout, tests, and timezone only — there is no second switch.

![Safe Flows and the fixed JS gate](../assets/screenshots/campaign-safe-flows.png)

## Safe Action

Each Safe Flow contains exactly one terminal action:

- **Local safe page(s) from folder**;
- **Load website(s) using CURL**;
- **Redirect(s)**;
- **HTTP response**.

The Safe action is edited directly inside its Safe Flow. There are no Steps, Step 1 page, or nested action editor.

Multiple folders, URLs, or HTTP codes can be configured, and YellowTDS selects a variant using the same behavior previously provided by Safe Page. Multi-step funnels, Thompson Sampling, MVT, uniqueness, and conversion-cap filters are not available in Safe Flows.

In **Local safe page(s) from folder** mode, **Upload ZIP** creates a folder in the system safe-page directory. The ZIP must contain `index.php`, `index.html`, or `index.htm` at archive root or inside one top-level folder. Use **Add Existing** for an already uploaded folder. Folders support **base**, **rewrite**, and **direct** load modes; CURL supports **rewrite** and **direct**.

## Domain Routing

The separate **Domain-Specific** mode has been removed. To serve different safe pages by domain, create separate Safe Flows and add a **Domain** condition to their filters. For example:

```text
Country in RU,BY
AND Domain in safe.example
```

Domain filters are case-insensitive and ignore the port in the HTTP Host. During migration, legacy domain-specific Safe Flows are placed before the former global Safe Flow to preserve their priority.

## Statistics

Every Safe click is recorded under **Blocked** with:

- **Flow** — the Safe Flow name or `JS Bot Detection`;
- **Variant** — the selected folder, URL, or HTTP code;
- **Reason** — the matched filter or JS rejection reason.

The **Safe clicks** metric in summary statistics supports breakdowns by country, flow, landing/variant, and other dimensions. See [Statistics](statistics.md#safe-clicks).
