<?php

require 'vendor/autoload.php';

try {
    $client = new MongoDB\Client("mongodb://localhost:27017");

    $companydb = $client->companydb;

    $companydb->createCollection("empCollection");

    echo "Collection created successfully!";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}

?>
