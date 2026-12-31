# StartSmart — Living Botanic Garden & Anti-Procrastination Academic Companion

**StartSmart** is an anti-procrastination study & task workspace tailored for university students (built around UTM e-Learning workflows). It removes the friction between scattered course materials and starting work by automatically syncing courses, Course Information (CI) documents, Project Specifications, and deadlines into an interactive **3D Living Botanic Garden & Achievement Tree**.

---

## Who It Is For
* **University students** juggling multiple courses, multi-sprint group projects, lab reports, quizzes, and exams.
* **Procrastinators & overwhelmed learners** who freeze in front of long PDFs and scattered Google Drive folders and need urgency-coded tasks, specification-backed AI micro-steps, and a 2-minute starter ritual.

---

## Core Features
1. **UTM e-Learning Chrome Extension (`chrome-extension/`):**
   * Scans enrolled UTM e-Learning courses, linked Google Drive folders, Course Information files (`.pdf` & `.xlsx`), Project Specifications, and lecture slides.
   * Deduplicates downloads and syncs to `backend/public/sync_moodle.php`.
   * **Recommended Sync Interval:** Once every **1 week (7 days)** (tracked in the **Sync** view).
2. **Gemini LLM Document Parser (`backend/config/ci_parser.php`):**
   * Inspects CI documents (prioritizing `CI_Template_New` in UTM `.xlsx` templates) and Project Specification PDFs to extract deliverables (`Assignment 1–3`, `Sprint 1–4`, `Mid-Term Test`, `Final Exam`), marks weightages, and UTM 2026/2027 Academic Calendar dates.
   * Attaches Project Specification guidelines directly onto matching tasks in MySQL.
3. **React + Vite + Three.js Living Botanic Garden UI (`frontend/` → `backend/public/app/`):**
   * **3D Achievement Tree:** Interactive Three.js bioluminescent tree with glowing lantern fruits for every completed focus session, branch filtering, orbit/zoom, and a **Night Bioluminescent ↔ Morning Meadow** toggle.
   * **4-Step Anti-Procrastination Ritual (`Start`):** Pick 1 task → Name the obstacle → Get a 2-minute starter seed → Complete the Bloom Ring timer and harvest a glowing 3D fruit (+25 XP).
   * **Tasks by Subject & Archived Courses (`Tasks`):** Active semester tasks grouped by subject with urgency indicators, progress bars, and a separate **Archived Courses** tab to restore or permanently remove past courses.
   * **AI Task Workspace (`Chat`):** Clickable attached CI/Spec/Slide chips, live Gemini AI coaching, 1-click `+ Add` checklist steps, and focus harvesting.
   * **Extension Sync Status (`Sync`):** Live last-check timestamp, 1-week interval status badge, and per-course audit counts.

---

## Project Structure
```text
.
├── frontend/                  # React + Vite + Three.js UI source
│   ├── src/components/        # BotanicTree3D, RitualOverlay, TasksOverlay, ChatOverlay, SyncOverlay
│   └── vite.config.js         # Builds production bundle into backend/public/app/
├── backend/
│   ├── config/                # database.php, ci_parser.php, ai_obstacles_hints.php, semester_lifecycle.php
│   ├── public/                # PHP APIs (api_garden.php, sync_moodle.php) + built React app (app/) + auth/admin pages
│   └── storage/               # Local synced course files (gitignored)
├── chrome-extension/          # Manifest V3 Chrome Extension for UTM e-Learning
├── database/                  # SQL schema & migrations (007, 008, etc.)
└── additional_documents/      # Reference calendars, .ics exports, and standalone HTML prototypes
```

---

## Setup & Configuration

### 1. Start MAMP & Create the MySQL Database
1. Start **MAMP** with **Apache on port `8888`** and **MySQL on port `8889`**.
2. Verify database credentials in `backend/config/database.php` (defaults: `127.0.0.1:8889`, user `root`, password `root`, database `startsmart`).
3. Create the `startsmart` database in phpMyAdmin and run the SQL schema/migrations in `database/` (including `database/migrations/007_semester_lifecycle.sql` and `008_course_files_and_categories.sql`).

### 2. Configure Your Gemini API Key (Local-Only, Never Committed)
Create `backend/config/local_secrets.php` (automatically ignored by `.gitignore`):
```php
<?php
define('STARTSMART_GEMINI_API_KEY', 'YOUR_GOOGLE_AI_STUDIO_KEY');
```
*Alternatively, export `GEMINI_API_KEY` in your environment. Ensure **Generative Language API** (`generativelanguage.googleapis.com`) is enabled for your key in Google AI Studio / Google Cloud Console.*

### 3. Open the App (or Run Vite Dev Server)
* **MAMP Production Build (Recommended — no extra server needed):**
  * Sign in at `http://localhost:8888/newest%20startsmart/backend/public/login.php` (students are redirected straight to the new React UI at `app/`), or open `http://localhost:8888/newest%20startsmart/backend/public/app/` directly.
* **Vite Development Mode (Hot Reload):**
  ```bash
  cd frontend
  npm install
  npm run dev
  ```
  Open `http://localhost:5173` (API calls to `/api_garden.php` automatically proxy to MAMP on `localhost:8888`).
* **Rebuild production bundle into `backend/public/app/`:**
  ```bash
  cd frontend
  npm run build
  ```

### 4. Load the UTM e-Learning Chrome Extension
1. Open `chrome://extensions` in Chrome and enable **Developer mode**.
2. Click **Load unpacked** and select the `chrome-extension/` folder.
3. Log in to `https://elearning.utm.my/26271/my/courses.php`, click the **StartSmart** extension icon, and click **Sync All Courses** (recommended once per week).
