class BotDetector {
  constructor(args) {
    this.monitoring = false;
    this.domain = args.domain || '';
    this.debug = args.debug || false;
    
    this.timeout = args.timeout || 1000;
    this.timeoutId = -1;
    this.activeEventListeners = new Map(); 
   
    this.tzStart = args.tzStart || 0;
    this.tzEnd = args.tzEnd || 0;

    this.selectedTests = args.tests || [];
    this.interactiveTests = {};
    this.passedInteractiveTests = new Set();
    
    this.Tests = {
      KEYDOWN: 'keydown',
      POINTERDOWN: 'pointerdown',
      DEVICEMOTION: 'devicemotion',
      DEVICEORIENTATION: 'deviceorientation',
      TIMEZONE: 'timezone',
      AUDIOCONTEXT: 'audiocontext',
      BROWSERSCREEN: 'browserscreen',
      AUTOMATION: 'automation'
    };

    this.nonInteractiveTests = [this.Tests.TIMEZONE, this.Tests.AUDIOCONTEXT, this.Tests.BROWSERSCREEN, this.Tests.AUTOMATION];
    this.interactiveTestNames = [this.Tests.KEYDOWN, this.Tests.POINTERDOWN, this.Tests.DEVICEMOTION, this.Tests.DEVICEORIENTATION];
  }

  log(text) {
    if (this.debug) {
      console.log(text);
    }
  }

  runNonInteractiveTests() {
    this.log('Running non-interactive tests...');

    const checks = {
      [this.Tests.TIMEZONE]: () => this.checkTimeZone(),
      [this.Tests.AUDIOCONTEXT]: () => this.checkAudioContext(),
      [this.Tests.BROWSERSCREEN]: () => this.checkBrowserScreen(),
      [this.Tests.AUTOMATION]: () => this.checkAutomation()
    };

    for (const test of this.selectedTests) {
      const check = checks[test];
      if (!check) {
        continue;
      }
      this.log(`Checking ${test}...`);
      if (!check()) {
        this.failTest(test);
        return false;
      }
    }

    return true;
  }

  initializeInteractiveTests() {
    const interactiveTestsToRun = this.selectedTests.filter(test => 
      this.interactiveTestNames.includes(test)
    );

    if (interactiveTestsToRun.length === 0) {
      this.log('No interactive tests enabled, calling passfunc');
      this.passfunc();
      return;
    }

    this.log(`Initializing ${interactiveTestsToRun.length} interactive tests: ${interactiveTestsToRun.join(', ')}`);

    interactiveTestsToRun.forEach(test => {
      this.setupInteractiveTest(test);
    });

    this.timeoutId = setTimeout(() => {
      this.log('Tests timeout!');
      this.removeAllEventListeners();
      this.failTest('timeout');
    }, this.timeout);
  }

  checkInteractiveTestsComplete() {
    const requiredTests = this.selectedTests.filter(test => 
      this.interactiveTestNames.includes(test)
    );
    
    const allPassed = requiredTests.every(test => 
      this.passedInteractiveTests.has(test)
    );

    if (allPassed) {
      this.log('All interactive tests passed!');
      clearTimeout(this.timeoutId);
      this.removeAllEventListeners();
      this.passfunc();
    } else {
      this.log(`Still waiting for: ${requiredTests.filter(test => !this.passedInteractiveTests.has(test)).join(', ')}`);
    }
  }

  removeAllEventListeners() {
    this.log('Removing all active event listeners');
    this.activeEventListeners.forEach((listener, eventType) => {
      window.removeEventListener(eventType, listener);
    });
    this.activeEventListeners.clear();
  }

  failTest(reason) {
    this.log(`Test failed: ${reason}`);
    let script = document.createElement('script');
    script.setAttribute('src', `${this.domain}js/index.php?reason=${reason}`);
    document.body.appendChild(script);
    script.remove();
    this.monitoring = false;
    window.botDetector = null;
  }
  
