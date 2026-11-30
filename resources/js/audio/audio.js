// Sound for Qwarterz, made in the browser (Web Audio) so no audio files are needed:
//   - music: slow, calm generative pads + soft bells for meditation
//   - sfx:   soft synth sounds for moves, spins, slides, mode select, matches, bonus, win
//   - voice: affirmations spoken by the device voice (speechSynthesis) with a radio "static" layer
// Each channel can be muted and has its own volume (settings.js). Browsers only allow sound after
// the player's first tap/click, so everything starts from unlock().

import { getSettings } from '../settings.js';
import { affirmations } from './affirmations.js';

const midiToHz = (note) => 440 * 2 ** ((note - 69) / 12);

// D major, slow changes (Dadd9 → Bm11 → Gmaj7 → A6sus)
const PROGRESSION = [
    [50, 57, 62, 66, 69],
    [47, 54, 62, 64, 69],
    [43, 50, 59, 62, 66],
    [45, 52, 61, 64, 69],
];
const CHORD_SECONDS = 10;
const BELL_NOTES = [74, 76, 78, 81, 83, 86, 88, 90]; // D major pentatonic, high
const UI_NOTES = [74, 76, 78, 81, 83];

class AudioEngine {
    constructor() {
        this.ctx = null;
        this.unlocked = false;
        this.music = null;
        this.affirmationsOn = false;
        this.voiceTimer = null;
        this.bag = [];
        window.addEventListener('qz:settings', () => this.apply());
    }

    // ------------------------------------------------------------------
    // Setup / settings
    // ------------------------------------------------------------------

    setup() {
        if (this.ctx) return true;
        const AudioCtx = window.AudioContext || window.webkitAudioContext;
        if (!AudioCtx) return false;

        const ctx = (this.ctx = new AudioCtx());
        this.master = ctx.createGain();
        // gentle limiter so overlapping sounds never clip
        const limiter = ctx.createDynamicsCompressor();
        limiter.threshold.value = -10;
        limiter.knee.value = 8;
        limiter.ratio.value = 6;
        this.master.connect(limiter);
        limiter.connect(ctx.destination);
        this.bus = {};
        this.wet = {};
        const impulse = this.impulse(3.5);
        for (const channel of ['music', 'sfx', 'voice']) {
            const gain = ctx.createGain();
            gain.gain.value = 0;
            gain.connect(this.master);
            this.bus[channel] = gain;
            const reverb = ctx.createConvolver();
            reverb.buffer = impulse;
            reverb.connect(gain);
            this.wet[channel] = reverb;
        }
        this.noiseBuffer = this.makeNoise(2);
        this.apply();
        return true;
    }

    /** Call from a user gesture (tap/click/key). Starts music if it is on. */
    unlock() {
        if (!this.setup()) return;
        if (this.ctx.state === 'suspended') this.ctx.resume();
        if (!this.unlocked && 'speechSynthesis' in window) {
            // iOS only lets speech start after one call inside a user gesture
            const silent = new SpeechSynthesisUtterance(' ');
            silent.volume = 0;
            window.speechSynthesis.speak(silent);
        }
        this.unlocked = true;
        this.apply();
    }

    /** A channel is on only when its own switch is on and the master mute is off. */
    channel(name) {
        const settings = getSettings();
        return { on: !settings.muted && settings.audio[name].on, volume: settings.audio[name].volume };
    }

    apply() {
        if (!this.ctx) return;
        const t = this.ctx.currentTime;
        for (const name of ['music', 'sfx', 'voice']) {
            const { on, volume } = this.channel(name);
            this.bus[name].gain.setTargetAtTime(on ? volume * volume : 0, t, 0.15);
        }
        const music = this.channel('music');
        if (this.unlocked && music.on && music.volume > 0) this.startMusic();
        else this.stopMusic();
        if (!this.channel('voice').on && 'speechSynthesis' in window) window.speechSynthesis.cancel();
    }

    // ------------------------------------------------------------------
    // Building blocks
    // ------------------------------------------------------------------

    impulse(seconds) {
        const rate = this.ctx.sampleRate;
        const length = Math.floor(rate * seconds);
        const buffer = this.ctx.createBuffer(2, length, rate);
        for (let ch = 0; ch < 2; ch++) {
            const data = buffer.getChannelData(ch);
            for (let i = 0; i < length; i++) data[i] = (Math.random() * 2 - 1) * (1 - i / length) ** 3;
        }
        return buffer;
    }

    makeNoise(seconds) {
        const length = Math.floor(this.ctx.sampleRate * seconds);
        const buffer = this.ctx.createBuffer(1, length, this.ctx.sampleRate);
        const data = buffer.getChannelData(0);
        for (let i = 0; i < length; i++) data[i] = Math.random() * 2 - 1;
        return buffer;
    }

