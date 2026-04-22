<?php
require_once 'auth.php';

// Admin only
if (!isLoggedIn() || getUserRole() !== 'admin') {
    header("Location: index.php");
    exit();
}

// ── AJAX Data Endpoints ──
if (isset($_GET['api'])) {
    header('Content-Type: application/json');

    switch ($_GET['api']) {

        // Summary cards
        case 'summary':
            $year = $_GET['year'] ?? date('Y');
            $subject = $_GET['subject'] ?? '';

            $yearCond = " AND ser.created_at LIKE ?";
            $params = ["$year%"];

            if ($subject) {
                $yearCond .= " AND ser.subject_type = ?";
                $params[] = $subject;
            }

            // total evaluated
            $q = $pdo->prepare("SELECT COUNT(*) as cnt FROM student_exam_records ser WHERE marks_obtained IS NOT NULL $yearCond");
            $q->execute($params);
            $totalEvaluated = $q->fetch()['cnt'];

            // total pending
            $q = $pdo->prepare("SELECT COUNT(*) as cnt FROM student_exam_records ser WHERE marks_obtained IS NULL $yearCond");
            $q->execute($params);
            $totalPending = $q->fetch()['cnt'];

            // pass / fail / absent
            $q = $pdo->prepare("SELECT result_status, COUNT(*) as cnt FROM student_exam_records ser WHERE marks_obtained IS NOT NULL $yearCond GROUP BY result_status");
            $q->execute($params);
            $statusCounts = ['pass'=>0,'fail'=>0,'absent'=>0,'pending'=>0];
            while ($r = $q->fetch()) $statusCounts[$r['result_status']] = (int)$r['cnt'];

            // average marks
            $q = $pdo->prepare("SELECT ROUND(AVG(marks_obtained),2) as avg_marks FROM student_exam_records ser WHERE marks_obtained IS NOT NULL AND attendance='present' $yearCond");
            $q->execute($params);
            $avgMarks = $q->fetch()['avg_marks'] ?? 0;

            // total schools
            $q = $pdo->prepare("SELECT COUNT(DISTINCT s.school_id) as cnt FROM student_exam_records ser JOIN students s ON ser.student_id=s.student_id WHERE 1=1 $yearCond");
            $q->execute($params);
            $totalSchools = $q->fetch()['cnt'];

            echo json_encode([
                'totalEvaluated' => (int)$totalEvaluated,
                'totalPending' => (int)$totalPending,
                'pass' => $statusCounts['pass'],
                'fail' => $statusCounts['fail'],
                'absent' => $statusCounts['absent'],
                'avgMarks' => (float)$avgMarks,
                'totalSchools' => (int)$totalSchools,
                'passPercent' => ($statusCounts['pass']+$statusCounts['fail']) > 0 
                    ? round($statusCounts['pass']/($statusCounts['pass']+$statusCounts['fail'])*100, 1) : 0
            ]);
            exit();

        // Top students
        case 'top_students':
            $year    = $_GET['year'] ?? date('Y');
            $subject = $_GET['subject'] ?? '';
            $school  = $_GET['school'] ?? '';
            $limit   = (int)($_GET['limit'] ?? 20);

            $where = "ser.marks_obtained IS NOT NULL AND ser.attendance='present' AND ser.created_at LIKE ?";
            $params = ["$year%"];
            if ($subject) { $where .= " AND ser.subject_type=?"; $params[] = $subject; }
            if ($school)  { $where .= " AND sc.school_id=?";     $params[] = $school;  }

            $q = $pdo->prepare("
                SELECT ser.exam_roll_number, ser.marks_obtained, ser.max_marks, ser.subject_type, ser.result_status,
                       u.full_name, st.class, sc.school_name, sc.school_id,
                       ROUND(ser.marks_obtained/ser.max_marks*100,2) as percentage
                FROM student_exam_records ser
                JOIN students st ON ser.student_id=st.student_id
                JOIN users u ON st.user_id=u.user_id
                LEFT JOIN schools sc ON st.school_id=sc.school_id
                WHERE $where
                ORDER BY percentage DESC, ser.marks_obtained DESC
                LIMIT $limit
            ");
            $q->execute($params);
            echo json_encode($q->fetchAll());
            exit();

        // School-wise performance
        case 'school_performance':
            $year    = $_GET['year'] ?? date('Y');
            $subject = $_GET['subject'] ?? '';

            $where = "ser.marks_obtained IS NOT NULL AND ser.attendance='present' AND ser.created_at LIKE ?";
            $params = ["$year%"];
            if ($subject) { $where .= " AND ser.subject_type=?"; $params[] = $subject; }

            $q = $pdo->prepare("
                SELECT sc.school_id, sc.school_name, sc.district, sc.board_type,
                       COUNT(*) as total_students,
                       SUM(CASE WHEN ser.result_status='pass' THEN 1 ELSE 0 END) as pass_count,
                       SUM(CASE WHEN ser.result_status='fail' THEN 1 ELSE 0 END) as fail_count,
                       ROUND(AVG(ser.marks_obtained),2) as avg_marks,
                       MAX(ser.marks_obtained) as top_marks,
                       MIN(ser.marks_obtained) as low_marks,
                       ROUND(SUM(CASE WHEN ser.result_status='pass' THEN 1 ELSE 0 END)/COUNT(*)*100,1) as pass_percent
                FROM student_exam_records ser
                JOIN students st ON ser.student_id=st.student_id
                JOIN schools sc ON st.school_id=sc.school_id
                JOIN users u ON st.user_id=u.user_id
                WHERE $where
                GROUP BY sc.school_id
                ORDER BY avg_marks DESC
            ");
            $q->execute($params);
            echo json_encode($q->fetchAll());
            exit();

        // Subject-wise breakdown
        case 'subject_performance':
            $year = $_GET['year'] ?? date('Y');
            $params = ["$year%"];

            $q = $pdo->prepare("
                SELECT ser.subject_type,
                       COUNT(*) as total,
                       SUM(CASE WHEN ser.result_status='pass' THEN 1 ELSE 0 END) as pass_count,
                       SUM(CASE WHEN ser.result_status='fail' THEN 1 ELSE 0 END) as fail_count,
                       ROUND(AVG(ser.marks_obtained),2) as avg_marks,
                       MAX(ser.marks_obtained) as top_marks,
                       ROUND(SUM(CASE WHEN ser.result_status='pass' THEN 1 ELSE 0 END)/COUNT(*)*100,1) as pass_percent
                FROM student_exam_records ser
                WHERE ser.marks_obtained IS NOT NULL AND ser.attendance='present' AND ser.created_at LIKE ?
                GROUP BY ser.subject_type
                ORDER BY avg_marks DESC
            ");
            $q->execute($params);
            echo json_encode($q->fetchAll());
            exit();

        // Marks distribution
        case 'marks_distribution':
            $year    = $_GET['year'] ?? date('Y');
            $subject = $_GET['subject'] ?? '';

            $where = "ser.marks_obtained IS NOT NULL AND ser.attendance='present' AND ser.created_at LIKE ?";
            $params = ["$year%"];
            if ($subject) { $where .= " AND ser.subject_type=?"; $params[] = $subject; }

            $q = $pdo->prepare("
                SELECT 
                    SUM(CASE WHEN ser.marks_obtained >= 90 THEN 1 ELSE 0 END) as above_90,
                    SUM(CASE WHEN ser.marks_obtained >= 75 AND ser.marks_obtained < 90 THEN 1 ELSE 0 END) as range_75_89,
                    SUM(CASE WHEN ser.marks_obtained >= 60 AND ser.marks_obtained < 75 THEN 1 ELSE 0 END) as range_60_74,
                    SUM(CASE WHEN ser.marks_obtained >= 45 AND ser.marks_obtained < 60 THEN 1 ELSE 0 END) as range_45_59,
                    SUM(CASE WHEN ser.marks_obtained >= 35 AND ser.marks_obtained < 45 THEN 1 ELSE 0 END) as range_35_44,
                    SUM(CASE WHEN ser.marks_obtained < 35 THEN 1 ELSE 0 END) as below_35,
                    COUNT(*) as total
                FROM student_exam_records ser
                WHERE $where
            ");
            $q->execute($params);
            echo json_encode($q->fetch());
            exit();

        // Filter options – schools list
        case 'schools_list':
            $q = $pdo->query("SELECT school_id, school_name FROM schools WHERE status='active' ORDER BY school_name");
            echo json_encode($q->fetchAll());
            exit();

        // Available years
        case 'years_list':
            $q = $pdo->query("SELECT DISTINCT YEAR(created_at) as yr FROM student_exam_records ORDER BY yr DESC");
            echo json_encode($q->fetchAll());
            exit();
    }

    echo json_encode(['error' => 'Invalid API']);
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Exam Analytics - CSI Chennai</title>
    <link rel="stylesheet" href="css/dashboard.css">
    <link rel="stylesheet" href="css/analytics.css">
</head>
<body>
    <?php require_once 'navbar.php'; ?>

    <div class="main-content analytics-page">
        <!-- Page Header -->
        <div class="page-header">
            <h1>📊 Exam Analytics Dashboard</h1>
            <p>Comprehensive overview of exam results, school performance &amp; student rankings</p>
        </div>

        <!-- Filters Bar -->
        <div class="filters-bar">
            <div class="filter-group">
                <label>📅 Year</label>
                <select id="filterYear" onchange="refreshAll()">
                    <option value="<?php echo date('Y'); ?>"><?php echo date('Y'); ?></option>
                </select>
            </div>
            <div class="filter-group">
                <label>📚 Subject</label>
                <select id="filterSubject" onchange="refreshAll()">
                    <option value="">All Subjects</option>
                    <option value="CS">CS</option>
                    <option value="CA">CA</option>
                    <option value="CBSE_CS">CBSE CS</option>
                    <option value="IP">IP</option>
                </select>
            </div>
            <div class="filter-group">
                <label>🏫 School</label>
                <select id="filterSchool" onchange="refreshAll()">
                    <option value="">All Schools</option>
                </select>
            </div>
            <div class="filter-group">
                <label>🔢 Top N Students</label>
                <select id="filterLimit" onchange="refreshAll()">
                    <option value="10">Top 10</option>
                    <option value="20" selected>Top 20</option>
                    <option value="50">Top 50</option>
                    <option value="100">Top 100</option>
                </select>
            </div>
            <button class="btn-refresh" onclick="refreshAll()">🔄 Refresh</button>
        </div>

        <!-- Summary Cards -->
        <div class="summary-cards" id="summaryCards">
            <div class="summary-card card-blue">
                <div class="card-icon-wrap">📝</div>
                <div class="card-data">
                    <span class="card-value" id="totalEvaluated">—</span>
                    <span class="card-label">Evaluated</span>
                </div>
            </div>
            <div class="summary-card card-orange">
                <div class="card-icon-wrap">⏳</div>
                <div class="card-data">
                    <span class="card-value" id="totalPending">—</span>
                    <span class="card-label">Pending</span>
                </div>
            </div>
            <div class="summary-card card-green">
                <div class="card-icon-wrap">✅</div>
                <div class="card-data">
                    <span class="card-value" id="passCount">—</span>
                    <span class="card-label">Passed</span>
                </div>
            </div>
            <div class="summary-card card-red">
                <div class="card-icon-wrap">❌</div>
                <div class="card-data">
                    <span class="card-value" id="failCount">—</span>
                    <span class="card-label">Failed</span>
                </div>
            </div>
            <div class="summary-card card-purple">
                <div class="card-icon-wrap">📈</div>
                <div class="card-data">
                    <span class="card-value" id="avgMarks">—</span>
                    <span class="card-label">Avg Marks</span>
                </div>
            </div>
            <div class="summary-card card-teal">
                <div class="card-icon-wrap">🏫</div>
                <div class="card-data">
                    <span class="card-value" id="totalSchools">—</span>
                    <span class="card-label">Schools</span>
                </div>
            </div>
            <div class="summary-card card-cyan">
                <div class="card-icon-wrap">🎯</div>
                <div class="card-data">
                    <span class="card-value" id="passPercent">—</span>
                    <span class="card-label">Pass %</span>
                </div>
            </div>
        </div>

        <!-- Charts Row -->
        <div class="analytics-grid">
            <!-- Marks Distribution -->
            <div class="analytics-card">
                <h3>📊 Marks Distribution</h3>
                <div id="marksDistChart" class="chart-area"></div>
            </div>

            <!-- Subject Performance -->
            <div class="analytics-card">
                <h3>📚 Subject-wise Performance</h3>
                <div id="subjectTable" class="table-area"></div>
            </div>
        </div>

        <!-- School Performance Table -->
        <div class="analytics-card full-width">
            <h3>🏫 School-wise Performance Ranking</h3>
            <div id="schoolTable" class="table-area"></div>
        </div>

        <!-- Top Students -->
        <div class="analytics-card full-width">
            <div class="card-header-row">
                <h3>🏆 Top Students</h3>
            </div>
            <div id="topStudentsTable" class="table-area"></div>
        </div>
    </div>

    <script>
    // ── Helpers ──
    function qs(id) { return document.getElementById(id); }
    function filterParams() {
        const y = qs('filterYear').value;
        const s = qs('filterSubject').value;
        const sc = qs('filterSchool').value;
        const l = qs('filterLimit').value;
        let p = `year=${y}`;
        if (s) p += `&subject=${s}`;
        if (sc) p += `&school=${sc}`;
        p += `&limit=${l}`;
        return p;
    }

    async function apiFetch(endpoint, extra = '') {
        const params = filterParams();
        const r = await fetch(`?api=${endpoint}&${params}${extra ? '&'+extra : ''}`);
        return r.json();
    }

    // ── Load filter options ──
    async function loadFilters() {
        const [years, schools] = await Promise.all([
            fetch('?api=years_list').then(r => r.json()),
            fetch('?api=schools_list').then(r => r.json())
        ]);

        const ysel = qs('filterYear');
        ysel.innerHTML = '';
        if (years.length === 0) {
            ysel.innerHTML = `<option value="${new Date().getFullYear()}">${new Date().getFullYear()}</option>`;
        } else {
            years.forEach(y => {
                ysel.innerHTML += `<option value="${y.yr}">${y.yr}</option>`;
            });
        }

        const ssel = qs('filterSchool');
        ssel.innerHTML = '<option value="">All Schools</option>';
        schools.forEach(s => {
            ssel.innerHTML += `<option value="${s.school_id}">${s.school_name}</option>`;
        });
    }

    // ── Summary Cards ──
    async function loadSummary() {
        const d = await apiFetch('summary');
        qs('totalEvaluated').textContent = d.totalEvaluated;
        qs('totalPending').textContent = d.totalPending;
        qs('passCount').textContent = d.pass;
        qs('failCount').textContent = d.fail;
        qs('avgMarks').textContent = d.avgMarks;
        qs('totalSchools').textContent = d.totalSchools;
        qs('passPercent').textContent = d.passPercent + '%';
    }

    // ── Marks Distribution (pure CSS bar chart) ──
    async function loadMarksDistribution() {
        const d = await apiFetch('marks_distribution');
        if (!d || !d.total) {
            qs('marksDistChart').innerHTML = '<div class="empty">No data</div>';
            return;
        }
        const bands = [
            { label: '90–100', count: +d.above_90, color: '#28a745' },
            { label: '75–89',  count: +d.range_75_89, color: '#20c997' },
            { label: '60–74',  count: +d.range_60_74, color: '#17a2b8' },
            { label: '45–59',  count: +d.range_45_59, color: '#ffc107' },
            { label: '35–44',  count: +d.range_35_44, color: '#fd7e14' },
            { label: 'Below 35', count: +d.below_35, color: '#dc3545' }
        ];
        const max = Math.max(...bands.map(b => b.count), 1);
        let html = '<div class="bar-chart">';
        bands.forEach(b => {
            const pct = (b.count / max * 100).toFixed(1);
            html += `
                <div class="bar-row">
                    <span class="bar-label">${b.label}</span>
                    <div class="bar-track">
                        <div class="bar-fill" style="width:${pct}%;background:${b.color}"></div>
                    </div>
                    <span class="bar-value">${b.count}</span>
                </div>`;
        });
        html += '</div>';
        qs('marksDistChart').innerHTML = html;
    }

    // ── Subject Performance Table ──
    async function loadSubjectPerformance() {
        const data = await apiFetch('subject_performance');
        if (!data.length) { qs('subjectTable').innerHTML = '<div class="empty">No data</div>'; return; }
        let html = `<table class="data-table">
            <thead><tr><th>Subject</th><th>Total</th><th>Pass</th><th>Fail</th><th>Avg</th><th>Top</th><th>Pass %</th></tr></thead><tbody>`;
        data.forEach(r => {
            html += `<tr>
                <td><span class="subject-tag tag-${r.subject_type}">${r.subject_type}</span></td>
                <td>${r.total}</td>
                <td class="text-green">${r.pass_count}</td>
                <td class="text-red">${r.fail_count}</td>
                <td><strong>${r.avg_marks}</strong></td>
                <td>${r.top_marks}</td>
                <td>${buildMiniBar(r.pass_percent)}</td>
            </tr>`;
        });
        html += '</tbody></table>';
        qs('subjectTable').innerHTML = html;
    }

    // ── School Performance Table ──
    async function loadSchoolPerformance() {
        const data = await apiFetch('school_performance');
        if (!data.length) { qs('schoolTable').innerHTML = '<div class="empty">No school data</div>'; return; }
        let html = `<table class="data-table">
            <thead><tr>
                <th>#</th><th>School</th><th>District</th><th>Board</th>
                <th>Students</th><th>Pass</th><th>Fail</th><th>Avg Marks</th><th>Top</th><th>Low</th><th>Pass %</th>
            </tr></thead><tbody>`;
        data.forEach((r, i) => {
            const medal = i === 0 ? '🥇' : i === 1 ? '🥈' : i === 2 ? '🥉' : (i+1);
            html += `<tr class="${i < 3 ? 'highlight-row' : ''}">
                <td><strong>${medal}</strong></td>
                <td><strong>${r.school_name}</strong></td>
                <td>${r.district || '—'}</td>
                <td><span class="board-tag">${r.board_type}</span></td>
                <td>${r.total_students}</td>
                <td class="text-green">${r.pass_count}</td>
                <td class="text-red">${r.fail_count}</td>
                <td><strong>${r.avg_marks}</strong></td>
                <td>${r.top_marks}</td>
                <td>${r.low_marks}</td>
                <td>${buildMiniBar(r.pass_percent)}</td>
            </tr>`;
        });
        html += '</tbody></table>';
        qs('schoolTable').innerHTML = html;
    }

    // ── Top Students Table ──
    async function loadTopStudents() {
        const data = await apiFetch('top_students');
        if (!data.length) { qs('topStudentsTable').innerHTML = '<div class="empty">No data</div>'; return; }
        let html = `<table class="data-table">
            <thead><tr>
                <th>Rank</th><th>Roll No</th><th>Student Name</th><th>Class</th>
                <th>School</th><th>Subject</th><th>Marks</th><th>Percentage</th><th>Status</th>
            </tr></thead><tbody>`;
        data.forEach((r, i) => {
            const medal = i === 0 ? '🥇' : i === 1 ? '🥈' : i === 2 ? '🥉' : (i+1);
            html += `<tr class="${i < 3 ? 'highlight-row' : ''}">
                <td><strong>${medal}</strong></td>
                <td><strong>${r.exam_roll_number}</strong></td>
                <td>${r.full_name}</td>
                <td>${r.class}</td>
                <td>${r.school_name || '—'}</td>
                <td><span class="subject-tag tag-${r.subject_type}">${r.subject_type}</span></td>
                <td><strong>${r.marks_obtained}</strong> / ${r.max_marks}</td>
                <td><strong>${r.percentage}%</strong></td>
                <td><span class="status-pill status-${r.result_status}">${r.result_status.toUpperCase()}</span></td>
            </tr>`;
        });
        html += '</tbody></table>';
        qs('topStudentsTable').innerHTML = html;
    }

    // ── Mini bar helper ──
    function buildMiniBar(pct) {
        const color = pct >= 75 ? '#28a745' : pct >= 50 ? '#ffc107' : '#dc3545';
        return `<div class="mini-bar-wrap">
            <div class="mini-bar" style="width:${pct}%;background:${color}"></div>
            <span>${pct}%</span>
        </div>`;
    }

    // ── Refresh everything ──
    async function refreshAll() {
        await Promise.all([
            loadSummary(),
            loadMarksDistribution(),
            loadSubjectPerformance(),
            loadSchoolPerformance(),
            loadTopStudents()
        ]);
    }

    // ── Init ──
    (async () => {
        await loadFilters();
        refreshAll();
    })();
    </script>
</body>
</html>
