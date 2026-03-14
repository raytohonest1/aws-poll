<?php
// DB 접속 정보는 db_config.php에서 로드 (GitHub 제외 파일)
$cfg = file_exists(__DIR__ . '/db_config.php')
    ? require __DIR__ . '/db_config.php'
    : ['host'=>'localhost','user'=>'root','pass'=>'','name'=>''];
$db_host = $cfg['host'];
$db_user = $cfg['user'];
$db_pass = $cfg['pass'];

try {
    $pdo = new PDO("mysql:host=$db_host", $db_user, $db_pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die(json_encode(['error' => 'Connection failed: ' . $e->getMessage()]));
}

$action = $_GET['action'] ?? '';
$db_name = $_GET['db'] ?? '';
$table_name = $_GET['table'] ?? '';

if (isset($_GET['api'])) {
    header('Content-Type: application/json');
    try {
        // GET actions
        if ($action === 'list_dbs') {
            $stmt = $pdo->query("SHOW DATABASES");
            echo json_encode($stmt->fetchAll(PDO::FETCH_COLUMN));

        } elseif ($action === 'list_tables' && $db_name) {
            $pdo->query("USE `" . str_replace('`', '', $db_name) . "`");
            $stmt = $pdo->query("SHOW TABLE STATUS");
            echo json_encode($stmt->fetchAll());

        } elseif ($action === 'view_table' && $db_name && $table_name) {
            $pdo->query("USE `" . str_replace('`', '', $db_name) . "`");
            $stmt = $pdo->query("DESCRIBE `" . str_replace('`', '', $table_name) . "`");
            $structure = $stmt->fetchAll();
            $stmt = $pdo->query("SELECT * FROM `" . str_replace('`', '', $table_name) . "` LIMIT 100");
            $data = $stmt->fetchAll();
            echo json_encode(['structure' => $structure, 'data' => $data]);

        // POST actions
        } elseif ($action === 'create_table' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $body = json_decode(file_get_contents('php://input'), true);
            $db = str_replace('`', '', $body['db']);
            $tbl = str_replace('`', '', $body['table']);
            $cols = $body['columns']; // [{name, type, length, notNull, pk, ai}]
            
            $pdo->query("USE `$db`");
            $colDefs = [];
            $pkCols = [];
            foreach ($cols as $col) {
                $colName = str_replace('`', '', $col['name']);
                $type = preg_replace('/[^A-Za-z0-9_ (),]/', '', $col['type']);
                $len = isset($col['length']) && $col['length'] !== '' ? '(' . intval($col['length']) . ')' : '';
                $notNull = !empty($col['notNull']) ? 'NOT NULL' : 'NULL';
                $ai = !empty($col['ai']) ? 'AUTO_INCREMENT' : '';
                $colDefs[] = "`$colName` $type$len $notNull $ai";
                if (!empty($col['pk'])) $pkCols[] = "`$colName`";
            }
            if (!empty($pkCols)) {
                $colDefs[] = "PRIMARY KEY (" . implode(',', $pkCols) . ")";
            }
            $sql = "CREATE TABLE `$tbl` (" . implode(', ', $colDefs) . ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
            $pdo->exec($sql);
            echo json_encode(['success' => true, 'sql' => $sql]);

        } elseif ($action === 'add_column' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $body = json_decode(file_get_contents('php://input'), true);
            $db = str_replace('`', '', $body['db']);
            $tbl = str_replace('`', '', $body['table']);
            $col = $body['column'];
            $colName = str_replace('`', '', $col['name']);
            $type = preg_replace('/[^A-Za-z0-9_ (),]/', '', $col['type']);
            $len = isset($col['length']) && $col['length'] !== '' ? '(' . intval($col['length']) . ')' : '';
            $notNull = !empty($col['notNull']) ? 'NOT NULL' : 'NULL';
            $pdo->query("USE `$db`");
            $sql = "ALTER TABLE `$tbl` ADD COLUMN `$colName` $type$len $notNull";
            $pdo->exec($sql);
            echo json_encode(['success' => true, 'sql' => $sql]);
        }
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}
?>
<!DOCTYPE html>
<html lang="ko">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MariaDB Navigator</title>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;600;800&family=JetBrains+Mono&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg: #030712; --sidebar: #0f172a; --content: #020617;
            --accent: #6366f1; --success: #10b981; --danger: #ef4444;
            --text: #f8fafc; --text-dim: #94a3b8;
            --border: rgba(255,255,255,0.06); --card: rgba(30,41,59,0.5);
        }
        * { margin:0; padding:0; box-sizing:border-box; }
        body { font-family:'Outfit',sans-serif; background:var(--bg); color:var(--text); display:flex; height:100vh; overflow:hidden; }

        aside { width:280px; background:var(--sidebar); border-right:1px solid var(--border); display:flex; flex-direction:column; }
        .brand { padding:1.5rem; border-bottom:1px solid var(--border); }
        .brand h2 { font-size:1.1rem; font-weight:800; background:linear-gradient(to right,#818cf8,#c084fc); -webkit-background-clip:text; -webkit-text-fill-color:transparent; display:flex; align-items:center; gap:.5rem; }
        .db-list { flex:1; overflow-y:auto; padding:.5rem 0; }
        .nav-item { padding:.7rem 1.5rem; cursor:pointer; transition:all .2s; color:var(--text-dim); font-size:.9rem; display:flex; align-items:center; gap:.6rem; }
        .nav-item:hover { color:var(--text); background:rgba(255,255,255,.03); }
        .nav-item.active { color:var(--accent); background:rgba(99,102,241,.1); border-right:2px solid var(--accent); }

        main { flex:1; background:var(--content); display:flex; flex-direction:column; overflow:hidden; }
        header { padding:.8rem 1.5rem; background:var(--sidebar); border-bottom:1px solid var(--border); display:flex; justify-content:space-between; align-items:center; }
        .breadcrumb { color:var(--text-dim); font-size:.85rem; display:flex; align-items:center; gap:.4rem; }
        .breadcrumb span { color:var(--text); font-weight:600; }
        .header-actions { display:flex; gap:.5rem; }

        .btn { padding:.5rem 1rem; border-radius:.5rem; border:1px solid var(--border); background:transparent; color:var(--text); cursor:pointer; font-family:'Outfit',sans-serif; font-size:.85rem; transition:all .2s; display:flex; align-items:center; gap:.4rem; }
        .btn:hover { background:rgba(255,255,255,.05); }
        .btn-accent { background:rgba(99,102,241,.2); border-color:rgba(99,102,241,.4); color:#a5b4fc; }
        .btn-accent:hover { background:rgba(99,102,241,.3); }
        .btn-success { background:rgba(16,185,129,.15); border-color:rgba(16,185,129,.3); color:#6ee7b7; }
        .btn-success:hover { background:rgba(16,185,129,.25); }

        .viewer-container { flex:1; padding:1.5rem; overflow-y:auto; }
        .card { background:var(--card); border:1px solid var(--border); border-radius:.75rem; padding:1.25rem; margin-bottom:1.5rem; }
        .section-title { font-size:.75rem; color:var(--text-dim); text-transform:uppercase; letter-spacing:.1em; margin-bottom:1rem; display:flex; justify-content:space-between; align-items:center; }
        .data-table-wrapper { overflow-x:auto; border-radius:.4rem; border:1px solid var(--border); }
        table { width:100%; border-collapse:collapse; font-family:'JetBrains Mono',monospace; font-size:.8rem; }
        th { background:rgba(255,255,255,.02); text-align:left; padding:.75rem 1rem; color:var(--text-dim); font-weight:600; border-bottom:1px solid var(--border); }
        td { padding:.65rem 1rem; border-bottom:1px solid var(--border); }
        tr:hover { background:rgba(255,255,255,.01); }
        .tag { font-size:.7rem; padding:.2rem .5rem; border-radius:4px; background:rgba(99,102,241,.1); color:var(--accent); border:1px solid rgba(99,102,241,.2); }
        .tag-pk { background:rgba(251,191,36,.1); color:#fbbf24; border-color:rgba(251,191,36,.2); }
        .loading { display:flex; justify-content:center; align-items:center; height:80px; color:var(--accent); }
        .empty-state { text-align:center; padding:3rem; color:var(--text-dim); }

        /* Modal */
        .modal-overlay { display:none; position:fixed; inset:0; background:rgba(0,0,0,.7); backdrop-filter:blur(4px); z-index:100; justify-content:center; align-items:center; }
        .modal-overlay.open { display:flex; }
        .modal { background:#0f172a; border:1px solid var(--border); border-radius:1rem; padding:2rem; width:90%; max-width:600px; max-height:80vh; overflow-y:auto; }
        .modal h3 { font-size:1.1rem; margin-bottom:1.5rem; background:linear-gradient(to right,#818cf8,#c084fc); -webkit-background-clip:text; -webkit-text-fill-color:transparent; }
        .form-row { display:grid; grid-template-columns:1fr 1fr; gap:.75rem; margin-bottom:1rem; }
        .form-group { display:flex; flex-direction:column; gap:.4rem; }
        .form-group label { font-size:.75rem; color:var(--text-dim); text-transform:uppercase; letter-spacing:.05em; }
        input, select { background:rgba(255,255,255,.03); border:1px solid var(--border); border-radius:.4rem; padding:.6rem .8rem; color:var(--text); font-family:'Outfit',sans-serif; font-size:.9rem; width:100%; transition:border-color .2s; }
        input:focus, select:focus { outline:none; border-color:rgba(99,102,241,.5); }
        select option { background:#0f172a; }
        .checkbox-row { display:flex; align-items:center; gap:.5rem; margin-top:.5rem; }
        .checkbox-row input { width:auto; }
        .checkbox-row label { font-size:.85rem; color:var(--text-dim); text-transform:none; letter-spacing:0; }

        .col-fields { border:1px solid var(--border); border-radius:.5rem; overflow:hidden; margin-bottom:1rem; }
        .col-field-row { display:grid; grid-template-columns:1.5fr 1.2fr .7fr auto auto auto auto; gap:.5rem; padding:.6rem .75rem; align-items:center; border-bottom:1px solid var(--border); font-size:.8rem; background:rgba(255,255,255,.01); }
        .col-field-row:last-child { border-bottom:none; }
        .col-field-header { background:rgba(255,255,255,.02); color:var(--text-dim); font-size:.7rem; text-transform:uppercase; letter-spacing:.05em; }
        .col-field-row input { padding:.4rem .5rem; font-size:.8rem; }
        .ic-btn { background:none; border:none; color:var(--text-dim); cursor:pointer; padding:.2rem; border-radius:.25rem; transition:color .2s; }
        .ic-btn:hover { color:var(--danger); }

        .modal-footer { display:flex; justify-content:flex-end; gap:.75rem; margin-top:1.5rem; border-top:1px solid var(--border); padding-top:1.25rem; }
        .sql-preview { background:rgba(0,0,0,.3); border:1px solid var(--border); border-radius:.4rem; padding:.75rem; font-family:'JetBrains Mono',monospace; font-size:.75rem; color:#a5b4fc; margin-top:1rem; white-space:pre-wrap; display:none; }

        ::-webkit-scrollbar { width:5px; height:5px; }
        ::-webkit-scrollbar-thumb { background:var(--border); border-radius:10px; }
        ::-webkit-scrollbar-thumb:hover { background:var(--text-dim); }
    </style>
</head>
<body>
<aside>
    <div class="brand">
        <h2>
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
            DB Navigator
        </h2>
    </div>
    <div class="db-list" id="db-list"><div class="loading">Loading...</div></div>
</aside>

<main>
    <header>
        <div class="breadcrumb" id="breadcrumb">Databases / <span>선택 없음</span></div>
        <div class="header-actions">
            <button class="btn btn-accent" id="btn-create-table" onclick="openCreateTableModal()" style="display:none">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                새 테이블
            </button>
            <button class="btn btn-success" id="btn-add-col" onclick="openAddColModal()" style="display:none">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                컬럼 추가
            </button>
            <div style="color:#10b981; font-size:.8rem; display:flex; align-items:center; gap:.4rem;">
                <span style="width:7px;height:7px;background:#10b981;border-radius:50%;"></span> CONNECTED
            </div>
        </div>
    </header>
    <div class="viewer-container" id="viewer-content">
        <div class="empty-state">
            <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1" style="opacity:.2;margin-bottom:1rem;"><ellipse cx="12" cy="5" rx="9" ry="3"></ellipse><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"></path><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"></path></svg>
            <p>왼쪽에서 데이터베이스를 선택하세요</p>
        </div>
    </div>
</main>

<!-- Create Table Modal -->
<div class="modal-overlay" id="create-table-modal">
    <div class="modal">
        <h3>✨ 새 테이블 생성</h3>
        <div class="form-group" style="margin-bottom:1rem">
            <label>테이블 이름</label>
            <input type="text" id="new-table-name" placeholder="예: users">
        </div>
        <div class="section-title">
            컬럼 정의
            <button class="btn btn-accent" onclick="addColumnField()" style="padding:.3rem .7rem; font-size:.75rem;">+ 컬럼 추가</button>
        </div>
        <div class="col-fields">
            <div class="col-field-row col-field-header">
                <span>컬럼명</span><span>타입</span><span>길이</span><span>NN</span><span>PK</span><span>AI</span><span></span>
            </div>
            <div id="col-fields-body"></div>
        </div>
        <div class="sql-preview" id="create-sql-preview"></div>
        <div class="modal-footer">
            <button class="btn" onclick="closeModal('create-table-modal')">취소</button>
            <button class="btn btn-accent" onclick="submitCreateTable()">생성</button>
        </div>
    </div>
</div>

<!-- Add Column Modal -->
<div class="modal-overlay" id="add-col-modal">
    <div class="modal" style="max-width:420px">
        <h3>➕ 컬럼 추가</h3>
        <div class="form-group" style="margin-bottom:.75rem">
            <label>컬럼 이름</label>
            <input type="text" id="add-col-name" placeholder="예: email">
        </div>
        <div class="form-row">
            <div class="form-group">
                <label>데이터 타입</label>
                <select id="add-col-type">
                    <option>INT</option><option>BIGINT</option><option selected>VARCHAR</option>
                    <option>TEXT</option><option>LONGTEXT</option><option>TINYINT</option>
                    <option>FLOAT</option><option>DOUBLE</option><option>DECIMAL</option>
                    <option>DATE</option><option>DATETIME</option><option>TIMESTAMP</option><option>BOOLEAN</option>
                </select>
            </div>
            <div class="form-group">
                <label>길이</label>
                <input type="number" id="add-col-length" placeholder="예: 255" value="255">
            </div>
        </div>
        <div class="checkbox-row">
            <input type="checkbox" id="add-col-notnull">
            <label for="add-col-notnull">NOT NULL</label>
        </div>
        <div class="modal-footer">
            <button class="btn" onclick="closeModal('add-col-modal')">취소</button>
            <button class="btn btn-success" onclick="submitAddColumn()">추가</button>
        </div>
    </div>
</div>

<script>
const state = { currentDb: '', currentTable: '' };

async function api(action, params = {}, method = 'GET', body = null) {
    const query = new URLSearchParams({ api: 1, action, ...params }).toString();
    const opts = { method };
    if (body) { opts.headers = {'Content-Type':'application/json'}; opts.body = JSON.stringify(body); }
    const res = await fetch(`?${query}`, opts);
    const data = await res.json();
    if (!res.ok) throw new Error(data.error || 'API Error');
    return data;
}

async function loadDatabases() {
    try {
        const dbs = await api('list_dbs');
        const list = document.getElementById('db-list');
        list.innerHTML = dbs.map(db => `
            <div class="nav-item" id="db-${db}" onclick="selectDb('${db}')">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><ellipse cx="12" cy="5" rx="9" ry="3"></ellipse><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"></path><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"></path></svg>
                ${db}
            </div>`).join('');
    } catch(e) {
        document.getElementById('db-list').innerHTML = `<div class="nav-item" style="color:var(--danger)">오류: ${e.message}</div>`;
    }
}

async function selectDb(db) {
    state.currentDb = db; state.currentTable = '';
    document.querySelectorAll('.nav-item').forEach(el => el.classList.remove('active'));
    document.getElementById('db-' + db)?.classList.add('active');
    setBreadcrumb(db);
    document.getElementById('btn-create-table').style.display = 'flex';
    document.getElementById('btn-add-col').style.display = 'none';
    const content = document.getElementById('viewer-content');
    content.innerHTML = '<div class="loading">테이블 불러오는 중...</div>';
    try {
        const tables = await api('list_tables', { db });
        if (tables.length === 0) {
            content.innerHTML = '<div class="empty-state"><p>테이블이 없습니다. 새 테이블을 생성하세요.</p></div>';
            return;
        }
        content.innerHTML = `
            <h3 style="font-size:.8rem;color:var(--text-dim);text-transform:uppercase;letter-spacing:.1em;margin-bottom:1rem">${db} — Tables</h3>
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:.75rem">
                ${tables.map(t => `
                    <div class="card" style="cursor:pointer;margin:0;padding:1rem;transition:border-color .2s" onclick="selectTable('${t.Name}')"
                         onmouseover="this.style.borderColor='rgba(99,102,241,.4)'" onmouseout="this.style.borderColor=''">
                        <div style="font-weight:600;margin-bottom:.4rem;display:flex;align-items:center;gap:.4rem;font-size:.9rem">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#818cf8" stroke-width="2"><path d="M3 3h18v18H3zM3 9h18M9 3v18"/></svg>
                            ${t.Name}
                        </div>
                        <div style="font-size:.75rem;color:var(--text-dim)">${t.Rows ?? 0} Rows · ${t.Engine}</div>
                    </div>`).join('')}
            </div>`;
    } catch(e) {
        content.innerHTML = `<div class="card" style="color:var(--danger)">오류: ${e.message}</div>`;
    }
}

async function selectTable(table) {
    state.currentTable = table;
    setBreadcrumb(state.currentDb, table);
    document.getElementById('btn-add-col').style.display = 'flex';
    const content = document.getElementById('viewer-content');
    content.innerHTML = '<div class="loading">데이터 불러오는 중...</div>';
    try {
        const result = await api('view_table', { db: state.currentDb, table });
        let html = `
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1rem">
                <span style="font-size:.8rem;color:var(--text-dim);text-transform:uppercase;letter-spacing:.1em">${table}</span>
                <button class="btn" onclick="selectDb('${state.currentDb}')" style="font-size:.75rem;padding:.3rem .6rem">← 목록으로</button>
            </div>
            <div class="card">
                <div class="section-title">스키마 구조</div>
                <div class="data-table-wrapper"><table><thead><tr>
                    <th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th><th>Extra</th>
                </tr></thead><tbody>
                    ${result.structure.map(s => `<tr>
                        <td><span class="tag">${s.Field}</span></td>
                        <td>${s.Type}</td><td>${s.Null}</td>
                        <td>${s.Key === 'PRI' ? '<span class="tag tag-pk">🔑 PRI</span>' : s.Key || ''}</td>
                        <td>${s.Default !== null ? s.Default : '<i style="opacity:.3">NULL</i>'}</td>
                        <td style="color:var(--text-dim)">${s.Extra}</td>
                    </tr>`).join('')}
                </tbody></table></div>
            </div>
            <div class="card">
                <div class="section-title">데이터 (최대 100행)</div>
                <div class="data-table-wrapper"><table>
                    <thead><tr>${Object.keys(result.data[0] || {}).map(k => `<th>${k}</th>`).join('')}</tr></thead>
                    <tbody>
                        ${result.data.length === 0
                            ? '<tr><td colspan="100" style="text-align:center;padding:2rem;color:var(--text-dim)">데이터 없음</td></tr>'
                            : result.data.map(row => `<tr>${Object.values(row).map(v =>
                                `<td>${v === null ? '<i style="opacity:.3">NULL</i>' : String(v).length > 120 ? String(v).substring(0,120)+'…' : v}</td>`).join('')}</tr>`).join('')}
                    </tbody>
                </table></div>
            </div>`;
        content.innerHTML = html;
    } catch(e) {
        content.innerHTML = `<div class="card" style="color:var(--danger)">오류: ${e.message}</div>`;
    }
}

function setBreadcrumb(db, table) {
    let h = `Databases / <span>${db}</span>`;
    if (table) h += ` / <span>${table}</span>`;
    document.getElementById('breadcrumb').innerHTML = h;
}

// ----------- Create Table Modal -----------
let colCount = 0;
const TYPES = ['INT','BIGINT','VARCHAR','TEXT','LONGTEXT','TINYINT','FLOAT','DOUBLE','DECIMAL','DATE','DATETIME','TIMESTAMP','BOOLEAN'];

function openCreateTableModal() {
    colCount = 0;
    document.getElementById('new-table-name').value = '';
    document.getElementById('col-fields-body').innerHTML = '';
    document.getElementById('create-sql-preview').style.display = 'none';
    addColumnField(); // start with one row
    document.getElementById('create-table-modal').classList.add('open');
}

function addColumnField() {
    colCount++;
    const id = colCount;
    const typeOpts = TYPES.map(t => `<option ${t==='VARCHAR'?'selected':''}>${t}</option>`).join('');
    const row = document.createElement('div');
    row.className = 'col-field-row';
    row.id = `col-row-${id}`;
    row.innerHTML = `
        <input type="text" placeholder="컬럼명" id="col-name-${id}">
        <select id="col-type-${id}">${typeOpts}</select>
        <input type="number" placeholder="길이" id="col-len-${id}" value="255">
        <input type="checkbox" id="col-nn-${id}" title="NOT NULL">
        <input type="checkbox" id="col-pk-${id}" title="PRIMARY KEY">
        <input type="checkbox" id="col-ai-${id}" title="AUTO_INCREMENT">
        <button class="ic-btn" onclick="removeColRow(${id})">✕</button>`;
    document.getElementById('col-fields-body').appendChild(row);
}

function removeColRow(id) {
    document.getElementById(`col-row-${id}`)?.remove();
}

function getColRows() {
    return [...document.querySelectorAll('[id^="col-row-"]')].map(row => {
        const id = row.id.replace('col-row-','');
        return {
            name: document.getElementById(`col-name-${id}`)?.value,
            type: document.getElementById(`col-type-${id}`)?.value,
            length: document.getElementById(`col-len-${id}`)?.value,
            notNull: document.getElementById(`col-nn-${id}`)?.checked,
            pk: document.getElementById(`col-pk-${id}`)?.checked,
            ai: document.getElementById(`col-ai-${id}`)?.checked,
        };
    }).filter(c => c.name);
}

async function submitCreateTable() {
    const tbl = document.getElementById('new-table-name').value.trim();
    const columns = getColRows();
    if (!tbl || columns.length === 0) { alert('테이블 이름과 1개 이상의 컬럼이 필요합니다.'); return; }
    try {
        const res = await api('create_table', {}, 'POST', { db: state.currentDb, table: tbl, columns });
        const preview = document.getElementById('create-sql-preview');
        preview.style.display = 'block';
        preview.textContent = '✅ 생성 완료!\n' + res.sql;
        setTimeout(() => { closeModal('create-table-modal'); selectDb(state.currentDb); }, 1500);
    } catch(e) {
        alert('오류: ' + e.message);
    }
}

// ----------- Add Column Modal -----------
function openAddColModal() {
    if (!state.currentTable) { alert('테이블을 먼저 선택하세요.'); return; }
    document.getElementById('add-col-name').value = '';
    document.getElementById('add-col-length').value = '255';
    document.getElementById('add-col-notnull').checked = false;
    document.getElementById('add-col-modal').classList.add('open');
}

async function submitAddColumn() {
    const name = document.getElementById('add-col-name').value.trim();
    const type = document.getElementById('add-col-type').value;
    const length = document.getElementById('add-col-length').value;
    const notNull = document.getElementById('add-col-notnull').checked;
    if (!name) { alert('컬럼 이름을 입력하세요.'); return; }
    try {
        await api('add_column', {}, 'POST', { db: state.currentDb, table: state.currentTable, column: { name, type, length, notNull } });
        closeModal('add-col-modal');
        selectTable(state.currentTable);
    } catch(e) {
        alert('오류: ' + e.message);
    }
}

function closeModal(id) { document.getElementById(id).classList.remove('open'); }
document.querySelectorAll('.modal-overlay').forEach(m => m.addEventListener('click', e => { if(e.target === m) m.classList.remove('open'); }));

loadDatabases();
</script>
</body>
</html>