    /** One soft tone into a channel (dry + reverb). */
    tone({ channel = 'sfx', note, freq, type = 'sine', at = 0, dur = 0.4, gain = 0.2, attack = 0.008, glideTo, wet = 0.3 }) {
        const ctx = this.ctx;
        const start = ctx.currentTime + at;
        const osc = ctx.createOscillator();
        osc.type = type;
        osc.frequency.setValueAtTime(freq ?? midiToHz(note), start);
        if (glideTo) osc.frequency.exponentialRampToValueAtTime(glideTo, start + dur * 0.8);
        const env = ctx.createGain();
        env.gain.setValueAtTime(0.0001, start);
        env.gain.exponentialRampToValueAtTime(gain, start + attack);
        env.gain.exponentialRampToValueAtTime(0.0001, start + dur);
        osc.connect(env);
        this.send(env, channel, wet);
        osc.start(start);
        osc.stop(start + dur + 0.05);
    }

    /** Filtered noise burst (whoosh / static). */
    noise({ channel = 'sfx', at = 0, dur = 0.3, gain = 0.1, freq = 800, freqTo, q = 0.8, wet = 0.2, type = 'bandpass' }) {
        const ctx = this.ctx;
        const start = ctx.currentTime + at;
        const src = ctx.createBufferSource();
        src.buffer = this.noiseBuffer;
        const filter = ctx.createBiquadFilter();
        filter.type = type;
        filter.Q.value = q;
        filter.frequency.setValueAtTime(freq, start);
        if (freqTo) filter.frequency.exponentialRampToValueAtTime(freqTo, start + dur);
        const env = ctx.createGain();
        env.gain.setValueAtTime(0.0001, start);
        env.gain.exponentialRampToValueAtTime(gain, start + dur * 0.3);
        env.gain.exponentialRampToValueAtTime(0.0001, start + dur);
        src.connect(filter);
        filter.connect(env);
        this.send(env, channel, wet);
        src.start(start, Math.random());
        src.stop(start + dur + 0.05);
    }

    send(node, channel, wet) {
        const dry = this.ctx.createGain();
        dry.gain.value = 1 - wet;
        node.connect(dry);
        dry.connect(this.bus[channel]);
        if (wet > 0) {
            const send = this.ctx.createGain();
            send.gain.value = wet;
            node.connect(send);
            send.connect(this.wet[channel]);
        }
    }

    // ------------------------------------------------------------------
    // Sound effects
    // ------------------------------------------------------------------

    sfx(name, detail = {}) {
        if (!this.ctx || !this.unlocked || !this.channel('sfx').on) return;
        const pick = (list) => list[Math.floor(Math.random() * list.length)];
        switch (name) {
            case 'select':
                this.tone({ note: 81, gain: 0.12, dur: 0.18, wet: 0.2 });
                break;
            case 'slide': {
                const steps = Math.min(detail.steps ?? 1, 6);
                this.noise({ dur: 0.25 + steps * 0.05, gain: 0.05, freq: 500, freqTo: 1400, q: 1.2 });
                for (let i = 0; i < steps; i++) this.tone({ note: UI_NOTES[i % UI_NOTES.length] - 12, type: 'triangle', at: i * 0.06, gain: 0.08, dur: 0.22, wet: 0.25 });
                break;
            }
            case 'spin':
                this.noise({ dur: detail.deg === 360 ? 0.9 : 0.6, gain: 0.07, freq: 300, freqTo: 2400, q: 2 });
                this.tone({ note: 69, glideTo: midiToHz(81), type: 'sine', gain: 0.07, dur: 0.6, wet: 0.5 });
                break;
            case 'swap':
                this.noise({ dur: 0.45, gain: 0.05, freq: 1800, freqTo: 400, q: 1 });
                this.tone({ note: 74, gain: 0.1, dur: 0.5, wet: 0.4 });
                this.tone({ note: 81, gain: 0.1, at: 0.14, dur: 0.6, wet: 0.4 });
                break;
            case 'match':
                [74, 78, 81].forEach((note, i) => this.tone({ note, gain: 0.09, at: i * 0.05, dur: 1.4, wet: 0.5 }));
                break;
            case 'bonus':
                [86, 90, 93, 98].forEach((note, i) => this.tone({ note, gain: 0.06, at: 0.25 + i * 0.07, dur: 0.8, wet: 0.6 }));
                break;
            case 'win':
                [62, 66, 69, 74, 78, 81, 86].forEach((note, i) => this.tone({ note, gain: 0.1, at: i * 0.11, dur: 2.4, wet: 0.55 }));
                [50, 57].forEach((note) => this.tone({ note, type: 'triangle', gain: 0.06, attack: 0.6, dur: 3.5, wet: 0.6 }));
                break;
            case 'mode':
                this.tone({ note: pick([76, 78, 81]), gain: 0.1, dur: 0.5, wet: 0.45 });
                this.tone({ note: 86, gain: 0.05, at: 0.08, dur: 0.6, wet: 0.6 });
                break;
            case 'begin':
                this.noise({ dur: 1.6, gain: 0.06, freq: 200, freqTo: 3000, q: 1.5, wet: 0.5 });
                [62, 69, 74, 78, 81].forEach((note, i) => this.tone({ note, gain: 0.08, at: 0.4 + i * 0.12, dur: 1.6, wet: 0.6 }));
                break;
            case 'error':
                this.tone({ freq: 170, glideTo: 120, gain: 0.12, dur: 0.22, wet: 0.1 });
                break;
        }
    }

