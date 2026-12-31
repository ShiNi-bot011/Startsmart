import React, { useEffect, useState } from 'react';
import { Mountain, CloudFog, BatteryLow, Wind, Play, Cherry } from 'lucide-react';

const SEED_BY_FOG = {
  big: (t) => `Open the guideline for "${t.title}" and complete just the first tiny 2-minute sub-step.`,
  unclear: (t) => `Ask StartSmart AI in Chat to explain the exact rubric deliverables for "${t.title}".`,
  tired: (t) => `Skim only the headings of "${t.title}" for 2 minutes — zero pressure to finish today.`,
  distracted: (t) => `Put your phone face-down and create one starter note or file for "${t.title}".`,
};

export default function RitualOverlay({ tasks, onHarvest }) {
  const [step, setStep] = useState(1);
  const [selectedTask, setSelectedTask] = useState(tasks[0] || null);
  const [fog, setFog] = useState('big');
  const [seconds, setSeconds] = useState(120);
  const [running, setRunning] = useState(false);
  const [showWrapUp, setShowWrapUp] = useState(false);
  const [reflection, setReflection] = useState('');

  useEffect(() => {
    if (!running || step !== 4) return;
    const id = setInterval(() => {
      setSeconds((s) => {
        if (s <= 1) {
          clearInterval(id);
          setRunning(false);
          setShowWrapUp(true);
          return 0;
        }
        return s - 1;
      });
    }, 1000);
    return () => clearInterval(id);
  }, [running, step]);

  function finishAndHarvest() {
    setRunning(false);
    const defaultNote = selectedTask ? SEED_BY_FOG[fog](selectedTask) : 'Completed 2-minute starter seed';
    const note = reflection.trim() !== '' ? `Reflection: ${reflection.trim()}` : defaultNote;
    onHarvest({
      taskId: selectedTask?.taskId || 0,
      subjectId: selectedTask?.subjectId || 0,
      duration: 2,
      note,
    });
  }

  const mins = String(Math.floor(seconds / 60)).padStart(2, '0');
  const secs = String(seconds % 60).padStart(2, '0');
  const dashOffset = 578.05 * (1 - seconds / 120);

  return (
    <section className="overlay-view">
      <div className="glass-stage-card" style={{ textAlign: 'center' }}>
        <div className="ritual-dots">
          {[1, 2, 3, 4].map((n) => (
            <div key={n} className={`ritual-dot ${n < step ? 'done' : n === step ? 'now' : ''}`} />
          ))}
        </div>

        {step === 1 && (
          <div>
            <div className="spec-kicker" style={{ marginBottom: 6 }}>Step 1 of 4</div>
            <h2 className="ritual-heading">Pick just one.</h2>
            <div className="stone-list">
              {tasks.slice(0, 4).map((t) => (
                <button
                  key={t.taskId}
                  className="stone-btn"
                  onClick={() => { setSelectedTask(t); setStep(2); }}
                >
                  <div style={{ display: 'flex', alignItems: 'center', gap: 11 }}>
                    <span className={`urgency-dot ${t.urgency}`} />
                    <div style={{ fontWeight: 600, fontSize: '0.88rem' }}>{t.code} · {t.title}</div>
                  </div>
                  <span className="mini-badge">{t.dueLabel}</span>
                </button>
              ))}
              {tasks.length === 0 && <p style={{ color: 'var(--text-muted)' }}>No active tasks synced yet.</p>}
            </div>
          </div>
        )}

        {step === 2 && (
          <div>
            <div className="spec-kicker" style={{ marginBottom: 6 }}>Step 2 of 4</div>
            <h2 className="ritual-heading">What&apos;s stopping you?</h2>
            <div className="fog-grid">
              <button className="fog-card" onClick={() => { setFog('big'); setStep(3); }}><Mountain size={20} /><span>Too big</span></button>
              <button className="fog-card" onClick={() => { setFog('unclear'); setStep(3); }}><CloudFog size={20} /><span>Confused</span></button>
              <button className="fog-card" onClick={() => { setFog('tired'); setStep(3); }}><BatteryLow size={20} /><span>Low energy</span></button>
              <button className="fog-card" onClick={() => { setFog('distracted'); setStep(3); }}><Wind size={20} /><span>Distracted</span></button>
            </div>
            <button className="btn-subtle" style={{ marginTop: 16 }} onClick={() => setStep(1)}>Back</button>
          </div>
        )}

        {step === 3 && (
          <div>
            <div className="spec-kicker" style={{ marginBottom: 6 }}>Step 3 of 4 · 2-Minute Seed</div>
            <h2 className="ritual-heading">Only do this.</h2>
            <div className="seed-box">
              {selectedTask ? SEED_BY_FOG[fog](selectedTask) : 'Open your workspace and do one tiny 2-minute step.'}
            </div>
            <div style={{ display: 'flex', gap: 10, justifyContent: 'center' }}>
              <button className="btn-subtle" onClick={() => setStep(2)}>Back</button>
              <button
                className="btn-primary gold"
                onClick={() => { setSeconds(120); setRunning(true); setStep(4); }}
              >
                <Play size={15} /> Begin 2:00
              </button>
            </div>
          </div>
        )}

        {step === 4 && (
          <div>
            <div className="spec-kicker" style={{ marginBottom: 4 }}>
              {showWrapUp ? 'Session Wrap-up · View anytime on your 3D Tree' : 'Step 4 of 4 · Growing Fruit'}
            </div>
            <h2 className="ritual-heading" style={{ fontSize: '1.4rem', marginBottom: 10 }}>
              {selectedTask ? `${selectedTask.code} · ${selectedTask.title}` : 'Focus Seed'}
            </h2>

            {showWrapUp ? (
              <div style={{ textAlign: 'left', marginTop: 12 }}>
                <label style={{ display: 'block', fontSize: '0.82rem', color: 'var(--text-secondary)', marginBottom: 6 }}>
                  Optional Reflection <small style={{ opacity: 0.7 }}>(leave blank to skip)</small>
                </label>
                <textarea
                  className="text-input"
                  rows={3}
                  style={{ width: '100%', resize: 'vertical', marginBottom: 14 }}
                  value={reflection}
                  onChange={(e) => setReflection(e.target.value)}
                  placeholder="What did you finish or what is your next tiny step? (Optional)"
                />
                <div style={{ display: 'flex', gap: 10, justifyContent: 'center', flexWrap: 'wrap' }}>
                  <button className="btn-subtle" onClick={() => setShowWrapUp(false)}>Back to Timer</button>
                  <button className="btn-primary gold" onClick={finishAndHarvest}>
                    <Cherry size={15} /> {reflection.trim() ? 'Save Reflection & Harvest Fruit' : 'Skip & Harvest Fruit (+25 XP)'}
                  </button>
                </div>
              </div>
            ) : (
              <>
                <div className="bloom-ring-wrap">
                  <svg viewBox="0 0 210 210">
                    <circle cx="105" cy="105" r="92" fill="none" stroke="rgba(255,255,255,0.12)" strokeWidth="7" />
                    <circle
                      cx="105" cy="105" r="92" fill="none" stroke="var(--accent)" strokeWidth="7"
                      strokeLinecap="round" strokeDasharray="578.05" strokeDashoffset={dashOffset}
                      style={{ transition: 'stroke-dashoffset 0.5s linear' }}
                    />
                  </svg>
                  <div className="bloom-time">
                    <strong>{mins}:{secs}</strong>
                    <span>{running ? 'Just start small' : 'Paused'}</span>
                  </div>
                </div>
                <div style={{ display: 'flex', gap: 10, justifyContent: 'center' }}>
                  <button className="btn-subtle" onClick={() => setRunning((r) => !r)}>{running ? 'Pause' : 'Resume'}</button>
                  <button
                    className="btn-primary gold"
                    onClick={() => { setRunning(false); setShowWrapUp(true); }}
                  >
                    <Cherry size={15} /> Finish &amp; Wrap Up
                  </button>
                </div>
              </>
            )}
          </div>
        )}
      </div>
    </section>
  );
}