  passfunc() {
      let url = `${this.domain}js/index.php`;
      const curParams = new URLSearchParams(window.location.search);
      const params = new URLSearchParams();
      if (curParams.size>0)
          params.append('tds_qs', btoa(decodeURIComponent(window.location.search.replace("?", ""))));
      params.append('tds_ref', document.referrer);
      url += `?${params.toString()}`;
      
      let script = document.createElement('script');
      script.setAttribute('src', url);
      document.body.appendChild(script);
      script.remove();
      
      this.monitoring = false;
      window.botDetector = null;
  }

  checkTimeZone() {
    try {
      this.log('Min allowed tz: ' + this.tzStart);
      this.log('Max allowed tz: ' + this.tzEnd);
      let curZone = -(new Date().getTimezoneOffset() / 60);
      this.log('Current tz: ' + curZone);
      return curZone >= this.tzStart && curZone <= this.tzEnd;
    } catch (e) {
      this.log('Failed to check timezone: ' + e);
      return false;
    }
  }

  checkAudioContext() {
    try {
      window.AudioContext = window.AudioContext || window.webkitAudioContext;
      let context = new AudioContext();
      this.log('Audio engine found!');
      return true;
    } catch (e) {
      this.log('Audio context failed: ' + e);
      return false;
    }
  }
  checkBrowserScreen() {
    try {
      if (window.outerWidth === 0 || window.outerHeight === 0) {
        this.log('No outer window size, looks headless!');
        return false;
      }
      if (window.screen.width === 0 || window.screen.height === 0) {
        this.log('Screen size is zero!');
        return false;
      }
      if (window.innerWidth > window.screen.width) {
        this.log('Viewport wider than screen, impossible combo!');
        return false;
      }
      return true;
    } catch (e) {
      this.log('Browser screen check failed: ' + e);
      return false;
    }
  }

  // One visitor-facing test that bundles every automation signal. Sub-probes stay separate so a
  // failure can be traced in the debug log; the blocked click stores the single 'automation' reason.
  checkAutomation() {
    const probes = [
      ['webdriver', () => this.checkWebDriver()],
      ['cdp', () => this.checkCdpLeak()],
      ['stealth', () => this.checkStealth()],
      ['globals', () => this.checkAutomationGlobals()],
      ['emulation', () => this.checkMobileEmulation()]
    ];
    for (const [name, probe] of probes) {
      if (!probe()) {
        this.log(`Automation detected by the ${name} probe`);
        return false;
      }
    }
    return true;
  }

  checkWebDriver() {
    try {
      if (navigator.webdriver) {
        this.log('navigator.webdriver is set, browser is automated!');
        return false;
      }
      const desc = Object.getOwnPropertyDescriptor(Navigator.prototype, 'webdriver');
      if (desc && desc.get && !/\[native code\]/.test(Function.prototype.toString.call(desc.get))) {
        this.log('webdriver getter is patched, stealth automation!');
        return false;
      }
      return true;
    } catch (e) {
      this.log('Webdriver check failed: ' + e);
      return false;
    }
  }

  // The checks below are additive heuristics, so a probe that cannot run at all is not treated as
  // evidence of automation: internal errors are reported as "pass" and only a positive signal fails.

