'use strict';

const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const {join} = require('node:path');
const {test} = require('node:test');
const {createContext, runInContext} = require('node:vm');

const source = readFileSync(join(__dirname, '../docker/workstation/arcadecloud-audio.js'), 'utf8');

function setup({loading = false, crossOrigin = false} = {}) {
  const pending = [];
  const audioElements = [];
  class FakeAudio extends EventTarget {
    constructor() {
      super();
      this.attrs = new Map();
      this.style = {};
      this.paused = true;
      this.pauseCalls = 0;
      this.loadCalls = 0;
    }

    get src() { return this.attrs.get('src'); }
    set src(value) { this.setAttribute('src', value); }
    setAttribute(key, value) { this.attrs.set(key, value); }
    hasAttribute(key) { return this.attrs.has(key); }
    removeAttribute(key) { this.attrs.delete(key); }

    play() {
      return new Promise((resolve, reject) => pending.push({resolve, reject}));
    }

    pause() {
      this.pauseCalls += 1;
      this.paused = true;
      this.dispatchEvent(new Event('pause'));
    }

    load() { this.loadCalls += 1; }
  }

  const document = Object.assign(new EventTarget(), {
    readyState: loading ? 'loading' : 'complete',
    body: {appendChild: (element) => audioElements.push(element)}
  });
  const toggle = {style: {}, clicks: 0, getAttribute: () => 'true', click() { this.clicks++; }};
  const testButton = {style: {}};
  const idleStatus = {style: {}};
  const legacyPlayer = {style: {}};
  const hostDocument = Object.assign(new EventTarget(), {
    getElementById: (id) => ({officeAudioToggle: toggle, officeAudioTest: testButton, officeIdleStatus: idleStatus})[id],
    querySelector: () => legacyPlayer
  });
  const parent = crossOrigin ? new Proxy({}, {
    get() { throw new Error('cross-origin'); },
    set() { throw new Error('cross-origin'); }
  }) : {document: hostDocument};
  const window = Object.assign(new EventTarget(), {parent});
  let now = 10000;
  const context = createContext({
    window, document, Audio: FakeAudio, console: {warn: () => {}}, Date: {now: () => now}
  });
  return {
    window, parent, document, hostDocument, toggle, testButton, idleStatus, legacyPlayer, pending, audioElements,
    run: () => runInContext(source, context),
    diagnose: () => window.__arcadecloudAudioDiagnostics(),
    advance: (ms) => { now += ms; }
  };
}

const flush = () => new Promise(setImmediate);

test('noVNC bootstrap waits for the DOM, installs once and hides legacy controls', () => {
  const env = setup({loading: true});
  env.run();
  env.run();
  assert.equal(env.audioElements.length, 0);
  env.document.dispatchEvent(new Event('DOMContentLoaded'));
  env.document.dispatchEvent(new Event('DOMContentLoaded'));
  assert.equal(env.audioElements.length, 1);
  assert.equal(env.pending.length, 1);
  assert.equal(env.audioElements[0].src, '/__office_audio?session=10000');
  assert.equal(env.toggle.clicks, 1);
  assert.equal(env.toggle.style.display, 'none');
  assert.equal(env.testButton.style.display, 'none');
  assert.equal(env.legacyPlayer.style.display, 'none');
  assert.equal(env.idleStatus.style.bottom, '12px');
  assert.equal(env.parent.__arcadecloudOfficeAudioDiagnostics, env.window.__arcadecloudAudioDiagnostics);
});

test('gesture starts playback even with a pending autoplay and a stale rejection does not reset it', async () => {
  const env = setup();
  env.run();
  const [audio] = env.audioElements;
  env.hostDocument.dispatchEvent(new Event('pointerdown'));
  assert.equal(env.pending.length, 2);
  assert.equal(env.diagnose().phase, 'gesture-request');
  env.document.dispatchEvent(new Event('keydown'));
  assert.equal(env.pending.length, 2);
  env.pending[0].reject({name: 'NotAllowedError'});
  await flush();
  assert.equal(audio.src, '/__office_audio?session=10000');
  assert.equal(audio.loadCalls, 0);
  env.pending[1].resolve();
  await flush();
  assert.equal(env.diagnose().phase, 'playing');
});

test('blocked autoplay releases the stream and an iframe gesture retries across origins', async () => {
  const env = setup({crossOrigin: true});
  env.run();
  const [audio] = env.audioElements;
  env.pending[0].reject({name: 'NotAllowedError'});
  await flush();
  assert.equal(env.diagnose().phase, 'awaiting-gesture');
  assert.equal(env.diagnose().lastError, 'NotAllowedError');
  assert.equal(audio.src, undefined);
  assert.equal(audio.loadCalls, 1);
  env.advance(1000);
  env.document.dispatchEvent(new Event('keydown'));
  assert.equal(env.pending.length, 2);
  assert.equal(audio.src, '/__office_audio?session=11000');
});

test('pagehide clears the stream and prevents a late promise or gesture from restarting it', async () => {
  const env = setup();
  env.run();
  const [audio] = env.audioElements;
  env.window.dispatchEvent(new Event('pagehide'));
  env.pending[0].resolve();
  await flush();
  env.document.dispatchEvent(new Event('pointerdown'));
  env.document.dispatchEvent(new Event('visibilitychange'));
  assert.equal(env.pending.length, 1);
  assert.equal(audio.src, undefined);
  assert.equal(audio.pauseCalls, 1);
  assert.equal(audio.loadCalls, 1);
  assert.equal(env.diagnose().phase, 'closed');
});
