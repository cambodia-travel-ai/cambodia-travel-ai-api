<?php

require 'vendor/autoload.php';

$token = '1|LhGiDK86ol1827kGR5V9oSnQPx2qW8OPbmkBRBae3e704f8b';
$data = [
  'title' => 'Siem Reap & Kampot 4-Day Getaway',
  'start_date' => '2026-12-05',
  'end_date' => '2026-12-08',
  'number_of_travelers' => 2,
  'budget' => 450.50,
  'transport_type' => 'private_car',
  'preferences' => 'Sunrise temples, local street food, quiet cafes, and relaxed pacing.',
  'province_ids' => [1, 2],
  'destination_ids' => [10],
  'language' => 'en'
];

$ch = curl_init('http://127.0.0.1:8000/api/ai/trip-planner');
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json', 'Authorization: Bearer ' . $token]);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$result = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo 'HTTP Code: ' . $httpCode . PHP_EOL;
echo $result;