  // Puppeteer, Playwright and other CDP clients call Runtime.enable, after which Chrome serializes every
  // console argument for Runtime.consoleAPICalled. Serialization formats the stack (Error.prepareStackTrace)
  // and reads error.name one extra time, and on Chrome 136 and older it also runs a getter on error.stack.
  checkCdpLeak() {
    try {
      const rounds = 3;
      const counters = { stack: 0, prepare: 0, name: 0 };

      const error = new Error();
      Object.defineProperty(error, 'stack', {
        configurable: false,
        enumerable: false,
        get() {
          counters.stack += 1;
          return '';
        }
      });
      console.debug(error);

      const prepareDescriptor = Object.getOwnPropertyDescriptor(Error, 'prepareStackTrace');
      if (!prepareDescriptor || prepareDescriptor.configurable) {
        const originalPrepare = Error.prepareStackTrace;
        let probe;
        Object.defineProperty(Error, 'prepareStackTrace', {
          configurable: true,
          writable: true,
          value: (target, frames) => {
            if (target === probe) {
              counters.prepare += 1;
            }
            return originalPrepare ? originalPrepare(target, frames) : String(target);
          }
        });
        try {
          probe = new Error('cdpleak');
          console.debug(probe);
        } finally {
          if (prepareDescriptor) {
            Object.defineProperty(Error, 'prepareStackTrace', prepareDescriptor);
          } else {
            delete Error.prepareStackTrace;
          }
        }
      } else {
        this.log('Error.prepareStackTrace is not configurable, stack probe skipped');
      }

      const nameProbe = new Error('cdpleak');
      Object.defineProperty(nameProbe, 'name', {
        configurable: true,
        get() {
          counters.name += 1;
          return 'CdpLeakProbe';
        }
      });
      for (let round = 0; round < rounds; round++) {
        console.debug(nameProbe);
      }

      if (counters.stack > 0) {
        this.log('Console error stack was read, CDP Runtime.enable or open devtools!');
        return false;
      }
      if (counters.prepare > 0) {
        this.log('Error.prepareStackTrace ran on a logged error, CDP Runtime.enable!');
        return false;
      }
      // a browser without a console client reads the name once per call, CDP serialization reads it twice
      const isChromium = window.chrome !== undefined || navigator.vendor === 'Google Inc.';
      if (isChromium && counters.name > rounds) {
        this.log(`Console error name read ${counters.name} times in ${rounds} calls, CDP Runtime.enable!`);
        return false;
      }
      return true;
    } catch (e) {
      this.log('CDP leak check could not run: ' + e);
      return true;
    }
  }

  isNativeFunction(fn) {
    try {
      return typeof fn === 'function' && /function[^(]*\([^)]*\)\s*\{\s*\[native code\]\s*\}/.test(Function.prototype.toString.call(fn));
    } catch (e) {
      return true;
    }
  }

