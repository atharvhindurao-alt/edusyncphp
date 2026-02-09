# EduSync: Real-Time Academic Performance Tracker

A full-stack web application for tracking academic performance (grades/assessments) with user and admin dashboards, Firebase authentication, and MongoDB persistence.

## Project Idea

**EduSync** lets students and instructors manage grade records in one place. Users can add and view their own performance entries (quizzes, assignments, midterms, finals). Admins can list, filter, update, and delete all records, and view analytics (e.g. average percentage by subject). Authentication is handled by Firebase (Email/Password); roles (user vs admin) are determined by a server-side admin email list and stored in MongoDB.

## File Structure

```
edusyncphp/
├── index.html          # Login & Register (single page, Firebase Auth)
├── dashboard.html      # User dashboard: profile section + list of own records
├── add-record.html     # Data-entry form: create new grade record
├── admin.html          # Admin: list, filter, update, delete grade records
├── admin-analytics.html # Admin: aggregation results (table + chart)
├── explain-demo.html   # Displays MongoDB explain() result (index usage)
├── explain.php         # API that runs explain() on gradeRecords query
├── api.php             # Single API entry (action=create|read|update|delete|list|profile-get|profile-save|analytics)
├── config/
│   ├── db.php          # MongoDB connection (edusync database)
│   └── admin_emails.php # List of admin emails for role redirect
├── js/
│   ├── firebase-config.js # Firebase config (replace with your project)
│   └── auth.js         # Profile get/save, role, requireAuth, requireAdmin
├── css/
│   └── style.css       # Custom styles
├── vendor/              # Composer deps (mongodb/mongodb)
├── README.md
├── PROJECT_REPORT.md
└── COLLECTIONS.md      # Collection design & sample documents
```

## How to Run

1. **PHP & Composer**  
   - PHP 7.4+ with extensions: `mongodb`, `json`, `mbstring`.  
   - From project root: `composer install` (installs `mongodb/mongodb`).

2. **MongoDB**  
   - Install and start MongoDB (e.g. local on `mongodb://localhost:27017`).  
   - Optional: set `MONGODB_URI` environment variable for a remote URI.  
   - Database name: `edusync`. Collections `userProfiles` and `gradeRecords` are created on first use.

3. **Firebase**  
   - Create a project at [Firebase Console](https://console.firebase.google.com).  
   - Enable **Authentication → Sign-in method → Email/Password**.  
   - In Project settings, copy your config object.  
   - In `js/firebase-config.js`, replace the placeholder with your `apiKey`, `authDomain`, `projectId`, `storageBucket`, `messagingSenderId`, `appId`.

4. **Admin users**  
   - Edit `config/admin_emails.php` and add the email(s) that should get admin access (e.g. `admin@edusync.com`).  
   - Those users, when they log in, are redirected to `admin.html`; others go to `dashboard.html`.

5. **Web server**  
   - Point document root to `edusyncphp/` (e.g. XAMPP `htdocs/edusyncphp` or `php -S localhost:8000` in project root).  
   - Open `http://localhost/edusyncphp/` or `http://localhost:8000/` → redirects to login.  
   - Register a user, then log in. Add an admin email to `admin_emails.php` and register that email to test admin flow.

## Requirements Checklist

| Requirement | Status |
|-------------|--------|
| Frontend: HTML5, CSS3, vanilla JS (no frameworks) | Yes |
| Bootstrap 5, responsive UI | Yes |
| Separate pages: Login & Register, User dashboard, Data-entry form, Admin dashboard | Yes |
| Backend: PHP, single `api.php` with `action` parameter | Yes |
| API returns JSON | Yes |
| MongoDB as primary DB | Yes |
| Main collection (gradeRecords) + userProfiles collection | Yes |
| Full CRUD on main collection (Create, Read, List, Update, Delete) | Yes |
| Aggregation pipeline ($match + $group) for analytics | Yes (admin-analytics) |
| At least one index, explain() demonstrated | Yes (userId, status; explain.php + explain-demo.html) |
| Firebase Auth (Email/Password), single login, redirect by role, logout | Yes |
| On registration, save profile to MongoDB | Yes (profile-save) |
| User dashboard: profile get/update via api.php (profile-get, profile-save) | Yes |
| All domain data via fetch() to api.php | Yes |
| README with idea, structure, run instructions, checklist | Yes |
| PROJECT_REPORT (Introduction, Objectives, Concept, SWOT, Conclusion) | Yes |

## API Quick Reference

- `GET api.php?action=profile-get&userId=<uid>` — get user profile  
- `POST api.php` body `{ action: "profile-save", userId, name, email, phone }` — create/update profile  
- `POST api.php?action=create` body: grade record fields (userId, studentName, subject, courseCode, semester, academicYear, assessmentType, marks, maxMarks, createdBy, etc.)  
- `GET api.php?action=read&id=<id>` — get one record  
- `GET api.php?action=list&userId=&status=&semester=&academicYear=&page=&limit=` — list (omit userId for admin)  
- `POST api.php?action=update` body: `{ id, ...fields }` — update record  
- `GET api.php?action=delete&id=<id>` or POST with id — delete record  
- `GET api.php?action=analytics` — aggregation by subject (verified only)

## MongoDB Setup

- **Database:** `edusync`  
- **Collections:** `userProfiles`, `gradeRecords`  
- See **COLLECTIONS.md** for field names and sample documents.
