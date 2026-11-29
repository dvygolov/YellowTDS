<?php

require_once __DIR__ . '/db/db.php';
require_once __DIR__ . '/campaign.php';
require_once __DIR__ . '/core.php';
require_once __DIR__ . '/main.php';
require_once __DIR__ . '/cookies.php';
require_once __DIR__ . '/conversion.php';

class Tds
{
    public static function getAction(): TdsAction
    {
        global $db;
        $dbCamp = $db->get_campaign_by_domain();
        if ($dbCamp === false) {
            return self::trafficback(new FiltrationCore());
        }
        $campaign = new Campaign($dbCamp['id'], $dbCamp['settings']);
        $clkr = new FiltrationCore();
        return self::routeCampaign($campaign, $clkr) ?? self::trafficback($clkr);
    }

    public static function getJsAction(array $prefill): JsAction
    {
        global $db;
        $dbCamp = $db->get_campaign_by_domain();
        if ($dbCamp === false) {
            return self::trafficbackJs(new FiltrationCore($prefill));
        }
        $campaign = new Campaign($dbCamp['id'], $dbCamp['settings']);
        $clkr = new FiltrationCore($prefill);
        $action = self::routeCampaign($campaign, $clkr);
        if ($action === null) {
            return self::trafficbackJs($clkr);
        }
        if ($action->click_type === 'jscheck') {
            $action->action = 'html_content';
        }
        if ($action->click_type === 'black' && $action->action !== 'error') {
            $action->action = $campaign->black->jsconnectAction === 'iframe'
                ? 'html_iframe'
                : 'html_content';
        }
        return JsAction::FromTdsAction($action);
    }

    public static function processJsCheck(): JsAction
    {
        global $db;
        $dbCamp = $db->get_campaign_by_domain();
        if ($dbCamp === false) {
            return self::trafficbackJs(new FiltrationCore());
        }

        if (isset($_GET['reason'])) {
            $added = $db->add_white_click(
                FiltrationCore::get_click_params(),
                $_GET['reason'],
                $dbCamp['id'],
                'JS Bot Detection'
            );
            if (DebugMethods::on()) {
                $msg = ($added ? "console.log('Debug: White click logged.');" : "console.log('Debug: Error adding white click!');");
                $action = new JsAction("white", "js", $msg);
            } else {
                $action = new JsAction("white", "error", "");
            }
            return $action;
        }

        $jscheck_start_time = session_read('jscheck_pending');
        $current_time = time();
        $campaign = new Campaign($dbCamp['id'], $dbCamp['settings']);
        $max_execution_time = $campaign->black->jsBotDetection->timeout / 1000;
        $allowed_time = $jscheck_start_time + $max_execution_time + 5;

        if ($current_time > $allowed_time) {
            $db->add_white_click(
                FiltrationCore::get_click_params(),
                'jscheck_scam_timeout',
                $dbCamp['id'],
                'JS Bot Detection'
            );
            session_remove('jscheck_pending');
            if (DebugMethods::on()) {
                return new JsAction("white", "js", "console.log('Debug: JS check scam - timeout exceeded');");
            }
            return new JsAction("white", "error", "");
        }

        session_remove('jscheck_pending');
        session_write('jscheck_passed', true);
        $clkr = new FiltrationCore();
        $action = self::get_offer_action($campaign, $clkr);
        if ($action === null) {
            return self::trafficbackJs($clkr);
        }
        $jsAction = JsAction::FromTdsAction($action);
        if ($jsAction->action !== 'error') {
            $jsAction->action = $campaign->black->jsconnectAction === 'iframe'
                ? 'html_iframe'
                : 'html_content';
        }
        return $jsAction;
    }

    public static function getPhpAction($apikey, array $prefill): PhpAction
    {
        global $db;
        $dbCamp = $db->get_campaign_by_apikey($apikey);
        if (empty($dbCamp)) {
            return PhpAction::FromTdsAction(self::trafficback(new FiltrationCore($prefill)));
        }
        $campaign = new Campaign($dbCamp['id'], $dbCamp['settings']);
        $clkr = new FiltrationCore($prefill);
        $action = self::routeCampaign($campaign, $clkr) ?? self::trafficback($clkr);
        return PhpAction::FromTdsAction($action);
    }

