<?php
require_once __DIR__ . '/config.php';
$db_host = DB_HOST;
$db_user = DB_USER;
$db_pass = DB_PASS;
$db_name = DB_NAME;

$error   = '';
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sources  = $_POST['q1'] ?? [];
    $rating   = intval($_POST['q2'] ?? 0);
    $comment  = trim($_POST['q3'] ?? '');

    $allowed_sources = ['검색엔진', '지인추천', 'SNS', '광고'];
    $sources = array_filter($sources, fn($s) => in_array($s, $allowed_sources));

    if (count($sources) === 0) {
        $error = '문항 1에서 하나 이상 선택해 주세요.';
    } elseif ($rating < 1 || $rating > 5) {
        $error = '문항 2에서 만족도를 선택해 주세요.';
    } else {
        try {
            $pdo = new PDO("mysql:host=$db_host;dbname=$db_name;charset=utf8mb4", $db_user, $db_pass);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

            $pdo->beginTransaction();

            // 1) responses 행 삽입
            $ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? 'unknown';
            $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 512);
            $stmt = $pdo->prepare("INSERT INTO responses (ip, user_agent) VALUES (?, ?)");
            $stmt->execute([$ip, $ua]);
            $rid = $pdo->lastInsertId();

            // 2) Q1
            $stmtQ1 = $pdo->prepare("INSERT INTO q1_source (response_id, source) VALUES (?, ?)");
            foreach ($sources as $src) {
                $stmtQ1->execute([$rid, $src]);
            }

            // 3) Q2
            $pdo->prepare("INSERT INTO q2_rating (response_id, rating) VALUES (?, ?)")->execute([$rid, $rating]);

            // 4) Q3
            if ($comment !== '') {
                $pdo->prepare("INSERT INTO q3_comment (response_id, comment) VALUES (?, ?)")->execute([$rid, $comment]);
            }

            $pdo->commit();
            $success = true;

        } catch (PDOException $e) {
            $pdo->rollBack();
            $error = '저장 중 오류가 발생했습니다: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ko">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>방문자 피드백 설문</title>
    <meta name="description" content="웹사이트 서비스 개선을 위한 방문자 피드백 설문입니다. 소중한 의견을 남겨주세요.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Pretendard:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg: #0a0e1a;
            --card: rgba(255,255,255,0.04);
            --card-border: rgba(255,255,255,0.08);
            --accent: #7c6ff7;
            --accent2: #a78bfa;
            --accent3: #c084fc;
            --text: #f1f5f9;
            --text-dim: #94a3b8;
            --text-muted: #475569;
            --success: #10b981;
            --danger: #f87171;
            --glow: rgba(124,111,247,0.15);
        }

        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: 'Pretendard', -apple-system, sans-serif;
            background: var(--bg);
            color: var(--text);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 2rem 1rem;
            position: relative;
            overflow-x: hidden;
        }

        /* 배경 글로우 */
        body::before {
            content: '';
            position: fixed;
            top: -10%;
            left: 50%;
            transform: translateX(-50%);
            width: 900px;
            height: 600px;
            background: radial-gradient(ellipse at center, rgba(124,111,247,0.12) 0%, transparent 70%);
            pointer-events: none;
            z-index: 0;
        }
        body::after {
            content: '';
            position: fixed;
            bottom: 0;
            right: -10%;
            width: 500px;
            height: 500px;
            background: radial-gradient(ellipse at center, rgba(192,132,252,0.08) 0%, transparent 70%);
            pointer-events: none;
            z-index: 0;
        }

        .container {
            width: 100%;
            max-width: 640px;
            position: relative;
            z-index: 1;
        }

        /* 헤더 */
        .header {
            text-align: center;
            margin-bottom: 2.5rem;
        }
        .header-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            background: rgba(124,111,247,0.12);
            border: 1px solid rgba(124,111,247,0.25);
            border-radius: 999px;
            padding: 0.35rem 1rem;
            font-size: 0.78rem;
            color: var(--accent2);
            font-weight: 600;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            margin-bottom: 1.2rem;
        }
        .header h1 {
            font-size: clamp(1.6rem, 5vw, 2.2rem);
            font-weight: 800;
            background: linear-gradient(135deg, #e2d9ff 0%, #a78bfa 50%, #c084fc 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            line-height: 1.2;
            margin-bottom: 0.8rem;
        }
        .header p {
            color: var(--text-dim);
            font-size: 0.95rem;
            line-height: 1.6;
        }

        /* 카드 */
        .card {
            background: var(--card);
            border: 1px solid var(--card-border);
            border-radius: 1.25rem;
            padding: 2rem;
            margin-bottom: 1.25rem;
            transition: border-color 0.3s, box-shadow 0.3s;
            backdrop-filter: blur(12px);
        }
        .card:hover {
            border-color: rgba(124,111,247,0.25);
            box-shadow: 0 0 30px var(--glow);
        }

        .question-label {
            display: flex;
            align-items: flex-start;
            gap: 0.75rem;
            margin-bottom: 1.4rem;
        }
        .q-num {
            flex-shrink: 0;
            width: 2rem;
            height: 2rem;
            background: linear-gradient(135deg, var(--accent), var(--accent3));
            border-radius: 0.5rem;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.8rem;
            font-weight: 800;
            color: white;
        }
        .q-title {
            font-size: 1rem;
            font-weight: 700;
            color: var(--text);
            line-height: 1.4;
        }
        .q-subtitle {
            font-size: 0.78rem;
            color: var(--text-dim);
            margin-top: 0.25rem;
        }

        /* 체크박스 그룹 */
        .checkbox-group {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0.65rem;
        }
        .checkbox-item {
            position: relative;
        }
        .checkbox-item input[type="checkbox"] {
            position: absolute;
            opacity: 0;
            width: 0;
            height: 0;
        }
        .checkbox-item label {
            display: flex;
            align-items: center;
            gap: 0.6rem;
            padding: 0.75rem 1rem;
            background: rgba(255,255,255,0.03);
            border: 1px solid rgba(255,255,255,0.07);
            border-radius: 0.75rem;
            cursor: pointer;
            font-size: 0.9rem;
            font-weight: 500;
            color: var(--text-dim);
            transition: all 0.2s;
            user-select: none;
        }
        .checkbox-item label .icon {
            font-size: 1.1rem;
        }
        .checkbox-item label .check-box {
            width: 18px;
            height: 18px;
            border: 1.5px solid rgba(255,255,255,0.15);
            border-radius: 5px;
            margin-left: auto;
            flex-shrink: 0;
            transition: all 0.2s;
            display: flex; align-items: center; justify-content: center;
        }
        .checkbox-item input:checked + label {
            background: rgba(124,111,247,0.12);
            border-color: rgba(124,111,247,0.4);
            color: var(--text);
        }
        .checkbox-item input:checked + label .check-box {
            background: var(--accent);
            border-color: var(--accent);
        }
        .checkbox-item input:checked + label .check-box::after {
            content: '✓';
            font-size: 0.7rem;
            color: white;
            font-weight: 700;
        }
        .checkbox-item label:hover {
            border-color: rgba(124,111,247,0.3);
            color: var(--text);
        }

        /* 별점 */
        .star-group {
            display: flex;
            gap: 0.6rem;
            justify-content: center;
        }
        .star-item input[type="radio"] {
            display: none;
        }
        .star-item label {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 0.4rem;
            cursor: pointer;
            padding: 0.75rem 0.8rem;
            border-radius: 0.75rem;
            border: 1px solid rgba(255,255,255,0.07);
            background: rgba(255,255,255,0.03);
            transition: all 0.25s;
            min-width: 70px;
        }
        .star-item label .star-icon {
            font-size: 1.6rem;
            transition: transform 0.2s;
            filter: grayscale(1) opacity(0.4);
        }
        .star-item label .star-text {
            font-size: 0.7rem;
            color: var(--text-muted);
            font-weight: 500;
            text-align: center;
        }
        .star-item input:checked + label {
            background: rgba(251,191,36,0.1);
            border-color: rgba(251,191,36,0.35);
        }
        .star-item input:checked + label .star-icon {
            filter: none;
            transform: scale(1.15);
        }
        .star-item input:checked + label .star-text {
            color: #fbbf24;
        }
        .star-item label:hover .star-icon {
            filter: none;
            transform: scale(1.1);
        }

        /* 텍스트 영역 */
        textarea {
            width: 100%;
            background: rgba(255,255,255,0.03);
            border: 1px solid rgba(255,255,255,0.08);
            border-radius: 0.75rem;
            padding: 1rem;
            color: var(--text);
            font-family: 'Pretendard', sans-serif;
            font-size: 0.9rem;
            resize: vertical;
            min-height: 120px;
            transition: border-color 0.2s, box-shadow 0.2s;
            line-height: 1.6;
        }
        textarea:focus {
            outline: none;
            border-color: rgba(124,111,247,0.45);
            box-shadow: 0 0 0 3px rgba(124,111,247,0.08);
        }
        textarea::placeholder {
            color: var(--text-muted);
        }
        .char-count {
            text-align: right;
            font-size: 0.75rem;
            color: var(--text-muted);
            margin-top: 0.4rem;
        }

        /* 제출 버튼 */
        .submit-btn {
            width: 100%;
            padding: 1rem;
            border: none;
            border-radius: 0.875rem;
            background: linear-gradient(135deg, var(--accent) 0%, var(--accent3) 100%);
            color: white;
            font-family: 'Pretendard', sans-serif;
            font-size: 1rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s;
            position: relative;
            overflow: hidden;
            margin-top: 0.5rem;
            letter-spacing: 0.02em;
        }
        .submit-btn::before {
            content: '';
            position: absolute;
            inset: 0;
            background: linear-gradient(135deg, rgba(255,255,255,0.1) 0%, transparent 60%);
        }
        .submit-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 30px rgba(124,111,247,0.4);
        }
        .submit-btn:active {
            transform: translateY(0);
        }
        .submit-btn:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            transform: none;
        }

        /* 에러 / 성공 */
        .alert {
            padding: 1rem 1.25rem;
            border-radius: 0.75rem;
            font-size: 0.9rem;
            font-weight: 500;
            margin-bottom: 1.25rem;
            display: flex;
            align-items: center;
            gap: 0.6rem;
        }
        .alert-error {
            background: rgba(248,113,113,0.1);
            border: 1px solid rgba(248,113,113,0.25);
            color: var(--danger);
        }

        /* 성공 화면 */
        .success-screen {
            text-align: center;
            padding: 3rem 2rem;
        }
        .success-icon {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, rgba(16,185,129,0.2), rgba(52,211,153,0.1));
            border: 1px solid rgba(16,185,129,0.3);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2.2rem;
            margin: 0 auto 1.5rem;
            animation: pop 0.5s ease-out;
        }
        @keyframes pop {
            0% { transform: scale(0); opacity: 0; }
            70% { transform: scale(1.15); }
            100% { transform: scale(1); opacity: 1; }
        }
        .success-screen h2 {
            font-size: 1.6rem;
            font-weight: 800;
            background: linear-gradient(135deg, #86efac, #34d399);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 0.75rem;
        }
        .success-screen p {
            color: var(--text-dim);
            font-size: 0.95rem;
            line-height: 1.6;
        }

        /* 진행 표시 */
        .progress-bar {
            height: 3px;
            background: rgba(255,255,255,0.06);
            border-radius: 999px;
            margin-bottom: 2rem;
            overflow: hidden;
        }
        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, var(--accent), var(--accent3));
            border-radius: 999px;
            width: 0%;
            transition: width 0.4s ease;
        }

        /* 푸터 */
        .footer {
            text-align: center;
            margin-top: 2rem;
            color: var(--text-muted);
            font-size: 0.78rem;
        }

        @media (max-width: 480px) {
            .checkbox-group { grid-template-columns: 1fr; }
            .star-group { gap: 0.4rem; }
            .star-item label { min-width: 56px; padding: 0.6rem 0.5rem; }
            .star-item label .star-icon { font-size: 1.4rem; }
            .card { padding: 1.5rem; }
        }
    </style>
