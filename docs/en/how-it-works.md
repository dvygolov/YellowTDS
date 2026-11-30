# How It Works

## General Request Flow

The main request path is:

1. The request enters `index.php`.
2. The project resolves a campaign by domain.
3. `core.php` collects click parameters and evaluates filters.
4. `tds.php` evaluates Safe Flows, JS Bot Detection, and offer flows in order, falling back to the mandatory Default flow of the **Traffic Back** system campaign.
5. The selected action is executed through `main.php`, `actions.php`, `htmlprocessing.php`, and related components.

## Safe Flows

Safe Flows handle unwanted traffic before the JS gate and offer flows. They are optional and support folder, redirect, CURL, and HTTP-code actions. Domain-specific behavior is configured with the ordinary **Domain** filter.

## Black Branch

The black branch is used for allowed traffic and is built around flows. An offer flow contains paths — explicit funnels made of a sequence of steps. A path step is one concrete action: a local page from folder (with load mode and MVT), an external redirect, or an HTTP response; terminal actions are allowed only as the last step.

Distribution (equal / weighted / thompson) rotates whole paths: a click receives one path and walks it to the end. Thompson optimizes each path as a single funnel for the selected optimize_for status — any status from the Conversions catalog, including custom ones.
