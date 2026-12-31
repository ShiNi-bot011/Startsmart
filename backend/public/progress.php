<?php
session_start();
include '../config/database.php';
include '../config/semester_lifecycle.php';

if (!isset($_SESSION['studentId'])) {
    header('Location: login.php');
    exit;
}

$studentId = (int) $_SESSION['studentId'];
$currentSemester = sem_syncStudentSemester($conn, $studentId);

$stuRes = mysqli_query($conn, "SELECT name, totalXp FROM students WHERE studentId = $studentId LIMIT 1");
$stu = mysqli_fetch_assoc($stuRes);
$totalXp = (int) ($stu['totalXp'] ?? 0);

// Fetch all subjects (both active and archived) grouped by semester
$semBranches = [];
$subRes = mysqli_query(
    $conn,
    "SELECT subjectId, subjectName, subjectCode, semesterNumber, isArchived
     FROM subjects
     WHERE studentId = $studentId
     ORDER BY semesterNumber DESC, sortOrder ASC, subjectId ASC"
);
while ($subRes && ($s = mysqli_fetch_assoc($subRes))) {
    $sem = (int) $s['semesterNumber'];
    $sid = (int) $s['subjectId'];
    if (!isset($semBranches[$sem])) {
        $semBranches[$sem] = [
            'semesterNumber' => $sem,
            'label' => sem_formatLabel($sem),
            'isCurrent' => ($sem === $currentSemester),
            'subjects' => [],
        ];
    }
    $semBranches[$sem]['subjects'][$sid] = [
        'subjectId' => $sid,
        'subjectName' => $s['subjectName'],
        'subjectCode' => $s['subjectCode'],
        'isArchived' => (bool) $s['isArchived'],
        'fruits' => [],
        'doneTasks' => 0,
    ];
}

// Fetch grown fruits from subject_fruits
$totalFruits = 0;
$fruitRes = mysqli_query(
    $conn,
    "SELECT sf.*, t.title AS taskTitle, s.semesterNumber
     FROM subject_fruits sf
     JOIN subjects s ON sf.subjectId = s.subjectId
     LEFT JOIN academic_tasks t ON sf.taskId = t.taskId
     WHERE sf.studentId = $studentId
     ORDER BY sf.createdAt ASC"
);
while ($fruitRes && ($f = mysqli_fetch_assoc($fruitRes))) {
    $sem = (int) $f['semesterNumber'];
    $sid = (int) $f['subjectId'];
    if (isset($semBranches[$sem]['subjects'][$sid])) {
        $semBranches[$sem]['subjects'][$sid]['fruits'][] = [
            'title' => $f['taskTitle'] ?: 'Focus Session',
            'note' => $f['note'] ?: '',
            'minutes' => (int) $f['sessionLengthMinutes'],
            'date' => substr($f['createdAt'], 0, 10),
        ];
        $totalFruits++;
    }
}

// Also count completed tasks per subject (each completed task grows a fruit if no session fruit exists yet)
$doneRes = mysqli_query(
    $conn,
    "SELECT t.taskId, t.title, t.subjectId, s.semesterNumber
     FROM academic_tasks t
     JOIN subjects s ON t.subjectId = s.subjectId
     WHERE t.studentId = $studentId AND (t.status = 'Completed' OR t.progress = 100)"
);
$doneTaskCount = 0;
while ($doneRes && ($dt = mysqli_fetch_assoc($doneRes))) {
    $doneTaskCount++;
    $sem = (int) $dt['semesterNumber'];
    $sid = (int) $dt['subjectId'];
    if (isset($semBranches[$sem]['subjects'][$sid])) {
        $semBranches[$sem]['subjects'][$sid]['doneTasks']++;
    }
}

// Tree level based on total XP (never goes down)
$treeLevel = intdiv($totalXp, 50) + 1;
$nextLevelXp = $treeLevel * 50;

// Achievements (US014)
$sessionCountRes = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM focus_sessions fs JOIN academic_tasks t ON fs.taskId = t.taskId WHERE t.studentId = $studentId");
$sessionCount = $sessionCountRes ? (int) mysqli_fetch_assoc($sessionCountRes)['cnt'] : 0;
$totalSubjectsCount = array_sum(array_map(fn($b) => count($b['subjects']), $semBranches));