    // ------------------------------------------------------------------
    // Music: generative ambient pads + bells
    // ------------------------------------------------------------------

    startMusic() {
        if (this.music || !this.ctx) return;
        const track = window.QZ?.content?.musicUrl;
        if (track) {
            this.startTrack(track);
            return;
        }
        const ctx = this.ctx;
        const out = ctx.createGain();
        out.gain.setValueAtTime(0, ctx.currentTime);
        out.gain.linearRampToValueAtTime(1, ctx.currentTime + 4);
        const filter = ctx.createBiquadFilter();
        filter.type = 'lowpass';
        filter.frequency.value = 1300;
        filter.Q.value = 0.4;
        const lfo = ctx.createOscillator();
        const lfoDepth = ctx.createGain();
        lfo.frequency.value = 0.05;
        lfoDepth.gain.value = 500;
        lfo.connect(lfoDepth);
        lfoDepth.connect(filter.frequency);
        lfo.start();
        filter.connect(out);
        this.send(out, 'music', 0.55);

        this.music = { out, filter, lfo, chord: Math.floor(Math.random() * PROGRESSION.length), nextChord: ctx.currentTime + 0.05, nextBell: ctx.currentTime + 5 };
        this.music.timer = setInterval(() => this.scheduleMusic(), 400);
        this.scheduleMusic();
    }

    /** A music file uploaded in Admin → Content, looped, through the same music volume as the generated music. */
    startTrack(url) {
        const ctx = this.ctx;
        const element = new Audio(url);
        element.loop = true;
        const source = ctx.createMediaElementSource(element);
        const out = ctx.createGain();
        out.gain.setValueAtTime(0, ctx.currentTime);
        out.gain.linearRampToValueAtTime(1, ctx.currentTime + 3);
        source.connect(out);
        this.send(out, 'music', 0.1);
        element.play().catch(() => {});
        this.music = { out, element };
    }

    stopMusic() {
        if (!this.music) return;
        if (this.music.element) {
            const { out, element } = this.music;
            const t = this.ctx.currentTime;
            out.gain.cancelScheduledValues(t);
            out.gain.setValueAtTime(out.gain.value, t);
            out.gain.linearRampToValueAtTime(0, t + 1.5);
            setTimeout(() => {
                element.pause();
                out.disconnect();
            }, 1800);
            this.music = null;
            return;
        }
        const { out, lfo, timer } = this.music;
        clearInterval(timer);
        const t = this.ctx.currentTime;
        out.gain.cancelScheduledValues(t);
        out.gain.setValueAtTime(out.gain.value, t);
        out.gain.linearRampToValueAtTime(0, t + 1.5);
        setTimeout(() => {
            lfo.stop();
            out.disconnect();
        }, 1800);
        this.music = null;
    }

    scheduleMusic() {
        const m = this.music;
        if (!m) return;
        const horizon = this.ctx.currentTime + 1.2;
        while (m.nextChord < horizon) {
            this.pad(PROGRESSION[m.chord % PROGRESSION.length], m.nextChord);
            m.chord++;
            m.nextChord += CHORD_SECONDS;
        }
        while (m.nextBell < horizon) {
            this.bell(m.nextBell);
            m.nextBell += 2.5 + Math.random() * 4.5;
        }
    }

