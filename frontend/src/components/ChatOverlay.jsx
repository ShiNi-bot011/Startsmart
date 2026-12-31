import React, { useState } from 'react';
import { FileText, Send, Cherry } from 'lucide-react';
import { gardenApi } from '../api';

export default function ChatOverlay({ task, onAddCheck, onToggleCheck, onHarvest }) {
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

  return (
    <section className="overlay-view">
      <div className="glass-stage-card wide">
        <div className="chat-layout">
          <div className="chat-panel">
            <div>
              <div className="spec-kicker">{task.code} · {task.course}</div>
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
                      {m.steps.map((s, si) => (
                        <div key={si} className="ai-step-row">
                          <span>{si + 1}. {s}</span>
                          <button
                            className="btn-subtle"
                            style={{ padding: '4px 10px' }}
                            onClick={() => onAddCheck(task.taskId, s)}
                          >
                            + Add
                          </button>
                        </div>
                      ))}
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

            <div>
              {task.checklist.length === 0 ? (
                <p style={{ fontSize: '0.8rem', color: 'var(--text-muted)' }}>
                  Click &ldquo;+ Add&rdquo; on any AI step to build your checklist.
                </p>
              ) : (
                task.checklist.map((c) => (
                  <div
                    key={c.itemId}
                    className={`check-row ${c.done ? 'done' : ''}`}
                    onClick={() => onToggleCheck(task.taskId, c.itemId)}
                  >
                    <span className="check-dot">{c.done ? '✓' : ''}</span>
                    <span>{c.text}</span>
                  </div>
                ))
              )}
            </div>

            <div style={{ borderTop: '1px solid var(--glass-border)', paddingTop: 14, display: 'flex', flexDirection: 'column', gap: 8 }}>
              <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center' }}>
                <span className="spec-kicker">Focus Harvest</span>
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
      </div>
    </section>
  );
}
