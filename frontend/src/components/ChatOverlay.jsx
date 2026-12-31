import React, { useEffect, useState } from 'react';
import { FileText, Send, Cherry, Play, Clock } from 'lucide-react';
import { gardenApi } from '../api';

function estimateMinutesForStep(text) {
  const s = (text || '').toLowerCase();
  const explicit = s.match(/\b(\d{1,2})\s*(?:m|min|mins|minute|minutes)\b/);
  if (explicit) return Math.max(1, Math.min(60, parseInt(explicit[1], 10)));
  if (/\b(open|highlight|skim|read|check|pull|create.*empty|name)\b/.test(s)) return 2;
  if (/\b(outline|sketch|list|review|screenshot|commit|push|verify)\b/.test(s)) return 10;
  if (/\b(code|implement|build|write|draft|report|design|connect|wire|debug|test)\b/.test(s)) return 20;
  return 15;
}

const PRESET_MINS = [2, 5, 10, 15, 25];

export default function ChatOverlay({ task, saveTokens, onAddCheck, onToggleCheck, onHarvest }) {
  const [selectedAtt, setSelectedAtt] = useState(null);
  const [messages, setMessages] = useState([
    {
      role: 'ai',
      text: task
        ? `Ready to tackle "${task.title}". Ask me to break down the attached Project Specification or pick a quick prompt below.`
        : 'Pick a task from Tasks to start an AI study discussion.',
      steps: [],
    },
  ]);
  const [input, setInput] = useState('');
  const [loading, setLoading] = useState(false);
  const [wsDuration, setWsDuration] = useState(2);
  const [addedSteps, setAddedSteps] = useState({});
  const [customMins, setCustomMins] = useState({});
  const [newStepText, setNewStepText] = useState('');
  const [newStepMins, setNewStepMins] = useState(10);

  // Inline Step-4 Bloom Ring Timer for any checklist item
  const [activeTimer, setActiveTimer] = useState(null); // { itemId, text, totalSeconds, seconds, running }

  useEffect(() => {
    if (!activeTimer || !activeTimer.running) return;
    const id = setInterval(() => {
      setActiveTimer((prev) => {
        if (!prev || !prev.running) return prev;
        if (prev.seconds <= 1) {
          clearInterval(id);
          if (task) {
            onToggleCheck(task.taskId, prev.itemId);
            onHarvest({
              taskId: task.taskId,
              subjectId: task.subjectId,
              duration: Math.max(1, Math.round(prev.totalSeconds / 60)),
              note: prev.text,
            });
          }
          return null;
        }
        return { ...prev, seconds: prev.seconds - 1 };
      });
    }, 1000);
    return () => clearInterval(id);
  }, [activeTimer?.running, activeTimer?.itemId, task, onToggleCheck, onHarvest]);

  if (!task) {
    return (
      <section className="overlay-view">
        <div className="glass-stage-card" style={{ textAlign: 'center' }}>
          <h2 className="ritual-heading">Select a Task First</h2>
          <p style={{ color: 'var(--text-secondary)' }}>Open any task from the Tasks tab to view its Project Specification guidelines and AI coach.</p>
        </div>
      </section>
    );
  }

  async function handleSend(presetText) {
    const msg = (presetText ?? input).trim();
    if (!msg || loading) return;
    setInput('');
    setMessages((prev) => [...prev, { role: 'me', text: msg }]);
    setLoading(true);
    try {
      const res = await gardenApi.aiChat(task.taskId, msg);
      setMessages((prev) => [...prev, { role: 'ai', text: res.reply, steps: res.steps || [] }]);
    } catch (e) {
      setMessages((prev) => [...prev, { role: 'ai', text: 'Could not reach AI right now — try breaking it into one 2-minute step.', steps: [] }]);
    } finally {
      setLoading(false);
    }
  }

  function handleAddStep(stepText) {
    const key = stepText.trim().toLowerCase();
    const alreadyExists = task.checklist.some((c) => c.text.trim().toLowerCase() === key);
    if (alreadyExists || addedSteps[key]) return;
    setAddedSteps((prev) => ({ ...prev, [key]: true }));
    onAddCheck(task.taskId, stepText);
  }

  function handleCreateCustomStep() {
    const clean = newStepText.trim();
    if (!clean) return;
    const label = /\b\d+\s*m(?:in)?\b/i.test(clean) ? clean : `${clean} (${newStepMins}m)`;
    setNewStepText('');
    onAddCheck(task.taskId, label);
  }

  function startChecklistTimer(item) {
    const mins = customMins[item.itemId] ?? estimateMinutesForStep(item.text);
    const total = mins * 60;
    setActiveTimer({
      itemId: item.itemId,
      text: item.text,
      totalSeconds: total,
      seconds: total,
      running: true,
    });
  }

  function cycleEstimate(e, item) {
    e.stopPropagation();
    const cur = customMins[item.itemId] ?? estimateMinutesForStep(item.text);
    const idx = PRESET_MINS.indexOf(cur);
    const next = PRESET_MINS[(idx + 1) % PRESET_MINS.length];
    setCustomMins((prev) => ({ ...prev, [item.itemId]: next }));
  }

  const timerMins = activeTimer ? String(Math.floor(activeTimer.seconds / 60)).padStart(2, '0') : '00';
  const timerSecs = activeTimer ? String(activeTimer.seconds % 60).padStart(2, '0') : '00';
  const timerDashOffset = activeTimer
    ? 578.05 * (1 - activeTimer.seconds / Math.max(1, activeTimer.totalSeconds))
    : 0;

  return (
    <section className="overlay-view">
      <div className="glass-stage-card wide">
        {activeTimer ? (
          <div style={{ textAlign: 'center', padding: '12px 0' }}>
            <div className="spec-kicker" style={{ marginBottom: 4 }}>
              Focus Timer · Growing Fruit on {task.code}
            </div>
            <h2 className="ritual-heading" style={{ fontSize: '1.5rem', marginBottom: 10 }}>
              {activeTimer.text}
            </h2>
            <div className="bloom-ring-wrap">
              <svg viewBox="0 0 210 210">
                <circle cx="105" cy="105" r="92" fill="none" stroke="rgba(255,255,255,0.12)" strokeWidth="7" />
                <circle
                  cx="105" cy="105" r="92" fill="none" stroke="var(--accent)" strokeWidth="7"
                  strokeLinecap="round" strokeDasharray="578.05" strokeDashoffset={timerDashOffset}
                  style={{ transition: 'stroke-dashoffset 0.5s linear' }}
                />
              </svg>
              <div className="bloom-time">
                <strong>{timerMins}:{timerSecs}</strong>
                <span>{activeTimer.running ? 'Focus in bloom' : 'Paused'}</span>
              </div>
            </div>
            <div style={{ display: 'flex', gap: 10, justifyContent: 'center', flexWrap: 'wrap' }}>
              <button className="btn-subtle" onClick={() => setActiveTimer(null)}>Back to Checklist</button>
              <button
                className="btn-subtle"
                onClick={() => setActiveTimer((p) => (p ? { ...p, running: !p.running } : null))}
              >
                {activeTimer.running ? 'Pause' : 'Resume'}
              </button>
              <button
                className="btn-primary gold"
                onClick={() => {
                  const doneItem = activeTimer;
                  setActiveTimer(null);
                  onToggleCheck(task.taskId, doneItem.itemId);
                  onHarvest({
                    taskId: task.taskId,
                    subjectId: task.subjectId,
                    duration: Math.max(1, Math.round(doneItem.totalSeconds / 60)),
                    note: doneItem.text,
                  });
                }}
              >
                <Cherry size={15} /> Complete Step &amp; Harvest Fruit
              </button>
            </div>
          </div>
        ) : (
          <div className="chat-layout">
            <div className="chat-panel">
              <div>
                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 8, flexWrap: 'wrap' }}>
                  <div className="spec-kicker">{task.code} · {task.course}</div>
                  {saveTokens && (
                    <span className="mini-badge" style={{ borderColor: 'var(--accent)', color: 'var(--accent)' }}>
                      Save Tokens ON · Offline Fallback (0 tokens)
                    </span>
                  )}
                </div>
                <h2 style={{ fontFamily: 'var(--serif)', fontSize: '1.65rem', lineHeight: 1.15, marginTop: 2 }}>
                  {task.title}
                </h2>
              </div>

              {task.attachments.length > 0 && (
                <div className="att-row">
                  {task.attachments.map((a) => (
                    <button
                      key={a.fileId}
                      className="att-chip"
                      onClick={() => setSelectedAtt(selectedAtt?.fileId === a.fileId ? null : a)}
                    >
                      <FileText size={12} /> {a.tag}
                    </button>
                  ))}
                </div>
              )}

              {(selectedAtt || task.description) && (
                <div className="pdf-snippet">
                  <strong>{selectedAtt ? selectedAtt.tag : 'Task Guidelines & Synced Notes'}</strong>
                  {'\n'}
                  {task.description ? task.description.slice(0, 620) : 'Attached from UTM e-Learning.'}
                </div>
              )}

              <div className="chat-stream">
                {messages.map((m, i) => (
                  <div key={i} className={`msg ${m.role}`}>
                    <div>{m.text}</div>
                    {m.steps && m.steps.length > 0 && (
                      <div style={{ marginTop: 8 }}>
                        {m.steps.map((s, si) => {
                          const key = s.trim().toLowerCase();
                          const isAdded = addedSteps[key] || task.checklist.some((c) => c.text.trim().toLowerCase() === key);
                          const est = estimateMinutesForStep(s);
                          return (
                            <div key={si} className="ai-step-row">
                              <span>{si + 1}. {s} <small style={{ opacity: 0.7 }}>({est}m)</small></span>
                              <button
                                className="btn-subtle"
                                disabled={isAdded}
                                style={{ padding: '4px 10px', opacity: isAdded ? 0.55 : 1 }}
                                onClick={() => handleAddStep(s)}
                              >
                                {isAdded ? 'Added ✓' : '+ Add'}
                              </button>
                            </div>
                          );
                        })}
                      </div>
                    )}
                  </div>
                ))}
                {loading && <div className="msg ai">Thinking with Gemini…</div>}
              </div>

              <div className="seg-pills">
                <button className="seg-pill" onClick={() => handleSend('Give me a concrete 2-minute first step from the spec PDF')}>2-min first step</button>
                <button className="seg-pill" onClick={() => handleSend('Split deliverables cleanly for our 4-person UTM squad')}>Split for 4 teammates</button>
                <button className="seg-pill" onClick={() => handleSend('List the highest-weightage rubric marks in the guidelines')}>Rubric marks check</button>
              </div>

              <div className="input-row">
                <input
                  type="text"
                  className="text-input"
                  value={input}
                  onChange={(e) => setInput(e.target.value)}
                  onKeyDown={(e) => e.key === 'Enter' && handleSend()}
                  placeholder="Dump obstacles, paste notes, or ask Gemini how to approach this task..."
                />
                <button className="btn-primary" style={{ padding: '10px 16px' }} onClick={() => handleSend()}>
                  <Send size={14} />
                </button>
              </div>
            </div>

            <div style={{ borderLeft: '1px solid var(--glass-border)', paddingLeft: 18, display: 'flex', flexDirection: 'column', gap: 14 }}>
              <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center' }}>
                <span className="spec-kicker">1-Click Checklist</span>
                <span className="mini-badge">{task.progress}%</span>
              </div>

              <div className="input-row" style={{ gap: 6 }}>
                <input
                  type="text"
                  className="text-input"
                  style={{ padding: '7px 10px', fontSize: '0.78rem' }}
                  value={newStepText}
                  onChange={(e) => setNewStepText(e.target.value)}
                  onKeyDown={(e) => e.key === 'Enter' && handleCreateCustomStep()}
                  placeholder="Add your own step..."
                />
                <button
                  type="button"
                  className="mini-badge"
                  title="Estimated time for this step"
                  style={{ cursor: 'pointer', flexShrink: 0 }}
                  onClick={() => {
                    const idx = PRESET_MINS.indexOf(newStepMins);
                    setNewStepMins(PRESET_MINS[(idx + 1) % PRESET_MINS.length]);
                  }}
                >
                  {newStepMins}m
                </button>
                <button
                  type="button"
                  className="btn-primary"
                  style={{ padding: '7px 12px', fontSize: '0.74rem', flexShrink: 0 }}
                  onClick={handleCreateCustomStep}
                >
                  + Add
                </button>
              </div>

              <div>
                {task.checklist.length === 0 ? (
                  <p style={{ fontSize: '0.8rem', color: 'var(--text-muted)' }}>
                    Click &ldquo;+ Add&rdquo; on any AI step to build your checklist.
                  </p>
                ) : (
                  task.checklist.map((c) => {
                    const estMins = customMins[c.itemId] ?? estimateMinutesForStep(c.text);
                    return (
                      <div
                        key={c.itemId}
                        className={`check-row ${c.done ? 'done' : ''}`}
                        style={{ justifyContent: 'space-between' }}
                        onClick={() => onToggleCheck(task.taskId, c.itemId)}
                      >
                        <div style={{ display: 'flex', alignItems: 'center', gap: 9, minWidth: 0 }}>
                          <span className="check-dot">{c.done ? '✓' : ''}</span>
                          <span style={{ lineHeight: 1.35 }}>{c.text}</span>
                        </div>
                        <div style={{ display: 'flex', alignItems: 'center', gap: 5, flexShrink: 0 }} onClick={(e) => e.stopPropagation()}>
                          <button
                            type="button"
                            className="mini-badge"
                            title="Click to adjust estimated minutes"
                            style={{ cursor: 'pointer', display: 'inline-flex', alignItems: 'center', gap: 3 }}
                            onClick={(e) => cycleEstimate(e, c)}
                          >
                            <Clock size={10} /> {estMins}m
                          </button>
                          {!c.done && (
                            <button
                              type="button"
                              className="btn-primary gold"
                              style={{ padding: '4px 9px', fontSize: '0.7rem' }}
                              onClick={() => startChecklistTimer(c)}
                            >
                              <Play size={11} /> Start
                            </button>
                          )}
                        </div>
                      </div>
                    );
                  })
                )}
              </div>

              <div style={{ borderTop: '1px solid var(--glass-border)', paddingTop: 14, display: 'flex', flexDirection: 'column', gap: 8 }}>
                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center' }}>
                  <span className="spec-kicker">Quick Focus Harvest</span>
                  <div style={{ display: 'flex', gap: 5 }}>
                    <button className={`seg-pill ${wsDuration === 2 ? 'on' : ''}`} style={{ padding: '4px 9px' }} onClick={() => setWsDuration(2)}>2m</button>
                    <button className={`seg-pill ${wsDuration === 25 ? 'on' : ''}`} style={{ padding: '4px 9px' }} onClick={() => setWsDuration(25)}>25m</button>
                  </div>
                </div>
                <button
                  className="btn-primary gold"
                  style={{ width: '100%' }}
                  onClick={() => onHarvest({ taskId: task.taskId, subjectId: task.subjectId, duration: wsDuration, note: `Focused on ${task.title}` })}
                >
                  <Cherry size={15} /> Complete &amp; Grow 3D Fruit
                </button>
              </div>
            </div>
          </div>
        )}
      </div>
    </section>
  );
}