</head>
<body>

<div class="container">

<?php if ($success): ?>
    <!-- 완료 화면 -->
    <div class="card">
        <div class="success-screen">
            <div class="success-icon">🎉</div>
            <h2>감사합니다!</h2>
            <p>소중한 피드백이 제출되었습니다.<br>더 나은 서비스를 위해 적극 반영하겠습니다.</p>
        </div>
    </div>
    <div class="footer">© 2026 Feedback Survey</div>

<?php else: ?>

    <!-- 헤더 -->
    <div class="header">
        <div class="header-badge">
            <span>📋</span> 방문자 피드백
        </div>
        <h1>소중한 의견을 들려주세요</h1>
        <p>설문은 약 1분 내로 완료되며,<br>여러분의 피드백이 서비스 개선에 큰 도움이 됩니다.</p>
    </div>

    <!-- 진행바 -->
    <div class="progress-bar">
        <div class="progress-fill" id="progress-fill"></div>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-error">⚠️ <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST" id="survey-form" novalidate>

        <!-- Q1 -->
        <div class="card" id="card-q1">
            <div class="question-label">
                <div class="q-num">Q1</div>
                <div>
                    <div class="q-title">이 웹사이트를 어떻게 알게 되셨나요?</div>
                    <div class="q-subtitle">복수 선택 가능합니다</div>
                </div>
            </div>
            <div class="checkbox-group">
                <?php
                $sources = [
                    ['검색엔진', '🔍', 'Google, Naver 등'],
                    ['지인추천', '👥', '친구·지인 추천'],
                    ['SNS',     '📱', 'Instagram, Facebook 등'],
                    ['광고',    '📣', '온라인 광고'],
                ];
                foreach ($sources as [$val, $icon, $desc]):
                    $checked = isset($_POST['q1']) && in_array($val, $_POST['q1']) ? 'checked' : '';
                ?>
                <div class="checkbox-item">
                    <input type="checkbox" name="q1[]" id="q1_<?= $val ?>" value="<?= $val ?>" <?= $checked ?> onchange="updateProgress()">
                    <label for="q1_<?= $val ?>">
                        <span class="icon"><?= $icon ?></span>
                        <span>
                            <span style="display:block;font-weight:600"><?= $val ?></span>
                            <span style="font-size:0.75rem;color:var(--text-muted)"><?= $desc ?></span>
                        </span>
                        <span class="check-box"></span>
                    </label>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Q2 -->
        <div class="card" id="card-q2">
            <div class="question-label">
                <div class="q-num">Q2</div>
                <div>
                    <div class="q-title">전반적인 만족도는 어떠셨나요?</div>
                    <div class="q-subtitle">1점(매우 불만족) ~ 5점(매우 만족)</div>
                </div>
            </div>
            <div class="star-group">
                <?php
                $stars = [
                    1 => ['⭐', '매우<br>불만족'],
                    2 => ['⭐⭐', '불만족'],
                    3 => ['⭐⭐⭐', '보통'],
                    4 => ['⭐⭐⭐⭐', '만족'],
                    5 => ['⭐⭐⭐⭐⭐', '매우<br>만족'],
                ];
                foreach ($stars as $val => [$icon, $label]):
                    $checked = (isset($_POST['q2']) && intval($_POST['q2']) === $val) ? 'checked' : '';
                ?>
                <div class="star-item">
                    <input type="radio" name="q2" id="q2_<?= $val ?>" value="<?= $val ?>" <?= $checked ?> onchange="updateProgress()">
                    <label for="q2_<?= $val ?>">
                        <span class="star-icon"><?= $icon ?></span>
                        <span class="star-text"><?= $label ?></span>
                    </label>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Q3 -->
        <div class="card" id="card-q3">
            <div class="question-label">
                <div class="q-num">Q3</div>
                <div>
                    <div class="q-title">개선되었으면 하는 점을 알려주세요</div>
                    <div class="q-subtitle">선택 사항입니다</div>
                </div>
            </div>
            <textarea name="q3" id="q3" maxlength="1000"
                placeholder="자유롭게 의견을 남겨주세요..."
                oninput="updateCharCount(this); updateProgress()"><?= htmlspecialchars($_POST['q3'] ?? '') ?></textarea>
            <div class="char-count"><span id="char-count">0</span> / 1000</div>
        </div>

        <button type="submit" class="submit-btn" id="submit-btn">
            피드백 제출하기 →
        </button>

    </form>

    <div class="footer">© 2026 Feedback Survey &nbsp;·&nbsp; <a href="admin.php" style="color:var(--text-muted);text-decoration:none;opacity:0.5">관리자</a></div>

<?php endif; ?>

</div>

<script>
function updateProgress() {
    const q1 = document.querySelectorAll('input[name="q1[]"]:checked').length;
    const q2 = document.querySelector('input[name="q2"]:checked') ? 1 : 0;
    const q3 = document.getElementById('q3')?.value.trim().length > 0 ? 1 : 0;

    const total = (q1 > 0 ? 1 : 0) + q2; // Q3 optional
    const pct = Math.min(100, Math.round(total / 2 * 100));
    document.getElementById('progress-fill').style.width = pct + '%';
}

function updateCharCount(el) {
    document.getElementById('char-count').textContent = el.value.length;
}

document.getElementById('survey-form')?.addEventListener('submit', function(e) {
    const btn = document.getElementById('submit-btn');
    btn.disabled = true;
    btn.textContent = '제출 중...';
});

// 초기 상태 반영
updateProgress();
const q3el = document.getElementById('q3');
if (q3el) updateCharCount(q3el);
</script>

</body>
</html>