  // Stealth plugins and fingerprint spoofers rewrite native getters, add own properties to navigator,
  // hand the parent window back for iframes, or wrap natives in a Proxy.
  checkStealth() {
    try {
      const isNative = (fn) => this.isNativeFunction(fn);
      const getter = (proto, prop) => {
        try {
          const descriptor = proto ? Object.getOwnPropertyDescriptor(proto, prop) : undefined;
          return descriptor ? descriptor.get : undefined;
        } catch (e) {
          return undefined;
        }
      };
      const method = (proto, prop) => {
        try {
          return proto ? proto[prop] : undefined;
        } catch (e) {
          return undefined;
        }
      };
      // a real function rejects a cyclic [[Prototype]], a Proxy around a function does not
      const isProxy = (fn) => {
        const proto = Object.getPrototypeOf(fn);
        try {
          Object.setPrototypeOf(fn, Object.create(fn));
        } catch (e) {
          return false;
        }
        try {
          Object.setPrototypeOf(fn, proto);
        } catch (e) {
          this.log('Failed to restore prototype of a wrapped native: ' + e);
        }
        return true;
      };

      const targets = [
        ['Navigator.webdriver', getter(Navigator.prototype, 'webdriver')],
        ['Navigator.userAgent', getter(Navigator.prototype, 'userAgent')],
        ['Navigator.platform', getter(Navigator.prototype, 'platform')],
        ['Navigator.languages', getter(Navigator.prototype, 'languages')],
        ['Navigator.plugins', getter(Navigator.prototype, 'plugins')],
        ['Navigator.hardwareConcurrency', getter(Navigator.prototype, 'hardwareConcurrency')],
        ['Navigator.deviceMemory', getter(Navigator.prototype, 'deviceMemory')],
        ['Navigator.vendor', getter(Navigator.prototype, 'vendor')],
        ['Navigator.maxTouchPoints', getter(Navigator.prototype, 'maxTouchPoints')],
        ['Screen.width', getter(Screen.prototype, 'width')],
        ['Screen.height', getter(Screen.prototype, 'height')],
        ['Notification.permission', getter(Notification.prototype, 'permission')],
        ['HTMLIFrameElement.contentWindow', getter(HTMLIFrameElement.prototype, 'contentWindow')],
        ['Permissions.query', method(window.Permissions && Permissions.prototype, 'query')],
        ['WebGLRenderingContext.getParameter', method(window.WebGLRenderingContext && WebGLRenderingContext.prototype, 'getParameter')],
        ['WebGL2RenderingContext.getParameter', method(window.WebGL2RenderingContext && WebGL2RenderingContext.prototype, 'getParameter')],
        ['HTMLCanvasElement.toDataURL', method(HTMLCanvasElement.prototype, 'toDataURL')],
        ['HTMLCanvasElement.getContext', method(HTMLCanvasElement.prototype, 'getContext')],
        ['Function.toString', method(Function.prototype, 'toString')],
        ['Date.getTimezoneOffset', method(Date.prototype, 'getTimezoneOffset')],
        ['Intl.DateTimeFormat.resolvedOptions', method(Intl.DateTimeFormat.prototype, 'resolvedOptions')]
      ];

      for (const [name, fn] of targets) {
        if (typeof fn !== 'function') {
          continue;
        }
        if (!isNative(fn)) {
          this.log(`${name} is not native code, stealth patch detected!`);
          return false;
        }
        if (isProxy(fn)) {
          this.log(`${name} is wrapped in a Proxy, stealth patch detected!`);
          return false;
        }
      }

      const ownProperties = Object.getOwnPropertyNames(navigator);
      if (ownProperties.length > 0) {
        this.log(`navigator has own properties (${ownProperties.join(', ')}), stealth patch detected!`);
        return false;
      }

      return this.checkIframeRealm();
    } catch (e) {
      this.log('Stealth check could not run: ' + e);
      return true;
    }
  }

  // Stealth patches usually touch only the top frame: a fresh same-origin iframe gets a clean realm.
  checkIframeRealm() {
    const parent = document.body || document.documentElement;
    if (!parent) {
      this.log('No document body yet, iframe realm check skipped');
      return true;
    }
    const frame = document.createElement('iframe');
    frame.style.display = 'none';
    parent.appendChild(frame);
    try {
      const frameWindow = frame.contentWindow;
      if (!frameWindow || !frameWindow.navigator) {
        return true;
      }
      if (frameWindow.navigator.webdriver) {
        this.log('navigator.webdriver is set in a fresh iframe, automated browser!');
        return false;
      }
      const descriptor = Object.getOwnPropertyDescriptor(frameWindow.Navigator.prototype, 'webdriver');
      if (descriptor && descriptor.get && !this.isNativeFunction(descriptor.get)) {
        this.log('webdriver getter is patched in a fresh iframe, stealth automation!');
        return false;
      }
      return true;
    } finally {
      frame.remove();
    }
  }

