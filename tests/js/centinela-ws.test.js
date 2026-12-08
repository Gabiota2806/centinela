import test from 'node:test';
import assert from 'node:assert/strict';

import {
    collectRealtimeTargets,
    destroyRealtimeSubscriptions,
    initRealtimeSubscriptions,
    playWaitingRoomChime,
    readReverbClientConfig,
    setWaitingRoomSoundEnabledForTest,
} from '../../resources/js/centinela-ws.js';

function createFakeRoot(elements = [], bodyDataset = {}, csrf = 'test-csrf-token') {
    return {
        body: { dataset: bodyDataset },
        querySelector(selector) {
            if (selector === 'meta[name="csrf-token"]') {
                return { getAttribute: () => csrf };
            }
            return null;
        },
        querySelectorAll(selector) {
            if (selector === '[data-centinela-ws-channel]') {
                return elements;
            }
            return [];
        },
    };
}

test('readReverbClientConfig interpreta los atributos de Reverb y el token CSRF', () => {
    const root = createFakeRoot([], {
        reverbEnabled: 'true',
        reverbKey: 'centinela-key',
        reverbHost: '192.168.1.32',
        reverbPort: '8080',
        reverbScheme: 'http',
    }, 'csrf-abc');

    const cfg = readReverbClientConfig(root);

    assert.equal(cfg.enabled, true);
    assert.equal(cfg.key, 'centinela-key');
    assert.equal(cfg.host, '192.168.1.32');
    assert.equal(cfg.port, 8080);
    assert.equal(cfg.scheme, 'http');
    assert.equal(cfg.csrfToken, 'csrf-abc');
});

test('initRealtimeSubscriptions deduplica canales compartidos y despacha eventos Livewire y CustomEvent', async () => {
    destroyRealtimeSubscriptions();
    setWaitingRoomSoundEnabledForTest(false);

    const listeners = new Map();
    const channelCalls = [];
    let echoOptions = null;

    class FakeEcho {
        constructor(options) {
            echoOptions = options;
        }
        channel(name) {
            channelCalls.push(`public:${name}`);
            return {
                listen(event, cb) {
                    listeners.set(`public:${name}|${event}`, cb);
                },
            };
        }
        private(name) {
            channelCalls.push(`private:${name}`);
            return {
                listen(event, cb) {
                    listeners.set(`private:${name}|${event}`, cb);
                },
            };
        }
        leave() {}
        disconnect() {}
    }

    const dispatchedLivewire = [];
    const dispatchedWindow = [];
    const fakeWindow = {
        Livewire: {
            dispatch(name, params) {
                dispatchedLivewire.push({ name, params });
            },
        },
        dispatchEvent(evt) {
            dispatchedWindow.push(evt.type);
        },
    };

    const root = createFakeRoot(
        [
            {
                dataset: {
                    centinelaWsChannel: 'caps.epidemiology',
                    centinelaWsVisibility: 'private',
                    centinelaWsEvent: '.epidemiology.updated',
                    centinelaWsLivewireEvent: 'realtime-epidemiology',
                },
            },
            {
                dataset: {
                    centinelaWsChannel: 'caps.epidemiology',
                    centinelaWsVisibility: 'private',
                    centinelaWsEvent: '.epidemiology.updated',
                    centinelaWsWindowEvent: 'centinela:epidemiology-updated',
                },
            },
        ],
        {
            reverbEnabled: 'true',
            reverbKey: 'centinela-key',
            reverbHost: 'localhost',
            reverbPort: '8080',
            reverbScheme: 'http',
        },
        'csrf-xyz',
    );

    assert.equal(collectRealtimeTargets(root).length, 2);

    const result = initRealtimeSubscriptions(root, {
        Echo: FakeEcho,
        Pusher: function FakePusher() {},
        window: fakeWindow,
    });

    assert.equal(result.connected, true);
    assert.equal(result.subscriptions, 1);
    assert.deepEqual(channelCalls, ['private:caps.epidemiology']);
    assert.equal(echoOptions.authEndpoint, '/broadcasting/auth');
    assert.equal(echoOptions.auth.headers['X-CSRF-TOKEN'], 'csrf-xyz');

    const callback = listeners.get('private:caps.epidemiology|.epidemiology.updated');
    assert.equal(typeof callback, 'function');

    callback({ source: 'consultation' });
    assert.deepEqual(dispatchedWindow, ['centinela:epidemiology-updated']);

    await new Promise((resolve) => setTimeout(resolve, 160));
    assert.equal(dispatchedLivewire.length, 1);
    assert.equal(dispatchedLivewire[0].name, 'realtime-epidemiology');

    destroyRealtimeSubscriptions();
});

test('playWaitingRoomChime sintetiza tono offline y devuelve false si no existe AudioContext', () => {
    assert.equal(playWaitingRoomChime(null), false);

    let startedOscillators = 0;
    class FakeAudioContext {
        constructor() {
            this.state = 'running';
            this.currentTime = 0;
            this.destination = {};
        }
        createOscillator() {
            return {
                type: '',
                frequency: { setValueAtTime() {} },
                connect() {},
                start() {
                    startedOscillators += 1;
                },
                stop() {},
            };
        }
        createGain() {
            return {
                gain: {
                    setValueAtTime() {},
                    exponentialRampToValueAtTime() {},
                },
                connect() {},
            };
        }
    }

    assert.equal(playWaitingRoomChime(FakeAudioContext), true);
    assert.equal(startedOscillators, 2);
});
