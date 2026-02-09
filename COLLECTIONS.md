# EduSync – MongoDB Collection Design

## Database

- **Name:** `edusync`

## Collections

### 1. userProfiles

Stores user profile data (synced from Firebase on register/first login). Role is set server-side from `config/admin_emails.php`.

| Field     | Type   | Description                    |
|----------|--------|--------------------------------|
| _id      | ObjectId | Auto-generated               |
| userId   | string | Firebase UID (unique index)   |
| name     | string | Display name                  |
| email    | string | Email                         |
| phone    | string | Phone (optional)              |
| role     | string | `"user"` or `"admin"`         |
| createdAt| date   | First save                    |
| updatedAt| date   | Last update                   |

**Index:** `userId` (unique)

**Sample document:**

```json
{
  "_id": ObjectId("..."),
  "userId": "firebase-uid-abc123",
  "name": "Jane Student",
  "email": "jane@example.com",
  "phone": "+1234567890",
  "role": "user",
  "createdAt": ISODate("2024-01-15T10:00:00Z"),
  "updatedAt": ISODate("2024-01-15T10:00:00Z")
}
```

---

### 2. gradeRecords

Main collection for academic performance entries (one record per assessment per student).

| Field          | Type   | Description                          |
|----------------|--------|--------------------------------------|
| _id            | ObjectId | Auto-generated                     |
| userId         | string | Firebase UID of the student         |
| studentName    | string | Student name                        |
| studentEmail   | string | Student email (optional)            |
| subject        | string | e.g. Mathematics                    |
| courseCode     | string | e.g. MATH101                        |
| semester       | string | e.g. Fall 2024                      |
| academicYear   | string | e.g. 2024-25                        |
| assessmentType | string | quiz, assignment, midterm, final   |
| marks          | float  | Marks obtained                      |
| maxMarks       | float  | Maximum marks                       |
| percentage     | float  | Computed (marks/maxMarks*100)      |
| gradeLetter    | string | A, B, C, D, F (from percentage)    |
| status         | string | draft, submitted, verified         |
| createdAt      | date   | Insert time                         |
| updatedAt      | date   | Last update                         |
| createdBy      | string | Firebase UID of creator             |

**Indexes:**  
- `userId`  
- `status`  
- `userId` + `status` (compound)

**Sample document:**

```json
{
  "_id": ObjectId("..."),
  "userId": "firebase-uid-abc123",
  "studentName": "Jane Student",
  "studentEmail": "jane@example.com",
  "subject": "Mathematics",
  "courseCode": "MATH101",
  "semester": "Fall 2024",
  "academicYear": "2024-25",
  "assessmentType": "midterm",
  "marks": 85,
  "maxMarks": 100,
  "percentage": 85,
  "gradeLetter": "B",
  "status": "verified",
  "createdAt": ISODate("2024-02-01T12:00:00Z"),
  "updatedAt": ISODate("2024-02-01T12:00:00Z"),
  "createdBy": "firebase-uid-teacher456"
}
```

## Aggregation (Analytics)

Analytics use a pipeline on `gradeRecords`:

1. **$match:** `{ status: "verified" }`  
2. **$group:** by `subject`, with `count`, `avg(percentage)`, `sum(marks)`, `sum(maxMarks)`  
3. **$sort:** by subject  

Used by `api.php?action=analytics` and displayed on **admin-analytics.html**.