  // Globals that automation tools leave behind in the page world.
  checkAutomationGlobals() {
    try {
      const windowNames = [
        '__nightmare', '_phantom', 'callPhantom', '_selenium', '_Selenium_IDE_Recorder',
        '__webdriverFunc', '__pwInitScripts', '__playwright__binding__', '__puppeteer_evaluation_script__',
        'domAutomation', 'domAutomationController', 'CefSharp', 'awesomium', 'wdioElectron',
        '_WEBDRIVER_ELEM_CACHE', '__lastWatirAlert', '__lastWatirConfirm', '__lastWatirPrompt',
        '$chrome_asyncScriptInfo', '__$webdriverAsyncExecutor'
      ];
      const documentNames = [
        '__webdriver_script_fn', '__webdriver_evaluate', '__webdriver_unwrapped',
        '__webdriver_script_func', '__webdriver_script_function',
        '__selenium_evaluate', 'selenium-evaluate', '__selenium_unwrapped',
        '__driver_evaluate', '__driver_unwrapped', '__fxdriver_evaluate', '__fxdriver_unwrapped',
        '$chrome_asyncScriptInfo', '__$webdriverAsyncExecutor'
      ];
      // ChromeDriver uses a random suffix, Selenium names its helpers <abc>_<something>_Array
      const patterns = [/^\$?cdc_/i, /^\$wdc_/i, /^[a-z]{3}_.*_(Array|Promise|Symbol)$/];

      const scan = (scope, names) => {
        for (const name of names) {
          if (name in scope) {
            return name;
          }
        }
        for (const key of Object.keys(scope)) {
          if (patterns.some((pattern) => pattern.test(key))) {
            return key;
          }
        }
        return null;
      };

      const found = scan(window, windowNames) || scan(document, documentNames);
      if (found) {
        this.log(`Automation global ${found} found, automated browser!`);
        return false;
      }
      return true;
    } catch (e) {
      this.log('Automation globals check could not run: ' + e);
      return true;
    }
  }

  // Mobile traffic spoofed on a desktop engine: touch support, engine and CPU never match the user agent.
  checkMobileEmulation() {
    try {
      const ua = navigator.userAgent || '';
      if (!/android|iphone|ipad|ipod|iemobile|mobile/i.test(ua)) {
        this.log('Desktop user agent, mobile emulation check skipped');
        return true;
      }
      const isIOS = /iphone|ipad|ipod/i.test(ua);
      const isAndroid = /android/i.test(ua);
      this.log(`Mobile user agent, maxTouchPoints: ${navigator.maxTouchPoints}`);

      if (!(navigator.maxTouchPoints > 1)) {
        this.log('Mobile user agent without multi-touch support, emulated device!');
        return false;
      }
      if (isIOS && (navigator.userAgentData !== undefined || navigator.vendor === 'Google Inc.')) {
        this.log('iOS user agent with a Chromium engine, impossible device!');
        return false;
      }
      if (isAndroid && /x86|i686|amd64|x64/i.test(navigator.platform || '')) {
        this.log(`Android user agent with a desktop CPU (${navigator.platform}), emulated device!`);
        return false;
      }
      return true;
    } catch (e) {
      this.log('Mobile emulation check could not run: ' + e);
      return true;
    }
  }

  setupInteractiveTest(test) {
    switch (test) {
      case this.Tests.KEYDOWN:
      case this.Tests.POINTERDOWN:
        const eventListener = (evt) => {
          this.log(`${test} event detected`);
          this.passedInteractiveTests.add(test);
          this.activeEventListeners.delete(test);
          window.removeEventListener(test, eventListener);
          this.checkInteractiveTestsComplete();
        };
        this.activeEventListeners.set(test, eventListener);
        window.addEventListener(test, eventListener);
        break;
        
      case this.Tests.DEVICEORIENTATION:
        this.setupOrientationTest(test);
        break;
        
      case this.Tests.DEVICEMOTION:
        this.setupMotionTest(test);
        break;
    }
  }

