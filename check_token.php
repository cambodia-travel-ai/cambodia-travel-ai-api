<?php

require 'vendor/autoload.php';

$app = require 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

$token = \Laravel\Sanctum\PersonalAccessToken::findToken('1|LhGiDK86ol1827kGR5V9oSnQPx2qW8OPbmkBRBae3e704f8b');
echo $token ? 'Found: ' . $token->tokenable_id : 'Not found';