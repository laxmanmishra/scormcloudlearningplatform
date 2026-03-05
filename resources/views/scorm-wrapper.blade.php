<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Course Player</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        html, body {
            height: 100%;
            overflow: hidden;
            background: #0f172a;
            font-family: 'Segoe UI', system-ui, sans-serif;
            color: #f1f5f9;
        }

        /* ── Top Progress Bar ── */
        #wrapper-header {
            height: 44px;
            background: rgba(15,23,42,0.95);
            border-bottom: 1px solid rgba(255,255,255,0.08);
            display: flex;
            align-items: center;
            padding: 0 16px;
            gap: 14px;
            position: relative;
            z-index: 100;
            flex-shrink: 0;
        }

        #progress-label {
            font-size: 0.78rem;
            color: #94a3b8;
            white-space: nowrap;
            min-width: 110px;
        }

        #progress-track {
            flex: 1;
            height: 4px;
            background: rgba(255,255,255,0.1);
            border-radius: 4px;
            overflow: hidden;
        }

        #progress-bar {
            height: 100%;
            background: linear-gradient(90deg, #2563eb, #7c3aed);
            border-radius: 4px;
            transition: width 0.5s ease;
            width: 0%;
        }

        /* Chapter dot indicators */
        .chapter-dots {
            display: flex;
            gap: 6px;
            align-items: center;
        }

        .chapter-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: rgba(255,255,255,0.2);
            transition: all 0.3s;
            border: 1px solid transparent;
        }

        .chapter-dot.active {
            background: #2563eb;
            border-color: #60a5fa;
            transform: scale(1.3);
        }

        .chapter-dot.completed {
            background: #16a34a;
        }

        /* ── SCO iframe ── */
        #frame-container {
            position: relative;
            width: 100%;
            height: calc(100vh - 44px);
        }

        #scorm-frame {
            width: 100%;
            height: 100%;
            border: none;
            display: block;
        }

        /* ── Loading overlay ── */
        #loading-overlay {
            position: absolute;
            inset: 0;
            background: #0f172a;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            z-index: 50;
            pointer-events: none;
            opacity: 0;
            transition: opacity 0.3s;
        }

        #loading-overlay.visible { opacity: 1; pointer-events: auto; }

        .loading-spinner {
            width: 40px;
            height: 40px;
            border: 3px solid rgba(255,255,255,0.1);
            border-top-color: #2563eb;
            border-radius: 50%;
            animation: spin 0.8s linear infinite;
            margin-bottom: 14px;
        }

        @keyframes spin { to { transform: rotate(360deg); } }

        /* ── Chapter transition overlay ── */
        #transition-overlay {
            position: fixed;
            inset: 0;
            background: rgba(15,23,42,0.96);
            display: none;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            z-index: 200;
        }

        #transition-overlay .check { font-size: 56px; margin-bottom: 14px; }
        #transition-overlay h2 { font-size: 1.4rem; color: #60a5fa; margin-bottom: 8px; }
        #transition-overlay p  { color: #94a3b8; font-size: 0.9rem; margin-bottom: 20px; }
        #transition-countdown  { font-size: 2.5rem; font-weight: 700; color: #7c3aed; }

        /* ── Course complete overlay ── */
        #complete-overlay {
            position: fixed;
            inset: 0;
            background: rgba(15,23,42,0.97);
            display: none;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            z-index: 200;
        }

        #complete-overlay .trophy { font-size: 72px; margin-bottom: 16px; }
        #complete-overlay h2 { font-size: 1.8rem; color: #60a5fa; margin-bottom: 10px; }
        #complete-overlay p  { color: #94a3b8; font-size: 0.95rem; }

        /* ── Error message ── */
        #error-msg {
            display: none;
            position: fixed;
            top: 60px;
            left: 50%;
            transform: translateX(-50%);
            background: rgba(239,68,68,0.15);
            border: 1px solid rgba(239,68,68,0.4);
            color: #fca5a5;
            padding: 12px 20px;
            border-radius: 10px;
            z-index: 300;
            font-size: 0.85rem;
        }
    </style>
