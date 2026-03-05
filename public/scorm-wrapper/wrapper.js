/**
 * wrapper.js
 * ==========
 * SCORM Wrapper — Chapter Sequencer
 *
 * Responsibilities:
 *  1. Sequentially loads SCO chapters into an iframe
 *  2. Detects chapter completion via SCORM finish events
 *  3. Tracks time spent per chapter
 *  4. Posts chapter-progress updates to the Laravel API
 *  5. Hides all wrapper-level navigation (Rise's internal nav stays intact)
 *
 * Configuration is injected by the Laravel view (scorm-wrapper.blade.php)
 * into window.WrapperConfig before this script loads.
 *
 * Expected WrapperConfig shape:
 * {
 *   apiBase        : '/api',
 *   sessionToken   : 'abc…',
 *   registrationId : 'reg-uuid',
 *   chapters: [
 *     { index: 0, id: 'chapter-1', url: '/scorm-wrapper/chapters/chapter1/index.html' },
 *     { index: 1, id: 'chapter-2', url: '/scorm-wrapper/chapters/chapter2/index.html' },
 *     { index: 2, id: 'chapter-3', url: '/scorm-wrapper/chapters/chapter3/index.html' },
 *   ]
 * }
 */

(function () {
    'use strict';

    const cfg = window.WrapperConfig || {};

    // ── State ─────────────────────────────────────────────────────────────────
    let currentChapterIndex = 0;
    let chapterStartTime    = null;      // Date object when chapter loaded
    let secondsAccumulated  = 0;         // total seconds tracked for current chapter
    let heartbeatTimer      = null;
    let isTransitioning     = false;

    const iframe = document.getElementById('scorm-frame');

    // ── Boot ──────────────────────────────────────────────────────────────────
    function init() {
        if (!cfg.chapters || cfg.chapters.length === 0) {
            showError('No chapters configured.');
            return;
        }

        // Listen for SCORM finish events from the iframe's scorm-api.js
        window.addEventListener('message', onMessage);

        // Heartbeat — save time every 30s in case of abrupt close
        heartbeatTimer = setInterval(saveCurrentChapterTime, 30_000);

        // Also save on page unload
        window.addEventListener('beforeunload', saveCurrentChapterTime);

        loadChapter(0);
    }

    // ── Chapter Loading ───────────────────────────────────────────────────────
    function loadChapter(index) {
        const chapter = cfg.chapters[index];
        if (!chapter) {
            onCourseComplete();
            return;
        }

        currentChapterIndex = index;
        chapterStartTime    = new Date();
        secondsAccumulated  = 0;
        isTransitioning     = false;

        updateProgressUI(index);

        iframe.src = chapter.url;
    }

    // ── Message handler (from scorm-api.js in iframe) ─────────────────────────
    function onMessage(event) {
        const msg = event.data;
        if (!msg || typeof msg !== 'object') return;

        if (msg.type === 'scorm_set') {
            handleScormSet(msg.key, msg.value);
        }
    }

    function handleScormSet(key, value) {
        // Detect chapter completion via SCORM status fields
        const completionKeys = [
            'cmi.core.lesson_status',   // SCORM 1.2
            'cmi.completion_status',    // SCORM 2004
        ];

        if (completionKeys.includes(key)) {
            const completed = ['completed', 'passed'].includes(String(value).toLowerCase());
            if (completed && !isTransitioning) {
                isTransitioning = true;
                onChapterComplete();
            }
        }

        // Track time from SCORM session_time
        if (key === 'cmi.core.session_time' || key === 'cmi.session_time') {
            secondsAccumulated = parseSeconds(value);
        }
    }

    // ── Chapter Completion ────────────────────────────────────────────────────
    function onChapterComplete() {
        const elapsed = computeElapsedSeconds();
        postChapterProgress(currentChapterIndex, elapsed, true)
            .finally(() => {
                showTransitionOverlay(() => {
                    loadChapter(currentChapterIndex + 1);
                });
            });
    }

    function onCourseComplete() {
        clearInterval(heartbeatTimer);
        showCourseCompleteOverlay();
        // Redirect after a short delay
        setTimeout(() => {
            window.location.href = cfg.redirectUrl || '/course-complete';
        }, 3000);
    }

    // ── Time Helpers ──────────────────────────────────────────────────────────
    function computeElapsedSeconds() {
        if (secondsAccumulated > 0) return secondsAccumulated;
        if (!chapterStartTime) return 0;
        return Math.round((new Date() - chapterStartTime) / 1000);
    }

    function parseSeconds(value) {
        if (!value) return 0;
        // SCORM 2004: PT1H30M15S
        if (String(value).includes('PT')) {
            const m = /PT(?:(\d+)H)?(?:(\d+)M)?(?:([\d.]+)S)?/.exec(value);
            return m ? (parseInt(m[1]||0)*3600 + parseInt(m[2]||0)*60 + parseFloat(m[3]||0)) : 0;
        }
        // SCORM 1.2: HHHH:MM:SS.ss
        const parts = String(value).split(':');
        return (parseInt(parts[0]||0)*3600) + (parseInt(parts[1]||0)*60) + parseFloat(parts[2]||0);
    }

    // ── API Calls ─────────────────────────────────────────────────────────────
    async function postChapterProgress(index, seconds, completed) {
        if (!cfg.sessionToken || !cfg.registrationId) return;

        const chapter = cfg.chapters[index];
        if (!chapter) return;

        try {
            await fetch(`${cfg.apiBase}/course/chapter-progress`, {
                method : 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body   : JSON.stringify({
                    session_token      : cfg.sessionToken,
                    registration_id    : cfg.registrationId,
                    chapter_index      : chapter.index,
                    chapter_identifier : chapter.id,
                    lesson_status      : completed ? 'completed' : 'incomplete',
                    seconds_spent      : Math.round(seconds),
                    completed          : completed,
                }),
            });
        } catch (err) {
            console.warn('Chapter progress save failed:', err);
        }
    }

    function saveCurrentChapterTime() {
        const elapsed = computeElapsedSeconds();
        if (elapsed > 0) {
            postChapterProgress(currentChapterIndex, elapsed, false);
        }
    }

    // ── UI Helpers ────────────────────────────────────────────────────────────
    function updateProgressUI(index) {
        const total   = cfg.chapters.length;
        const current = index + 1;
        const pct     = Math.round((index / total) * 100);

        const el = document.getElementById('progress-label');
        if (el) el.textContent = `Chapter ${current} of ${total}`;

        const bar = document.getElementById('progress-bar');
        if (bar) bar.style.width = `${pct}%`;

        // Update chapter indicators
        cfg.chapters.forEach((_, i) => {
            const dot = document.getElementById(`chapter-dot-${i}`);
            if (dot) {
                dot.classList.toggle('active',    i === index);
                dot.classList.toggle('completed', i < index);
            }
        });
    }

    function showTransitionOverlay(callback) {
        const overlay = document.getElementById('transition-overlay');
        if (!overlay) { callback(); return; }

        overlay.style.display = 'flex';
        let countdown = 3;

        const counter = document.getElementById('transition-countdown');
        if (counter) counter.textContent = countdown;

        const timer = setInterval(() => {
            countdown--;
            if (counter) counter.textContent = countdown;
            if (countdown <= 0) {
                clearInterval(timer);
                overlay.style.display = 'none';
                callback();
            }
        }, 1000);
    }

    function showCourseCompleteOverlay() {
        const overlay = document.getElementById('complete-overlay');
        if (overlay) overlay.style.display = 'flex';
    }

    function showError(msg) {
        const el = document.getElementById('error-msg');
        if (el) { el.textContent = msg; el.style.display = 'block'; }
        console.error('[SCORM Wrapper]', msg);
    }

    // ── Start ─────────────────────────────────────────────────────────────────
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

}());
