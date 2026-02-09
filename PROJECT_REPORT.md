# EduSync – Project Report

## INTRODUCTION

**EduSync** is a real-time academic performance tracker built as a full-stack web application. It targets the educational domain, allowing students and instructors to record and view grades for different assessment types (quizzes, assignments, midterms, and finals) in a single system. The application uses **Firebase Authentication** for sign-in and **MongoDB** for storing user profiles and grade records, with a **PHP** backend and **HTML/CSS/JavaScript (Bootstrap 5)** frontend. The goal is to provide a simple, role-based flow: normal users manage their own performance data and profile, while administrators can manage all records, run analytics, and maintain data quality.

## OBJECTIVES

- To build a **single-entry API** (`api.php`) that handles all server actions (profile, CRUD, analytics) and returns JSON.  
- To use **MongoDB** as the primary database with at least two collections: one for core domain data (grade records) and one for user profiles, with full CRUD on the main collection.  
- To implement **Firebase Email/Password authentication** with a single login page and role-based redirect (user vs admin).  
- To provide a **user dashboard** with profile section (read/update via API) and listing of the user’s grade records.  
- To provide a **data-entry form** for creating new grade records, and an **admin dashboard** for listing, filtering, updating, and deleting records.  
- To implement at least one **aggregation pipeline** ($match + $group) for analytics and display results on an admin analytics page (table and chart).  
- To create at least one **index** on the main collection and **demonstrate** its use via `explain()` in a separate PHP page.  
- To document the project (README), data model (collections, sample documents), and a short report (objectives, concept, SWOT, conclusion).

## CONCEPT USED

- **Frontend:** Vanilla JavaScript with Bootstrap 5 for a responsive UI; no frontend frameworks. Pages include login/register, user dashboard, add-record form, admin dashboard, and admin analytics.  
- **Backend:** PHP as the only server-side language. A single `api.php` script routes requests using an `action` parameter (e.g. `profile-get`, `profile-save`, `create`, `read`, `list`, `update`, `delete`, `analytics`) and returns JSON.  
- **Database:** MongoDB with database `edusync`. The **userProfiles** collection stores userId (Firebase UID), name, email, phone, and role. The **gradeRecords** collection stores one document per grade entry (userId, student info, subject, course, semester, assessment type, marks, percentage, grade letter, status). Indexes on `userId` and `status` (and compound) improve list/filter performance; `explain()` is run in `explain.php` and shown in `explain-demo.html`.  
- **Authentication:** Firebase Authentication (Email/Password). On register, the app saves the profile to MongoDB via `profile-save`; the server assigns the role (admin or user) based on a configured admin email list. Login redirects admins to the admin dashboard and others to the user dashboard. Logout uses Firebase `signOut(auth)`.  
- **Analytics:** An aggregation pipeline on `gradeRecords` uses `$match` (status: verified) and `$group` by subject to compute count and average percentage; results are returned by `api.php?action=analytics` and shown in a table and bar chart on the admin analytics page.

## SWOT ANALYSIS

| | Positive | Negative |
|---|----------|----------|
| **Strengths** | Single API simplifies integration; MongoDB allows flexible schema; Firebase provides ready-made auth; role-based access and CRUD are clear. | — |
| **Weaknesses** | Admin list is file-based; no server-side token verification on API (relies on client Firebase + optional server checks); no rate limiting or advanced security. | — |
| **Opportunities** | Add more aggregations (e.g. by semester, student); real-time updates via Firebase or polling; export/reports; mobile-friendly PWA. | — |
| **Threats** | API is open if not behind auth/checks; dependency on Firebase and MongoDB availability. | — |

## CONCLUSION

EduSync meets the stated technical requirements: a full-stack educational performance tracker with PHP backend, single `api.php`, JSON responses, MongoDB (userProfiles + gradeRecords), full CRUD on grade records, one aggregation pipeline with $match and $group, index creation and explain() demonstration, Firebase Email/Password auth with role-based redirect and logout, profile get/save via API, and all domain data access through `fetch()` to the API. The project is documented with a README (idea, file structure, how to run, requirements checklist), a collection design (COLLECTIONS.md), and this report (Introduction, Objectives, Concept, SWOT, Conclusion). With Firebase and MongoDB configured, the application can be run locally or on a host that supports PHP and MongoDB connectivity.
