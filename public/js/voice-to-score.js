(function (global) {
    'use strict';

    const COMMAND_RULES = [
        { pattern: /\b(undo|wapas|vaapas|cancel\s*last)\b/i, action: 'undo', payload: {}, label: '↩️ Undo Last Ball' },
        { pattern: /\b(no\s*ball|noball|नो\s*बॉल)\b/i, action: 'no_ball', payload: { runs: 1 }, label: 'NB (+1)' },
        { pattern: /\b(wide|waid|वाइड)\b/i, action: 'wide', payload: { runs: 1 }, label: 'WD (+1)' },
        { pattern: /\b(leg\s*bye|legbye)\b/i, action: 'leg_bye', payload: { runs: 1 }, label: 'Leg Bye (+1)' },
        { pattern: /\b(bye)\b/i, action: 'bye', payload: { runs: 1 }, label: 'Bye (+1)' },
        { pattern: /\b(wicket|out|bowled|caught|lbw|stumped|run\s*out|आउट|विकेट)\b/i, action: 'open_wicket', payload: {}, label: '☝️ Wicket' },
        { pattern: /\b(rotate|swap\s*strike|change\s*strike)\b/i, action: 'swap_strike', payload: {}, label: 'Rotate ⇄' },
        { pattern: /\b(six|sixer|chhakka|chakka|छक्का|सिक्स|6)\b/i, action: 'run', payload: { runs: 6 }, label: '6 (SIX)' },
        { pattern: /\b(four|boundary|chauka|चौका|फोर|4)\b/i, action: 'run', payload: { runs: 4 }, label: '4 (FOUR)' },
        { pattern: /\b(three|triple|teen|तीन|3)\b/i, action: 'run', payload: { runs: 3 }, label: '3 Runs' },
        { pattern: /\b(two|double|do\s*run|दो|2)\b/i, action: 'run', payload: { runs: 2 }, label: '2 Runs' },
        { pattern: /\b(one|single|ek\s*run|एक|1)\b/i, action: 'run', payload: { runs: 1 }, label: '1 Run' },
        { pattern: /\b(dot|zero|no\s*run|डॉट|0)\b/i, action: 'run', payload: { runs: 0 }, label: '0 (DOT)' },
    ];

    function parseCricketVoiceCommand(transcript) {
        const text = String(transcript || '').trim();
        if (!text) return null;

        for (const rule of COMMAND_RULES) {
            if (rule.pattern.test(text)) {
                return {
                    action: rule.action,
                    payload: Object.assign({}, rule.payload),
                    label: rule.label,
                    transcript: text,
                };
            }
        }
        return null;
    }

    function createVoiceScorer(onCommand, onStateChange) {
        const SpeechRecognition = global.SpeechRecognition || global.webkitSpeechRecognition;
        if (!SpeechRecognition) {
            return {
                supported: false,
                start() { return false; },
                stop() {},
            };
        }

        let recognition = null;
        let shouldListen = false;
        let lastTriggeredAt = 0;

        function initRecognition() {
            const rec = new SpeechRecognition();
            rec.lang = 'en-IN';
            rec.continuous = true;
            rec.interimResults = true;
            rec.maxAlternatives = 1;

            rec.onresult = function (event) {
                const lastIdx = event.results.length - 1;
                if (lastIdx < 0) return;
                const result = event.results[lastIdx];
                const transcript = (result[0] && result[0].transcript) ? result[0].transcript.trim() : '';

                if (typeof onStateChange === 'function') {
                    onStateChange({ listening: shouldListen, transcript: transcript });
                }

                if (result.isFinal) {
                    const parsed = parseCricketVoiceCommand(transcript);
                    const now = Date.now();
                    if (parsed && (now - lastTriggeredAt) > 1200) {
                        lastTriggeredAt = now;
                        onCommand(parsed);
                    }
                }
            };

            rec.onerror = function (event) {
                if (event.error === 'not-allowed' || event.error === 'service-not-allowed') {
                    shouldListen = false;
                    if (typeof onStateChange === 'function') {
                        onStateChange({ listening: false, error: 'Microphone permission denied' });
                    }
                }
            };

            rec.onend = function () {
                if (shouldListen) {
                    try {
                        rec.start();
                    } catch (e) {
                        shouldListen = false;
                        if (typeof onStateChange === 'function') {
                            onStateChange({ listening: false });
                        }
                    }
                } else if (typeof onStateChange === 'function') {
                    onStateChange({ listening: false });
                }
            };

            return rec;
        }

        return {
            supported: true,
            start() {
                if (!recognition) {
                    recognition = initRecognition();
                }
                shouldListen = true;
                try {
                    recognition.start();
                    if (typeof onStateChange === 'function') {
                        onStateChange({ listening: true, transcript: '' });
                    }
                    return true;
                } catch (e) {
                    return false;
                }
            },
            stop() {
                shouldListen = false;
                if (recognition) {
                    try {
                        recognition.stop();
                    } catch (e) {}
                }
                if (typeof onStateChange === 'function') {
                    onStateChange({ listening: false });
                }
            },
        };
    }

    global.CricVoiceScorer = {
        parse: parseCricketVoiceCommand,
        create: createVoiceScorer,
    };
})(window);