  setupOrientationTest(test) {
    let orientationCount = 0;
    let orientation = null;
    let orientdelta = 3;
    let orientdiff = 0;
    let orientdiffmax = 3;
    
    const eventListener = (et) => {
      const { alpha, beta, gamma } = et;
      orientationCount++;
      
      if (orientation) {
        const delta = Math.sqrt(
          Math.pow(alpha - orientation.alpha, 2) +
          Math.pow(beta - orientation.beta, 2) +
          Math.pow(gamma - orientation.gamma, 2)
        );
        this.log(`Orientation: alpha:${alpha} beta:${beta} gamma:${gamma}. Delta:${delta}`);
        if (delta >= orientdelta) {
          orientdiff++;
          this.log(`Orientation Diff found! Delta:${delta}. Found number:${orientdiff}`);
          if (orientdiff >= orientdiffmax) {
            this.log(`Found MAXIMUM orientation diffs: ${orientdiffmax}! Test passed!`);
            this.activeEventListeners.delete(test);
            window.removeEventListener(test, eventListener);
            this.passedInteractiveTests.add(test);
            this.checkInteractiveTestsComplete();
          }
        }
      }
      orientation = { alpha, beta, gamma };
    };
    
    if (this.isAndroidDevice()) {
      this.activeEventListeners.set(test, eventListener);
      window.addEventListener(test, eventListener);
    } else {
      this.log("Not an Android device, orientation test auto-passed!");
      this.passedInteractiveTests.add(test);
      this.checkInteractiveTestsComplete();
    }
  }

  setupMotionTest(test) {
    let motionCount = 0;
    let acceleration = null;
    let acceldelta = 0.5;
    let acceldiff = 0;
    let acceldiffmax = 3;
    
    const eventListener = (et) => {
      let curX = et.acceleration?.x || 0;
      let curY = et.acceleration?.y || 0;
      let curZ = et.acceleration?.z || 0;
      let curMagnitude = Math.sqrt(curX * curX + curY * curY + curZ * curZ);
      this.log(`${test}: X:${curX} Y:${curY} Z:${curZ} Magnitude:${curMagnitude}`);
      motionCount++;
      
      if (acceleration) {
        let prevX = acceleration.x;
        let prevY = acceleration.y;
        let prevZ = acceleration.z;
        let prevMagnitude = Math.sqrt(prevX * prevX + prevY * prevY + prevZ * prevZ);
        
        let curDelta = Math.abs(curMagnitude - prevMagnitude);
        if (curDelta > acceldelta) {
          acceldiff++;
          this.log(`Acceleration diff found! Delta: ${curDelta}. Found number: ${acceldiff}`);
          
          if (acceldiff >= acceldiffmax) {
            this.log(`MAXIMUM acceleration diffs found: ${acceldiffmax}. Test passed!`);
            this.activeEventListeners.delete(test);
            window.removeEventListener(test, eventListener);
            this.passedInteractiveTests.add(test);
            this.checkInteractiveTestsComplete();
          }
        }
      }
      acceleration = { x: curX, y: curY, z: curZ };
    };

    if (this.isAndroidDevice()) {
      this.activeEventListeners.set(test, eventListener);
      window.addEventListener(test, eventListener);
    } else {
      this.log("Not an Android device, motion test auto-passed!");
      this.passedInteractiveTests.add(test);
      this.checkInteractiveTestsComplete();
    }
  }

  isAndroidDevice() {
    const userAgent = navigator.userAgent.toLowerCase();
    return userAgent.includes('android');
  }

  monitor() {
    if (this.monitoring) {
      this.log('Already MONITORING!');
      return;
    }

    this.monitoring = true;
    this.log('Starting bot detection...');
    
    if (!this.runNonInteractiveTests()) {
      return; 
    }
    
    this.initializeInteractiveTests();
  }
};


if (!window.botDetector){
  console.log("BOTDETECTOR NOT FOUND, INITIALIZING");
  window.botDetector = new BotDetector({
      debug: {DEBUG},
      timeout: {JSTIMEOUT},
      tests: ["{JSCHECKS}"],
      tzStart: {JSTZMIN},
      tzEnd: {JSTZMAX},
      domain: "{DOMAIN}"
  });
  document.addEventListener('DOMContentLoaded', function() {
      if (window.botDetector){
          console.log("DOMCONTENTLOADED MONITOR STARTING...");
          window.botDetector.monitor();
      }
      else{
          console.log("BOTDETECTOR IS NULL, MONITOR NOT STARTED");
      }
  });
}
