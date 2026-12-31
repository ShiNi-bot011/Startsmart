import React from 'react';
import { RefreshCw, ExternalLink } from 'lucide-react';

export default function SyncOverlay({ subjects, sync, saveTokens, onRefresh }) {
  return (
    <section className="overlay-view">
      <div className="glass-stage-card" style={{ maxWidth: 540, textAlign: 'center' }}>
        <div className="spec-kicker" style={{ marginBottom: 6 }}>UTM e-Learning · Chrome Extension</div>
        <h2 className="ritual-heading" style={{ marginBottom: 8 }}>
          {subjects.length} Active Courses Synced
        </h2>

        <div style={{ marginBottom: 14, display: 'flex', gap: 6, justifyContent: 'center', flexWrap: 'wrap' }}>
          <span
            className="mini-badge"
            style={{
              borderColor: sync?.needsSync ? 'var(--soon)' : 'var(--accent)',
              color: sync?.needsSync ? 'var(--soon)' : 'var(--accent)',
            }}
          >
            {sync?.needsSync ? '⏰ Weekly Check Due (7-day interval)' : '✅ Up to Date (1-week interval)'}
          </span>
          {saveTokens && (
            <span className="mini-badge" style={{ borderColor: 'var(--gold)', color: 'var(--gold)' }}>
              🔋 Save Tokens ON · LLM PDF Parsing Paused
            </span>
          )}
        </div>

        <div style={{ fontFamily: 'var(--mono)', fontSize: '0.73rem', color: 'var(--text-secondary)', marginBottom: 18 }}>
          {sync?.lastSyncAt
            ? `Last check: ${sync.lastSyncAt} · Next recommended: ${sync.nextRecommendedAt}`
            : 'No extension sync recorded yet · Recommended every 1 week'}
        </div>

        <div className="stone-list" style={{ marginBottom: 18 }}>
          {subjects.map((s) => (
            <div key={s.subjectId} className="stone-btn" style={{ cursor: 'default' }}>
              <span style={{ textAlign: 'left' }}>
                <strong>{s.code || s.name}</strong>
              </span>
              <span className="mini-badge">
                CI:{s.ciCount} · Specs:{s.specCount} · Slides:{s.slideCount} · Tasks:{s.taskCount}
              </span>
            </div>
          ))}
        </div>

        <div style={{ display: 'flex', gap: 8, justifyContent: 'center', flexWrap: 'wrap' }}>
          <button className="btn-primary" onClick={onRefresh}>
            <RefreshCw size={14} /> Refresh Status
          </button>
          <a
            className="btn-subtle"
            href="https://elearning.utm.my/26271/my/courses.php"
            target="_blank"
            rel="noopener noreferrer"
            style={{ textDecoration: 'none' }}
          >
            UTM e-Learning <ExternalLink size={13} />
          </a>
        </div>
      </div>
    </section>
  );
}
