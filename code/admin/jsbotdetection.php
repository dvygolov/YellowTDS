<?php $jbd = $c->black->jsBotDetection; ?>
<section id="sec-js-bot-detection" class="camp-section js-gate-section">
    <div class="campaign-section-heading">
        <h3><i class="bi bi-lightning-charge" aria-hidden="true"></i> JS Bot Detection</h3>
        <p>Fixed gate between Safe Flows and offer flows. Passed visitors continue to the first matching offer flow.</p>
    </div>
    <div id="jbd-settings" class="campaign-dependent-settings">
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
                    <?php foreach (['pointerdown' => 'Mouse click / Touch start', 'keydown' => 'Text typing', 'devicemotion' => 'Device motion (Android only)', 'deviceorientation' => 'Device orientation (Android only)', 'audiocontext' => 'Audio engine existence', 'timezone' => 'Time zone', 'browserscreen' => 'Browser screen', 'webdriver' => 'WebDriver automation', 'cdpleak' => 'CDP console leak (Runtime.enable)', 'stealth' => 'Stealth plugin tampering', 'globals' => 'Automation globals', 'mobileemulation' => 'Mobile emulation mismatch'] as $ev => $evLabel) { ?>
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
