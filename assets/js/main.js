/**
 * STEP MASTER - Global UI & Web Speech API Dialogue Player
 */

document.addEventListener('DOMContentLoaded', () => {
    // Mobile sidebar drawer toggle
    const sidebar = document.getElementById('appSidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    const openBtn = document.getElementById('sidebarToggleBtn');
    const closeBtn = document.getElementById('sidebarCloseBtn');

    function openSidebar() {
        if (sidebar) sidebar.classList.add('open');
        if (backdrop) backdrop.classList.add('show');
    }

    function closeSidebar() {
        if (sidebar) sidebar.classList.remove('open');
        if (backdrop) backdrop.classList.remove('show');
    }

    if (openBtn) openBtn.addEventListener('click', openSidebar);
    if (closeBtn) closeBtn.addEventListener('click', closeSidebar);
    if (backdrop) backdrop.addEventListener('click', closeSidebar);
});

/**
 * Web Speech API Text-to-Speech Player for Listening Transcripts.
 * Clearly labeled in UI as a browser TTS learning aid (not official STEP audio).
 */
window.StepTTS = (() => {
    let queue = [];
    let currentIdx = 0;
    let isPlaying = false;
    let currentRate = 1.0;
    let onStatusChange = null;
    let activeTranscriptContainer = null;

    function isSupported() {
        return 'speechSynthesis' in window && typeof SpeechSynthesisUtterance !== 'undefined';
    }

    function pickEnglishVoice(genderHint) {
        if (!isSupported()) return null;
        const voices = window.speechSynthesis.getVoices() || [];
        const enVoices = voices.filter(v => v.lang && v.lang.toLowerCase().startsWith('en'));
        if (enVoices.length === 0) return null;

        if (genderHint === 'female') {
            const f = enVoices.find(v => /female|zira|samantha|victoria|karen|susan|aria|jenny|libby/i.test(v.name));
            if (f) return f;
        } else if (genderHint === 'male') {
            const m = enVoices.find(v => /male|david|mark|daniel|alex|ryan|guy|george/i.test(v.name));
            if (m) return m;
        }
        return enVoices[0];
    }

    function parseLines(rawTranscript) {
        if (!rawTranscript) return [];
        const lines = rawTranscript.split(/\r?\n/).map(l => l.trim()).filter(Boolean);
        const items = [];
        lines.forEach((line, idx) => {
            // Skip Indonesian Context explanation lines so TTS speaks only English dialogue/monologue
            if (/^Context:/i.test(line)) {
                return;
            }
            let speaker = 'narrator';
            let text = line;
            const m = line.match(/^(Man(?:\s*\([^)]+\))?|Woman(?:\s*\([^)]+\))?|Professor|Lecturer|Announcer|Maya|Rafi|Nanda|Archivist|Sinta|Bimo|Farah|Technician):\s*(.*)$/i);
            if (m) {
                const tag = m[1].toLowerCase();
                text = m[2];
                if (/^(woman|maya|sinta|farah|archivist)/.test(tag)) speaker = 'female';
                else if (/^(man|professor|lecturer|rafi|bimo)/.test(tag)) speaker = 'male';
                else speaker = 'neutral';
            }
            items.push({ lineIndex: idx, speaker, text });
        });
        return items;
    }

    function highlightLine(lineIndex) {
        if (!activeTranscriptContainer) return;
        activeTranscriptContainer.querySelectorAll('.transcript-line').forEach(el => {
            el.classList.remove('tts-active');
            if (lineIndex !== null && Number(el.dataset.lineIndex) === lineIndex) {
                el.classList.add('tts-active');
            }
        });
    }

    function stop() {
        if (isSupported()) {
            window.speechSynthesis.cancel();
        }
        isPlaying = false;
        queue = [];
        currentIdx = 0;
        highlightLine(null);
        if (typeof onStatusChange === 'function') {
            onStatusChange('stopped');
        }
    }

    function speakNext() {
        if (!isPlaying || currentIdx >= queue.length) {
            stop();
            return;
        }
        const item = queue[currentIdx];
        highlightLine(item.lineIndex);

        const utter = new SpeechSynthesisUtterance(item.text);
        utter.lang = 'en-US';
        utter.rate = currentRate;

        const voice = pickEnglishVoice(item.speaker);
        if (voice) utter.voice = voice;
        utter.pitch = item.speaker === 'female' ? 1.08 : (item.speaker === 'male' ? 0.92 : 1.0);

        utter.onend = () => {
            if (!isPlaying) return;
            currentIdx++;
            speakNext();
        };
        utter.onerror = () => {
            stop();
        };

        window.speechSynthesis.speak(utter);
    }

    function play(rawTranscript, options = {}) {
        if (!isSupported()) {
            alert('Browser Anda tidak mendukung Web Speech API (Text-to-Speech). Silakan gunakan Chrome, Edge, atau Firefox terbaru.');
            return;
        }
        stop();
        currentRate = options.rate || 1.0;
        onStatusChange = options.onStatusChange || null;
        activeTranscriptContainer = options.transcriptContainer || null;

        queue = parseLines(rawTranscript);
        if (queue.length === 0) return;

        isPlaying = true;
        currentIdx = 0;
        if (typeof onStatusChange === 'function') {
            onStatusChange('playing');
        }
        speakNext();
    }

    function setRate(rate) {
        currentRate = rate;
    }

    return { isSupported, play, stop, setRate };
})();
