<?php
/**
 * EduSync - Demonstrate MongoDB index usage via explain()
 * Shows query execution plan for gradeRecords queries using userId and status indexes
 */
$db = require __DIR__ . '/config/db.php';

$gradeRecords = $db->gradeRecords;

// Ensure index exists
$gradeRecords->createIndex(['userId' => 1]);
$gradeRecords->createIndex(['status' => 1]);

// Run explain on a find query that uses the index
$cursor = $gradeRecords->find(['userId' => 'demo-user-id', 'status' => 'verified'])->limit(10);
$explain = $cursor->explain();
$explainArray = json_decode(json_encode($explain), true);
$indexUsed = 'N/A';
if (isset($explainArray['queryPlanner']['winningPlan']['inputStage']['indexName'])) {
    $indexUsed = $explainArray['queryPlanner']['winningPlan']['inputStage']['indexName'];
} elseif (isset($explainArray['queryPlanner']['winningPlan']['inputStage']['inputStage']['indexName'])) {
    $indexUsed = $explainArray['queryPlanner']['winningPlan']['inputStage']['inputStage']['indexName'];
}

header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'message' => 'Explain result for query: find({ userId: "demo-user-id", status: "verified" }).limit(10)',
    'indexUsed' => $indexUsed,
    'explain' => $explainArray,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
