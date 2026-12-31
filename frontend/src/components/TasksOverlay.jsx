import React, { useState } from 'react';
import { Sparkles, ChevronRight, RotateCcw, Trash2 } from 'lucide-react';

export default function TasksOverlay({
  subjects,
  archivedSubjects,
  tasks,
  onOpenTask,
  onStartRitual,
  onArchiveAction,
}) {
  const [tab, setTab] = useState('active');
  const [subjectFilter, setSubjectFilter] = useState('all');

  const visibleSubjects =
    subjectFilter === 'all'
      ? subjects
      : subjects.filter((s) => String(s.subjectId) === subjectFilter);

  return (
    <section className="overlay-view">
      <div className="glass-stage-card" style={{ maxWidth: 760 }}>
        <div className="seg-bar">
          <div className="seg-pills">
            <button className={`seg-pill ${tab === 'active' ? 'on' : ''}`} onClick={() => setTab('active')}>
              Active Subjects ({subjects.length})
            </button>
            <button className={`seg-pill ${tab === 'archived' ? 'on' : ''}`} onClick={() => setTab('archived')}>
              Archived Courses ({archivedSubjects.length})
            </button>
          </div>
          <button className="btn-subtle" onClick={onStartRitual}>
            <Sparkles size={13} style={{ color: 'var(--gold)' }} /> 4-Step Start
          </button>
        </div>

        {tab === 'active' ? (
          <>
            <div className="seg-pills" style={{ marginBottom: 16 }}>
              <button
                className={`seg-pill ${subjectFilter === 'all' ? 'on' : ''}`}
                onClick={() => setSubjectFilter('all')}
              >
                All Grouped
              </button>
              {subjects.map((s) => (
                <button
                  key={s.subjectId}
                  className={`seg-pill ${subjectFilter === String(s.subjectId) ? 'on' : ''}`}
                  onClick={() => setSubjectFilter(String(s.subjectId))}
                >
                  {s.code || s.name} ({s.taskCount})
                </button>
              ))}
            </div>

            {visibleSubjects.map((sub) => {
              const subTasks = tasks.filter((t) => t.subjectId === sub.subjectId);
              return (
                <div key={sub.subjectId} className="subject-group-block">
                  <div className="subject-group-head">
                    <span className="subject-group-title">
                      {sub.code ? `${sub.code} · ` : ''}{sub.name}
                    </span>
                    <span className="mini-badge">{subTasks.length} tasks</span>
                  </div>
                  <div className="stone-list">
                    {subTasks.length === 0 ? (
                      <div className="stone-btn" style={{ cursor: 'default', opacity: 0.7 }}>
                        <span>No tasks yet for this subject.</span>
                      </div>
                    ) : (
                      subTasks.map((t) => (
                        <button key={t.taskId} className="stone-btn" onClick={() => onOpenTask(t.taskId)}>
                          <div style={{ display: 'flex', alignItems: 'center', gap: 12, textAlign: 'left' }}>
                            <span className={`urgency-dot ${t.urgency}`} />
                            <div>
                              <div style={{ fontWeight: 600, fontSize: '0.88rem' }}>{t.title}</div>
                              <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginTop: 4 }}>
                                <span className="mini-badge">{t.taskType}</span>
                                <div className="mini-bar" style={{ marginTop: 0 }}>
                                  <div className="mini-bar-fill" style={{ width: `${t.progress}%` }} />
                                </div>
                              </div>
                            </div>
                          </div>
                          <div style={{ display: 'flex', alignItems: 'center', gap: 8, flexShrink: 0 }}>
                            <span className="mini-badge">{t.dueLabel}</span>
                            <ChevronRight size={15} style={{ color: 'var(--text-muted)' }} />
                          </div>
                        </button>
                      ))
                    )}
                  </div>
                </div>
              );
            })}
          </>
        ) : (
          <div className="stone-list">
            {archivedSubjects.length === 0 ? (
              <div style={{ textAlign: 'center', padding: 26, color: 'var(--text-muted)', fontSize: '0.85rem' }}>
                No archived courses.
              </div>
            ) : (
              archivedSubjects.map((c) => (
                <div key={c.subjectId} className="stone-btn" style={{ cursor: 'default' }}>
                  <div>
                    <div style={{ fontWeight: 600 }}>{c.code ? `${c.code} · ` : ''}{c.name}</div>
                    <div style={{ fontSize: '0.76rem', color: 'var(--text-secondary)', marginTop: 2 }}>
                      {c.semLabel} · {c.taskCount} tasks · {c.fileCount} files
                    </div>
                  </div>
                  <div style={{ display: 'flex', gap: 6 }}>
                    <button className="btn-subtle" onClick={() => onArchiveAction(c.subjectId, 'restore')}>
                      <RotateCcw size={13} /> Restore
                    </button>
                    <button
                      className="btn-subtle"
                      style={{ color: 'var(--crit)' }}
                      onClick={() => {
                        if (window.confirm(`Permanently remove archived course "${c.code || c.name}"?`)) {
                          onArchiveAction(c.subjectId, 'delete');
                        }
                      }}
                    >
                      <Trash2 size={13} /> Remove
                    </button>
                  </div>
                </div>
              ))
            )}
          </div>
        )}
      </div>
    </section>
  );
}