    pad(notes, start) {
        const ctx = this.ctx;
        const end = start + CHORD_SECONDS;
        for (const note of notes) {
            for (const [type, detune, level] of [['sine', -5, 0.1], ['triangle', 6, 0.04]]) {
                const osc = ctx.createOscillator();
                osc.type = type;
                osc.frequency.value = midiToHz(note);
                osc.detune.value = detune;
                const env = ctx.createGain();
                const peak = level * (note < 55 ? 1.25 : 1);
                env.gain.setValueAtTime(0, start);
                env.gain.linearRampToValueAtTime(peak, start + 3);
                env.gain.setValueAtTime(peak, end - 0.5);
                env.gain.linearRampToValueAtTime(0, end + 3.5);
                osc.connect(env);
                env.connect(this.music.filter);
                osc.start(start);
                osc.stop(end + 3.6);
            }
        }
    }

    bell(start) {
        const ctx = this.ctx;
        const note = BELL_NOTES[Math.floor(Math.random() * BELL_NOTES.length)];
        for (const [mult, level] of [[1, 0.07], [2.01, 0.015]]) {
            const osc = ctx.createOscillator();
            osc.frequency.value = midiToHz(note) * mult;
            const env = ctx.createGain();
            env.gain.setValueAtTime(0.0001, start);
            env.gain.exponentialRampToValueAtTime(level, start + 0.02);
            env.gain.exponentialRampToValueAtTime(0.0001, start + 3);
            osc.connect(env);
            env.connect(this.music.out);
            osc.start(start);
            osc.stop(start + 3.1);
        }
    }

    // ------------------------------------------------------------------
    // Voice: affirmations with radio static
    // ------------------------------------------------------------------

    startAffirmations(firstDelayMs = 12000) {
        this.affirmationsOn = true;
        this.queueAffirmation(firstDelayMs);
    }

    stopAffirmations() {
        this.affirmationsOn = false;
        clearTimeout(this.voiceTimer);
    }

    queueAffirmation(ms) {
        clearTimeout(this.voiceTimer);
        this.voiceTimer = setTimeout(() => {
            if (!this.affirmationsOn) return;
            this.say(this.nextAffirmation());
            this.queueAffirmation(35000 + Math.random() * 35000);
        }, ms);
    }

    nextAffirmation() {
        if (!this.bag.length) this.bag = [...affirmations()].sort(() => Math.random() - 0.5);
        return this.bag.pop();
    }

    pickVoice() {
        const voices = window.speechSynthesis.getVoices().filter((v) => v.lang?.toLowerCase().startsWith('en'));
        const preferred = ['natural', 'aria', 'jenny', 'samantha', 'google us english', 'zira'];
        for (const word of preferred) {
            const found = voices.find((v) => v.name.toLowerCase().includes(word));
            if (found) return found;
        }
        return voices[0] ?? null;
    }

    /** Speaks a phrase over the radio: key-up click, soft static under the voice, key-down click. */
    say(text) {
        if (!this.ctx || !this.unlocked || !('speechSynthesis' in window)) return;
        const voice = this.channel('voice');
        if (!voice.on || voice.volume <= 0) return;

        const utterance = new SpeechSynthesisUtterance(text);
        utterance.rate = 0.9;
        utterance.pitch = 1;
        utterance.volume = voice.volume;
        const chosen = this.pickVoice();
        if (chosen) utterance.voice = chosen;

        this.radioClick();
        const bed = this.staticBed();
        const finish = () => {
            bed.stop();
            this.radioClick();
        };
        utterance.onend = finish;
        utterance.onerror = finish;
        window.speechSynthesis.cancel();
        setTimeout(() => window.speechSynthesis.speak(utterance), 220);
    }

    radioClick() {
        this.noise({ channel: 'voice', dur: 0.14, gain: 0.08, freq: 2200, q: 0.6, wet: 0.05 });
        this.tone({ channel: 'voice', freq: 1250, type: 'square', dur: 0.05, gain: 0.015, wet: 0 });
    }

    staticBed() {
        const ctx = this.ctx;
        const src = ctx.createBufferSource();
        src.buffer = this.noiseBuffer;
        src.loop = true;
        const filter = ctx.createBiquadFilter();
        filter.type = 'bandpass';
        filter.frequency.value = 1900;
        filter.Q.value = 0.7;
        const gain = ctx.createGain();
        gain.gain.setValueAtTime(0, ctx.currentTime);
        gain.gain.linearRampToValueAtTime(0.018, ctx.currentTime + 0.2);
        src.connect(filter);
        filter.connect(gain);
        gain.connect(this.bus.voice);
        src.start();
        let stopped = false;
        const stop = () => {
            if (stopped) return;
            stopped = true;
            const t = ctx.currentTime;
            gain.gain.setTargetAtTime(0, t, 0.08);
            src.stop(t + 0.5);
        };
        setTimeout(stop, 15000); // safety: never hiss forever if the voice never ends
        return { stop };
    }
}

export const audio = new AudioEngine();
