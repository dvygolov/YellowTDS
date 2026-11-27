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
            $action = self::trafficback(new FiltrationCore());
        } else {
            $c = new Campaign($dbCamp['id'], $dbCamp['settings']);
            $clkr = new FiltrationCore();

            if ($clkr->click_matches_filters($c->white->filters)) {
                $db->add_white_click($clkr->click_params, $clkr->block_reason, $c->campaignId);
                $action = white($c);
            } else {
                $jscheck_passed = session_read('jscheck_passed');
                if ($c->black->jsBotDetection->enabled && is_null($jscheck_passed)) {
                    $action = jscheck($c);
                } else {
                    $flowAction = self::get_flow_action($c, $clkr);
                    if ($flowAction === null) {
                        $action = self::trafficback($clkr);
                    } else {
                        $action = $flowAction;
                    }
                }
            }
        }
        return $action;
    }

    public static function getJsAction(array $prefill): JsAction
    {
        global $db;
        $dbCamp = $db->get_campaign_by_domain();
        if ($dbCamp === false) {
            $action = self::trafficbackJs(new FiltrationCore($prefill));
        } else {
            $c = new Campaign($dbCamp['id'], $dbCamp['settings']);
            $clkr = new FiltrationCore($prefill);

            if ($clkr->click_matches_filters($c->white->filters)) {
                $db->add_white_click($clkr->click_params, $clkr->block_reason, $c->campaignId);
                $action = white($c);
            } else {
                $jscheck_passed = session_read('jscheck_passed');
                if ($c->black->jsBotDetection->enabled && is_null($jscheck_passed)) {
                    $action = jscheck($c);
                    $action->action = 'html_content';
                } else {
                    $flowAction = self::get_flow_action($c, $clkr);
                    if ($flowAction === null) {
                        $action = self::trafficbackJs($clkr);
                    } else {
                        $action = $flowAction;
                        if ($action->action !== 'error') {
                            if ($c->black->jsconnectAction === 'iframe') {
                                $action->action = 'html_iframe';
                            } else {
                                $action->action = 'html_content';
                            }
                        }
                    }
                }
            }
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

        //This means that the user didn't pass JS checks
        if (isset($_GET['reason'])) {
            $added = $db->add_white_click(FiltrationCore::get_click_params(), $_GET['reason'], $dbCamp['id']);
            if (DebugMethods::on()) {
                $msg = ($added ? "console.log('Debug: White click logged.');" : "console.log('Debug: Error adding white click!');");
                $action = new JsAction("white", "js", $msg);
            } else {
                $action = new JsAction("white", "error", "");
            }
        } else {
            $jscheck_start_time = session_read('jscheck_pending');
            $current_time = time();
            $c = new Campaign($dbCamp['id'], $dbCamp['settings']);
            // Convert from milliseconds to seconds
            $max_execution_time = $c->black->jsBotDetection->timeout / 1000;
            // Add 5 second buffer
            $allowed_time = $jscheck_start_time + $max_execution_time + 5;

            if ($current_time > $allowed_time) {
                // Attempt to pass JS check after timeout
                $db->add_white_click(FiltrationCore::get_click_params(), 'jscheck_scam_timeout', $dbCamp['id']);
                session_remove('jscheck_pending');
                if (DebugMethods::on()) {
                    $action = new JsAction("white", "js", "console.log('Debug: JS check scam - timeout exceeded');");
                } else {
                    $action = new JsAction("white", "error", "");
                }
                return $action;
            }
            
            // All security checks passed - remove pending flag and allow black
            session_remove('jscheck_pending');
            session_write('jscheck_passed', true);
            $clkr = new FiltrationCore();
            $flowAction = self::get_flow_action($c, $clkr);
            if ($flowAction === null) {
                $action = self::trafficbackJs($clkr);
            } else {
                $action = $flowAction;
                $action = JsAction::FromTdsAction($action);
                if ($action->action !== 'error') {
                    if ($c->black->jsconnectAction === 'iframe') {
                        $action->action = 'html_iframe';
                    } else {
                        $action->action = 'html_content';
                    }
                }
            }
        }

        return $action;
    }

    public static function getPhpAction($apikey, array $prefill): PhpAction
    {
        global $db;
        $dbCamp = $db->get_campaign_by_apikey($apikey);
        if (empty($dbCamp)) {
            $action = self::trafficback(new FiltrationCore($prefill));
        } else {
            $c = new Campaign($dbCamp['id'], $dbCamp['settings']);
            $clkr = new FiltrationCore($prefill);

            if ($clkr->click_matches_filters($c->white->filters)) {
                $db->add_white_click($clkr->click_params, $clkr->block_reason, $c->campaignId);
                $action = white($c);
            } else {
                $jscheck_passed = session_read('jscheck_passed');
                if ($c->black->jsBotDetection->enabled && is_null($jscheck_passed)) {
                    $action = jscheck($c);
                } else {
                    $flowAction = self::get_flow_action($c, $clkr);
                    if ($flowAction === null) {
                        $action = self::trafficback($clkr);
                    } else {
                        $action = $flowAction;
                    }
                }
            }
        }
        return PhpAction::FromTdsAction($action);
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
        $action = self::get_flow_action($campaign, $clkr);
        if ($action !== null) {
            return $action;
        }

        $defaultFlowIndex = count($campaign->black->flows) - 1;
        return black($campaign, $defaultFlowIndex, $clkr->click_params);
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

    private static function get_flow_action(Campaign $campaign, FiltrationCore $clkr): ?TdsAction
    {
        if ($campaign->uniqueness->enabled) {
            return black_unique($campaign, $clkr);
        }

        $flowIndex = self::pick_flow_index($clkr, $campaign->black->flows, null, $campaign);
        return $flowIndex === null
            ? null
            : black($campaign, $flowIndex, $clkr->click_params);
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
