<?php $jbd = $c->black->jsBotDetection; ?>
<section id="sec-js-bot-detection" class="camp-section js-gate-section">
    <div class="campaign-section-heading">
        <h3><i class="bi bi-lightning-charge" aria-hidden="true"></i> JS Bot Detection</h3>
        <p>Fixed gate between Safe Flows and offer flows. Passed visitors continue to the first matching offer flow.</p>
    </div>
    <div class="campaign-setting-row">
        <div class="campaign-setting-label">
            <i class="bi bi-info-circle admin-info-icon setting-help-icon" tabindex="0" role="img" aria-label="Runs browser-side checks before offer flow routing. Failed checks are recorded as Safe clicks with JS Bot Detection attribution." data-tooltip="Runs browser-side checks before offer flow routing. Failed checks are recorded as Safe clicks with JS Bot Detection attribution."></i>
            <span>Enable JS Bot Detection</span>
        </div>
        <input type="hidden" id="js-bot-detection-value" name="black.jsbotdetection.enabled" value="<?= $jbd->enabled ? 'true' : 'false' ?>" />
        <label class="campaign-switch" for="js-bot-detection-toggle">
            <input type="checkbox" id="js-bot-detection-toggle" class="campaign-switch-input" data-value-target="js-bot-detection-value" data-controls="jbd-settings" aria-label="Enable JS Bot Detection" aria-controls="jbd-settings" <?= $jbd->enabled ? 'checked' : '' ?> />
            <span class="campaign-switch-track" aria-hidden="true">
                <span class="campaign-switch-option campaign-switch-option-off">Off</span>
                <span class="campaign-switch-option campaign-switch-option-on">On</span>
                <span class="campaign-switch-thumb"></span>
            </span>
        </label>
    </div>
    <div id="jbd-settings" class="campaign-dependent-settings" <?= $jbd->enabled ? '' : 'hidden' ?>>
        <div class="form-group-inner">
            <div class="row">
                <div class="col-lg-3"><label class="login2 pull-left pull-left-pro">Timeout (msec):</label></div>
                <div class="col-lg-3"><input type="text" class="form-control" placeholder="10000" name="black.jsbotdetection.timeout" value="<?= $jbd->timeout ?>" /></div>
            </div>
        </div>
        <div class="form-group-inner">
            <div class="row">
                <div class="col-lg-3"><label class="login2 pull-left pull-left-pro">Tests:</label></div>
                <div class="col-lg-9"><div class="ywb-radios">
                    <?php foreach (['pointerdown' => 'Mouse click / Touch start', 'keydown' => 'Text typing', 'devicemotion' => 'Device motion (Android only)', 'deviceorientation' => 'Device orientation (Android only)', 'audiocontext' => 'Audio engine existence', 'timezone' => 'Time zone', 'browserscreen' => 'Browser screen', 'webdriver' => 'WebDriver automation'] as $ev => $evLabel) { ?>
                    <label class="ywb-radio-label"><input type="checkbox" name="black.jsbotdetection.events[]" value="<?= $ev ?>" <?= in_array($ev, $jbd->events) ? 'checked' : '' ?> <?= $ev === 'timezone' ? 'onchange="(document.getElementById(\'jbd-tz\').style.display = this.checked ? \'block\' : \'none\')"' : '' ?> /> <?= $evLabel ?></label>
                    <?php } ?>
                </div></div>
            </div>
        </div>
        <div id="jbd-tz" class="form-group-inner" style="display:<?= in_array('timezone', $jbd->events) ? 'block' : 'none' ?>;">
            <div class="row">
                <div class="col-lg-3"><label class="login2 pull-left pull-left-pro">Minimum allowed timezone</label></div>
                <div class="col-lg-3"><input type="text" class="form-control" placeholder="-3" name="black.jsbotdetection.timezone.min" value="<?= $jbd->tzMin ?>" /></div>
            </div>
            <div class="row">
                <div class="col-lg-3"><label class="login2 pull-left pull-left-pro">Maximum allowed timezone</label></div>
                <div class="col-lg-3"><input type="text" class="form-control" placeholder="3" name="black.jsbotdetection.timezone.max" value="<?= $jbd->tzMax ?>" /></div>
            </div>
        </div>
    </div>
</section>
