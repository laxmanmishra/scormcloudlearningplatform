<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>SCORM Learning Platform</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            background: linear-gradient(135deg, #0f172a 0%, #1e3a5f 50%, #0f172a 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #f1f5f9;
            padding: 20px 0;
        }

        .card {
            background: rgba(255, 255, 255, 0.05);
            backdrop-filter: blur(12px);
            border: 1px solid rgba(255,255,255,0.1);
            border-radius: 20px;
            padding: 40px 36px;
            max-width: 520px;
            width: 90%;
            text-align: center;
            box-shadow: 0 25px 50px rgba(0,0,0,0.5);
        }

        .logo {
            width: 72px;
            height: 72px;
            background: linear-gradient(135deg, #2563eb, #7c3aed);
            border-radius: 18px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            font-size: 36px;
        }

        h1 {
            font-size: 1.9rem;
            font-weight: 700;
            margin-bottom: 8px;
            background: linear-gradient(90deg, #60a5fa, #a78bfa);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .subtitle {
            color: #94a3b8;
            font-size: 0.95rem;
            margin-bottom: 28px;
            line-height: 1.6;
        }

        /* ── Resume section ── */
        .resume-section {
            background: rgba(255,255,255,0.04);
            border: 1px solid rgba(255,255,255,0.08);
            border-radius: 12px;
            padding: 16px;
            margin-bottom: 24px;
            text-align: left;
        }

        .resume-section .resume-label {
            font-size: 0.75rem;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            font-weight: 600;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .resume-input-row {
            display: flex;
            gap: 8px;
        }

        .resume-input-row input {
            flex: 1;
            background: rgba(255,255,255,0.07);
            border: 1px solid rgba(255,255,255,0.12);
            border-radius: 8px;
            color: #e2e8f0;
            font-size: 0.82rem;
            font-family: 'Consolas', 'Courier New', monospace;
            padding: 9px 12px;
            outline: none;
            transition: border-color 0.2s;
        }

        .resume-input-row input::placeholder { color: #475569; }
        .resume-input-row input:focus { border-color: #2563eb; }

        .resume-btn {
            padding: 9px 16px;
            background: rgba(37,99,235,0.25);
            border: 1px solid rgba(37,99,235,0.4);
            border-radius: 8px;
            color: #93c5fd;
            font-size: 0.82rem;
            font-weight: 600;
            cursor: pointer;
            white-space: nowrap;
            transition: all 0.2s;
        }

        .resume-btn:hover { background: rgba(37,99,235,0.4); }
        .resume-btn:disabled { opacity: 0.5; cursor: not-allowed; }

        /* ── Meta grid ── */
        .meta-grid {
            display: grid;
            grid-template-columns: 1fr 1fr 1fr;
            gap: 12px;
            margin-bottom: 28px;
        }

        .meta-item {
            background: rgba(255,255,255,0.06);
            border-radius: 10px;
            padding: 14px 8px;
        }

        .meta-item .value {
            font-size: 1.4rem;
            font-weight: 700;
            color: #60a5fa;
        }

        .meta-item .label {
            font-size: 0.72rem;
            color: #64748b;
            margin-top: 2px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        /* ── Start button ── */
        #startBtn {
            width: 100%;
            padding: 16px;
            border: none;
            border-radius: 12px;
            background: linear-gradient(135deg, #2563eb, #7c3aed);
            color: #fff;
            font-size: 1.05rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            letter-spacing: 0.03em;
        }

        #startBtn:hover:not(:disabled) {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(37,99,235,0.5);
        }

        #startBtn:disabled { opacity: 0.7; cursor: not-allowed; }

        .spinner {
            display: inline-block;
            width: 16px;
            height: 16px;
            border: 2px solid rgba(255,255,255,0.3);
            border-top-color: #fff;
            border-radius: 50%;
            animation: spin 0.7s linear infinite;
            vertical-align: middle;
            margin-right: 8px;
        }

        @keyframes spin { to { transform: rotate(360deg); } }

        /* ── UUID reveal box ── */
        #uuidBox {
            display: none;
            margin-top: 20px;
            background: rgba(37,99,235,0.1);
            border: 1px solid rgba(37,99,235,0.35);
            border-radius: 14px;
            padding: 20px;
            text-align: left;
            animation: fadeSlideIn 0.35s ease;
        }

        @keyframes fadeSlideIn {
            from { opacity: 0; transform: translateY(10px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        .uuid-header {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 10px;
        }

        .uuid-header .badge {
            background: #2563eb;
            color: #fff;
            font-size: 0.65rem;
            font-weight: 700;
            padding: 2px 8px;
            border-radius: 20px;
            text-transform: uppercase;
            letter-spacing: 0.06em;
        }

        .uuid-header .title {
            font-size: 0.82rem;
            font-weight: 600;
            color: #93c5fd;
        }

        .uuid-warning {
            font-size: 0.78rem;
            color: #fbbf24;
            margin-bottom: 12px;
            line-height: 1.5;
            display: flex;
            gap: 6px;
        }

        .uuid-field-row {
            display: flex;
            gap: 8px;
            align-items: stretch;
        }

        #uuidDisplay {
            flex: 1;
            background: rgba(0,0,0,0.3);
            border: 1px solid rgba(255,255,255,0.15);
            border-radius: 8px;
            color: #e2e8f0;
            font-family: 'Consolas', 'Courier New', monospace;
            font-size: 0.8rem;
            padding: 10px 12px;
            cursor: text;
            user-select: all;
            outline: none;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        #copyBtn {
            padding: 10px 14px;
            background: rgba(255,255,255,0.08);
            border: 1px solid rgba(255,255,255,0.15);
            border-radius: 8px;
            color: #94a3b8;
            font-size: 0.85rem;
            cursor: pointer;
            white-space: nowrap;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        #copyBtn:hover { background: rgba(255,255,255,0.14); color: #e2e8f0; }
        #copyBtn.copied { background: rgba(22,163,74,0.2); border-color: rgba(22,163,74,0.4); color: #86efac; }

        .uuid-hint {
            font-size: 0.73rem;
            color: #475569;
            margin-top: 8px;
            line-height: 1.5;
        }

        /* ── Launch button + countdown ── */
        #launchArea {
            display: none;
            margin-top: 16px;
        }

        #launchBtn {
            width: 100%;
            padding: 14px;
            border: none;
            border-radius: 10px;
            background: linear-gradient(135deg, #16a34a, #0d9488);
            color: #fff;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        #launchBtn:hover { transform: translateY(-1px); box-shadow: 0 6px 20px rgba(22,163,74,0.4); }

        #countdownText {
            font-size: 0.78rem;
            color: #475569;
            margin-top: 8px;
            text-align: center;
        }

        #countdownBar {
            width: 100%;
            height: 3px;
            background: rgba(255,255,255,0.08);
            border-radius: 3px;
            margin-top: 8px;
            overflow: hidden;
        }

        #countdownFill {
            height: 100%;
            background: linear-gradient(90deg, #16a34a, #0d9488);
            border-radius: 3px;
            transition: width 1s linear;
        }

        /* ── Alerts ── */
        .alert {
            margin-top: 14px;
            padding: 11px 15px;
            border-radius: 10px;
            font-size: 0.84rem;
            display: none;
            text-align: left;
        }

        .alert-error { background: rgba(239,68,68,0.15); border: 1px solid rgba(239,68,68,0.3); color: #fca5a5; }
        .alert-info  { background: rgba(37,99,235,0.15); border: 1px solid rgba(37,99,235,0.3); color: #93c5fd; }
        .alert-warn  { background: rgba(245,158,11,0.12); border: 1px solid rgba(245,158,11,0.3); color: #fcd34d; }

        .note {
            margin-top: 18px;
            font-size: 0.78rem;
            color: #475569;
            line-height: 1.5;
        }

        .features {
            margin-top: 20px;
            display: flex;
            justify-content: center;
            gap: 12px;
            flex-wrap: wrap;
        }

        .feature-tag {
            background: rgba(255,255,255,0.06);
            border-radius: 20px;
            padding: 5px 12px;
            font-size: 0.75rem;
            color: #94a3b8;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        /* divider */
        .divider {
            border: none;
            border-top: 1px solid rgba(255,255,255,0.07);
            margin: 22px 0;
        }
    </style>
</head>
<body>
    <div class="card">
        <div class="logo">🎓</div>
        <h1>SCORM Learning Platform</h1>
        <p class="subtitle">Complete your training at your own pace.<br>No login required — start instantly.</p>

        {{-- ── Resume existing session ── --}}
        <div class="resume-section">
            <div class="resume-label">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#64748b" stroke-width="2.5" stroke-linecap="round"><path d="M1 4v6h6"/><path d="M3.51 15a9 9 0 1 0 .49-4.5"/></svg>
                Already have a Resume ID?
            </div>
            <div class="resume-input-row">
                <input
                    type="text"
                    id="resumeInput"
                    placeholder="guest-xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx"
                    autocomplete="off"
                    spellcheck="false"
                />
                <button class="resume-btn" id="resumeBtn" onclick="resumeCourse()">Resume</button>
            </div>
        </div>

        {{-- ── New course start ── --}}
        <div id="startSection">
            <!--div class="meta-grid">
                <div class="meta-item">
                    <div class="value">3</div>
                    <div class="label">Chapters</div>
                </div>
                <div class="meta-item">
                    <div class="value">45m</div>
                    <div class="label">Est. Time</div>
                </div>
                <div class="meta-item">
                    <div class="value">Free</div>
                    <div class="label">Access</div>
                </div>
            </div-->

            <button id="startBtn" onclick="startCourse()">
                Start Course
            </button>
        </div>

        {{-- ── UUID reveal box (shown after session created) ── --}}
        <div id="uuidBox">
            <div class="uuid-header">
                <span class="badge">Your Resume ID</span>
                <span class="title">Save this to resume your course later</span>
            </div>
            <div class="uuid-warning">
                <span>⚠️</span>
                <span>Copy and store this ID. You'll need it if you want to continue the course from a new browser or device.</span>
            </div>
            <div class="uuid-field-row">
                <div id="uuidDisplay" tabindex="0" onclick="this.focus();selectUUID()"></div>
                <button id="copyBtn" onclick="copyUUID()">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                    Copy
                </button>
            </div>
            <p class="uuid-hint">
                This ID is stored in your browser automatically. You only need to copy it if you plan to access the course from another device.
            </p>
        </div>

        {{-- ── Launch area (shown after UUID is displayed) ── --}}
        <div id="launchArea">
            <button id="launchBtn" onclick="launchNow()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><polygon points="5 3 19 12 5 21 5 3"/></svg>
                Launch Course Now
            </button>
            <p id="countdownText"></p>
            <div id="countdownBar"><div id="countdownFill" style="width:100%"></div></div>
        </div>

        <div id="statusAlert" class="alert"></div>

        <p class="note" id="bottomNote">
            A unique anonymous session will be created for you.<br>
            Your progress is automatically saved as you go.
        </p>

        <div class="features">
            <span class="feature-tag">✔ Anonymous Access</span>
            <span class="feature-tag">✔ Auto-saves Progress</span>
            <span class="feature-tag">✔ SCORM 2004</span>
        </div>
    </div>

    <script>
        const COURSE_ID  = '{{ config("scorm.default_course_id") }}';
        const API_BASE   = '{{ url("/api") }}';
        const STORAGE_KEY = 'scorm_sessions'; // localStorage key for persisted sessions

        const COUNTDOWN_SECS = 8;

        let pendingLaunchUrl = null;
        let countdownTimer   = null;
        let countdownLeft    = COUNTDOWN_SECS;

        // ── On page load: pre-fill resume input if a saved session exists ───────
        window.addEventListener('DOMContentLoaded', () => {
            const saved = loadAllSessions();
            const keys  = Object.keys(saved);
            if (keys.length > 0) {
                // Pre-fill with the most recent guest_id
                const latest = keys[keys.length - 1];
                document.getElementById('resumeInput').placeholder = latest;
            }
        });

        // ── Start a new course ────────────────────────────────────────────────────
        async function startCourse() {
            const btn = document.getElementById('startBtn');
            hideAlert();

            btn.disabled  = true;
            btn.innerHTML = '<span class="spinner"></span> Creating your session…';

            try {
                const res  = await fetch(`${API_BASE}/course/start`, {
                    method : 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept'      : 'application/json',
                    },
                    body: JSON.stringify({ course_id: COURSE_ID || undefined }),
                });

                const json = await res.json();
                if (!res.ok) throw new Error(json.error || `Server error ${res.status}`);

                const { launch_url, guest_id, registration_id, session_token } = json.data;

                // Persist in localStorage for cross-session resume on this browser
                saveSession(guest_id, { session_token, registration_id, guest_id });

                // Show the UUID box then the launch area
                showUUID(guest_id);
                pendingLaunchUrl = launch_url;
                startCountdown();

            } catch (err) {
                showAlert(err.message || 'An unexpected error occurred. Please try again.', 'error');
                btn.disabled  = false;
                btn.innerHTML = 'Start Course';
            }
        }

        // ── Resume an existing session ────────────────────────────────────────────
        async function resumeCourse() {
            const input   = document.getElementById('resumeInput');
            const guestId = input.value.trim();

            if (!guestId) {
                showAlert('Please enter your Resume ID first.', 'warn');
                input.focus();
                return;
            }

            if (!guestId.startsWith('guest-')) {
                showAlert('Invalid Resume ID format. It should start with "guest-".', 'error');
                input.focus();
                return;
            }

            hideAlert();
            const resumeBtn = document.getElementById('resumeBtn');
            resumeBtn.disabled    = true;
            resumeBtn.textContent = '…';

            try {
                // Step 1: Check localStorage first (same browser)
                let session = loadSession(guestId);

                // Step 2: If not in localStorage, look up from server (cross-device)
                if (!session) {
                    const lookupRes  = await fetch(`${API_BASE}/course/lookup`, {
                        method : 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                        body   : JSON.stringify({ guest_id: guestId }),
                    });
                    const lookupJson = await lookupRes.json();
                    if (!lookupRes.ok) throw new Error(lookupJson.error || 'Session not found.');
                    session = {
                        session_token   : lookupJson.session_token,
                        registration_id : lookupJson.registration_id,
                        guest_id        : guestId,
                    };
                    saveSession(guestId, session);
                }

                // Step 3: Get a fresh launch URL
                const resumeRes  = await fetch(`${API_BASE}/course/resume`, {
                    method : 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                    body   : JSON.stringify({
                        session_token   : session.session_token,
                        registration_id : session.registration_id,
                    }),
                });
                const resumeJson = await resumeRes.json();
                if (!resumeRes.ok) throw new Error(resumeJson.error || 'Failed to resume session.');

                // Show UUID and launch
                showUUID(guestId);
                pendingLaunchUrl = resumeJson.launch_url;
                startCountdown();

            } catch (err) {
                showAlert(err.message, 'error');
            } finally {
                resumeBtn.disabled    = false;
                resumeBtn.textContent = 'Resume';
            }
        }

        // ── UUID display helpers ──────────────────────────────────────────────────
        function showUUID(guestId) {
            document.getElementById('uuidDisplay').textContent = guestId;
            document.getElementById('uuidBox').style.display   = 'block';
            document.getElementById('launchArea').style.display = 'block';
            document.getElementById('startBtn').style.display  = 'none';
            document.getElementById('bottomNote').style.display = 'none';

            // Pre-fill resume input so user sees it immediately
            document.getElementById('resumeInput').value = guestId;
        }

        function selectUUID() {
            const el    = document.getElementById('uuidDisplay');
            const range = document.createRange();
            range.selectNodeContents(el);
            const sel = window.getSelection();
            sel.removeAllRanges();
            sel.addRange(range);
        }

        async function copyUUID() {
            const text = document.getElementById('uuidDisplay').textContent;
            const btn  = document.getElementById('copyBtn');
            try {
                await navigator.clipboard.writeText(text);
                btn.classList.add('copied');
                btn.innerHTML = `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><polyline points="20 6 9 17 4 12"/></svg> Copied!`;
                setTimeout(() => {
                    btn.classList.remove('copied');
                    btn.innerHTML = `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg> Copy`;
                }, 2500);
            } catch (_) {
                selectUUID();
                showAlert('Press Ctrl+C to copy the ID.', 'info');
            }
        }

        // ── Countdown + launch ────────────────────────────────────────────────────
        function startCountdown() {
            countdownLeft = COUNTDOWN_SECS;
            updateCountdownUI();

            countdownTimer = setInterval(() => {
                countdownLeft--;
                updateCountdownUI();
                if (countdownLeft <= 0) {
                    clearInterval(countdownTimer);
                    launchNow();
                }
            }, 1000);
        }

        function updateCountdownUI() {
            const pct = (countdownLeft / COUNTDOWN_SECS) * 100;
            document.getElementById('countdownFill').style.width = `${pct}%`;
            document.getElementById('countdownText').textContent =
                countdownLeft > 0
                    ? `Auto-launching in ${countdownLeft}s — or click the button above to launch now`
                    : 'Launching…';
        }

        function launchNow() {
            clearInterval(countdownTimer);
            if (pendingLaunchUrl) {
                window.location.href = pendingLaunchUrl;
            }
        }

        // ── localStorage helpers ──────────────────────────────────────────────────
        function loadAllSessions() {
            try { return JSON.parse(localStorage.getItem(STORAGE_KEY) || '{}'); }
            catch (_) { return {}; }
        }

        function loadSession(guestId) {
            return loadAllSessions()[guestId] || null;
        }

        function saveSession(guestId, data) {
            const all = loadAllSessions();
            all[guestId] = data;
            localStorage.setItem(STORAGE_KEY, JSON.stringify(all));
        }

        // ── Alert helpers ─────────────────────────────────────────────────────────
        function showAlert(msg, type = 'error') {
            const el = document.getElementById('statusAlert');
            el.className     = `alert alert-${type}`;
            el.textContent   = msg;
            el.style.display = 'block';
        }

        function hideAlert() {
            document.getElementById('statusAlert').style.display = 'none';
        }
    </script>
</body>
</html>