    private static function routeCampaign(Campaign $campaign, FiltrationCore $clkr): ?TdsAction
    {
        $safeAction = self::get_safe_action($campaign, $clkr);
        if ($safeAction !== null) {
            return $safeAction;
        }
        $jscheck_passed = session_read('jscheck_passed');
        if ($campaign->black->jsBotDetection->enabled && is_null($jscheck_passed)) {
            return jscheck($campaign);
        }
        return self::get_offer_action($campaign, $clkr);
    }

    private static function get_safe_action(Campaign $campaign, FiltrationCore $clkr): ?TdsAction
    {
        foreach ($campaign->flows as $flow) {
            if (!$flow->isSafe()) {
                continue;
            }
            if ($clkr->click_matches_filters($flow->filters)) {
                return safe($campaign, $flow, $clkr->click_params, $clkr->block_reason);
            }
        }
        return null;
    }

    private static function trafficBackCampaign(): Campaign
    {
        global $db;
        return new Campaign(
            Db::TRAFFIC_BACK_CAMPAIGN_ID,
            $db->get_campaign_settings(Db::TRAFFIC_BACK_CAMPAIGN_ID)
        );
    }

    private static function trafficbackAction(Campaign $campaign, FiltrationCore $clkr): TdsAction
    {
        $action = self::get_offer_action($campaign, $clkr);
        if ($action !== null) {
            return $action;
        }

        $offerFlows = $campaign->offerFlows();
        foreach ($offerFlows as $flow) {
            if ($flow->isTrafficBackDefault) {
                return black($campaign, $flow, $clkr->click_params);
            }
        }
        throw new RuntimeException('Traffic Back default flow is missing.');
    }

    private static function trafficback(FiltrationCore $clkr): TdsAction
    {
        return self::trafficbackAction(self::trafficBackCampaign(), $clkr);
    }

    private static function trafficbackJs(FiltrationCore $clkr): JsAction
    {
        $campaign = self::trafficBackCampaign();
        $action = self::trafficbackAction($campaign, $clkr);
        $jsAction = JsAction::FromTdsAction($action);
        if ($action->action === 'html') {
            $jsAction->action = $campaign->black->jsconnectAction === 'iframe'
                ? 'html_iframe'
                : 'html_content';
        }
        return $jsAction;
    }

    private static function get_offer_action(Campaign $campaign, FiltrationCore $clkr): ?TdsAction
    {
        if ($campaign->uniqueness->enabled) {
            return black_unique($campaign, $clkr);
        }

        $flows = $campaign->offerFlows();
        $flowIndex = self::pick_flow_index($clkr, $flows, null, $campaign);
        return $flowIndex === null
            ? null
            : black($campaign, $flows[$flowIndex], $clkr->click_params);
    }

    public static function pick_flow_index(
        FiltrationCore $clkr,
        array $flows,
        ?callable $runtimeFilterResolver = null,
        ?Campaign $campaign = null
    ): ?int
    {
        for ($i = 0; $i < count($flows); $i++) {
            $candidate = $flows[$i];
            $resolver = $runtimeFilterResolver;
            if ($campaign !== null) {
                $resolver = function (string $kind, array $filter = []) use ($runtimeFilterResolver, $campaign, $candidate): bool {
                    global $db;
                    if (in_array($kind, ['conversion_cap_campaign', 'conversion_cap_flow'], true)) {
                        return ConversionCapEvaluator::matches($db, $campaign, $candidate, $kind, $filter);
                    }
                    return $runtimeFilterResolver === null ? true : (bool)$runtimeFilterResolver($kind, $filter, $candidate);
                };
            }
            if ($clkr->click_matches_filters($candidate->filters, $resolver)) {
                return $i;
            }
        }
        return null;
    }
}
