<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Course Complete – SCORM Platform</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Segoe UI', system-ui, sans-serif;
            background: linear-gradient(135deg, #0f172a 0%, #1e3a5f 50%, #0f172a 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #f1f5f9;
        }
        .card {
            background: rgba(255,255,255,0.05);
            border: 1px solid rgba(255,255,255,0.1);
            border-radius: 20px;
            padding: 48px 40px;
            max-width: 460px;
            width: 90%;
            text-align: center;
            box-shadow: 0 25px 50px rgba(0,0,0,0.5);
        }
        .icon { font-size: 64px; margin-bottom: 20px; }
        h1 { font-size: 1.8rem; font-weight: 700; margin-bottom: 12px; color: #60a5fa; }
        p  { color: #94a3b8; line-height: 1.6; margin-bottom: 24px; }
        .btn {
            display: inline-block;
            padding: 12px 28px;
            background: linear-gradient(135deg, #2563eb, #7c3aed);
            color: #fff;
            border-radius: 10px;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.2s;
        }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(37,99,235,0.4); }
        #progressInfo {
            background: rgba(255,255,255,0.06);
            border-radius: 10px;
            padding: 16px;
            margin-bottom: 24px;
            text-align: left;
            font-size: 0.9rem;
            color: #94a3b8;
            display: none;
        }
        #progressInfo .row { display: flex; justify-content: space-between; margin-bottom: 6px; }
        #progressInfo .row .val { color: #e2e8f0; font-weight: 600; }
    </style>
</head>
<body>
    <div class="card">
        <div class="icon">🎉</div>
        <h1>Course Complete!</h1>
        <p>Congratulations on finishing the course. Your progress has been recorded.</p>

        <div id="progressInfo">
            <div class="row"><span>Completion Status:</span><span class="val" id="piStatus">–</span></div>
            <div class="row"><span>Score:</span><span class="val" id="piScore">–</span></div>
            <div class="row"><span>Time Spent:</span><span class="val" id="piTime">–</span></div>
        </div>

        <a href="/" class="btn">Back to Home</a>
    </div>

    <script>
        const API_BASE = '{{ url("/api") }}';

        (async () => {
            const token   = sessionStorage.getItem('scorm_session_token');
            const regId   = sessionStorage.getItem('scorm_registration_id');

            if (!token || !regId) return;

            try {
                const res  = await fetch(`${API_BASE}/course/progress/${regId}?session_token=${token}`);
                const json = await res.json();
                if (!res.ok || !json.success) return;

                const d = json.data;
                document.getElementById('piStatus').textContent = d.completion_status ?? '–';
                document.getElementById('piScore').textContent  = d.score != null ? `${d.score}%` : '–';
                document.getElementById('piTime').textContent   = d.total_minutes != null ? `${d.total_minutes} min` : '–';
                document.getElementById('progressInfo').style.display = 'block';
            } catch (_) {}
        })();
    </script>
</body>
</html>
