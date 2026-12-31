# Chrome Web Store Listing — StartSmart UTM e-Learning Sync

**Last Updated:** 2026-12-31  
**Version:** 1.0.0

## Store Listing Details
- **Name:** StartSmart UTM e-Learning Sync
- **Short Description (≤ 132 chars):**  
  Syncs your UTM e-Learning courses, assignments, due dates, and PDF resources into StartSmart right after you log in.
- **Category:** Education
- **Single Purpose:**  
  Imports enrolled courses, dated assignments, and PDF study files from UTM e-Learning into the student's StartSmart workspace.

## Detailed Description
StartSmart UTM e-Learning Sync helps university students start assignments without manual setup. Once you sign into UTM e-Learning, the extension gathers your enrolled courses, upcoming assignment and quiz deadlines, and lecture PDF resources, then organizes them inside your StartSmart study board and Downloads folder.

Key features:
- Automatically detects your enrolled courses and assignment due dates after login.
- Downloads course PDFs into organized `Downloads/StartSmart/<CourseCode>/` folders without duplicating already-saved files.
- Keeps your StartSmart subjects and deadlines up to date in one click without ever asking for or storing your UTM password.

## Permissions Justification
- **`storage`:** Saves the student's StartSmart workspace URL, auto-sync preference, last sync summary, and a list of already-downloaded PDF URLs so files are not downloaded twice.
- **`downloads`:** Downloads course PDF files from UTM e-Learning into `Downloads/StartSmart/<CourseCode>/` when requested or auto-synced after login.
- **`https://elearning.utm.my/*` (Host Permission):** Reads the student's enrolled course list, assignment due dates, and PDF resource links from UTM e-Learning using their active browser session.
- **`http://localhost/*` & `http://127.0.0.1/*` (Host Permission):** Sends the extracted course and task metadata to the student's local StartSmart backend (`sync_moodle.php`) *(update to your production HTTPS domain before public store release)*.

## Privacy & Data Use
- **No UTM Credentials Collected:** The extension never reads, transmits, or stores your UTM username or password.
- **Data Sent:** Course codes, course titles, assignment titles, due dates, and activity links are sent only to the StartSmart server URL configured by the user.
- **No Analytics or Third-Party Sharing:** Zero tracking scripts, zero ads, zero third-party data sharing.

## Version History
- **1.0.0 (2026-12-31):** Initial Manifest V3 release with post-login auto-sync, PDF downloader, and StartSmart backend integration.