// Build JSON payload of real fruits for the 3D Achievement Tree
$treeFruits = [];
$fruitIdx = 1;
foreach ($semBranches as $b) {
    foreach ($b['subjects'] as $sub) {
        $code = $sub['subjectCode'] ?: $sub['subjectName'];
        foreach ($sub['fruits'] as $fr) {
            $treeFruits[] = [
                'id' => 'f' . $fruitIdx,
                'num' => str_pad((string) $fruitIdx, 2, '0', STR_PAD_LEFT),
                'course' => $code,
                'semLabel' => $b['label'],
                'title' => $fr['title'],
                'minutes' => (int) $fr['minutes'],
                'date' => $fr['date'],
                'note' => $fr['note'] ?: 'Focused study session',
                'isArchived' => (bool) $sub['isArchived'],
            ];
            $fruitIdx++;
        }
    }
}

$achievements = [
    [
        'title' => 'First Fruit',
        'desc' => 'Complete your very first focus session wrap-up.',
        'how' => 'Finish 1 focus session',
        'unlocked' => ($sessionCount >= 1 || $totalFruits >= 1),
    ],
    [
        'title' => 'Steady Effort',
        'desc' => 'Complete 3 focus sessions across your semester.',
        'how' => 'Finish 3 focus sessions',
        'unlocked' => ($sessionCount >= 3 || $totalFruits >= 3),
    ],
    [
        'title' => 'Branch Builder',
        'desc' => 'Organize at least 3 subjects onto your semester branch.',
        'how' => 'Have 3+ subjects',
        'unlocked' => ($totalSubjectsCount >= 3),
    ],
    [
        'title' => 'Task Finisher',
        'desc' => 'Mark 5 academic tasks as 100% completed.',
        'how' => 'Complete 5 tasks',
        'unlocked' => ($doneTaskCount >= 5),
    ],
    [
        'title' => 'Forest Keeper',
        'desc' => 'Accumulate 100+ Experience Points (XP).',
        'how' => 'Reach 100 XP',
        'unlocked' => ($totalXp >= 100),
    ],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>My Forest &amp; Achievements - StartSmart</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <meta name="color-scheme" content="dark light">
    <script src="botanic_theme.js" defer></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/three.js/r128/three.min.js"></script>
    <style>
        .tree-3d-shell {
            position: relative;
            height: 480px;
            border-radius: 26px;
            overflow: hidden;
            border: 1px solid var(--glass-border-warm);
            background: radial-gradient(circle at 50% 42%, #0a1711 0%, #020403 78%);
            margin-bottom: 24px;
            box-shadow: var(--shadow);
        }
        body.mode-morning .tree-3d-shell {
            background: radial-gradient(circle at 50% 35%, #f4f8ee 0%, #cce0c6 75%, #b2cba8 100%);
        }
        #tree3dCanvas { width: 100%; height: 100%; cursor: grab; }
        #tree3dCanvas:active { cursor: grabbing; }
        .tree-3d-hud {
            position: absolute;
            top: 14px;
            left: 16px;
            right: 16px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            pointer-events: none;
            z-index: 4;
        }
        .tree-3d-hint {
            font-family: var(--serif);
            font-style: italic;
            font-size: 1rem;
            color: var(--text-secondary);
            background: var(--glass-bg);
            padding: 6px 14px;
            border-radius: 999px;
            border: 1px solid var(--glass-border);
            backdrop-filter: blur(14px);
        }
        .tree-3d-controls { display: flex; gap: 6px; pointer-events: auto; }
        .tree-3d-spec {
            position: absolute;
            right: 16px;
            bottom: 16px;
            width: 300px;
            max-width: calc(100% - 32px);
            background: var(--glass-strong);
            backdrop-filter: blur(22px);
            border: 1px solid var(--glass-border-warm);
            border-radius: 20px;
            padding: 16px 18px;
            z-index: 5;
            display: none;
            box-shadow: var(--shadow);
        }
        .tree-3d-spec.open { display: block; }
        .trunk-box {
            border-left: 5px solid var(--accent);
            padding-left: 20px;
            margin-top: 10px;
        }
        .semester-branch {
            position: relative;
            margin: 18px 0 24px;
            padding: 20px 22px;
            background: var(--sage-wash);
            border: 1px solid var(--glass-border);
            border-left: 4px solid var(--gold);
            border-radius: 18px;
        }
        .subject-subbranch {
            margin-top: 12px;
            padding: 15px 18px;
            background: var(--surface-item);
            border: 1px solid var(--border);
            border-left: 4px solid var(--accent);
            border-radius: 14px;
        }
        .fruit-chip {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: var(--gold-soft);
            border: 1px solid var(--glass-border-warm);
            color: var(--text);
            padding: 6px 12px;
            border-radius: 999px;
            font-size: 0.82rem;
            cursor: pointer;
            margin: 4px 6px 4px 0;
        }
        .fruit-chip:hover { border-color: var(--gold); transform: translateY(-1px); }
        .ach-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px; }
        .ach-card {
            padding: 18px;
            border-radius: 16px;
            border: 1px solid var(--border);
            background: var(--surface-item);
        }
        .ach-card.unlocked { background: var(--sage-soft); border-color: var(--accent); }
        .ach-card.locked { opacity: 0.65; }
    </style>
</head>
<body>
    <header class="navbar">
        <a class="brand" href="home.php">StartSmart</a>
        <nav>
            <a href="home.php">Home</a>
            <a href="calendar.php">Calendar</a>
            <a href="progress.php" class="active">My Forest</a>
            <a href="create_task.php">New Task</a>
            <a href="task_history.php">Task History</a>
            <a href="extension_sync.php">Extension Sync</a>
            <a href="profile.php">Profile</a>
            <a href="logout.php">Log Out</a>
        </nav>
    </header>

    <main class="container">
        <section class="hero">
            <h1>Your Whole Tree</h1>
            <p>Your trees grow with your effort. No wilted leaves, no broken streaks.</p>
        </section>

        <!-- Interactive 3D Bioluminescent Achievement Tree -->
        <section class="tree-3d-shell" aria-label="Interactive 3D Achievement Tree">
            <div class="tree-3d-hud">
                <span class="tree-3d-hint">Drag to orbit · Click any glowing lantern fruit to inspect</span>
                <div class="tree-3d-controls">
                    <button type="button" class="btn-ghost btn-small" id="t3dZoomIn">+</button>
                    <button type="button" class="btn-ghost btn-small" id="t3dZoomOut">−</button>
                    <button type="button" class="btn-ghost btn-small" id="t3dReset">Reset</button>
                </div>
            </div>
            <div id="tree3dCanvas"></div>
            <div class="tree-3d-spec" id="tree3dSpec">
                <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:8px;">
                    <div>
                        <div class="note" id="t3dSpecMeta" style="font-family:var(--mono); font-size:0.68rem; color:var(--gold); text-transform:uppercase;"></div>
                        <h3 id="t3dSpecTitle" style="margin:4px 0 6px;"></h3>
                    </div>
                    <button type="button" class="btn-ghost btn-small" onclick="document.getElementById('tree3dSpec').classList.remove('open')">✕</button>
                </div>
                <p id="t3dSpecNote" class="note" style="margin:0;"></p>
            </div>
        </section>

        <!-- Trunk Summary -->
        <section class="stats-grid">
            <div class="stat-card highlight">
                <div class="stat-number">Lv. <?php echo $treeLevel; ?></div>
                <div class="stat-label">Whole Tree Level</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $totalXp; ?> XP</div>
                <div class="stat-label">Total XP (Next Lv: <?php echo $nextLevelXp; ?>)</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $totalFruits; ?> 🍎</div>
                <div class="stat-label">Session Fruits Grown</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $doneTaskCount; ?></div>
                <div class="stat-label">Completed Tasks</div>
            </div>
        </section>

        <!-- Whole Tree: Trunk -> Semester Branches -> Subject Sub-branches -> Fruits -->
        <section class="card">
            <h2>Whole Tree Structure (Semester → Subject Branches)</h2>
            <p class="note">Tap any fruit to inspect what you accomplished and how long you focused.</p>

            <div id="fruitInspector" class="alert alert-info" style="display:none;"></div>

            <?php if (empty($semBranches)): ?>
                <p class="empty">No branches yet. Add subjects and start a focus session to grow your first fruit!</p>
            <?php else: ?>
                <div class="trunk-box">
                    <?php foreach ($semBranches as $branch): ?>
                        <div class="semester-branch">
                            <div class="section-head" style="margin-bottom:8px;">
                                <h3 style="margin:0;">
                                    Branch: <?php echo htmlspecialchars($branch['label']); ?>
                                    <?php if ($branch['isCurrent']): ?>
                                        <span class="badge" style="margin-left:6px;">Active Semester</span>
                                    <?php else: ?>
                                        <span class="badge badge-major-project" style="margin-left:6px;">Archived</span>
                                    <?php endif; ?>
                                </h3>
                            </div>

                            <?php foreach ($branch['subjects'] as $sub): ?>
                                <div class="subject-subbranch">
                                    <div class="section-head" style="margin-bottom:8px;">
                                        <strong>
                                            <?php echo htmlspecialchars(trim(($sub['subjectCode'] ? $sub['subjectCode'] . ' · ' : '') . $sub['subjectName'])); ?>
                                        </strong>
                                        <span class="note">
                                            <?php echo count($sub['fruits']); ?> fruit(s) · <?php echo (int) $sub['doneTasks']; ?> task(s) done
                                        </span>
                                    </div>

                                    <?php if (empty($sub['fruits']) && $sub['doneTasks'] === 0): ?>
                                        <span class="note">Empty branch — <a href="home.php">pick a task</a> to grow your first fruit.</span>
                                    <?php else: ?>
                                        <div>
                                            <?php foreach ($sub['fruits'] as $fr): ?>
                                                <button type="button" class="fruit-chip"
                                                        onclick="showFruit('<?php echo htmlspecialchars(addslashes($fr['title'])); ?>', '<?php echo htmlspecialchars(addslashes($fr['note'] ?: 'Focused study session')); ?>', <?php echo (int) $fr['minutes']; ?>, '<?php echo htmlspecialchars($fr['date']); ?>')">
                                                    🍎 <?php echo (int) $fr['minutes']; ?>m
                                                </button>
                                            <?php endforeach; ?>
                                            <?php for ($d = 0; $d < max(0, $sub['doneTasks'] - count($sub['fruits'])); $d++): ?>
                                                <span class="fruit-chip" title="Completed task milestone">🍏 Done</span>
                                            <?php endfor; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <!-- Achievements -->
        <section class="card">
            <h2>Achievements</h2>
            <div class="ach-grid">
                <?php foreach ($achievements as $ach): ?>
                    <div class="ach-card <?php echo $ach['unlocked'] ? 'unlocked' : 'locked'; ?>">
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
                            <strong><?php echo htmlspecialchars($ach['title']); ?></strong>
                            <span class="badge"><?php echo $ach['unlocked'] ? 'Unlocked' : 'Locked'; ?></span>
                        </div>
                        <p class="note" style="margin:0 0 6px;"><?php echo htmlspecialchars($ach['desc']); ?></p>
                        <?php if (!$ach['unlocked']): ?>
                            <small class="note">How to unlock: <?php echo htmlspecialchars($ach['how']); ?></small>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    </main>

    <script>
        function showFruit(title, note, mins, date) {
            var box = document.getElementById('fruitInspector');
            box.style.display = 'block';
            box.innerHTML = '<strong>🍎 ' + title + '</strong> (' + mins + ' min · ' + date + ')<br>' + note;
        }

        // Live 3D Bioluminescent Achievement Tree (Three.js)
        (function () {
            const container = document.getElementById('tree3dCanvas');
            if (!container || typeof THREE === 'undefined') return;
            const realFruits = <?php echo json_encode($treeFruits, JSON_UNESCAPED_SLASHES); ?>;
            const fruitsData = realFruits.length > 0 ? realFruits : [
                { id: 'seed1', num: '01', course: 'StartSmart', semLabel: 'Active Semester', title: 'First Focus Seed', minutes: 2, date: 'Today', note: 'Complete a 2-minute focus session to harvest your first glowing fruit.' }
            ];

            const w = container.clientWidth || 800;
            const h = container.clientHeight || 480;
            const scene = new THREE.Scene();
            const camera = new THREE.PerspectiveCamera(42, w / h, 0.1, 100);
            const renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true });
            renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
            renderer.setSize(w, h);
            container.appendChild(renderer.domElement);

            const hemi = new THREE.HemisphereLight(0xcce6ff, 0x090d0a, 0.7);
            scene.add(hemi);
            const key = new THREE.DirectionalLight(0xffefc2, 1.1);
            key.position.set(5, 10, 7);
            scene.add(key);
            const glowLight = new THREE.PointLight(0xffdfa0, 1.3, 12);
            glowLight.position.set(0, 3.8, 0.6);
            scene.add(glowLight);

            const root = new THREE.Group();
            scene.add(root);

            function makeGlowTex(hex) {
                const c = document.createElement('canvas'); c.width = 64; c.height = 64;
                const ctx = c.getContext('2d');
                const g = ctx.createRadialGradient(32, 32, 1, 32, 32, 30);
                g.addColorStop(0, '#ffffff'); g.addColorStop(0.28, hex); g.addColorStop(1, 'rgba(0,0,0,0)');
                ctx.fillStyle = g; ctx.fillRect(0, 0, 64, 64);
                return new THREE.CanvasTexture(c);
            }

            function branch(pts, r0, r1, mat) {
                const curve = new THREE.CatmullRomCurve3(pts);
                const geom = new THREE.TubeGeometry(curve, 14, (r0 + r1) * 0.5, 8, false);
                return new THREE.Mesh(geom, mat);
            }

            const barkMat = new THREE.MeshStandardMaterial({ color: 0x7b6a56, roughness: 0.92 });
            root.add(branch([new THREE.Vector3(0, 0, 0), new THREE.Vector3(0.06, 1.4, -0.04), new THREE.Vector3(0.02, 2.8, 0.02)], 0.36, 0.2, barkMat));

            const boughs = [
                [new THREE.Vector3(0.02, 2.4, 0), new THREE.Vector3(1.1, 3.4, 0.45), new THREE.Vector3(2.1, 4.0, 0.6)],
                [new THREE.Vector3(-0.02, 2.6, 0), new THREE.Vector3(-1.1, 3.5, -0.3), new THREE.Vector3(-2.1, 4.2, -0.5)],
                [new THREE.Vector3(0.04, 2.75, 0), new THREE.Vector3(0.35, 3.9, -0.55), new THREE.Vector3(0.75, 4.8, -0.9)],
                [new THREE.Vector3(-0.04, 1.9, 0.05), new THREE.Vector3(-1.0, 2.4, 0.7), new THREE.Vector3(-1.9, 2.8, 1.0)]
            ];
            const anchors = [];
            boughs.forEach(pts => {
                root.add(branch(pts, 0.16, 0.07, barkMat));
                anchors.push(pts[2]);
            });

            // Starlight / foliage blossom canopy
            const bCount = 260;
            const bPos = new Float32Array(bCount * 3);
            for (let i = 0; i < bCount; i++) {
                const a = anchors[i % anchors.length];
                bPos[i * 3] = a.x + (Math.random() - 0.5) * 2.4;
                bPos[i * 3 + 1] = a.y + (Math.random() - 0.35) * 1.7;
                bPos[i * 3 + 2] = a.z + (Math.random() - 0.5) * 2.4;
            }
            const bGeom = new THREE.BufferGeometry();
            bGeom.setAttribute('position', new THREE.BufferAttribute(bPos, 3));
            const blossomMat = new THREE.PointsMaterial({
                map: makeGlowTex('#c4f5ec'), size: 0.34, transparent: true, opacity: 0.9,
                blending: THREE.AdditiveBlending, depthWrite: false
            });
            root.add(new THREE.Points(bGeom, blossomMat));

            // Glowing lantern fruits
            const fruitHits = [];
            const fruitEntries = [];
            fruitsData.forEach((f, idx) => {
                const anc = anchors[idx % anchors.length];
                const g = new THREE.Group();
                const angle = idx * 1.7;
                g.position.set(anc.x + Math.cos(angle) * 0.55, anc.y - 0.35 - (idx % 3) * 0.15, anc.z + Math.sin(angle) * 0.55);

                const body = new THREE.Mesh(
                    new THREE.SphereGeometry(0.18, 14, 12),
                    new THREE.MeshStandardMaterial({ color: 0xf5b942, emissive: 0xffa010, emissiveIntensity: 0.7, roughness: 0.25 })
                );
                body.scale.set(0.95, 1.25, 0.95);
                g.add(body);

                const halo = new THREE.Sprite(new THREE.SpriteMaterial({
                    map: makeGlowTex('#ffd166'), transparent: true, opacity: 0.85,
                    blending: THREE.AdditiveBlending, depthWrite: false
                }));
                halo.scale.set(1.2, 1.35, 1);
                g.add(halo);

                const hit = new THREE.Mesh(new THREE.SphereGeometry(0.42, 8, 8), new THREE.MeshBasicMaterial({ visible: false }));
                hit.userData.fruit = f;
                g.add(hit);
                fruitHits.push(hit);
                fruitEntries.push({ g, baseY: g.position.y, phase: idx * 0.9 });
                root.add(g);
            });

            // Orbit & click
            let theta = 0.3, targetTheta = 0.3, phi = 1.28, targetPhi = 1.28, radius = 9.8, targetRadius = 9.8;
            let dragging = false, moved = false, lx = 0, ly = 0;
            const raycaster = new THREE.Raycaster(), pointer = new THREE.Vector2();

            renderer.domElement.addEventListener('pointerdown', e => { dragging = true; moved = false; lx = e.clientX; ly = e.clientY; });
            window.addEventListener('pointermove', e => {
                const r = renderer.domElement.getBoundingClientRect();
                pointer.x = ((e.clientX - r.left) / r.width) * 2 - 1;
                pointer.y = -((e.clientY - r.top) / r.height) * 2 + 1;
                if (dragging) {
                    const dx = e.clientX - lx, dy = e.clientY - ly;
                    if (Math.abs(dx) > 3 || Math.abs(dy) > 3) moved = true;
                    targetTheta -= dx * 0.008;
                    targetPhi = Math.max(0.55, Math.min(1.45, targetPhi - dy * 0.007));
                    lx = e.clientX; ly = e.clientY;
                }
            });
            window.addEventListener('pointerup', () => {
                if (dragging && !moved) {
                    raycaster.setFromCamera(pointer, camera);
                    const hits = raycaster.intersectObjects(fruitHits, false);
                    if (hits.length > 0) {
                        const f = hits[0].object.userData.fruit;
                        document.getElementById('t3dSpecMeta').textContent = `SPECIMEN #${f.num} · ${f.course} · ${f.semLabel}`;
                        document.getElementById('t3dSpecTitle').textContent = f.title;
                        document.getElementById('t3dSpecNote').textContent = `${f.minutes} min · ${f.date} — ${f.note}`;
                        document.getElementById('tree3dSpec').classList.add('open');
                    }
                }
                dragging = false;
            });

            document.getElementById('t3dZoomIn').addEventListener('click', () => { targetRadius = Math.max(5.2, targetRadius - 1.4); });
            document.getElementById('t3dZoomOut').addEventListener('click', () => { targetRadius = Math.min(14.5, targetRadius + 1.4); });
            document.getElementById('t3dReset').addEventListener('click', () => { targetTheta = 0.3; targetPhi = 1.28; targetRadius = 9.8; });

            window.addEventListener('botanic-mode-change', e => {
                const morning = !!e.detail?.isMorning;
                blossomMat.blending = morning ? THREE.NormalBlending : THREE.AdditiveBlending;
                blossomMat.color.setHex(morning ? 0x3b7a4f : 0xffffff);
                blossomMat.needsUpdate = true;
            });

            const clock = new THREE.Clock();
            function animate() {
                requestAnimationFrame(animate);
                const t = clock.getElapsedTime();
                if (!dragging) targetTheta += 0.0014;
                theta += (targetTheta - theta) * 0.08;
                phi += (targetPhi - phi) * 0.08;
                radius += (targetRadius - radius) * 0.08;
                camera.position.set(radius * Math.sin(phi) * Math.sin(theta), 2.7 + radius * Math.cos(phi), radius * Math.sin(phi) * Math.cos(theta));
                camera.lookAt(0, 2.7, 0);
                fruitEntries.forEach(fe => { fe.g.position.y = fe.baseY + Math.sin(t * 1.6 + fe.phase) * 0.03; });
                renderer.render(scene, camera);
            }
            animate();
        })();
    </script>
</body>
</html>
