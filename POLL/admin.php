<?php
// ===== 간단한 관리자 인증 =====
require_once __DIR__ . '/config.php';
$ADMIN_ID = ADMIN_ID;
$ADMIN_PW = ADMIN_PW;

session_start();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    if ($_POST['id'] === $ADMIN_ID && $_POST['pw'] === $ADMIN_PW) {
        $_SESSION['poll_admin'] = true;
    } else {
        $login_error = '아이디 또는 비밀번호가 올바르지 않습니다.';
    }
}
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: admin.php');
    exit;
}

// 로그인 안 된 경우 로그인 화면 표시
if (empty($_SESSION['poll_admin'])):
?>
<!DOCTYPE html>
<html lang="ko">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>관리자 로그인 — POLL</title>
    <link href="https://fonts.googleapis.com/css2?family=Pretendard:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
        *{box-sizing:border-box;margin:0;padding:0}
        body{font-family:'Pretendard',sans-serif;background:#0a0e1a;color:#f1f5f9;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:1rem}
        body::before{content:'';position:fixed;top:0;left:50%;transform:translateX(-50%);width:700px;height:500px;background:radial-gradient(ellipse,rgba(124,111,247,.1) 0,transparent 70%);pointer-events:none}
        .card{background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.08);border-radius:1.25rem;padding:2.5rem;width:100%;max-width:380px;backdrop-filter:blur(12px)}
        .logo{text-align:center;margin-bottom:2rem}
        .logo-icon{width:56px;height:56px;background:linear-gradient(135deg,#7c6ff7,#c084fc);border-radius:.875rem;display:flex;align-items:center;justify-content:center;font-size:1.6rem;margin:0 auto .75rem}
        .logo h1{font-size:1.3rem;font-weight:800;background:linear-gradient(135deg,#a78bfa,#c084fc);-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text}
        .logo p{font-size:.8rem;color:#64748b;margin-top:.25rem}
        .form-group{margin-bottom:1rem}
        label{display:block;font-size:.75rem;color:#94a3b8;font-weight:600;text-transform:uppercase;letter-spacing:.05em;margin-bottom:.4rem}
        input[type=text],input[type=password]{width:100%;background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.08);border-radius:.625rem;padding:.75rem 1rem;color:#f1f5f9;font-family:inherit;font-size:.9rem;transition:border-color .2s}
        input:focus{outline:none;border-color:rgba(124,111,247,.5)}
        .btn{width:100%;padding:.875rem;border:none;border-radius:.75rem;background:linear-gradient(135deg,#7c6ff7,#c084fc);color:#fff;font-family:inherit;font-size:1rem;font-weight:700;cursor:pointer;transition:all .2s;margin-top:.5rem}
        .btn:hover{transform:translateY(-2px);box-shadow:0 8px 25px rgba(124,111,247,.35)}
        .error{background:rgba(248,113,113,.1);border:1px solid rgba(248,113,113,.25);color:#f87171;border-radius:.625rem;padding:.75rem 1rem;font-size:.85rem;margin-bottom:1rem}
    </style>
</head>
<body>
<div class="card">
    <div class="logo">
        <div class="logo-icon">🔐</div>
        <h1>POLL Admin</h1>
        <p>관리자 전용 페이지</p>
    </div>
    <?php if (!empty($login_error)): ?>
        <div class="error">⚠️ <?= htmlspecialchars($login_error) ?></div>
    <?php endif; ?>
    <form method="POST">
        <div class="form-group">
            <label>아이디</label>
            <input type="text" name="id" placeholder="admin" autocomplete="username">
        </div>
        <div class="form-group">
            <label>비밀번호</label>
            <input type="password" name="pw" placeholder="••••••••" autocomplete="current-password">
        </div>
        <button type="submit" name="login" class="btn">로그인</button>
    </form>
</div>
</body>
</html>
<?php
    exit;
endif;

// ===== 로그인 완료 — 데이터 조회 =====
$db_host = DB_HOST;
$db_user = DB_USER;
$db_pass = DB_PASS;
$db_name = DB_NAME;

try {
    $pdo = new PDO("mysql:host=$db_host;dbname=$db_name;charset=utf8mb4", $db_user, $db_pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // 응답 삭제
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
        $del_id = intval($_POST['delete_id']);
        $pdo->prepare("DELETE FROM responses WHERE id = ?")->execute([$del_id]);
    }

    // 전체 통계
    $total = $pdo->query("SELECT COUNT(*) FROM responses")->fetchColumn();

    // Q1 집계
    $q1_rows = $pdo->query("SELECT source, COUNT(*) as cnt FROM q1_source GROUP BY source")->fetchAll(PDO::FETCH_ASSOC);
    $q1_data = array_column($q1_rows, 'cnt', 'source');
    $q1_all  = ['검색엔진','지인추천','SNS','광고'];

    // Q2 집계
    $q2_rows = $pdo->query("SELECT rating, COUNT(*) as cnt FROM q2_rating GROUP BY rating ORDER BY rating")->fetchAll(PDO::FETCH_ASSOC);
    $q2_data = array_column($q2_rows, 'cnt', 'rating');
    $q2_avg  = $pdo->query("SELECT AVG(rating) FROM q2_rating")->fetchColumn();

    // Q3 최근 의견
    $comments = $pdo->query("
        SELECT r.id, r.created_at, r.ip, c.comment
        FROM q3_comment c
        JOIN responses r ON r.id = c.response_id
        ORDER BY r.created_at DESC LIMIT 50
    ")->fetchAll(PDO::FETCH_ASSOC);

    // 최근 응답 목록
    $recent = $pdo->query("
        SELECT r.id, r.created_at, r.ip,
               GROUP_CONCAT(DISTINCT q1.source ORDER BY q1.source SEPARATOR ', ') AS sources,
               q2.rating,
               q3.comment
        FROM responses r
        LEFT JOIN q1_source q1 ON q1.response_id = r.id
        LEFT JOIN q2_rating q2 ON q2.response_id = r.id
        LEFT JOIN q3_comment q3 ON q3.response_id = r.id
        GROUP BY r.id, r.created_at, r.ip, q2.rating, q3.comment
        ORDER BY r.created_at DESC
        LIMIT 100
    ")->fetchAll(PDO::FETCH_ASSOC);

    // 일별 응답 수 (최근 14일)
    $daily = $pdo->query("
        SELECT DATE(created_at) AS day, COUNT(*) AS cnt
        FROM responses
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)
        GROUP BY day ORDER BY day
    ")->fetchAll(PDO::FETCH_ASSOC);

    $db_ok = true;
} catch (PDOException $e) {
    $db_ok = false;
    $db_error = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="ko">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>관리자 대시보드 — POLL</title>
    <link href="https://fonts.googleapis.com/css2?family=Pretendard:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg: #070b15;
            --sidebar: #0d1120;
            --card: rgba(255,255,255,0.04);
            --card-border: rgba(255,255,255,0.07);
            --accent: #7c6ff7;
            --accent2: #a78bfa;
            --accent3: #c084fc;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --text: #f1f5f9;
            --text-dim: #94a3b8;
            --text-muted: #475569;
        }
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        html, body { height: 100%; }
        body {
            font-family: 'Pretendard', -apple-system, sans-serif;
            background: var(--bg);
            color: var(--text);
            display: flex;
            min-height: 100vh;
        }

        /* Sidebar */
        .sidebar {
            width: 240px;
            background: var(--sidebar);
            border-right: 1px solid var(--card-border);
            display: flex;
            flex-direction: column;
            padding: 1.5rem 0;
            flex-shrink: 0;
        }
        .sidebar-brand {
            padding: 0 1.5rem 1.5rem;
            border-bottom: 1px solid var(--card-border);
        }
        .brand-icon {
            width: 44px; height: 44px;
            background: linear-gradient(135deg, var(--accent), var(--accent3));
            border-radius: .75rem;
            display: flex; align-items: center; justify-content: center;
            font-size: 1.3rem;
            margin-bottom: .75rem;
        }
        .sidebar-brand h2 {
            font-size: 1rem; font-weight: 800;
            background: linear-gradient(135deg, #a78bfa, #c084fc);
            -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text;
        }
        .sidebar-brand p { font-size: .72rem; color: var(--text-muted); margin-top: .15rem; }
        .sidebar-nav { padding: 1rem 0; flex: 1; }
        .nav-item {
            padding: .65rem 1.5rem;
            display: flex; align-items: center; gap: .6rem;
            color: var(--text-dim); font-size: .875rem; font-weight: 500;
            cursor: pointer; transition: all .2s;
            text-decoration: none;
        }
        .nav-item:hover { color: var(--text); background: rgba(255,255,255,.03); }
        .nav-item.active { color: var(--accent2); background: rgba(124,111,247,.1); border-right: 2px solid var(--accent); }
        .sidebar-footer { padding: 1rem 1.5rem; border-top: 1px solid var(--card-border); }
        .logout-btn {
            display: flex; align-items: center; gap: .5rem;
            color: var(--text-muted); font-size: .82rem; text-decoration: none;
            transition: color .2s;
        }
        .logout-btn:hover { color: var(--danger); }

        /* Main */
        .main { flex: 1; display: flex; flex-direction: column; overflow: hidden; }
        .topbar {
            padding: 1rem 2rem;
            background: var(--sidebar);
            border-bottom: 1px solid var(--card-border);
            display: flex; justify-content: space-between; align-items: center;
        }
        .topbar h1 { font-size: 1.05rem; font-weight: 700; }
        .topbar-right { display: flex; align-items: center; gap: 1rem; }
        .badge {
            padding: .3rem .75rem; border-radius: 999px;
            font-size: .72rem; font-weight: 700;
            background: rgba(124,111,247,.15);
            border: 1px solid rgba(124,111,247,.2);
            color: var(--accent2);
        }
        .content { flex: 1; padding: 2rem; overflow-y: auto; }

        /* Cards */
        .card {
            background: var(--card);
            border: 1px solid var(--card-border);
            border-radius: 1rem;
            padding: 1.5rem;
            backdrop-filter: blur(8px);
        }
        .grid-3 { display: grid; grid-template-columns: repeat(3, 1fr); gap: 1rem; margin-bottom: 1.5rem; }
        .stat-card {
            background: var(--card);
            border: 1px solid var(--card-border);
            border-radius: 1rem;
            padding: 1.25rem 1.5rem;
            position: relative; overflow: hidden;
        }
        .stat-card::before {
            content: '';
            position: absolute; top: 0; left: 0; right: 0; height: 2px;
            background: linear-gradient(90deg, var(--accent), var(--accent3));
        }
        .stat-label { font-size: .75rem; color: var(--text-dim); font-weight: 600; text-transform: uppercase; letter-spacing: .05em; margin-bottom: .5rem; }
        .stat-value { font-size: 2rem; font-weight: 800; background: linear-gradient(135deg, #e2d9ff, var(--accent2)); -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text; }
        .stat-sub { font-size: .78rem; color: var(--text-muted); margin-top: .25rem; }

        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 1.25rem; margin-bottom: 1.5rem; }
        .section-title {
            font-size: .72rem; color: var(--text-dim); font-weight: 700;
            text-transform: uppercase; letter-spacing: .08em; margin-bottom: 1.25rem;
            display: flex; justify-content: space-between; align-items: center;
        }

        /* 차트 바 */
        .bar-item { margin-bottom: .9rem; }
        .bar-label { display: flex; justify-content: space-between; align-items: center; margin-bottom: .35rem; font-size: .85rem; font-weight: 500; }
        .bar-label-name { display: flex; align-items: center; gap: .4rem; }
        .bar-cnt { font-size: .8rem; color: var(--text-dim); }
        .bar-track { height: 8px; background: rgba(255,255,255,.06); border-radius: 999px; overflow: hidden; }
        .bar-fill { height: 100%; border-radius: 999px; background: linear-gradient(90deg, var(--accent), var(--accent3)); transition: width .8s ease; }

        /* 별점 */
        .rating-display { display: flex; align-items: baseline; gap: .5rem; margin-bottom: 1.25rem; }
        .rating-big { font-size: 2.5rem; font-weight: 800; background: linear-gradient(135deg, #fbbf24, #f59e0b); -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text; }
        .rating-max { color: var(--text-muted); font-size: .85rem; }
        .star-bar-item { display: flex; align-items: center; gap: .75rem; margin-bottom: .6rem; font-size: .82rem; }
        .star-bar-label { width: 60px; color: var(--text-dim); }
        .star-bar-track { flex: 1; height: 6px; background: rgba(255,255,255,.06); border-radius: 999px; overflow: hidden; }
        .star-bar-fill { height: 100%; border-radius: 999px; background: linear-gradient(90deg, #fbbf24, #f59e0b); }
        .star-bar-cnt { width: 30px; text-align: right; color: var(--text-dim); }

        /* 일별 차트 */
        .daily-chart { display: flex; align-items: flex-end; gap: .4rem; height: 100px; margin-top: .5rem; }
        .daily-bar-wrap { flex: 1; display: flex; flex-direction: column; align-items: center; gap: .3rem; }
        .daily-bar { width: 100%; background: linear-gradient(180deg, var(--accent), var(--accent3)); border-radius: .25rem .25rem 0 0; min-height: 2px; transition: height .6s ease; position: relative; }
        .daily-bar:hover::after { content: attr(data-val); position: absolute; top: -22px; left: 50%; transform: translateX(-50%); background: rgba(0,0,0,.8); color: #fff; padding: .15rem .4rem; border-radius: .25rem; font-size: .7rem; white-space: nowrap; }
        .daily-date { font-size: .6rem; color: var(--text-muted); writing-mode: vertical-rl; text-orientation: mixed; }

        /* 테이블 */
        .tbl-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: .83rem; }
        th { text-align: left; padding: .65rem 1rem; color: var(--text-dim); font-size: .72rem; text-transform: uppercase; letter-spacing: .05em; font-weight: 600; border-bottom: 1px solid var(--card-border); white-space: nowrap; }
        td { padding: .65rem 1rem; border-bottom: 1px solid rgba(255,255,255,.04); vertical-align: top; }
        tr:hover td { background: rgba(255,255,255,.02); }
        .tag { display: inline-block; padding: .2rem .5rem; border-radius: .35rem; font-size: .72rem; font-weight: 600; }
        .tag-src { background: rgba(124,111,247,.12); color: #a78bfa; border: 1px solid rgba(124,111,247,.2); margin: 1px; }
        .tag-star { background: rgba(251,191,36,.1); color: #fbbf24; border: 1px solid rgba(251,191,36,.2); }
        .td-comment { max-width: 250px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--text-dim); font-size: .8rem; }
        .td-date { color: var(--text-muted); font-size: .78rem; white-space: nowrap; }
        .td-ip { color: var(--text-muted); font-size: .78rem; font-family: monospace; }
        .delete-btn {
            background: rgba(239,68,68,.08); border: 1px solid rgba(239,68,68,.15);
            color: #f87171; border-radius: .35rem; padding: .25rem .5rem;
            font-size: .72rem; cursor: pointer; font-family: inherit; transition: all .2s;
        }
        .delete-btn:hover { background: rgba(239,68,68,.18); }

        /* 페이지네이션 탭 */
        .tab-group { display: flex; gap: .5rem; margin-bottom: 1.5rem; }
        .tab-btn {
            padding: .45rem 1rem; border-radius: .5rem; border: 1px solid var(--card-border);
            background: transparent; color: var(--text-dim); font-family: inherit; font-size: .83rem;
            font-weight: 600; cursor: pointer; transition: all .2s;
        }
        .tab-btn.active { background: rgba(124,111,247,.15); border-color: rgba(124,111,247,.3); color: var(--accent2); }

        /* Comments */
        .comment-item { padding: 1rem; border-bottom: 1px solid var(--card-border); }
        .comment-item:last-child { border-bottom: none; }
        .comment-meta { display: flex; gap: .75rem; align-items: center; margin-bottom: .4rem; }
        .comment-text { font-size: .88rem; color: var(--text-dim); line-height: 1.6; }

        /* 모바일 */
        @media (max-width: 900px) {
            .sidebar { display: none; }
            .grid-3 { grid-template-columns: 1fr 1fr; }
            .grid-2 { grid-template-columns: 1fr; }
        }
        @media (max-width: 500px) {
            .grid-3 { grid-template-columns: 1fr; }
            .content { padding: 1rem; }
        }

        ::-webkit-scrollbar { width: 5px; height: 5px; }
        ::-webkit-scrollbar-thumb { background: rgba(255,255,255,.08); border-radius: 10px; }
    </style>
</head>
<body>

<!-- Sidebar -->
<div class="sidebar">
    <div class="sidebar-brand">
        <div class="brand-icon">📊</div>
        <h2>POLL Admin</h2>
        <p>응답 관리 대시보드</p>
    </div>
    <nav class="sidebar-nav">
        <a href="#overview" class="nav-item active">📈 &nbsp;개요</a>
        <a href="#responses" class="nav-item">📋 &nbsp;응답 목록</a>
        <a href="#comments" class="nav-item">💬 &nbsp;의견 목록</a>
    </nav>
    <div class="sidebar-footer">
        <a href="?logout" class="logout-btn" onclick="return confirm('로그아웃 하시겠습니까?')">🚪 로그아웃</a>
    </div>
</div>

<!-- Main -->
<div class="main">
    <div class="topbar">
        <h1>대시보드 개요</h1>
        <div class="topbar-right">
            <span class="badge">총 <?= number_format($total ?? 0) ?>건</span>
            <a href="index.php" target="_blank" style="color:var(--text-dim);font-size:.82rem;text-decoration:none">설문 보기 →</a>
        </div>
    </div>
    <div class="content">

<?php if (!$db_ok): ?>
    <div style="background:rgba(239,68,68,.1);border:1px solid rgba(239,68,68,.2);border-radius:.75rem;padding:1.25rem;color:#f87171">
        ❌ DB 연결 오류: <?= htmlspecialchars($db_error) ?><br>
        <small>먼저 <a href="setup.php" style="color:#f87171">setup.php</a> 를 실행하세요.</small>
    </div>
<?php else: ?>

    <!-- 통계 카드 -->
    <div class="grid-3" id="overview">
        <div class="stat-card">
            <div class="stat-label">총 응답 수</div>
            <div class="stat-value"><?= $total ?></div>
            <div class="stat-sub">누적 응답 건수</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">평균 만족도</div>
            <div class="stat-value"><?= $q2_avg ? number_format($q2_avg, 1) : '-' ?></div>
            <div class="stat-sub">/ 5점 만점</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">의견 수</div>
            <div class="stat-value"><?= count($comments) ?></div>
            <div class="stat-sub">작성된 주관식 답변</div>
        </div>
    </div>

    <!-- 차트 행 -->
    <div class="grid-2">
        <!-- Q1 유입경로 -->
        <div class="card">
            <div class="section-title">Q1 유입 경로</div>
            <?php
            $q1_icons = ['검색엔진'=>'🔍', '지인추천'=>'👥', 'SNS'=>'📱', '광고'=>'📣'];
            $q1_max = max(1, max(array_values($q1_data) ?: [1]));
            foreach ($q1_all as $src):
                $cnt = $q1_data[$src] ?? 0;
                $pct = $total > 0 ? round($cnt / $total * 100) : 0;
            ?>
            <div class="bar-item">
                <div class="bar-label">
                    <span class="bar-label-name"><?= $q1_icons[$src] ?> <?= $src ?></span>
                    <span class="bar-cnt"><?= $cnt ?>건 (<?= $pct ?>%)</span>
                </div>
                <div class="bar-track">
                    <div class="bar-fill" style="width:<?= $q1_max > 0 ? round($cnt/$q1_max*100) : 0 ?>%"></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Q2 만족도 -->
        <div class="card">
            <div class="section-title">Q2 만족도 분포</div>
            <div class="rating-display">
                <span class="rating-big"><?= $q2_avg ? number_format($q2_avg, 1) : '-' ?></span>
                <span class="rating-max">/ 5.0</span>
                <span style="font-size:1.3rem;margin-left:.25rem"><?php
                    $avg = floatval($q2_avg);
                    if ($avg >= 4.5) echo '😄';
                    elseif ($avg >= 3.5) echo '🙂';
                    elseif ($avg >= 2.5) echo '😐';
                    else echo '😞';
                ?></span>
            </div>
            <?php
            $q2_max_cnt = max(1, max(array_values($q2_data) ?: [1]));
            $q2_total = array_sum($q2_data);
            for ($i = 5; $i >= 1; $i--):
                $cnt = $q2_data[$i] ?? 0;
            ?>
            <div class="star-bar-item">
                <span class="star-bar-label"><?= str_repeat('⭐', $i) ?></span>
                <div class="star-bar-track">
                    <div class="star-bar-fill" style="width:<?= $q2_total > 0 ? round($cnt/$q2_total*100) : 0 ?>%"></div>
                </div>
                <span class="star-bar-cnt"><?= $cnt ?></span>
            </div>
            <?php endfor; ?>
        </div>
    </div>

    <!-- 일별 응답 추이 -->
    <div class="card" style="margin-bottom:1.5rem">
        <div class="section-title">최근 14일 응답 추이</div>
        <?php if (count($daily) > 0):
            $max_daily = max(array_column($daily, 'cnt'));
        ?>
        <div class="daily-chart">
            <?php foreach ($daily as $d):
                $h = $max_daily > 0 ? round($d['cnt'] / $max_daily * 90) : 0;
                $label = substr($d['day'], 5); // MM-DD
            ?>
            <div class="daily-bar-wrap">
                <div class="daily-bar" style="height:<?= $h ?>px" data-val="<?= $d['cnt'] ?>건"></div>
                <span class="daily-date"><?= $label ?></span>
            </div>
            <?php endforeach; ?>
        </div>
        <?php else: ?>
        <div style="text-align:center;color:var(--text-muted);padding:2rem;font-size:.85rem">아직 데이터가 없습니다</div>
        <?php endif; ?>
    </div>

    <!-- 탭 -->
    <div class="tab-group">
        <button class="tab-btn active" onclick="showTab('tab-responses', this)">📋 전체 응답</button>
        <button class="tab-btn" onclick="showTab('tab-comments', this)">💬 의견 모아보기</button>
    </div>

    <!-- 응답 목록 -->
    <div id="tab-responses" class="card" style="margin-bottom:1.5rem" id="responses">
        <div class="section-title">응답 목록 (최근 100건)</div>
        <div class="tbl-wrap">
            <table>
                <thead><tr>
                    <th>#</th>
                    <th>일시</th>
                    <th>IP</th>
                    <th>Q1 유입경로</th>
                    <th>Q2 만족도</th>
                    <th>Q3 의견</th>
                    <th></th>
                </tr></thead>
                <tbody>
                <?php if (count($recent) === 0): ?>
                    <tr><td colspan="7" style="text-align:center;color:var(--text-muted);padding:2rem">응답이 없습니다</td></tr>
                <?php else: ?>
                    <?php foreach ($recent as $row): ?>
                    <tr>
                        <td style="color:var(--text-muted)"><?= $row['id'] ?></td>
                        <td class="td-date"><?= $row['created_at'] ?></td>
                        <td class="td-ip"><?= htmlspecialchars(substr($row['ip'], 0, 15)) ?></td>
                        <td><?php foreach (explode(', ', $row['sources'] ?? '') as $s) echo "<span class='tag tag-src'>$s</span>"; ?></td>
                        <td><span class="tag tag-star"><?= $row['rating'] ? '⭐ '.$row['rating'] : '-' ?></span></td>
                        <td class="td-comment" title="<?= htmlspecialchars($row['comment'] ?? '') ?>"><?= htmlspecialchars($row['comment'] ?? '—') ?></td>
                        <td>
                            <form method="POST" onsubmit="return confirm('이 응답을 삭제하시겠습니까?')">
                                <input type="hidden" name="delete_id" value="<?= $row['id'] ?>">
                                <button type="submit" class="delete-btn">삭제</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- 의견 목록 -->
    <div id="tab-comments" class="card" style="display:none;margin-bottom:1.5rem" id="comments">
        <div class="section-title">주관식 의견 (최근 50건)</div>
        <?php if (count($comments) === 0): ?>
            <div style="text-align:center;color:var(--text-muted);padding:2rem;font-size:.85rem">등록된 의견이 없습니다</div>
        <?php else: ?>
            <?php foreach ($comments as $c): ?>
            <div class="comment-item">
                <div class="comment-meta">
                    <span style="font-size:.72rem;color:var(--text-muted)">#<?= $c['id'] ?></span>
                    <span style="font-size:.72rem;color:var(--text-muted)"><?= $c['created_at'] ?></span>
                    <span style="font-size:.72rem;color:var(--text-muted);font-family:monospace"><?= htmlspecialchars(substr($c['ip'],0,15)) ?></span>
                </div>
                <div class="comment-text"><?= nl2br(htmlspecialchars($c['comment'])) ?></div>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

<?php endif; ?>

    </div><!-- .content -->
</div><!-- .main -->

<script>
function showTab(id, btn) {
    ['tab-responses','tab-comments'].forEach(t => {
        const el = document.getElementById(t);
        if (el) el.style.display = 'none';
    });
    const el = document.getElementById(id);
    if (el) el.style.display = 'block';
    document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
}

// smooth scroll for nav
document.querySelectorAll('.nav-item[href^="#"]').forEach(a => {
    a.addEventListener('click', e => {
        e.preventDefault();
        const target = document.querySelector(a.getAttribute('href'));
        if (target) target.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
});
</script>

</body>
</html>
