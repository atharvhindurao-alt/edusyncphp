/**
 * EduSync - Node.js API server (same contract as api.php)
 * Saves data to MongoDB. Run: npm install && npm start
 * Open: http://localhost:3000/dashboard.html
 */

const express = require('express');
const { MongoClient, ObjectId } = require('mongodb');
const cors = require('cors');
const path = require('path');
const fs = require('fs');

const PORT = process.env.PORT || 3000;
const MONGODB_URI = process.env.MONGODB_URI || 'mongodb://localhost:27017';

// Admin emails (same as config/admin_emails.php)
let adminEmails = ['admin@edusync.com'];
try {
  const p = path.join(__dirname, 'config', 'admin_emails.json');
  if (fs.existsSync(p)) {
    adminEmails = JSON.parse(fs.readFileSync(p, 'utf8'));
  }
} catch (_) {}

const app = express();
app.use(cors({ origin: true }));
app.use(express.json());

// API routes BEFORE static — so /api and /api.php return JSON, not the raw api.php file
app.all(['/api', '/api.php'], handleApi);
app.use(express.static(__dirname));

let db = null;
let userProfiles = null;
let gradeRecords = null;

function getGradeLetter(percentage) {
  if (percentage >= 90) return 'A';
  if (percentage >= 80) return 'B';
  if (percentage >= 70) return 'C';
  if (percentage >= 60) return 'D';
  return 'F';
}

function toISODate(v) {
  if (!v) return undefined;
  if (v instanceof Date) return v.toISOString();
  return v;
}

