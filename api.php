<?php
/**
 * EduSync - Single API entry point
 * All requests: api.php?action=<action>&...
 * Returns JSON
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$db = require __DIR__ . '/config/db.php';
$adminEmails = require __DIR__ . '/config/admin_emails.php';

$userProfiles = $db->userProfiles;
$gradeRecords = $db->gradeRecords;

// Ensure index on userId and status for performance (idempotent)
try {
    $gradeRecords->createIndex(['userId' => 1]);
    $gradeRecords->createIndex(['status' => 1]);
    $gradeRecords->createIndex(['userId' => 1, 'status' => 1]);
    $userProfiles->createIndex(['userId' => 1], ['unique' => true]);
} catch (Exception $e) {
    // ignore if already exists
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';

switch ($action) {

    // ---------- Health (verify MongoDB) ----------
    case 'health':
        try {
            $db->command(['ping' => 1]);
            echo json_encode(['success' => true, 'message' => 'MongoDB connected']);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => 'MongoDB: ' . $e->getMessage()]);
        }
        break;

    // ---------- Profile ----------
    case 'profile-get':
        $userId = $_GET['userId'] ?? '';
        if (!$userId) {
            echo json_encode(['success' => false, 'error' => 'userId required']);
            exit;
        }
        try {
            $profile = $userProfiles->findOne(['userId' => $userId]);
            $out = null;
            if ($profile) {
                $out = [
                    'userId' => $profile->userId ?? '',
                    'name' => $profile->name ?? '',
                    'email' => $profile->email ?? '',
                    'phone' => $profile->phone ?? '',
                    'role' => $profile->role ?? 'user',
                ];
                if (isset($profile->createdAt) && $profile->createdAt instanceof MongoDB\BSON\UTCDateTime) {
                    $out['createdAt'] = $profile->createdAt->toDateTime()->format('c');
                }
                if (isset($profile->updatedAt) && $profile->updatedAt instanceof MongoDB\BSON\UTCDateTime) {
                    $out['updatedAt'] = $profile->updatedAt->toDateTime()->format('c');
                }
            }
            echo json_encode(['success' => true, 'profile' => $out]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        break;

    case 'profile-save':
        $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
        $userId = $input['userId'] ?? '';
        $name = $input['name'] ?? '';
        $email = $input['email'] ?? '';
        $phone = $input['phone'] ?? '';
        if (!$userId || !$email) {
            echo json_encode(['success' => false, 'error' => 'userId and email required']);
            exit;
        }
        $isAdmin = in_array(strtolower($email), array_map('strtolower', $adminEmails));
        $role = $isAdmin ? 'admin' : 'user';
        try {
            $now = new MongoDB\BSON\UTCDateTime();
            $doc = [
                'userId' => $userId,
                'name' => $name,
                'email' => $email,
                'phone' => $phone,
                'role' => $role,
                'updatedAt' => $now,
            ];
            $existing = $userProfiles->findOne(['userId' => $userId]);
            if ($existing) {
                $userProfiles->updateOne(
                    ['userId' => $userId],
                    ['$set' => $doc]
                );
            } else {
                $doc['createdAt'] = $now;
                $userProfiles->insertOne($doc);
            }
            echo json_encode(['success' => true, 'role' => $role]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        break;

    // ---------- Grade records CRUD ----------
    case 'create':
        $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
        if (!is_array($input)) {
            echo json_encode(['success' => false, 'error' => 'Invalid request body']);
            exit;
        }
        $required = ['userId', 'studentName', 'subject', 'courseCode', 'semester', 'academicYear', 'assessmentType', 'marks', 'maxMarks', 'createdBy'];
        foreach ($required as $key) {
            if (!array_key_exists($key, $input)) {
                echo json_encode(['success' => false, 'error' => "Missing field: $key"]);
                exit;
            }
            if ($key === 'userId' || $key === 'createdBy') {
                if (trim((string) $input[$key]) === '') {
                    echo json_encode(['success' => false, 'error' => 'User session required. Please log in again.']);
                    exit;
                }
            }
        }
        $marks = (float) $input['marks'];
        $maxMarks = (float) $input['maxMarks'];
        $percentage = $maxMarks > 0 ? round(($marks / $maxMarks) * 100, 2) : 0;
        $gradeLetter = getGradeLetter($percentage);
        $now = new MongoDB\BSON\UTCDateTime();
        $doc = [
            'userId' => $input['userId'],
            'studentName' => trim($input['studentName']),
            'studentEmail' => $input['studentEmail'] ?? '',
            'subject' => trim($input['subject']),
            'courseCode' => trim($input['courseCode']),
            'semester' => trim($input['semester']),
            'academicYear' => trim($input['academicYear']),
            'assessmentType' => $input['assessmentType'],
            'marks' => $marks,
            'maxMarks' => $maxMarks,
            'percentage' => $percentage,
            'gradeLetter' => $gradeLetter,
            'status' => $input['status'] ?? 'submitted',
            'createdAt' => $now,
            'updatedAt' => $now,
            'createdBy' => $input['createdBy'],
        ];
        try {
            $result = $gradeRecords->insertOne($doc);
            echo json_encode(['success' => true, 'id' => (string) $result->getInsertedId()]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        break;

    case 'read':
        $id = $_GET['id'] ?? '';
        if (!$id) {
            echo json_encode(['success' => false, 'error' => 'id required']);
            exit;
        }
        try {
            $oid = new MongoDB\BSON\ObjectId($id);
            $record = $gradeRecords->findOne(['_id' => $oid]);
            if (!$record) {
                echo json_encode(['success' => false, 'error' => 'Not found']);
                exit;
            }
            $record = (array) $record;
            $record['_id'] = (string) $record['_id'];
            if (isset($record['createdAt'])) $record['createdAt'] = $record['createdAt']->toDateTime()->format('c');
            if (isset($record['updatedAt'])) $record['updatedAt'] = $record['updatedAt']->toDateTime()->format('c');
            echo json_encode(['success' => true, 'record' => $record]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        break;

    case 'list':
        $userId = $_GET['userId'] ?? null;  // if set, filter by user (for user dashboard)
        $status = $_GET['status'] ?? null;
        $semester = $_GET['semester'] ?? null;
        $academicYear = $_GET['academicYear'] ?? null;
        $page = max(1, (int)($_GET['page'] ?? 1));
        $limit = min(100, max(1, (int)($_GET['limit'] ?? 20)));
        $skip = ($page - 1) * $limit;

        $filter = [];
        if ($userId !== null && $userId !== '') $filter['userId'] = $userId;
        if ($status !== null && $status !== '') $filter['status'] = $status;
        if ($semester !== null && $semester !== '') $filter['semester'] = $semester;
        if ($academicYear !== null && $academicYear !== '') $filter['academicYear'] = $academicYear;

        try {
            $cursor = $gradeRecords->find($filter, [
                'sort' => ['createdAt' => -1],
                'skip' => $skip,
                'limit' => $limit,
            ]);
            $list = [];
            foreach ($cursor as $doc) {
                $arr = (array) $doc;
                $arr['_id'] = (string) $arr['_id'];
                if (isset($arr['createdAt'])) $arr['createdAt'] = $arr['createdAt']->toDateTime()->format('c');
                if (isset($arr['updatedAt'])) $arr['updatedAt'] = $arr['updatedAt']->toDateTime()->format('c');
                $list[] = $arr;
            }
            $total = $gradeRecords->countDocuments($filter);
            echo json_encode(['success' => true, 'records' => $list, 'total' => $total, 'page' => $page, 'limit' => $limit]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        break;

    case 'update':
        $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
        $id = $input['id'] ?? '';
        if (!$id) {
            echo json_encode(['success' => false, 'error' => 'id required']);
            exit;
        }
        try {
            $oid = new MongoDB\BSON\ObjectId($id);
            $up = [];
            $allowed = ['studentName', 'studentEmail', 'subject', 'courseCode', 'semester', 'academicYear', 'assessmentType', 'marks', 'maxMarks', 'status'];
            foreach ($allowed as $key) {
                if (array_key_exists($key, $input)) {
                    $up[$key] = $key === 'marks' || $key === 'maxMarks' ? (float) $input[$key] : $input[$key];
                }
            }
            if (isset($up['marks']) || isset($up['maxMarks'])) {
                $existing = $gradeRecords->findOne(['_id' => $oid]);
                if ($existing) {
                    $marks = isset($up['marks']) ? $up['marks'] : $existing->marks;
                    $maxMarks = isset($up['maxMarks']) ? $up['maxMarks'] : $existing->maxMarks;
                    $up['percentage'] = $maxMarks > 0 ? round(($marks / $maxMarks) * 100, 2) : 0;
                    $up['gradeLetter'] = getGradeLetter($up['percentage']);
                }
            }
            $up['updatedAt'] = new MongoDB\BSON\UTCDateTime();
            $result = $gradeRecords->updateOne(['_id' => $oid], ['$set' => $up]);
            if ($result->getModifiedCount() || $result->getMatchedCount()) {
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'error' => 'Not found or no change']);
            }
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        break;

    case 'delete':
        $id = $_GET['id'] ?? $_POST['id'] ?? '';
        if (!$id) {
            echo json_encode(['success' => false, 'error' => 'id required']);
            exit;
        }
        try {
            $oid = new MongoDB\BSON\ObjectId($id);
            $result = $gradeRecords->deleteOne(['_id' => $oid]);
            if ($result->getDeletedCount()) {
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'error' => 'Not found']);
            }
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        break;

    // ---------- Analytics (aggregation: $match + $group) ----------
    case 'analytics':
        try {
            $pipeline = [
                ['$match' => ['status' => 'verified']],
                ['$group' => [
                    '_id' => '$subject',
                    'count' => ['$sum' => 1],
                    'avgPercentage' => ['$avg' => '$percentage'],
                    'totalMarks' => ['$sum' => '$marks'],
                    'totalMaxMarks' => ['$sum' => '$maxMarks'],
                ]],
                ['$sort' => ['_id' => 1]],
            ];
            $cursor = $gradeRecords->aggregate($pipeline);
            $result = [];
            foreach ($cursor as $doc) {
                $result[] = [
                    'subject' => $doc->_id ?? '—',
                    'count' => $doc->count ?? 0,
                    'avgPercentage' => round($doc->avgPercentage ?? 0, 2),
                    'totalMarks' => $doc->totalMarks ?? 0,
                    'totalMaxMarks' => $doc->totalMaxMarks ?? 0,
                ];
            }
            echo json_encode(['success' => true, 'analytics' => $result]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        break;

    default:
        echo json_encode(['success' => false, 'error' => 'Invalid action', 'action' => $action]);
}

function getGradeLetter($percentage) {
    if ($percentage >= 90) return 'A';
    if ($percentage >= 80) return 'B';
    if ($percentage >= 70) return 'C';
    if ($percentage >= 60) return 'D';
    return 'F';
}
