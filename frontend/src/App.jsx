import React, { useCallback, useEffect, useState } from 'react';
import {
  Sprout, Sun, MoonStar, Sparkles, Trees, ListChecks, MessageSquare,
  RefreshCw, Plus, Minus, RotateCcw, X, CheckCircle2, BatteryCharging,
} from 'lucide-react';
import { gardenApi } from './api';
import BotanicTree3D from './components/BotanicTree3D';
import RitualOverlay from './components/RitualOverlay';
import TasksOverlay from './components/TasksOverlay';
import ChatOverlay from './components/ChatOverlay';
import SyncOverlay from './components/SyncOverlay';

export default function App() {
  const [view, setView] = useState('tree');
  const [isMorning, setIsMorning] = useState(() => {
    try { return localStorage.getItem('startsmart-botanic-mode') === 'morning'; } catch { return false; }
  });
  const [flash, setFlash] = useState(false);
  const [data, setData] = useState({
    student: { name: 'Student', totalXp: 0, level: 1, semesterLabel: 'Year 3, Semester 1' },
    subjects: [],
    archivedSubjects: [],
    tasks: [],
    fruits: [],
    sync: null,
    saveTokens: false,
  });
  const [branchFilter, setBranchFilter] = useState('all');
  const [selectedFruitId, setSelectedFruitId] = useState(null);
  const [activeTaskId, setActiveTaskId] = useState(null);
  const [cameraCmd, setCameraCmd] = useState(null);
  const [toasts, setToasts] = useState([]);

  const addToast = useCallback((msg) => {
    const id = Date.now() + Math.random();
    setToasts((prev) => [...prev, { id, msg }]);
    setTimeout(() => setToasts((prev) => prev.filter((t) => t.id !== id)), 3000);
  }, []);

  const loadData = useCallback(async () => {
    try {
      const res = await gardenApi.bootstrap();
      setData(res);
      setActiveTaskId((cur) => cur || res.tasks[0]?.taskId || null);
    } catch (e) {
      addToast('Could not load MySQL data — check MAMP is running.');
    }
  }, [addToast]);

  useEffect(() => {
    loadData();
  }, [loadData]);

  // Sync Morning <-> Night mode with <meta name="color-scheme"> and body class
  useEffect(() => {
    document.body.classList.toggle('mode-morning', isMorning);
    document.body.classList.toggle('mode-night', !isMorning);
    const meta = document.querySelector('meta[name="color-scheme"]');
    if (meta) meta.content = isMorning ? 'light' : 'dark';
    try { localStorage.setItem('startsmart-botanic-mode', isMorning ? 'morning' : 'night'); } catch {}
  }, [isMorning]);

  const toggleAtmosphere = () => {
    setFlash(true);
    setTimeout(() => setFlash(false), 260);
    setIsMorning((m) => !m);
  };

  const handleHarvest = useCallback(async (payload) => {
    try {
      await gardenApi.harvestFruit(payload);
      await loadData();
      setView('tree');
      addToast('Bloomed a new glowing lantern fruit (+25 XP)!');
    } catch (e) {
      addToast('Harvest failed: ' + e.message);
    }
  }, [loadData, addToast]);

  const handleAddCheck = useCallback(async (taskId, text) => {
    try {
      await gardenApi.addCheck(taskId, text);
      await loadData();
      addToast('Added step to checklist');
    } catch (e) {
      addToast('Could not add step');
    }
  }, [loadData, addToast]);

  const handleToggleCheck = useCallback(async (taskId, itemId) => {
    try {
      await gardenApi.toggleCheck(taskId, itemId);
      await loadData();
    } catch (e) {
      addToast('Could not update checklist');
    }
  }, [loadData, addToast]);

  const handleArchiveAction = useCallback(async (subjectId, op) => {
    try {
      await gardenApi.archiveAction(subjectId, op);
      await loadData();
      addToast(op === 'restore' ? 'Course restored to active semester' : 'Archived course removed');
    } catch (e) {
      addToast('Archive update failed');
    }
  }, [loadData, addToast]);

  const handleToggleTokenSaver = useCallback(async () => {
    const next = !data.saveTokens;
    try {
      const res = await gardenApi.toggleTokenSaver(next);
      setData((prev) => ({ ...prev, saveTokens: !!res.saveTokens }));
      addToast(res.saveTokens ? 'Save Tokens ON — all Gemini AI calls paused (0 tokens)' : 'Save Tokens OFF — Gemini AI active');
    } catch (e) {
      addToast('Could not toggle Save Tokens mode');
    }
  }, [data.saveTokens, addToast]);

  const selectedFruit = data.fruits.find((f) => f.id === selectedFruitId) || null;
  const activeTask = data.tasks.find((t) => t.taskId === activeTaskId) || data.tasks[0] || null;

  return (
    <>
      <div className={`world-flash ${flash ? 'active' : ''}`} />

      <BotanicTree3D
        fruits={data.fruits}
        isMorning={isMorning}
        activeView={view}
        branchFilter={branchFilter}
        selectedFruitId={selectedFruitId}
        onSelectFruit={(id) => setSelectedFruitId(id)}
        cameraCmd={cameraCmd}
      />

      {/* Top Floating Whisper Bar */}
      <header className="top-bar">
        <div className="top-cluster">
          <div className="glass-pill">
            <Sprout size={17} style={{ color: 'var(--accent)' }} />
            <span className="brand-mark">StartSmart</span>
            <span className="xp-mini">
              Lv.{data.student.level} · {data.student.totalXp} XP · {data.fruits.length} Fruits
            </span>
          </div>
        </div>

        <div className="top-cluster">
          <button
            className="pill-btn"
            onClick={handleToggleTokenSaver}
            title="Pause all Gemini LLM calls (Chat, Hints, Obstacles, CI & PDF parsing) to save tokens"
            style={data.saveTokens ? { borderColor: 'var(--accent)', background: 'var(--glass-strong)', color: 'var(--accent)' } : undefined}
          >
            <BatteryCharging size={15} style={{ color: data.saveTokens ? 'var(--accent)' : 'var(--text-secondary)' }} />
            <span>{data.saveTokens ? 'Save Tokens: ON' : 'Save Tokens'}</span>
          </button>
          <button className="pill-btn" onClick={toggleAtmosphere}>
            {isMorning ? <MoonStar size={15} style={{ color: 'var(--gold)' }} /> : <Sun size={15} style={{ color: 'var(--gold)' }} />}
            <span>{isMorning ? 'Night' : 'Morning'}</span>
          </button>
          <button className="pill-btn cta-stuck" onClick={() => setView('start')}>
            <Sparkles size={15} style={{ color: 'var(--gold)' }} />
            <span>I&apos;m Stuck</span>
          </button>
        </div>
      </header>

      {/* Toasts */}
      <div className="toast-host">
        {toasts.map((t) => (
          <div key={t.id} className="toast-pill">
            <Sparkles size={14} style={{ color: 'var(--gold)' }} />
            <span>{t.msg}</span>
          </div>
        ))}
      </div>

      {/* 3D Tree Minimal HUD */}
      <div className={`tree-hud ${view !== 'tree' ? 'hidden' : ''}`}>
        <div className="tree-whisper-hint">Drag to orbit · Click any glowing fruit to inspect</div>

        <div className="tree-branch-bar">
          <button className={`branch-chip ${branchFilter === 'all' ? 'active' : ''}`} onClick={() => setBranchFilter('all')}>All</button>
          {data.subjects.map((s) => (
            <button
              key={s.subjectId}
              className={`branch-chip ${branchFilter === s.code ? 'active' : ''}`}
              onClick={() => setBranchFilter(s.code)}
            >
              {s.code || s.name}
            </button>
          ))}
          <button
            className="branch-chip"
            style={{ borderColor: 'var(--gold)', color: 'var(--gold)' }}
            onClick={() => handleHarvest({ taskId: activeTask?.taskId || 0, subjectId: activeTask?.subjectId || 0, duration: 2, note: 'Quick focus bloom' })}
          >
            + Bloom
          </button>
        </div>

        <div className="zoom-stack">
          <button className="pill-btn icon-only" onClick={() => setCameraCmd({ type: 'zoomIn', t: Date.now() })}><Plus size={15} /></button>
          <button className="pill-btn icon-only" onClick={() => setCameraCmd({ type: 'zoomOut', t: Date.now() })}><Minus size={15} /></button>
          <button className="pill-btn icon-only" onClick={() => { setSelectedFruitId(null); setBranchFilter('all'); setCameraCmd({ type: 'reset', t: Date.now() }); }}><RotateCcw size={14} /></button>
        </div>
      </div>

      {/* Specimen Inspection Glass Card */}
      <aside className={`specimen-card ${selectedFruit && view === 'tree' ? 'open' : ''}`}>
        {selectedFruit && (
          <>
            <div className="spec-head">
              <div>
                <div className="spec-kicker">SPECIMEN #{selectedFruit.num} · {selectedFruit.species.toUpperCase()}</div>
                <div className="spec-title">{selectedFruit.title}</div>
              </div>
              <button className="pill-btn icon-only" style={{ width: 32, height: 32 }} onClick={() => setSelectedFruitId(null)}>
                <X size={14} />
              </button>
            </div>
            <div className="spec-body">
              <div className="spec-chips">
                <span className="mini-badge">{selectedFruit.semLabel}</span>
                <span className="mini-badge">{selectedFruit.course}</span>
                <span className="mini-badge">{selectedFruit.duration}m · +{selectedFruit.xp} XP</span>
                <span className="mini-badge">{selectedFruit.date}</span>
              </div>
              {selectedFruit.steps.map((s, i) => (
                <div key={i} className="spec-step">
                  <CheckCircle2 size={14} style={{ color: 'var(--accent)', flexShrink: 0, marginTop: 2 }} />
                  <span>{s}</span>
                </div>
              ))}
            </div>
            <div className="spec-foot">
              <button
                className="btn-primary"
                style={{ width: '100%' }}
                onClick={() => {
                  if (selectedFruit.taskId) setActiveTaskId(selectedFruit.taskId);
                  setSelectedFruitId(null);
                  setView('chat');
                }}
              >
                Open Task Chat
              </button>
            </div>
          </>
        )}
      </aside>

      {/* Active Overlay Views */}
      {view === 'start' && <RitualOverlay tasks={data.tasks} onHarvest={handleHarvest} />}
      {view === 'tasks' && (
        <TasksOverlay
          subjects={data.subjects}
          archivedSubjects={data.archivedSubjects}
          tasks={data.tasks}
          onOpenTask={(tid) => { setActiveTaskId(tid); setView('chat'); }}
          onStartRitual={() => setView('start')}
          onArchiveAction={handleArchiveAction}
        />
      )}
      {view === 'chat' && (
        <ChatOverlay
          task={activeTask}
          saveTokens={!!data.saveTokens}
          onAddCheck={handleAddCheck}
          onToggleCheck={handleToggleCheck}
          onHarvest={handleHarvest}
        />
      )}
      {view === 'sync' && (
        <SyncOverlay
          subjects={data.subjects}
          sync={data.sync}
          saveTokens={!!data.saveTokens}
          onRefresh={() => { loadData(); addToast('Refreshed sync status from MySQL'); }}
        />
      )}

      {/* Bottom Floating Story Dock */}
      <nav className="bottom-dock-wrap" aria-label="Main Navigation">
        <button className={`dock-tab ${view === 'tree' ? 'active' : ''}`} onClick={() => setView('tree')}><Trees size={16} /> Tree</button>
        <button className={`dock-tab ${view === 'start' ? 'active' : ''}`} onClick={() => setView('start')}><Sprout size={16} /> Start</button>
        <button className={`dock-tab ${view === 'tasks' ? 'active' : ''}`} onClick={() => setView('tasks')}><ListChecks size={16} /> Tasks</button>
        <button className={`dock-tab ${view === 'chat' ? 'active' : ''}`} onClick={() => setView('chat')}><MessageSquare size={16} /> Chat</button>
        <button className={`dock-tab ${view === 'sync' ? 'active' : ''}`} onClick={() => setView('sync')}><RefreshCw size={16} /> Sync</button>
      </nav>
    </>
  );
}