// Same API as api.php: ?action=...
async function handleApi(req, res) {
  res.setHeader('Content-Type', 'application/json; charset=utf-8');
  const action = req.query.action || (req.body && req.body.action) || '';

  if (!db) {
    return res.status(500).json({ success: false, error: 'Database not connected' });
  }

  try {
    switch (action) {
      case 'health': {
        await db.command({ ping: 1 });
        return res.json({ success: true, message: 'MongoDB connected' });
      }

      case 'profile-get': {
        const userId = req.query.userId || '';
        if (!userId) return res.json({ success: false, error: 'userId required' });
        const profile = await userProfiles.findOne({ userId });
        let out = null;
        if (profile) {
          out = {
            userId: profile.userId || '',
            name: profile.name || '',
            email: profile.email || '',
            phone: profile.phone || '',
            role: profile.role || 'user',
            createdAt: toISODate(profile.createdAt),
            updatedAt: toISODate(profile.updatedAt),
          };
        }
        return res.json({ success: true, profile: out });
      }

      case 'profile-save': {
        const input = req.body || {};
        const userId = input.userId || '';
        const name = input.name || '';
        const email = input.email || '';
        const phone = input.phone || '';
        if (!userId || !email) return res.json({ success: false, error: 'userId and email required' });
        const isAdmin = adminEmails.map(e => e.toLowerCase()).includes(email.toLowerCase());
        const role = isAdmin ? 'admin' : 'user';
        const now = new Date();
        const doc = {
          userId,
          name,
          email,
          phone,
          role,
          updatedAt: now,
        };
        const existing = await userProfiles.findOne({ userId });
        if (existing) {
          await userProfiles.updateOne({ userId }, { $set: doc });
        } else {
          doc.createdAt = now;
          await userProfiles.insertOne(doc);
        }
        return res.json({ success: true, role });
      }

      case 'create': {
        const input = req.body || {};
        if (!input || typeof input !== 'object') return res.json({ success: false, error: 'Invalid request body' });
        const required = ['userId', 'studentName', 'subject', 'courseCode', 'semester', 'academicYear', 'assessmentType', 'marks', 'maxMarks', 'createdBy'];
        for (const key of required) {
          if (!(key in input)) return res.json({ success: false, error: `Missing field: ${key}` });
          if ((key === 'userId' || key === 'createdBy') && String(input[key]).trim() === '') {
            return res.json({ success: false, error: 'User session required. Please log in again.' });
          }
        }
        const marks = parseFloat(input.marks);
        const maxMarks = parseFloat(input.maxMarks);
        if (typeof maxMarks !== 'number' || isNaN(maxMarks) || maxMarks <= 0) {
          return res.json({ success: false, error: 'maxMarks must be a number greater than 0' });
        }
        if (typeof marks !== 'number' || isNaN(marks) || marks < 0 || marks > maxMarks) {
          return res.json({ success: false, error: 'marks must be between 0 and maxMarks' });
        }
        const percentage = Math.round((marks / maxMarks) * 10000) / 100;
        const gradeLetter = getGradeLetter(percentage);
        const now = new Date();
        const doc = {
          userId: input.userId,
          studentName: String(input.studentName).trim(),
          studentEmail: (input.studentEmail || '').trim(),
          subject: String(input.subject).trim(),
          courseCode: String(input.courseCode).trim(),
          semester: String(input.semester).trim(),
          academicYear: String(input.academicYear).trim(),
          assessmentType: input.assessmentType,
          marks,
          maxMarks,
          percentage,
          gradeLetter,
          status: input.status || 'submitted',
          createdAt: now,
          updatedAt: now,
          createdBy: input.createdBy,
        };
        const result = await gradeRecords.insertOne(doc);
        return res.json({ success: true, id: String(result.insertedId) });
      }

      case 'read': {
        const id = req.query.id || '';
        if (!id) return res.json({ success: false, error: 'id required' });
        const record = await gradeRecords.findOne({ _id: new ObjectId(id) });
        if (!record) return res.json({ success: false, error: 'Not found' });
        const arr = { ...record, _id: String(record._id), createdAt: toISODate(record.createdAt), updatedAt: toISODate(record.updatedAt) };
        return res.json({ success: true, record: arr });
      }

      case 'list': {
        const userId = req.query.userId;
        const status = req.query.status;
        const semester = req.query.semester;
        const academicYear = req.query.academicYear;
        const page = Math.max(1, parseInt(req.query.page, 10) || 1);
        const limit = Math.min(100, Math.max(1, parseInt(req.query.limit, 10) || 20));
        const skip = (page - 1) * limit;
        const filter = {};
        if (userId != null && userId !== '') filter.userId = userId;
        if (status != null && status !== '') filter.status = status;
        if (semester != null && semester !== '') filter.semester = semester;
        if (academicYear != null && academicYear !== '') filter.academicYear = academicYear;
        const raw = await gradeRecords
          .find(filter)
          .sort({ createdAt: -1 })
          .skip(skip)
          .limit(limit)
          .toArray();
        const list = raw.map(doc => ({
          ...doc,
          _id: String(doc._id),
          createdAt: toISODate(doc.createdAt),
          updatedAt: toISODate(doc.updatedAt),
        }));
        const total = await gradeRecords.countDocuments(filter);
        return res.json({ success: true, records: list, total, page, limit });
      }

      case 'update': {
        const input = req.body || {};
        const id = input.id || '';
        if (!id) return res.json({ success: false, error: 'id required' });
        const allowed = ['studentName', 'studentEmail', 'subject', 'courseCode', 'semester', 'academicYear', 'assessmentType', 'marks', 'maxMarks', 'status'];
        const up = {};
        for (const key of allowed) {
          if (key in input) up[key] = (key === 'marks' || key === 'maxMarks') ? parseFloat(input[key]) : input[key];
        }
        if (up.marks !== undefined || up.maxMarks !== undefined) {
          const existing = await gradeRecords.findOne({ _id: new ObjectId(id) });
          if (existing) {
            const marks = up.marks !== undefined ? up.marks : existing.marks;
            const maxMarks = up.maxMarks !== undefined ? up.maxMarks : existing.maxMarks;
            up.percentage = maxMarks > 0 ? Math.round((marks / maxMarks) * 10000) / 100 : 0;
            up.gradeLetter = getGradeLetter(up.percentage);
          }
        }
        up.updatedAt = new Date();
        const result = await gradeRecords.updateOne({ _id: new ObjectId(id) }, { $set: up });
        if (result.matchedCount || result.modifiedCount) return res.json({ success: true });
        return res.json({ success: false, error: 'Not found or no change' });
      }

      case 'delete': {
        const id = req.query.id || (req.body && req.body.id) || '';
        if (!id) return res.json({ success: false, error: 'id required' });
        const result = await gradeRecords.deleteOne({ _id: new ObjectId(id) });
        if (result.deletedCount) return res.json({ success: true });
        return res.json({ success: false, error: 'Not found' });
      }

      case 'analytics': {
        const pipeline = [
          { $match: { status: 'verified' } },
          { $group: {
            _id: '$subject',
            count: { $sum: 1 },
            avgPercentage: { $avg: '$percentage' },
            totalMarks: { $sum: '$marks' },
            totalMaxMarks: { $sum: '$maxMarks' },
          }},
          { $sort: { _id: 1 } },
        ];
        const cursor = gradeRecords.aggregate(pipeline);
        const result = [];
        for await (const doc of cursor) {
          result.push({
            subject: doc._id ?? '—',
            count: doc.count ?? 0,
            avgPercentage: Math.round((doc.avgPercentage ?? 0) * 100) / 100,
            totalMarks: doc.totalMarks ?? 0,
            totalMaxMarks: doc.totalMaxMarks ?? 0,
          });
        }
        return res.json({ success: true, analytics: result });
      }

      default:
        return res.json({ success: false, error: 'Invalid action', action });
    }
  } catch (err) {
    return res.status(500).json({ success: false, error: err.message });
  }
}

async function main() {
  try {
    const client = new MongoClient(MONGODB_URI);
    await client.connect();
    db = client.db('edusync');
    userProfiles = db.collection('userProfiles');
    gradeRecords = db.collection('gradeRecords');
    await gradeRecords.createIndex({ userId: 1 });
    await gradeRecords.createIndex({ status: 1 });
    await gradeRecords.createIndex({ userId: 1, status: 1 });
    await userProfiles.createIndex({ userId: 1 }, { unique: true });
    console.log('MongoDB connected (edusync)');
  } catch (e) {
    console.error('MongoDB connection failed:', e.message);
    process.exit(1);
  }
  app.listen(PORT, () => {
    console.log(`EduSync Node API: http://localhost:${PORT}`);
    console.log(`  Dashboard: http://localhost:${PORT}/dashboard.html`);
    console.log(`  Health:   http://localhost:${PORT}/api?action=health`);
  });
}

main();
