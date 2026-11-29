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

The black branch is used for allowed traffic and is built around flows and funnel steps.