</head>
<body>

    <!-- ── Top bar ── -->
    <div id="wrapper-header">
        <span id="progress-label">Loading…</span>
        <div id="progress-track">
            <div id="progress-bar"></div>
        </div>
        <div class="chapter-dots" id="chapter-dots">
            {{-- Dots are rendered by JS --}}
        </div>
    </div>

    <!-- ── SCO frame ── -->
    <div id="frame-container">
        <div id="loading-overlay" class="visible">
            <div class="loading-spinner"></div>
            <span style="color:#94a3b8;font-size:0.85rem;">Loading course…</span>
        </div>
        <iframe
            id="scorm-frame"
            allow="fullscreen"
            sandbox="allow-scripts allow-same-origin allow-forms allow-popups allow-pointer-lock allow-top-navigation"
            title="Course Content"
        ></iframe>
    </div>

    <!-- ── Chapter transition overlay ── -->
    <div id="transition-overlay">
        <div class="check">✅</div>
        <h2>Chapter Complete!</h2>
        <p>Loading next chapter in…</p>
        <div id="transition-countdown">3</div>
    </div>

    <!-- ── Course complete overlay ── -->
    <div id="complete-overlay">
        <div class="trophy">🏆</div>
        <h2>Course Complete!</h2>
        <p>Redirecting you now…</p>
    </div>

    <!-- ── Error display ── -->
    <div id="error-msg"></div>

    <script>
        // ── Inject server-side config into WrapperConfig ──────────────────────
        window.WrapperConfig = {
            apiBase        : '{{ url("/api") }}',
            sessionToken   : sessionStorage.getItem('scorm_session_token')   || '',
            registrationId : sessionStorage.getItem('scorm_registration_id') || '',
            redirectUrl    : '{{ url("/course-complete") }}',

            // Chapter list — update URLs to point to your actual SCO HTML files
            chapters: [
                { index: 0, id: 'chapter-1', url: '{{ asset("scorm-wrapper/chapters/chapter1/index.html") }}' },
                { index: 1, id: 'chapter-2', url: '{{ asset("scorm-wrapper/chapters/chapter2/index.html") }}' },
                { index: 2, id: 'chapter-3', url: '{{ asset("scorm-wrapper/chapters/chapter3/index.html") }}' },
            ],
        };

        // ── Build chapter dot indicators dynamically ───────────────────────────
        (function buildDots() {
            const container = document.getElementById('chapter-dots');
            if (!container) return;
            WrapperConfig.chapters.forEach((ch, i) => {
                const dot = document.createElement('div');
                dot.className = 'chapter-dot';
                dot.id        = `chapter-dot-${i}`;
                dot.title     = `Chapter ${i + 1}`;
                container.appendChild(dot);
            });
        }());

        // ── Hide loading overlay when iframe loads ─────────────────────────────
        document.getElementById('scorm-frame').addEventListener('load', function () {
            document.getElementById('loading-overlay').classList.remove('visible');
        });

        // ── Show loading overlay between chapters ──────────────────────────────
        const _origLoad = window.WrapperConfig;
        const origSrc   = Object.getOwnPropertyDescriptor(HTMLIFrameElement.prototype, 'src');
        // Monitor src changes via MutationObserver instead
        const obs = new MutationObserver(function () {
            document.getElementById('loading-overlay').classList.add('visible');
        });
        obs.observe(document.getElementById('scorm-frame'), { attributes: true, attributeFilter: ['src'] });
    </script>

    <!-- SCORM API shim must be available to iframes via parent window -->
    <script src="{{ asset('scorm-wrapper/scorm-api.js') }}"></script>
    <!-- Wrapper sequencer -->
    <script src="{{ asset('scorm-wrapper/wrapper.js') }}"></script>

</body>
</html>
